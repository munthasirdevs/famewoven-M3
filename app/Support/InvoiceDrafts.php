<?php

namespace App\Support;

use App\Services\InvoiceLifecycleService;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

class InvoiceDrafts
{
    public const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'strict-origin'];

    public const MAX_ITEMS = 100;

    private const OPTIONAL_DEFAULTS = [
        'invoice_number' => '',
        'invoice_theme' => 'light',
        'payment_platform' => '',
        'payment_account_name' => '',
        'payment_account_reference' => '',
        'prepared_by' => '',
        'authorized_by' => '',
        'customer_billing_address' => '',
        'customer_contact_name' => '',
        'customer_billing_email' => '',
        'customer_tax_id' => '',
        'customer_reference' => '',
        'service_start_date' => '',
        'service_end_date' => '',
        'calculation_policy' => '',
        'discount_kind' => '',
        'discount_value' => '',
    ];

    public const DOCUMENT = [
        'customer_name' => '',
        'project_reference' => '',
        'currency' => '',
        'layout' => 'standard',
        'issue_date' => '',
        'due_date' => '',
        'terms' => '',
        'notes' => '',
        'items' => [],
    ] + self::OPTIONAL_DEFAULTS;

    public static function page(int $workspaceId): LengthAwarePaginator
    {
        $page = self::query($workspaceId)->orderByDesc('updated_at')->orderByDesc('id')->paginate(25);
        $page->setCollection($page->getCollection()->map(static function (stdClass $draft): stdClass {
            $row = self::presentation($draft);

            return (object) [
                'id' => $row->id,
                'revision' => $row->revision,
                'updated_at' => $row->updated_at,
                'customer_name' => $row->document['customer_name'],
                'currency' => $row->document['currency'],
            ];
        }));

        return $page;
    }

    public static function record(int $workspaceId, string $id, bool $lock = false): stdClass
    {
        $query = self::query($workspaceId)->where('id', $id);
        $record = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($record === null, 404, '', self::HEADERS);

        return $record;
    }

    public static function presentation(stdClass $draft): stdClass
    {
        return (object) [
            'id' => $draft->id,
            'revision' => (int) $draft->revision,
            'updated_at' => $draft->updated_at,
            'document' => self::document($draft->document),
        ];
    }

    public static function conflict(stdClass $draft, string $saveId): stdClass
    {
        $receipt = self::conflictRecord($draft, $saveId);

        return (object) [
            'save_id' => $receipt->save_id,
            'base_revision' => (int) $receipt->base_revision,
            'current_revision' => (int) $receipt->current_revision,
            'proposed_snapshot' => self::document($receipt->proposed_snapshot),
            'winning_snapshot' => self::document($receipt->winning_snapshot),
            'created_at' => $receipt->created_at,
        ];
    }

    public static function conflictHistory(stdClass $draft): LengthAwarePaginator
    {
        return DB::table('invoice_draft_saves')->where('draft_id', $draft->id)->where('outcome', 'conflict')
            ->orderByDesc('created_at')->orderByDesc('save_id')
            ->paginate(10, ['save_id', 'base_revision', 'current_revision', 'created_at'], 'conflict_page');
    }

    public static function create(int $workspaceId, int $actorId, string $creationId): string
    {
        $existing = self::query($workspaceId)->where('created_by', $actorId)->where('creation_id', $creationId)
            ->lockForUpdate()->value('id');
        if ($existing !== null) {
            return $existing;
        }

        $document = self::defaults($workspaceId);

        return self::insert($workspaceId, $actorId, json_encode($document, JSON_THROW_ON_ERROR), ['creation_id' => $creationId]);
    }

    public static function editor(int $workspaceId, ?stdClass $record = null): array
    {
        $draft = $record === null
            ? (object) ['id' => null, 'revision' => 1, 'document' => self::defaults($workspaceId)]
            : self::presentation($record);

        return [
            'draft' => $draft,
            'creationId' => $record === null ? (string) Str::uuid() : null,
            'suggestedInvoiceNumber' => app(InvoiceLifecycleService::class)->nextInvoiceNumber($workspaceId),
            'seller' => InvoiceDocument::seller($workspaceId),
            'calculationPolicies' => InvoiceCalculationPolicies::choices($workspaceId),
            'draftConflicts' => $record === null ? null : self::conflictHistory($record),
        ] + InvoiceCalculationPolicies::preview($workspaceId, $draft->document);
    }

    private static function defaults(int $workspaceId): array
    {
        $document = self::DOCUMENT;
        $overrides = \Illuminate\Support\Facades\Schema::hasTable('workspace_settings')
            ? DB::table('workspace_settings')
                ->where('workspace_id', $workspaceId)
                ->whereIn('setting_key', ['invoice_default_terms', 'invoice_footer_text', 'invoice_default_currency', 'org_address', 'org_legal_name'])
                ->pluck('value', 'setting_key')
            : collect();

        if ($overrides->isNotEmpty()) {
            if (isset($overrides['invoice_default_terms']) && trim((string) $overrides['invoice_default_terms']) !== '') {
                $document['terms'] = (string) $overrides['invoice_default_terms'];
            }
            if (isset($overrides['invoice_default_currency']) && trim((string) $overrides['invoice_default_currency']) !== '') {
                $document['currency'] = strtoupper((string) $overrides['invoice_default_currency']);
            }
            $noteParts = array_filter([
                isset($overrides['org_address']) ? trim((string) $overrides['org_address']) : '',
                isset($overrides['invoice_footer_text']) ? trim((string) $overrides['invoice_footer_text']) : '',
            ], static fn (string $v): bool => $v !== '');
            if ($noteParts !== []) {
                $document['notes'] = implode(' | ', $noteParts);
            }
        }

        return $document;
    }

    public static function save(int $workspaceId, int $actorId, string $id, string $saveId, int $baseRevision, array $input, string $requestHash): ?stdClass
    {
        $draft = self::record($workspaceId, $id, lock: true);
        $existing = self::receipt($draft->id, $saveId)->lockForUpdate()->first();
        if ($existing !== null) {
            return (int) $existing->actor_id === $actorId && hash_equals($existing->request_hash, $requestHash) ? $existing : null;
        }

        $now = now()->toDateTimeString();
        $matches = (int) $draft->revision === $baseRevision;
        $saved = false;
        if ($matches) {
            $document = self::encode($input, self::document($draft->document));
            $saved = self::query($workspaceId)->where('id', $draft->id)->where('revision', $baseRevision)
                ->update(['document' => $document, 'revision' => $baseRevision + 1, 'updated_at' => $now]) === 1;
            if (! $saved) {
                $draft = self::record($workspaceId, $draft->id, lock: true);
            }
        }

        $receipt = [
            'draft_id' => $draft->id,
            'save_id' => $saveId,
            'actor_id' => $actorId,
            'base_revision' => $baseRevision,
            'current_revision' => $saved ? $baseRevision + 1 : (int) $draft->revision,
            'outcome' => $saved ? 'saved' : 'conflict',
            'request_hash' => $requestHash,
            'winning_snapshot' => $saved ? null : $draft->document,
            'proposed_snapshot' => $saved ? null : self::encode($input),
            'created_at' => $now,
        ];
        DB::table('invoice_draft_saves')->insert($receipt);

        return (object) $receipt;
    }

    public static function reopen(int $workspaceId, int $actorId, string $id, string $saveId): string
    {
        $draft = self::record($workspaceId, $id, lock: true);
        $receipt = self::conflictRecord($draft, $saveId, lock: true);
        $origin = ['reopened_from_draft_id' => $draft->id, 'reopened_from_save_id' => $receipt->save_id];
        $existing = self::query($workspaceId)->where($origin)->lockForUpdate()->value('id');

        return $existing ?? self::insert($workspaceId, $actorId, $receipt->proposed_snapshot, $origin);
    }

    private static function query(int $workspaceId): Builder
    {
        return DB::table('invoice_drafts')->where('workspace_id', $workspaceId);
    }

    private static function receipt(string $draftId, string $saveId): Builder
    {
        return DB::table('invoice_draft_saves')->where('draft_id', $draftId)->where('save_id', $saveId);
    }

    private static function conflictRecord(stdClass $draft, string $saveId, bool $lock = false): stdClass
    {
        $query = self::receipt($draft->id, $saveId)->where('outcome', 'conflict');
        $record = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($record === null, 404, '', self::HEADERS);

        return $record;
    }

    private static function insert(int $workspaceId, int $actorId, string $document, array $identifiers): string
    {
        $id = (string) Str::uuid();
        $now = now()->toDateTimeString();
        DB::table('invoice_drafts')->insert([
            'id' => $id,
            'workspace_id' => $workspaceId,
            'created_by' => $actorId,
            'revision' => 1,
            'document' => $document,
            'created_at' => $now,
            'updated_at' => $now,
        ] + $identifiers);

        return $id;
    }

    private static function encode(array $input, ?array $retained = null): string
    {
        $document = [];
        foreach (self::DOCUMENT as $key => $default) {
            $document[$key] = $input[$key] ?? $default;
        }
        if ($retained !== null) {
            foreach (array_diff_key(self::OPTIONAL_DEFAULTS, $input) as $key => $default) {
                $document[$key] = $retained[$key];
            }
        }
        if ($document['service_start_date'] !== '' && $document['service_end_date'] !== ''
            && $document['service_end_date'] < $document['service_start_date']) {
            throw ValidationException::withMessages(['draft.service_end_date' => 'The service end date must be on or after the service start date.']);
        }
        if ($document['discount_kind'] === 'percent' && $document['discount_value'] !== ''
            && BigDecimal::of($document['discount_value'])->isGreaterThan(100)) {
            throw ValidationException::withMessages(['draft.discount_value' => 'A percentage discount cannot exceed 100 percent.']);
        }

        $document['currency'] = strtoupper($document['currency']);
        $document['invoice_number'] = strtoupper($document['invoice_number']);
        $document['invoice_theme'] = $document['invoice_theme'] === 'dark' ? 'dark' : 'light';
        $document['layout'] = $document['layout'] === '' ? self::DOCUMENT['layout'] : $document['layout'];
        $retainedUnits = array_change_key_case(array_column($retained['items'] ?? [], 'unit', 'id'));
        $document['items'] = array_map(static function (array $item) use ($retainedUnits): array {
            $id = strtolower($item['id']);

            return [
                'id' => $id,
                'description' => $item['description'] ?? '',
                'quantity' => $item['quantity'] ?? '',
                'unit_price' => $item['unit_price'] ?? '',
                'unit' => array_key_exists('unit', $item) ? ($item['unit'] ?? '') : ($retainedUnits[$id] ?? ''),
            ];
        }, $document['items']);

        return json_encode($document, JSON_THROW_ON_ERROR);
    }

    private static function document(?string $json): array
    {
        $document = $json === null ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (is_array($document)) {
            $document += self::OPTIONAL_DEFAULTS;
        }
        if (! is_array($document) || array_diff_key(self::DOCUMENT, $document) !== []
            || ! is_array($document['items']) || ! array_is_list($document['items'])
            || array_filter(array_diff_key($document, ['items' => []]), static fn ($value): bool => ! is_string($value)) !== []) {
            throw new JsonException('Invalid invoice draft.');
        }
        foreach ($document['items'] as $index => $item) {
            if (! is_array($item) || ! is_string($item['id'] ?? null) || ! is_string($item['description'] ?? null)
                || ! is_string($item['quantity'] ?? null) || ! is_string($item['unit_price'] ?? null) || ! is_string($item['unit'] ?? '')) {
                throw new JsonException('Invalid invoice draft item.');
            }
            $document['items'][$index]['unit'] = $item['unit'] ?? '';
        }

        return $document;
    }
}

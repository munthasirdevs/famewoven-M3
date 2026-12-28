<?php

namespace App\Http\Controllers;

use App\Enums\Portal;
use App\Models\User;
use App\Models\Workspace;
use App\Services\InvoiceLifecycleService;
use App\Services\PortalSession;
use App\Support\InvoiceCalculationPolicies;
use App\Support\InvoiceDocument;
use App\Support\InvoiceDrafts;
use App\Support\InvoiceTemplates;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;
use Symfony\Component\HttpFoundation\Response;

class InvoiceDraftController extends Controller
{
    private const MAX_SNAPSHOT_BYTES = 2_000_000;

    private const TEXT_LIMITS = [
        'draft.payment_platform' => 160,
        'draft.payment_account_name' => 160,
        'draft.payment_account_reference' => 180,
        'draft.prepared_by' => 160,
        'draft.authorized_by' => 160,
        'draft.customer_name' => 255,
        'draft.customer_billing_address' => 1000,
        'draft.customer_contact_name' => 255,
        'draft.customer_billing_email' => 254,
        'draft.customer_tax_id' => 80,
        'draft.customer_reference' => 100,
        'draft.project_reference' => 100,
        'draft.terms' => 1500,
        'draft.notes' => 2000,
        'draft.items.*.description' => 1000,
        'draft.items.*.unit' => 40,
    ];

    private const SINGLE_LINE_FIELDS = [
        'draft.payment_platform',
        'draft.payment_account_name',
        'draft.payment_account_reference',
        'draft.prepared_by',
        'draft.authorized_by',
        'draft.customer_contact_name',
        'draft.customer_billing_email',
        'draft.customer_tax_id',
        'draft.customer_reference',
        'draft.items.*.unit',
    ];

    private const STRUCTURED_FIELDS = [
        'draft.invoice_number',
        'draft.invoice_theme',
        'draft.customer_billing_email',
        'draft.currency',
        'draft.layout',
        'draft.issue_date',
        'draft.due_date',
        'draft.service_start_date',
        'draft.service_end_date',
        'draft.calculation_policy',
        'draft.discount_kind',
        'draft.discount_value',
        'draft.items.*.quantity',
        'draft.items.*.unit_price',
    ];

    public function __construct(private readonly PortalSession $sessions) {}

    public function index(Request $request): Response
    {
        return $this->inAdminPortal($request, fn (): Response => $this->view('index', [
            'drafts' => InvoiceDrafts::page(Workspace::defaultId()),
        ]));
    }

    public function create(Request $request): Response
    {
        return $this->inAdminPortal($request, function () use ($request): Response {
            if ($request->query('entry_type') === 'expense') {
                Gate::authorize('access-finance');
                $currency = $request->query('currency');
                if (! is_string($currency) || preg_match('/\A[A-Z]{3}\z/', $currency) !== 1) {
                    $currency = 'USD';
                }

                return $this->view('create-expense', ['currency' => $currency]);
            }

            Gate::authorize('manage-invoice-drafts');

            return $this->view('edit', InvoiceDrafts::editor(Workspace::defaultId()));
        });
    }

    public function store(Request $request): Response
    {
        return $this->inAdminPortal($request, function (User $actor) use ($request): Response {
            $data = $this->validateBody($this->body($request), ['creation_id' => ['required', 'string', 'uuid']], 'creation_id', route('admin.invoice-drafts.index'));
            $id = $this->mutate($actor, fn (int $workspaceId, int $actorId): string => InvoiceDrafts::create($workspaceId, $actorId, strtolower($data['creation_id'])));

            if ($request->expectsJson()) {
                $draftRoute = ['draft' => $id];

                return response()->json([
                    'save_url' => route('admin.invoice-drafts.autosave', $draftRoute),
                    'preview_url' => route('admin.invoice-drafts.preview', $draftRoute),
                    'issue_url' => route('admin.invoice-drafts.issue', $draftRoute),
                    'conflict_url' => route('admin.invoice-drafts.conflicts.show', $draftRoute + ['save' => 'SAVE-ID']),
                    'editor_url' => route('admin.invoice-drafts.edit', $draftRoute),
                ], 201, InvoiceDrafts::HEADERS);
            }

            return $this->editRedirect($id);
        });
    }

    public function edit(Request $request, string $draft): Response
    {
        return $this->inAdminPortal($request, function () use ($draft): Response {
            $workspaceId = Workspace::defaultId();
            return $this->view('edit', InvoiceDrafts::editor($workspaceId, InvoiceDrafts::record($workspaceId, strtolower($draft))));
        });
    }

    public function preview(Request $request, string $draft): Response
    {
        return $this->inAdminPortal($request, function () use ($draft): Response {
            $workspaceId = Workspace::defaultId();
            $saved = InvoiceDrafts::presentation(InvoiceDrafts::record($workspaceId, strtolower($draft)));

            return $this->view('preview', [
                'draft' => $saved,
                'template' => InvoiceTemplates::template($workspaceId, $saved->document['layout']),
                'suggestedInvoiceNumber' => app(InvoiceLifecycleService::class)->nextInvoiceNumber($workspaceId),
                'seller' => InvoiceDocument::seller($workspaceId),
            ] + InvoiceCalculationPolicies::preview($workspaceId, $saved->document));
        });
    }

    public function autosave(Request $request, string $draft): Response
    {
        return $this->inAdminPortal($request, function (User $actor) use ($request, $draft): Response {
            if (! $request->isJson()) {
                return response()->json(['message' => 'Send a JSON draft snapshot.'], 415, InvoiceDrafts::HEADERS);
            }

            $raw = $request->getContent();
            try {
                $data = $this->validateBody($this->draftBody($raw), $this->saveRules(), 'draft');
                $this->validateDraftText($data['draft']);
                $saveId = strtolower($data['save_id']);
                $requestHash = hash('sha256', $raw);
                $receipt = $this->mutate($actor, fn (int $workspaceId, int $actorId) => InvoiceDrafts::save(
                    $workspaceId, $actorId, strtolower($draft), $saveId, (int) $data['base_revision'], $data['draft'], $requestHash,
                ));
            } catch (ValidationException $error) {
                return response()->json(['message' => $error->getMessage(), 'errors' => $error->errors()], 422, InvoiceDrafts::HEADERS);
            }

            if ($receipt === null) {
                return response()->json(['type' => 'save_id_reused', 'save_id' => $saveId], 409, InvoiceDrafts::HEADERS);
            }
            if ($receipt->outcome === 'conflict') {
                return response()->json([
                    'type' => 'conflict',
                    'revision' => (int) $receipt->current_revision,
                    'conflict_url' => route('admin.invoice-drafts.conflicts.show', ['draft' => $receipt->draft_id, 'save' => $receipt->save_id]),
                    'save_id' => $receipt->save_id,
                ], 409, InvoiceDrafts::HEADERS);
            }

            return response()->json([
                'revision' => (int) $receipt->current_revision,
                'saved_at' => Date::parse($receipt->created_at)->toIso8601String(),
                'save_id' => $receipt->save_id,
            ] + ($request->header('X-Invoice-Sheet') === '1' ? InvoiceCalculationPolicies::preview(
                Workspace::defaultId(),
                array_replace(InvoiceDrafts::DOCUMENT, array_filter($data['draft'], static fn ($value) => $value !== null),
                    ['currency' => strtoupper($data['draft']['currency'] ?? '')]),
            ) : []), 200, InvoiceDrafts::HEADERS);
        });
    }

    public function showConflict(Request $request, string $draft, string $save): Response
    {
        return $this->inAdminPortal($request, function () use ($draft, $save): Response {
            $record = InvoiceDrafts::record(Workspace::defaultId(), strtolower($draft));

            return $this->view('conflict', [
                'draft' => InvoiceDrafts::presentation($record),
                'conflict' => InvoiceDrafts::conflict($record, strtolower($save)),
            ]);
        });
    }

    public function reopenConflict(Request $request, string $draft, string $save): Response
    {
        return $this->inAdminPortal($request, function (User $actor) use ($request, $draft, $save): Response {
            $returnUrl = route('admin.invoice-drafts.conflicts.show', ['draft' => $draft, 'save' => $save]);
            $this->validateBody($this->body($request), [], 'draft', $returnUrl);
            $id = $this->mutate($actor, fn (int $workspaceId, int $actorId): string => InvoiceDrafts::reopen($workspaceId, $actorId, strtolower($draft), strtolower($save)));

            return $this->editRedirect($id);
        });
    }

    private function inAdminPortal(Request $request, Closure $action): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->sessions->portal($request) === Portal::Admin, 403, '', InvoiceDrafts::HEADERS);

        try {
            return $action($actor);
        } catch (QueryException|JsonException $error) {
            Log::warning('Invoice draft workspace unavailable.', ['failure_type' => $error::class]);

            return $request->expectsJson() || $request->isJson()
                ? response()->json(['message' => 'Invoice drafts are temporarily unavailable.'], 503, InvoiceDrafts::HEADERS)
                : $this->view('unavailable', [], 503);
        }
    }

    private function mutate(User $actor, Closure $action): mixed
    {
        $workspaceId = Workspace::defaultId();

        return DB::transaction(function () use ($actor, $action, $workspaceId): mixed {
            $current = User::query()->lockForUpdate()->find($actor->getKey());
            abort_unless($current?->isActive() && $current->auth_epoch === $actor->auth_epoch
                && Gate::forUser($current)->allows('manage-invoice-drafts'), 403, '', InvoiceDrafts::HEADERS);

            return $action($workspaceId, (int) $current->getKey());
        }, attempts: 3);
    }

    private function view(string $page, array $data, int $status = 200): Response
    {
        return response()->view('invoice-drafts.'.$page, ['portal' => Portal::Admin] + $data, $status)
            ->withHeaders(InvoiceDrafts::HEADERS);
    }

    private function editRedirect(string $id): RedirectResponse
    {
        return redirect()->route('admin.invoice-drafts.edit', ['draft' => $id], 303)->withHeaders(InvoiceDrafts::HEADERS);
    }

    private function body(Request $request): array
    {
        $body = $request->isJson() ? $request->json()->all() : $request->post();
        unset($body['_token']);

        return $body;
    }

    private function draftBody(string $raw): array
    {
        if (strlen($raw) > self::MAX_SNAPSHOT_BYTES) {
            throw ValidationException::withMessages(['draft' => 'The draft snapshot is too large.']);
        }

        try {
            // Use the submitted JSON so global input trimming cannot change draft text.
            $body = json_decode($raw, true, depth: 16, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $body = null;
        }
        if (! is_array($body) || array_is_list($body)) {
            throw ValidationException::withMessages(['draft' => 'Send a valid JSON draft snapshot.']);
        }

        unset($body['_token']);

        return $body;
    }

    private function validateDraftText(array $draft): void
    {
        $errors = [];
        foreach (Arr::dot($draft, 'draft.') as $key => $value) {
            if (! is_string($value) || $value === '') {
                continue;
            }
            $ruleKey = preg_replace('/\Adraft\.items\.\d+\./', 'draft.items.*.', $key);
            if (in_array($ruleKey, self::SINGLE_LINE_FIELDS, true) && preg_match('/\R/u', $value) === 1) {
                $errors[$key] = 'Enter this field on one line.';

                continue;
            }

            $trimmed = trim($value);
            if ($ruleKey === 'draft.customer_billing_email' && $trimmed !== $value) {
                $errors[$key] = 'Enter a billing email address without surrounding spaces.';

                continue;
            }
            if ($trimmed !== '') {
                continue;
            }
            if (in_array($ruleKey, self::STRUCTURED_FIELDS, true)) {
                $errors[$key] = 'Enter a valid value or leave this field blank.';
            }
            $limit = self::TEXT_LIMITS[$ruleKey] ?? null;
            if ($limit !== null && mb_strlen($value) > $limit) {
                $errors[$key] = "Keep this field within {$limit} characters.";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function validateBody(array $body, array $rules, string $key, ?string $redirect = null): array
    {
        $validator = Validator::make($body, $rules);
        $topLevelRules = array_filter($rules, static fn (string $attribute): bool => ! str_contains($attribute, '.'), ARRAY_FILTER_USE_KEY);
        if (array_diff_key($body, $topLevelRules) !== []) {
            $validator->after(fn ($validation) => $validation->errors()->add($key, 'Submit only the fields available for this action.'));
        }

        try {
            return $validator->validate();
        } catch (ValidationException $error) {
            throw $redirect === null ? $error : $error->redirectTo($redirect);
        }
    }

    private function saveRules(): array
    {
        $decimal = ['nullable', 'bail', 'string', 'regex:/\A[0-9]{1,12}(?:\.[0-9]{1,6})?\z/'];
        $text = array_map(static fn (int $limit): array => ['nullable', 'string', "max:{$limit}"], self::TEXT_LIMITS);
        $text['draft.customer_billing_email'][] = 'email:rfc';

        return [
            'base_revision' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'save_id' => ['required', 'string', 'uuid'],
            'draft' => ['required', 'array:'.implode(',', array_keys(InvoiceDrafts::DOCUMENT))],
            ...$text,
            'draft.invoice_number' => ['nullable', 'string', 'max:50', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/'],
            'draft.invoice_theme' => ['nullable', 'string', Rule::in(['light', 'dark'])],
            'draft.currency' => ['nullable', 'string', 'regex:/\A[A-Za-z]{3}\z/'],
            'draft.layout' => ['nullable', 'string', Rule::in(array_keys(InvoiceTemplates::LAYOUTS))],
            'draft.issue_date' => ['nullable', 'string', 'date_format:Y-m-d'],
            'draft.due_date' => ['nullable', 'string', 'date_format:Y-m-d'],
            'draft.service_start_date' => ['nullable', 'string', 'date_format:Y-m-d'],
            'draft.service_end_date' => ['nullable', 'string', 'date_format:Y-m-d'],
            'draft.calculation_policy' => ['nullable', 'bail', 'string', 'regex:/\A[a-z0-9][a-z0-9._-]{0,63}\z/'],
            'draft.discount_kind' => ['nullable', 'string', Rule::in(['fixed', 'percent'])],
            'draft.discount_value' => $decimal,
            'draft.items' => ['present', 'array', 'list', 'max:'.InvoiceDrafts::MAX_ITEMS],
            'draft.items.*' => ['required', 'array:id,description,quantity,unit_price,unit'],
            'draft.items.*.id' => ['required', 'string', 'uuid', 'distinct:ignore_case'],
            'draft.items.*.quantity' => $decimal,
            'draft.items.*.unit_price' => $decimal,
        ];
    }
}

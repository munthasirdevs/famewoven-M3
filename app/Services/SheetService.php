<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use App\Support\SheetFormulaEngine;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class SheetService
{
    public const ROLES = ['owner', 'editor', 'commenter', 'viewer'];

    public function listAccessible(User $actor): Paginator
    {
        $wsId = Workspace::defaultId();

        return DB::table('sheet_workbooks as w')
            ->leftJoin('sheet_shares as s', fn ($j) => $j->on('s.workbook_id', '=', 'w.id')->where('s.user_id', $actor->id)->whereNull('s.revoked_at'))
            ->where('w.workspace_id', $wsId)
            ->whereNull('w.deleted_at')
            ->where(function ($q) use ($actor): void {
                $q->where('w.owner_user_id', $actor->id)
                    ->orWhereNotNull('s.id');
            })
            ->select(['w.id', 'w.title', 'w.archived_at', 'w.revision', 'w.capacity_max_cells', 's.role as shared_role'])
            ->orderByDesc('w.updated_at')
            ->orderByDesc('w.id')
            ->simplePaginate(25);
    }

    public function roleForUser(User $actor, string $workbookId): ?string
    {
        $wb = DB::table('sheet_workbooks')
            ->where('workspace_id', Workspace::defaultId())
            ->where('id', $workbookId)
            ->whereNull('deleted_at')
            ->first();

        if ($wb === null) {
            return null;
        }
        if ((int) $wb->owner_user_id === (int) $actor->getKey()) {
            return 'owner';
        }

        return DB::table('sheet_shares')
            ->where('workbook_id', $workbookId)
            ->where('user_id', $actor->getKey())
            ->whereNull('revoked_at')
            ->value('role');
    }

    public function authorizeWorkbook(User $actor, string $workbookId, array $allowedRoles = self::ROLES): stdClass
    {
        $wb = DB::table('sheet_workbooks')
            ->where('workspace_id', Workspace::defaultId())
            ->where('id', $workbookId)
            ->whereNull('deleted_at')
            ->first();

        abort_if($wb === null, 404);

        $role = $this->roleForUser($actor, $workbookId);
        abort_unless($role !== null && in_array($role, $allowedRoles, true), 403, 'You do not have access to this workbook.');

        return $wb;
    }

    public function createWorkbook(User $actor, string $title, int $capacityMaxCells = 10000, array $initialTabs = ['Sheet 1']): stdClass
    {
        $cleanTitle = trim($title);
        if ($cleanTitle === '') {
            throw ValidationException::withMessages(['title' => 'Workbook title is required.']);
        }

        $wsId = Workspace::defaultId();
        $id = (string) Str::uuid();
        $now = now()->toDateTimeString();

        return DB::transaction(function () use ($id, $wsId, $actor, $cleanTitle, $capacityMaxCells, $initialTabs, $now): stdClass {
            DB::table('sheet_workbooks')->insert([
                'id' => $id,
                'workspace_id' => $wsId,
                'owner_user_id' => $actor->getKey(),
                'title' => Str::limit($cleanTitle, 160, ''),
                'capacity_max_cells' => max(10, min(100000, $capacityMaxCells)),
                'revision' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('sheet_shares')->insert([
                'workbook_id' => $id,
                'user_id' => $actor->getKey(),
                'role' => 'owner',
                'can_export' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach (array_values($initialTabs) as $idx => $tabSpec) {
                $tabTitle = is_array($tabSpec) ? $tabSpec['title'] : (string) $tabSpec;
                $tabType = is_array($tabSpec) ? ($tabSpec['tab_type'] ?? 'standard') : 'standard';
                $isProt = is_array($tabSpec) ? (bool) ($tabSpec['is_protected'] ?? false) : false;

                DB::table('sheet_tabs')->insert([
                    'workbook_id' => $id,
                    'title' => $tabTitle,
                    'sort_order' => $idx,
                    'tab_type' => $tabType,
                    'is_protected' => $isProt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            ActivityLogger::log('sheet.created', "Created workbook {$cleanTitle}.", ['workbook_id' => $id], $actor);

            return DB::table('sheet_workbooks')->where('id', $id)->first();
        });
    }

    public function duplicateWorkbook(User $actor, string $sourceId, string $newTitle): stdClass
    {
        $source = $this->authorizeWorkbook($actor, $sourceId, ['owner', 'editor']);
        $copy = $this->createWorkbook($actor, $newTitle, (int) $source->capacity_max_cells, []);
        $now = now()->toDateTimeString();

        $tabs = DB::table('sheet_tabs')->where('workbook_id', $sourceId)->orderBy('sort_order')->get();
        foreach ($tabs as $tab) {
            $newTabId = DB::table('sheet_tabs')->insertGetId([
                'workbook_id' => $copy->id,
                'title' => $tab->title,
                'sort_order' => $tab->sort_order,
                'tab_type' => $tab->tab_type === 'raw_responses' ? 'standard' : $tab->tab_type,
                'is_protected' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $cells = DB::table('sheet_cells')->where('tab_id', $tab->id)->get();
            foreach ($cells as $c) {
                DB::table('sheet_cells')->insert([
                    'tab_id' => $newTabId,
                    'row_index' => $c->row_index,
                    'col_index' => $c->col_index,
                    'raw_value' => $c->raw_value,
                    'value_type' => $c->value_type,
                    'computed_value' => $c->computed_value,
                    'display_format' => $c->display_format,
                    'error_code' => $c->error_code,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Intentional isolation: duplicated workbook ONLY belongs to the actor (no copied collaborator shares)
        return $copy;
    }

    public function acquireLease(User $actor, string $workbookId, int $minutes = 15): stdClass
    {
        $this->authorizeWorkbook($actor, $workbookId, ['owner', 'editor']);

        return DB::transaction(function () use ($actor, $workbookId, $minutes): stdClass {
            $wb = DB::table('sheet_workbooks')->where('id', $workbookId)->lockForUpdate()->firstOrFail();
            if ($wb->active_editor_user_id !== null
                && (int) $wb->active_editor_user_id !== (int) $actor->getKey()
                && $wb->lease_expires_at !== null
                && $wb->lease_expires_at > now()->toDateTimeString()) {
                abort(409, 'Another editor currently holds the active editing lease.');
            }

            DB::table('sheet_workbooks')->where('id', $workbookId)->update([
                'active_editor_user_id' => $actor->getKey(),
                'lease_expires_at' => now()->addMinutes($minutes)->toDateTimeString(),
                'updated_at' => now()->toDateTimeString(),
            ]);

            return DB::table('sheet_workbooks')->where('id', $workbookId)->first();
        });
    }

    /**
     * Save batch of cell edits with optimistic revision & lease verification,
     * protected-range guard, total workbook capacity limit check, formula injection protection, and recalculation.
     */
    public function updateCells(User $actor, string $workbookId, int $tabId, int $expectedRevision, array $edits, string $summary = 'Updated cells', bool $allowFormulas = true): array
    {
        $this->authorizeWorkbook($actor, $workbookId, ['owner', 'editor']);

        return DB::transaction(function () use ($actor, $workbookId, $tabId, $expectedRevision, $edits, $summary, $allowFormulas): array {
            $wb = DB::table('sheet_workbooks')->where('id', $workbookId)->lockForUpdate()->firstOrFail();
            if ($wb->archived_at !== null) {
                abort(409, 'Archived workbooks are read-only; restore before editing.');
            }
            if ((int) $wb->revision !== $expectedRevision) {
                abort(409, 'Workbook revision conflict detected: another change landed. Reload before retrying.');
            }
            if ($wb->active_editor_user_id !== null
                && (int) $wb->active_editor_user_id !== (int) $actor->getKey()
                && $wb->lease_expires_at !== null
                && $wb->lease_expires_at > now()->toDateTimeString()) {
                abort(409, 'Editing lease is currently held by another collaborator.');
            }

            $tab = DB::table('sheet_tabs')->where('workbook_id', $workbookId)->where('id', $tabId)->firstOrFail();
            $actorRole = $this->roleForUser($actor, $workbookId);
            if ($tab->tab_type === 'raw_responses' || ($tab->is_protected && $actorRole !== 'owner')) {
                abort(403, 'Protected or Raw Responses tabs cannot be altered manually.');
            }

            $protectedRanges = DB::table('sheet_protected_ranges')->where('tab_id', $tabId)->get();
            foreach ($edits as $edit) {
                $r = (int) ($edit['row_index'] ?? 0);
                $c = (int) ($edit['col_index'] ?? 0);
                if ($r < 1 || $c < 1) {
                    throw ValidationException::withMessages(['edits' => 'Row and column indices must be >= 1.']);
                }
                foreach ($protectedRanges as $pr) {
                    if ($r >= $pr->start_row && $r <= $pr->end_row && $c >= $pr->start_col && $c <= $pr->end_col
                        && $actorRole !== 'owner'
                        && (int) ($pr->allowed_user_id ?? 0) !== (int) $actor->getKey()) {
                        abort(403, "Cell R{$r}C{$c} falls inside protected range '{$pr->label}'.");
                    }
                }
            }

            // Capacity limit checked across ALL tabs BEFORE applying any partial update (7.02 & Acceptance Check 7)
            $existingNonEmptyTotal = (int) DB::table('sheet_cells')
                ->join('sheet_tabs', 'sheet_tabs.id', '=', 'sheet_cells.tab_id')
                ->where('sheet_tabs.workbook_id', $workbookId)
                ->where('sheet_cells.value_type', '!=', 'empty')
                ->count();

            $newCoords = 0;
            $nonEmptyEdits = array_filter($edits, static fn (array $edit): bool => ($edit['raw_value'] ?? '') !== '');
            foreach (array_chunk($nonEmptyEdits, 250) as $batch) {
                $occupied = [];
                $cells = DB::table('sheet_cells')->where('tab_id', $tabId)->where('value_type', '!=', 'empty')
                    ->whereIntegerInRaw('row_index', array_unique(array_column($batch, 'row_index')))
                    ->whereIntegerInRaw('col_index', array_unique(array_column($batch, 'col_index')))
                    ->get(['row_index', 'col_index']);
                foreach ($cells as $cell) {
                    $occupied[$cell->row_index][$cell->col_index] = true;
                }
                foreach ($batch as $edit) {
                    if (! isset($occupied[(int) $edit['row_index']][(int) $edit['col_index']])) {
                        $newCoords++;
                    }
                }
            }
            if (($existingNonEmptyTotal + $newCoords) > (int) $wb->capacity_max_cells) {
                abort(422, "Workbook cell capacity limit ({$wb->capacity_max_cells} cells) exceeded; existing data preserved untouched.");
            }

            $now = now()->toDateTimeString();
            $writes = [];
            foreach ($edits as $edit) {
                $r = (int) $edit['row_index'];
                $c = (int) $edit['col_index'];
                $raw = isset($edit['raw_value']) ? (string) $edit['raw_value'] : '';
                $explicitType = $edit['value_type'] ?? null;

                $type = $this->inferType($raw, $explicitType, $allowFormulas);

                $writes["{$r}:{$c}"] = [
                    'tab_id' => $tabId,
                    'row_index' => $r,
                    'col_index' => $c,
                    'raw_value' => $raw,
                    'value_type' => $type,
                    'display_format' => $edit['display_format'] ?? null,
                    'updated_at' => $now,
                    'created_at' => $now,
                ];
            }
            foreach (array_chunk($writes, 100) as $batch) {
                DB::table('sheet_cells')->upsert($batch, ['tab_id', 'row_index', 'col_index'], [
                    'raw_value', 'value_type', 'display_format', 'updated_at', 'created_at',
                ]);
            }

            // Recalculate formulas on tab
            $allCells = DB::table('sheet_cells')->where('tab_id', $tabId)
                ->get(['tab_id', 'row_index', 'col_index', 'raw_value', 'value_type', 'computed_value', 'error_code']);
            $cellMap = [];
            foreach ($allCells as $cell) {
                $cellMap["{$cell->row_index}:{$cell->col_index}"] = [
                    'raw_value' => $cell->raw_value,
                    'value_type' => $cell->value_type,
                ];
            }
            $evaluated = SheetFormulaEngine::evaluateTab($cellMap);
            $computed = [];
            foreach ($allCells as $cell) {
                $coord = "{$cell->row_index}:{$cell->col_index}";
                $ev = $evaluated[$coord] ?? ['computed_value' => $cell->raw_value, 'error_code' => null];
                if ($cell->computed_value !== $ev['computed_value'] || $cell->error_code !== $ev['error_code']) {
                    $computed[] = ['tab_id' => $cell->tab_id, 'row_index' => $cell->row_index, 'col_index' => $cell->col_index] + $ev;
                }
            }
            foreach (array_chunk($computed, 100) as $batch) {
                DB::table('sheet_cells')->upsert($batch, ['tab_id', 'row_index', 'col_index'], ['computed_value', 'error_code']);
            }

            $nextRevision = (int) $wb->revision + 1;
            DB::table('sheet_workbooks')->where('id', $workbookId)->update([
                'revision' => $nextRevision,
                'active_editor_user_id' => $actor->getKey(),
                'lease_expires_at' => now()->addMinutes(15)->toDateTimeString(),
                'updated_at' => $now,
            ]);

            $this->recordVersionSnapshot($workbookId, $nextRevision, $actor, $summary);

            return ['revision' => $nextRevision, 'evaluated' => $evaluated];
        });
    }

    /**
     * Preview CSV/table import: detects ambiguous slash dates (e.g. 03/04/2026) and requires explicit format decision (Acceptance Check 2).
     */
    public function previewImport(array $rows, ?string $dateInterpretation = null): array
    {
        $ambiguous = [];
        foreach ($rows as $rowIdx => $cols) {
            foreach ($cols as $colIdx => $val) {
                $str = trim((string) $val);
                if (preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $str) === 1) {
                    $parts = explode('/', $str);
                    if ((int) $parts[0] <= 12 && (int) $parts[1] <= 12) {
                        $ambiguous[] = ['row' => $rowIdx + 1, 'col' => $colIdx + 1, 'value' => $str];
                    }
                }
            }
        }

        return [
            'requires_date_choice' => $ambiguous !== [] && ! in_array($dateInterpretation, ['d/m/Y', 'm/d/Y'], true),
            'ambiguous_dates' => $ambiguous,
            'row_count' => count($rows),
        ];
    }

    public function exportSafeCsv(User $actor, string $workbookId, int $tabId): string
    {
        $this->authorizeWorkbook($actor, $workbookId, ['owner', 'editor', 'commenter', 'viewer']);
        $share = DB::table('sheet_shares')->where('workbook_id', $workbookId)->where('user_id', $actor->id)->first();
        $isOwner = $this->roleForUser($actor, $workbookId) === 'owner';
        if (! $isOwner && ! ($share?->can_export)) {
            abort(403, 'Export permission not granted on this workbook.');
        }

        DB::table('sheet_tabs')->where('workbook_id', $workbookId)->where('id', $tabId)->firstOrFail();

        $cells = DB::table('sheet_cells')->where('tab_id', $tabId)->orderBy('row_index')->orderBy('col_index')->get();
        $grid = [];
        $maxCol = 0;
        foreach ($cells as $c) {
            $val = $c->value_type === 'formula' ? $c->computed_value : $c->raw_value;
            $grid[$c->row_index][$c->col_index] = SheetFormulaEngine::sanitizeCsvExportValue($val);
            $maxCol = max($maxCol, (int) $c->col_index);
        }

        $handle = fopen('php://temp', 'r+');
        foreach ($grid as $rowCols) {
            $line = [];
            for ($col = 1; $col <= $maxCol; $col++) {
                $line[] = $rowCols[$col] ?? '';
            }
            fputcsv($handle, $line);
        }
        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }

    public function restoreVersion(User $actor, string $workbookId, int $versionId): int
    {
        $wb = $this->authorizeWorkbook($actor, $workbookId, ['owner', 'editor']);
        $version = DB::table('sheet_versions')->where('workbook_id', $workbookId)->where('id', $versionId)->firstOrFail();
        $snapshot = json_decode($version->snapshot_json, true, 512, JSON_THROW_ON_ERROR);

        return DB::transaction(function () use ($wb, $actor, $version, $snapshot): int {
            $now = now()->toDateTimeString();
            foreach ($snapshot['tabs'] ?? [] as $tabSnap) {
                $tab = DB::table('sheet_tabs')->where('workbook_id', $wb->id)->where('id', $tabSnap['id'])->first();
                if ($tab === null) {
                    continue;
                }
                DB::table('sheet_cells')->where('tab_id', $tab->id)->delete();
                foreach ($tabSnap['cells'] ?? [] as $cell) {
                    DB::table('sheet_cells')->insert([
                        'tab_id' => $tab->id,
                        'row_index' => $cell['row_index'],
                        'col_index' => $cell['col_index'],
                        'raw_value' => $cell['raw_value'],
                        'value_type' => $cell['value_type'],
                        'computed_value' => $cell['computed_value'],
                        'error_code' => $cell['error_code'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            $nextRevision = (int) $wb->revision + 1;
            DB::table('sheet_workbooks')->where('id', $wb->id)->update(['revision' => $nextRevision, 'updated_at' => $now]);
            // Note: sheet_shares is untouched, so revoked collaborators STAY revoked after restore (7.11)
            $this->recordVersionSnapshot($wb->id, $nextRevision, $actor, "Restored content from v{$version->revision}");

            return $nextRevision;
        });
    }

    private function recordVersionSnapshot(string $workbookId, int $revision, User $actor, string $summary): void
    {
        $tabs = DB::table('sheet_tabs')->where('workbook_id', $workbookId)->orderBy('sort_order')->get(['id', 'title']);
        $cells = DB::table('sheet_cells')->whereIntegerInRaw('tab_id', $tabs->pluck('id'))
            ->orderBy('id')->get()->groupBy('tab_id');
        $payloadTabs = [];
        foreach ($tabs as $t) {
            $payloadTabs[] = [
                'id' => $t->id,
                'title' => $t->title,
                'cells' => $cells->get($t->id)?->map(fn ($c) => (array) $c)->all() ?? [],
            ];
        }

        DB::table('sheet_versions')->insert([
            'workbook_id' => $workbookId,
            'revision' => $revision,
            'summary' => Str::limit($summary, 255, ''),
            'snapshot_json' => json_encode(['tabs' => $payloadTabs], JSON_THROW_ON_ERROR),
            'actor_user_id' => $actor->getKey(),
            'created_at' => now()->toDateTimeString(),
        ]);
    }

    private function inferType(string $raw, ?string $explicitType, bool $allowFormulas): string
    {
        if ($raw === '') {
            return 'empty';
        }
        // Form submissions & untrusted imports keep '=' prefixed strings as text unless editor explicitly passes formula mode (7.06)
        if ($allowFormulas && $explicitType !== 'text' && str_starts_with($raw, '=')) {
            return 'formula';
        }
        if ($explicitType === 'text') {
            return 'text';
        }
        // Preserve leading-zero identifiers like '00123' as text (7.03)
        if (preg_match('/^0\d+$/', $raw) === 1) {
            return 'text';
        }
        if (is_numeric($raw)) {
            return 'number';
        }

        return 'text';
    }

    public function renameWorkbook(User $actor, string $workbookId, string $newTitle): void
    {
        $wb = $this->authorizeWorkbook($actor, $workbookId, ['owner', 'editor']);
        $clean = trim($newTitle);
        if ($clean === '') {
            throw ValidationException::withMessages(['title' => 'Workbook title cannot be empty.']);
        }
        DB::table('sheet_workbooks')->where('id', $wb->id)->update([
            'title' => Str::limit($clean, 160, ''),
            'updated_at' => now()->toDateTimeString(),
        ]);
        ActivityLogger::log('sheet.renamed', "Renamed workbook {$wb->title} to {$clean}.", ['workbook_id' => $wb->id], $actor);
    }

    public function archiveWorkbook(User $actor, string $workbookId): void
    {
        $wb = $this->authorizeWorkbook($actor, $workbookId, ['owner']);
        DB::table('sheet_workbooks')->where('id', $wb->id)->update([
            'archived_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);
        ActivityLogger::log('sheet.archived', "Archived workbook {$wb->title}.", ['workbook_id' => $wb->id], $actor);
    }

    public function restoreWorkbook(User $actor, string $workbookId): void
    {
        $wb = $this->authorizeWorkbook($actor, $workbookId, ['owner']);
        DB::table('sheet_workbooks')->where('id', $wb->id)->update([
            'archived_at' => null,
            'updated_at' => now()->toDateTimeString(),
        ]);
        ActivityLogger::log('sheet.restored', "Restored workbook {$wb->title} from archive.", ['workbook_id' => $wb->id], $actor);
    }

    public function transferOwner(User $actor, string $workbookId, int $newOwnerUserId): void
    {
        $wb = $this->authorizeWorkbook($actor, $workbookId, ['owner']);
        $newOwner = User::findOrFail($newOwnerUserId);
        $now = now()->toDateTimeString();

        DB::transaction(function () use ($wb, $actor, $newOwner, $now): void {
            DB::table('sheet_workbooks')->where('id', $wb->id)->update([
                'owner_user_id' => $newOwner->id,
                'updated_at' => $now,
            ]);
            DB::table('sheet_shares')->updateOrInsert(
                ['workbook_id' => $wb->id, 'user_id' => $newOwner->id],
                ['role' => 'owner', 'can_export' => true, 'revoked_at' => null, 'updated_at' => $now, 'created_at' => $now]
            );
            DB::table('sheet_shares')->updateOrInsert(
                ['workbook_id' => $wb->id, 'user_id' => $actor->id],
                ['role' => 'editor', 'can_export' => true, 'revoked_at' => null, 'updated_at' => $now, 'created_at' => $now]
            );
        });
        ActivityLogger::log('sheet.owner_transferred', "Transferred sheet {$wb->title} ownership to {$newOwner->email}.", ['workbook_id' => $wb->id, 'new_owner_id' => $newOwner->id], $actor);
    }

    public function purgeWorkbook(User $actor, string $workbookId, bool $force = false): void
    {
        $wb = $this->authorizeWorkbook($actor, $workbookId, ['owner']);
        if (! $force && $wb->archived_at === null) {
            abort(422, 'Archive workbook before permanent deletion.');
        }
        DB::table('sheet_workbooks')->where('id', $wb->id)->update([
            'deleted_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);
        ActivityLogger::log('sheet.deleted', "Deleted workbook {$wb->title}.", ['workbook_id' => $wb->id], $actor);
    }

    public function addTab(User $actor, string $workbookId, string $title, string $tabType = 'standard', bool $isProtected = false): int
    {
        $this->authorizeWorkbook($actor, $workbookId, ['owner', 'editor']);
        $clean = trim($title);
        if ($clean === '') {
            throw ValidationException::withMessages(['title' => 'Tab title is required.']);
        }
        $now = now()->toDateTimeString();
        $maxOrder = (int) (DB::table('sheet_tabs')->where('workbook_id', $workbookId)->max('sort_order') ?? 0);

        return (int) DB::table('sheet_tabs')->insertGetId([
            'workbook_id' => $workbookId,
            'title' => Str::limit($clean, 120, ''),
            'sort_order' => $maxOrder + 1,
            'tab_type' => $tabType,
            'is_protected' => $isProtected,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function protectRange(User $actor, string $workbookId, int $tabId, string $label, int $startRow, int $endRow, int $startCol, int $endCol, ?int $allowedUserId = null): int
    {
        $this->authorizeWorkbook($actor, $workbookId, ['owner']);
        DB::table('sheet_tabs')->where('workbook_id', $workbookId)->where('id', $tabId)->firstOrFail();

        return (int) DB::table('sheet_protected_ranges')->insertGetId([
            'tab_id' => $tabId,
            'label' => Str::limit(trim($label), 120, ''),
            'start_row' => min($startRow, $endRow),
            'end_row' => max($startRow, $endRow),
            'start_col' => min($startCol, $endCol),
            'end_col' => max($startCol, $endCol),
            'allowed_user_id' => $allowedUserId,
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);
    }

    public function updateShare(User $actor, string $workbookId, int $targetUserId, string $role, bool $canExport = false): void
    {
        $this->authorizeWorkbook($actor, $workbookId, ['owner']);
        if (! in_array($role, ['editor', 'commenter', 'viewer'], true)) {
            throw ValidationException::withMessages(['role' => 'Invalid collaborator role.']);
        }
        $target = User::findOrFail($targetUserId);
        $now = now()->toDateTimeString();

        DB::table('sheet_shares')->updateOrInsert(
            ['workbook_id' => $workbookId, 'user_id' => $target->id],
            [
                'role' => $role,
                'can_export' => $canExport,
                'revoked_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
        ActivityLogger::log('sheet.shared', "Shared sheet with {$target->email} as {$role}.", ['workbook_id' => $workbookId, 'target_user_id' => $target->id], $actor);
    }

    public function revokeShare(User $actor, string $workbookId, int $targetUserId): void
    {
        $this->authorizeWorkbook($actor, $workbookId, ['owner']);
        $now = now()->toDateTimeString();
        DB::table('sheet_shares')
            ->where('workbook_id', $workbookId)
            ->where('user_id', $targetUserId)
            ->update(['revoked_at' => $now, 'updated_at' => $now]);

        ActivityLogger::log('sheet.share_revoked', "Revoked sheet access for user #{$targetUserId}.", ['workbook_id' => $workbookId, 'target_user_id' => $targetUserId], $actor);
    }

    public function savePersonalFilter(User $actor, string $workbookId, int $tabId, ?int $sortCol, string $sortDir = 'asc', array $filterRules = []): void
    {
        $this->authorizeWorkbook($actor, $workbookId, self::ROLES);
        DB::table('sheet_tabs')->where('workbook_id', $workbookId)->where('id', $tabId)->firstOrFail();
        $now = now()->toDateTimeString();

        DB::table('sheet_personal_filters')->updateOrInsert(
            ['tab_id' => $tabId, 'user_id' => $actor->getKey()],
            [
                'sort_col' => $sortCol,
                'sort_dir' => strtolower($sortDir) === 'desc' ? 'desc' : 'asc',
                'filter_rules_json' => json_encode($filterRules, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    public function buildGridWithFilter(User $actor, string $workbookId, int $tabId): array
    {
        $this->authorizeWorkbook($actor, $workbookId, self::ROLES);
        DB::table('sheet_tabs')->where('workbook_id', $workbookId)->where('id', $tabId)->firstOrFail();
        $cells = DB::table('sheet_cells')->where('tab_id', $tabId)->orderBy('row_index')->orderBy('col_index')
            ->get(['row_index', 'col_index', 'raw_value', 'computed_value', 'error_code']);

        $rows = [];
        $maxCol = 0;
        foreach ($cells as $c) {
            $rows[(int) $c->row_index][(int) $c->col_index] = $c;
            $maxCol = max($maxCol, (int) $c->col_index);
        }
        ksort($rows);

        $pf = DB::table('sheet_personal_filters')->where('tab_id', $tabId)->where('user_id', $actor->getKey())->first();
        if ($pf && $pf->sort_col !== null && count($rows) > 1) {
            $header = $rows[1] ?? [];
            $dataRows = array_filter($rows, fn ($r, $idx) => $idx > 1, ARRAY_FILTER_USE_BOTH);
            $col = (int) $pf->sort_col;
            $dir = $pf->sort_dir === 'desc' ? -1 : 1;
            uasort($dataRows, function ($a, $b) use ($col, $dir): int {
                $va = $a[$col]?->computed_value ?? $a[$col]?->raw_value ?? '';
                $vb = $b[$col]?->computed_value ?? $b[$col]?->raw_value ?? '';
                if (is_numeric($va) && is_numeric($vb)) {
                    return ((float) $va <=> (float) $vb) * $dir;
                }

                return strnatcasecmp((string) $va, (string) $vb) * $dir;
            });
            $rows = ($header !== [] ? [1 => $header] : []) + $dataRows;
        }

        return ['rows' => $rows, 'max_col' => max(8, $maxCol), 'personal_filter' => $pf];
    }

    public function commitImport(User $actor, string $workbookId, int $tabId, int $expectedRevision, array $rows, ?string $dateInterpretation = null, int $startRow = 1): array
    {
        $preview = $this->previewImport($rows, $dateInterpretation);
        if ($preview['requires_date_choice']) {
            throw ValidationException::withMessages([
                'date_interpretation' => 'Ambiguous dates detected (e.g. '.$preview['ambiguous_dates'][0]['value'].'). Please choose DD/MM/YYYY or MM/DD/YYYY explicitly.',
            ]);
        }

        $edits = [];
        foreach ($rows as $rIdx => $cols) {
            foreach ($cols as $cIdx => $val) {
                $str = trim((string) $val);
                if ($dateInterpretation !== null && preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $str) === 1) {
                    $dt = \DateTimeImmutable::createFromFormat($dateInterpretation, $str);
                    if ($dt instanceof \DateTimeImmutable) {
                        $str = $dt->format('Y-m-d');
                    }
                }
                $edits[] = [
                    'row_index' => $startRow + $rIdx,
                    'col_index' => $cIdx + 1,
                    'raw_value' => $str,
                    'value_type' => str_starts_with($str, '=') ? 'text' : null,
                ];
            }
        }

        return $this->updateCells($actor, $workbookId, $tabId, $expectedRevision, $edits, 'Imported '.count($rows).' rows safely', false);
    }

    /**
     * System hook used by FormBuilderService (Feature 6 & INT01/INT02) to append a raw response row into the protected Raw responses tab.
     */
    public function appendRawFormResponse(string $workbookId, array $orderedValues, string $responseId, array $questionIds = []): int
    {
        return DB::transaction(function () use ($workbookId, $orderedValues, $responseId, $questionIds): int {
            $tab = DB::table('sheet_tabs')
                ->where('workbook_id', $workbookId)
                ->where('tab_type', 'raw_responses')
                ->first();

            if ($tab === null) {
                $now = now()->toDateTimeString();
                $tabId = (int) DB::table('sheet_tabs')->insertGetId([
                    'workbook_id' => $workbookId,
                    'title' => 'Raw responses',
                    'sort_order' => 0,
                    'tab_type' => 'raw_responses',
                    'is_protected' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $tabId = (int) $tab->id;
            }

            $nextRow = ((int) (DB::table('sheet_cells')->where('tab_id', $tabId)->max('row_index') ?? 1)) + 1;
            $now = now()->toDateTimeString();
            foreach (array_values($orderedValues) as $idx => $val) {
                $raw = (string) $val;
                // Form response values starting with '=', '+', '-', '@' are always stored strictly as text (7.06)
                $type = $this->inferType($raw, 'text', false);
                DB::table('sheet_cells')->insert([
                    'tab_id' => $tabId,
                    'row_index' => $nextRow,
                    'col_index' => $idx + 1,
                    'raw_value' => $raw,
                    'value_type' => $type,
                    'computed_value' => $raw,
                    'source_question_id' => $questionIds[$idx] ?? null,
                    'source_response_id' => $responseId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('sheet_workbooks')->where('id', $workbookId)->increment('revision');

            return $nextRow;
        });
    }
}

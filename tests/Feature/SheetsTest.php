<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SheetService;
use App\Support\SheetFormulaEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SheetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_large_grid_edits_are_batched_and_grid_coordinates_remain_accessible(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $sheets = app(SheetService::class);
        $workbook = $sheets->createWorkbook($owner, 'Large grid');
        $tab = DB::table('sheet_tabs')->where('workbook_id', $workbook->id)->orderBy('sort_order')->first();
        $edits = array_map(static fn (int $row): array => [
            'row_index' => $row,
            'col_index' => $row === 35 ? 25 : 1,
            'raw_value' => "Value for row {$row}",
        ], range(1, 35));

        DB::enableQueryLog();
        try {
            $sheets->updateCells($owner, $workbook->id, $tab->id, $workbook->revision, $edits);
            $this->assertLessThan(42, count(DB::getQueryLog()));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $url = route('admin.sheets.show', ['workbook' => $workbook->id, 'tab' => $tab->id]);
        $this->actingAsWithMfa($owner)->get($url)->assertOk()
            ->assertSee('Value for row 30')
            ->assertDontSee('Value for row 35')
            ->assertSee('Next rows')
            ->assertSee('Next columns');
        $this->get($url.'&grid_rows=2&grid_columns=2')->assertOk()
            ->assertSee('Value for row 35')
            ->assertDontSee('Value for row 30');
    }

    public function test_workbook_lifecycle_duplication_isolation_and_archive_read_only(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $collab = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $outsider = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);

        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.store'), ['title' => 'Q4 Ops Tracker'])
            ->assertRedirect();

        $wb = DB::table('sheet_workbooks')->first();
        $tab = DB::table('sheet_tabs')->where('workbook_id', $wb->id)->first();

        // Share with $collab as editor (without export permission)
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.shares.store', $wb->id), [
                'user_id' => $collab->id,
                'role' => 'editor',
                'can_export' => false,
            ])
            ->assertRedirect();

        // Feature 9 cross-team restricted sheet access blocked by ID guessing
        $this->actingAsWithMfa($outsider)
            ->get(route('admin.sheets.show', $wb->id))
            ->assertForbidden();

        // Duplicate workbook as $owner; $collab shares MUST NOT leak to duplicate (7.01)
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.duplicate', $wb->id), ['title' => 'Private Copy'])
            ->assertRedirect();
        $copy = DB::table('sheet_workbooks')->where('title', 'Private Copy')->first();
        $this->actingAsWithMfa($collab)
            ->get(route('admin.sheets.show', $copy->id))
            ->assertForbidden();

        // Archive makes workbook read-only (7.01)
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.archive', $wb->id))
            ->assertRedirect();

        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.cells.update', $wb->id), [
                'tab_id' => $tab->id,
                'expected_revision' => $wb->revision,
                'edits' => [['row_index' => 1, 'col_index' => 1, 'raw_value' => 'Blocked']],
            ])
            ->assertStatus(409);

        // Restore unblocks edits
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.restore', $wb->id))
            ->assertRedirect();
    }

    public function test_formula_engine_recalculation_errors_and_leading_zeros(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $service = app(SheetService::class);
        $wb = $service->createWorkbook($owner, 'Formula Sheet');
        $tab = DB::table('sheet_tabs')->where('workbook_id', $wb->id)->first();

        $res = $service->updateCells($owner, $wb->id, $tab->id, 1, [
            ['row_index' => 1, 'col_index' => 1, 'raw_value' => '100'],
            ['row_index' => 2, 'col_index' => 1, 'raw_value' => '250'],
            ['row_index' => 3, 'col_index' => 1, 'raw_value' => '=SUM(A1:A2)'],
            ['row_index' => 4, 'col_index' => 1, 'raw_value' => '=AVERAGE(A1:A2)'],
            ['row_index' => 5, 'col_index' => 1, 'raw_value' => '=IF(A1>50, "PASS", "FAIL")'],
            ['row_index' => 1, 'col_index' => 2, 'raw_value' => '00123'],
            ['row_index' => 2, 'col_index' => 2, 'raw_value' => '=A1/0'],
            ['row_index' => 3, 'col_index' => 2, 'raw_value' => '=B3'],
            ['row_index' => 4, 'col_index' => 2, 'raw_value' => '=UNKNOWNFN(A1)'],
        ]);

        $this->assertSame('350', $res['evaluated']['3:1']['computed_value']);
        $this->assertSame('175', $res['evaluated']['4:1']['computed_value']);
        $this->assertSame('PASS', $res['evaluated']['5:1']['computed_value']);

        $zeroCell = DB::table('sheet_cells')->where('tab_id', $tab->id)->where('row_index', 1)->where('col_index', 2)->first();
        $this->assertSame('text', $zeroCell->value_type);
        $this->assertSame('00123', $zeroCell->raw_value);

        $this->assertSame('#DIV/0!', $res['evaluated']['2:2']['error_code']);
        $this->assertSame('#CYCLE!', $res['evaluated']['3:2']['error_code']);
        $this->assertSame('#NAME?', $res['evaluated']['4:2']['error_code']);
    }

    public function test_conflict_protection_protected_ranges_capacity_limit_and_lease(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);

        $service = app(SheetService::class);
        $wb = $service->createWorkbook($owner, 'Protected Cap Sheet', 10);
        $tab = DB::table('sheet_tabs')->where('workbook_id', $wb->id)->first();
        $service->updateShare($owner, $wb->id, $editor->id, 'editor', false);
        $service->updateShare($owner, $wb->id, $viewer->id, 'viewer', false);

        // Lock header row (row 1)
        $service->protectRange($owner, $wb->id, $tab->id, 'Headers', 1, 1, 1, 5);

        // Editor blocked from modifying protected range
        $this->actingAsWithMfa($editor)
            ->post(route('admin.sheets.cells.update', $wb->id), [
                'tab_id' => $tab->id,
                'expected_revision' => 1,
                'edits' => [['row_index' => 1, 'col_index' => 1, 'raw_value' => 'Hacked']],
            ])
            ->assertForbidden();

        // Viewer cannot edit anywhere
        $this->actingAsWithMfa($viewer)
            ->post(route('admin.sheets.cells.update', $wb->id), [
                'tab_id' => $tab->id,
                'expected_revision' => 1,
                'edits' => [['row_index' => 2, 'col_index' => 1, 'raw_value' => 'Nope']],
            ])
            ->assertForbidden();

        // Owner acquires lease -> editor blocked with 409 while lease active
        $service->acquireLease($owner, $wb->id, 15);
        $this->actingAsWithMfa($editor)
            ->post(route('admin.sheets.cells.update', $wb->id), [
                'tab_id' => $tab->id,
                'expected_revision' => 1,
                'edits' => [['row_index' => 2, 'col_index' => 1, 'raw_value' => 'BlockedByLease']],
            ])
            ->assertStatus(409);

        // Revision conflict also caught cleanly (409)
        $service->updateCells($owner, $wb->id, $tab->id, 1, [
            ['row_index' => 2, 'col_index' => 1, 'raw_value' => 'Valid'],
        ]);
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.cells.update', $wb->id), [
                'tab_id' => $tab->id,
                'expected_revision' => 1,
                'edits' => [['row_index' => 3, 'col_index' => 1, 'raw_value' => 'Stale']],
            ])
            ->assertStatus(409);

        // Capacity limit stops cleanly at 10 cells without partial corruption
        $bulkEdits = [];
        for ($i = 1; $i <= 12; $i++) {
            $bulkEdits[] = ['row_index' => 3 + $i, 'col_index' => 1, 'raw_value' => "Item {$i}"];
        }
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.cells.update', $wb->id), [
                'tab_id' => $tab->id,
                'expected_revision' => 2,
                'edits' => $bulkEdits,
            ])
            ->assertStatus(422);
        $this->assertSame(1, DB::table('sheet_cells')->where('tab_id', $tab->id)->where('value_type', '!=', 'empty')->count());
    }

    public function test_ambiguous_date_import_csv_injection_safe_export_and_version_restore(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);

        $service = app(SheetService::class);
        $wb = $service->createWorkbook($owner, 'Import Export Ledger');
        $tab = DB::table('sheet_tabs')->where('workbook_id', $wb->id)->first();
        $service->updateShare($owner, $wb->id, $editor->id, 'editor', false);

        // Ambiguous slash date 03/04/2026 blocked until user picks interpretation (7.07 / Acceptance 2)
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.import', $wb->id), [
                'tab_id' => $tab->id,
                'expected_revision' => 1,
                'csv_text' => "03/04/2026,=HYPERLINK(\"http://evil\",\"click\")\n",
            ])
            ->assertSessionHasErrors('date_interpretation');

        // Confirm d/m/Y -> stores ISO date AND keeps '=' import value strictly as text (7.06)
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.import', $wb->id), [
                'tab_id' => $tab->id,
                'expected_revision' => 1,
                'date_interpretation' => 'd/m/Y',
                'csv_text' => "03/04/2026,=cmd|'/C calc'!A0\n",
            ])
            ->assertSessionHasNoErrors();

        $dateCell = DB::table('sheet_cells')->where('tab_id', $tab->id)->where('row_index', 1)->where('col_index', 1)->first();
        $injCell = DB::table('sheet_cells')->where('tab_id', $tab->id)->where('row_index', 1)->where('col_index', 2)->first();
        $this->assertSame('2026-04-03', $dateCell->raw_value);
        $this->assertSame('text', $injCell->value_type);

        // Editor WITHOUT export permission is blocked (403)
        $this->actingAsWithMfa($editor)
            ->get(route('admin.sheets.export', ['workbook' => $wb->id, 'tab' => $tab->id]))
            ->assertForbidden();

        // Owner export neutralizes CSV injection characters with leading single quote
        $csvRes = $this->actingAsWithMfa($owner)
            ->get(route('admin.sheets.export', ['workbook' => $wb->id, 'tab' => $tab->id]))
            ->assertOk();
        $this->assertStringContainsString("'=cmd", $csvRes->getContent());

        // Revoke editor share, restore earlier version -> editor MUST REMAIN revoked (7.11)
        $service->revokeShare($owner, $wb->id, $editor->id);
        $v1 = DB::table('sheet_versions')->where('workbook_id', $wb->id)->orderBy('id')->first();
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.versions.restore', ['workbook' => $wb->id, 'version' => $v1->id]))
            ->assertRedirect();

        $this->actingAsWithMfa($editor)
            ->get(route('admin.sheets.show', $wb->id))
            ->assertForbidden();
    }

    public function test_personal_filter_does_not_overwrite_default_view_and_raw_tab_blocked(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $service = app(SheetService::class);
        $wb = $service->createWorkbook($owner, 'Personal Filter Sheet', 1000, [
            ['title' => 'Raw responses', 'tab_type' => 'raw_responses', 'is_protected' => true],
            ['title' => 'Working', 'tab_type' => 'working', 'is_protected' => false],
        ]);
        $service->updateShare($owner, $wb->id, $editor->id, 'editor', true);

        $rawTab = DB::table('sheet_tabs')->where('workbook_id', $wb->id)->where('tab_type', 'raw_responses')->first();
        $workTab = DB::table('sheet_tabs')->where('workbook_id', $wb->id)->where('tab_type', 'working')->first();

        // Raw responses tab cannot be edited manually even by owner
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.cells.update', $wb->id), [
                'tab_id' => $rawTab->id,
                'expected_revision' => 1,
                'edits' => [['row_index' => 1, 'col_index' => 1, 'raw_value' => 'Tamper']],
            ])
            ->assertForbidden();

        // Personal sort applies only to actor saving it
        $this->actingAsWithMfa($owner)
            ->post(route('admin.sheets.personal-filter', $wb->id), [
                'tab_id' => $workTab->id,
                'sort_col' => 1,
                'sort_dir' => 'desc',
            ])
            ->assertRedirect();

        $ownerGrid = $service->buildGridWithFilter($owner, $wb->id, $workTab->id);
        $editorGrid = $service->buildGridWithFilter($editor, $wb->id, $workTab->id);
        $this->assertNotNull($ownerGrid['personal_filter']);
        $this->assertNull($editorGrid['personal_filter']);
    }
}

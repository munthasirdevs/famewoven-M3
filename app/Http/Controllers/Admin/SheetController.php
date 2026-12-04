<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SheetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SheetController extends Controller
{
    public function __construct(private readonly SheetService $sheets) {}

    public function index(Request $request): View
    {
        $actor = $request->user();
        $workbooks = $this->sheets->listAccessible($actor);

        return view('admin.sheets.index', [
            'workbooks' => $workbooks,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'capacity_max_cells' => ['nullable', 'integer', 'min:10', 'max:100000'],
        ]);

        $wb = $this->sheets->createWorkbook(
            $request->user(),
            $validated['title'],
            (int) ($validated['capacity_max_cells'] ?? 10000)
        );

        return redirect()->route('admin.sheets.show', ['workbook' => $wb->id])
            ->with('status', 'Workbook created.');
    }

    public function show(Request $request, string $workbook): View
    {
        $actor = $request->user();
        $wb = $this->sheets->authorizeWorkbook($actor, $workbook);
        $role = $this->sheets->roleForUser($actor, $workbook);

        $tabs = DB::table('sheet_tabs')->where('workbook_id', $workbook)->orderBy('sort_order')->get();
        $activeTabId = (int) ($request->query('tab') ?: ($tabs->first()?->id ?? 0));
        $activeTab = $tabs->firstWhere('id', $activeTabId) ?? $tabs->first();

        $grid = $activeTab ? $this->sheets->buildGridWithFilter($actor, $workbook, (int) $activeTab->id) : ['rows' => [], 'max_col' => 8, 'personal_filter' => null];
        $rowLimit = 30;
        $columnLimit = 24;
        $rowPages = max(1, (int) ceil(count($grid['rows']) / $rowLimit));
        $columnPages = (int) ceil($grid['max_col'] / $columnLimit);
        $rowPage = max(1, min($rowPages, $request->integer('grid_rows', 1)));
        $columnPage = max(1, min($columnPages, $request->integer('grid_columns', 1)));
        $grid['rows'] = array_slice($grid['rows'], ($rowPage - 1) * $rowLimit, $rowLimit, preserve_keys: true);
        $grid['first_col'] = ($columnPage - 1) * $columnLimit + 1;
        $grid['last_col'] = min($grid['max_col'], $columnPage * $columnLimit);
        $grid['row_page'] = $rowPage;
        $grid['row_pages'] = $rowPages;
        $grid['column_page'] = $columnPage;
        $grid['column_pages'] = $columnPages;
        $protectedRanges = $activeTab ? DB::table('sheet_protected_ranges')->where('tab_id', $activeTab->id)->get() : collect();
        $versions = DB::table('sheet_versions')->where('workbook_id', $workbook)
            ->orderByDesc('revision')->limit(25)->get(['id', 'revision', 'summary']);
        $shares = DB::table('sheet_shares as s')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->where('s.workbook_id', $workbook)
            ->whereNull('s.revoked_at')
            ->select(['s.*', 'u.name', 'u.email'])
            ->get();
        $staff = User::where('status', 'active')->orderBy('name')->get(['id', 'name', 'email']);

        return view('admin.sheets.show', [
            'workbook' => $wb,
            'role' => $role,
            'tabs' => $tabs,
            'activeTab' => $activeTab,
            'grid' => $grid,
            'protectedRanges' => $protectedRanges,
            'versions' => $versions,
            'shares' => $shares,
            'staff' => $staff,
            'importPreview' => session('import_preview'),
            'importRows' => session('import_rows'),
        ]);
    }

    public function acquireLease(Request $request, string $workbook): RedirectResponse
    {
        $this->sheets->acquireLease($request->user(), $workbook);

        return back()->with('status', 'Active editing lease acquired for 15 minutes.');
    }

    public function updateCells(Request $request, string $workbook): RedirectResponse
    {
        $validated = $request->validate([
            'tab_id' => ['required', 'integer'],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'summary' => ['nullable', 'string', 'max:255'],
            'edits' => ['required', 'array', 'min:1'],
            'edits.*.row_index' => ['required', 'integer', 'min:1'],
            'edits.*.col_index' => ['required', 'integer', 'min:1'],
            'edits.*.raw_value' => ['nullable', 'string', 'max:10000'],
            'edits.*.value_type' => ['nullable', 'string', 'in:text,number,formula,date,empty'],
        ]);

        $this->sheets->updateCells(
            $request->user(),
            $workbook,
            (int) $validated['tab_id'],
            (int) $validated['expected_revision'],
            $validated['edits'],
            $validated['summary'] ?? 'Updated cells',
            true
        );

        return back()->with('status', 'Changes saved and formulas recalculated.');
    }

    public function addTab(Request $request, string $workbook): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'is_protected' => ['nullable', 'boolean'],
        ]);

        $tabId = $this->sheets->addTab($request->user(), $workbook, $validated['title'], 'working', (bool) ($validated['is_protected'] ?? false));

        return redirect()->route('admin.sheets.show', ['workbook' => $workbook, 'tab' => $tabId])
            ->with('status', 'Tab created.');
    }

    public function duplicate(Request $request, string $workbook): RedirectResponse
    {
        $validated = $request->validate(['title' => ['required', 'string', 'max:160']]);
        $copy = $this->sheets->duplicateWorkbook($request->user(), $workbook, $validated['title']);

        return redirect()->route('admin.sheets.show', ['workbook' => $copy->id])
            ->with('status', 'Workbook duplicated with isolated permissions.');
    }

    public function rename(Request $request, string $workbook): RedirectResponse
    {
        $validated = $request->validate(['title' => ['required', 'string', 'max:160']]);
        $this->sheets->renameWorkbook($request->user(), $workbook, $validated['title']);

        return back()->with('status', 'Workbook renamed.');
    }

    public function archive(Request $request, string $workbook): RedirectResponse
    {
        $this->sheets->archiveWorkbook($request->user(), $workbook);

        return back()->with('status', 'Workbook archived.');
    }

    public function restore(Request $request, string $workbook): RedirectResponse
    {
        $this->sheets->restoreWorkbook($request->user(), $workbook);

        return back()->with('status', 'Workbook restored from archive.');
    }

    public function destroy(Request $request, string $workbook): RedirectResponse
    {
        $this->sheets->purgeWorkbook($request->user(), $workbook);

        return redirect()->route('admin.sheets.index')->with('status', 'Workbook deleted.');
    }

    public function protectRange(Request $request, string $workbook): RedirectResponse
    {
        $validated = $request->validate([
            'tab_id' => ['required', 'integer'],
            'label' => ['required', 'string', 'max:120'],
            'start_row' => ['required', 'integer', 'min:1'],
            'end_row' => ['required', 'integer', 'min:1'],
            'start_col' => ['required', 'integer', 'min:1'],
            'end_col' => ['required', 'integer', 'min:1'],
        ]);

        $this->sheets->protectRange(
            $request->user(),
            $workbook,
            (int) $validated['tab_id'],
            $validated['label'],
            (int) $validated['start_row'],
            (int) $validated['end_row'],
            (int) $validated['start_col'],
            (int) $validated['end_col']
        );

        return back()->with('status', 'Protected range added.');
    }

    public function share(Request $request, string $workbook): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => ['required', 'string', 'in:editor,commenter,viewer'],
            'can_export' => ['nullable', 'boolean'],
        ]);

        $this->sheets->updateShare($request->user(), $workbook, (int) $validated['user_id'], $validated['role'], (bool) ($validated['can_export'] ?? false));

        return back()->with('status', 'Collaborator permissions updated.');
    }

    public function revokeShare(Request $request, string $workbook, int $user): RedirectResponse
    {
        $this->sheets->revokeShare($request->user(), $workbook, $user);

        return back()->with('status', 'Collaborator access revoked.');
    }

    public function personalFilter(Request $request, string $workbook): RedirectResponse
    {
        $validated = $request->validate([
            'tab_id' => ['required', 'integer'],
            'sort_col' => ['nullable', 'integer', 'min:1'],
            'sort_dir' => ['nullable', 'string', 'in:asc,desc'],
        ]);

        $this->sheets->savePersonalFilter(
            $request->user(),
            $workbook,
            (int) $validated['tab_id'],
            isset($validated['sort_col']) ? (int) $validated['sort_col'] : null,
            $validated['sort_dir'] ?? 'asc'
        );

        return back()->with('status', 'Personal sort/filter view saved for your user only.');
    }

    public function importCsv(Request $request, string $workbook): RedirectResponse
    {
        $validated = $request->validate([
            'tab_id' => ['required', 'integer'],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'csv_text' => ['required', 'string', 'max:200000'],
            'date_interpretation' => ['nullable', 'string', 'in:d/m/Y,m/d/Y'],
        ]);

        $lines = preg_split('/\r\n|\r|\n/', trim($validated['csv_text'])) ?: [];
        $rows = array_map(fn ($l) => str_getcsv($l), $lines);
        $preview = $this->sheets->previewImport($rows, $validated['date_interpretation'] ?? null);

        if ($preview['requires_date_choice']) {
            return back()
                ->with('import_preview', $preview)
                ->with('import_rows', $validated['csv_text'])
                ->withErrors(['date_interpretation' => 'Ambiguous slash dates detected. Please choose DD/MM/YYYY or MM/DD/YYYY before committing import.']);
        }

        $this->sheets->commitImport(
            $request->user(),
            $workbook,
            (int) $validated['tab_id'],
            (int) $validated['expected_revision'],
            $rows,
            $validated['date_interpretation'] ?? null
        );

        return back()->with('status', 'CSV rows imported cleanly.');
    }

    public function exportCsv(Request $request, string $workbook, int $tab): Response
    {
        $csv = $this->sheets->exportSafeCsv($request->user(), $workbook, $tab);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="sheet-tab-'.$tab.'.csv"',
        ]);
    }

    public function restoreVersion(Request $request, string $workbook, int $version): RedirectResponse
    {
        $this->sheets->restoreVersion($request->user(), $workbook, $version);

        return back()->with('status', 'Version snapshot restored (existing share revocations preserved).');
    }
}

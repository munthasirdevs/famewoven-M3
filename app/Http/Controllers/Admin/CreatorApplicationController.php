<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreatorApplicationRequest;
use App\Models\CreatorApplication;
use App\Services\ActivityLogger;
use App\Support\DashboardDateRange;
use App\Support\SpreadsheetCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CreatorApplicationController extends Controller
{
    private const STATUSES = ['pending', 'accepted', 'rejected', 'active'];

    public function index(Request $request)
    {
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $base = CreatorApplication::query();
        $dashboardDateRange?->apply($base);
        $query = (clone $base)->latest();

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('niche') && $request->niche !== 'all') {
            $query->where('niche', $request->niche);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('handle', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $creators = $query->paginate(15)->withQueryString();

        $counts = [
            'all' => (clone $base)->count(),
            'pending' => (clone $base)->where('status', 'pending')->count(),
            'accepted' => (clone $base)->where('status', 'accepted')->count(),
            'rejected' => (clone $base)->where('status', 'rejected')->count(),
            'active' => (clone $base)->where('status', 'active')->count(),
        ];

        $recordParameters = ($dashboardDateRange?->destinationParameters() ?? []) + array_filter([
            'list_status' => $request->query('status'),
            'list_search' => $request->query('search'),
            'list_niche' => $request->query('niche'),
        ], fn ($value) => is_string($value) && $value !== '');

        return view('admin.creators.index', compact('creators', 'counts', 'dashboardDateRange', 'recordParameters'));
    }

    public function store(CreatorApplicationRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $creator = CreatorApplication::create($request->applicationAttributes());
            ActivityLogger::log('admin.creator_add', 'Added a creator application', ['id' => $creator->id]);
        });

        return redirect()->route('admin.creators.index')->with('success', 'Creator added.');
    }

    public function show(Request $request, CreatorApplication $creator)
    {
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $filters = $this->recordFilters($request);
        $dates = $dashboardDateRange?->destinationParameters() ?? [];
        $recordParameters = $dates + $filters;
        $listParameters = $dates + array_filter([
            'status' => $filters['list_status'] ?? null,
            'search' => $filters['list_search'] ?? null,
            'niche' => $filters['list_niche'] ?? null,
        ], fn ($value) => $value !== null);

        return view('admin.creators.show', compact('creator', 'dashboardDateRange', 'recordParameters', 'listParameters'));
    }

    public function update(Request $request, CreatorApplication $creator)
    {
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $recordParameters = ($dashboardDateRange?->destinationParameters() ?? []) + $this->recordFilters($request);
        $returnUrl = $recordParameters === [] ? null : route('admin.creators.show', ['creator' => $creator] + $recordParameters);

        try {
            $validated = $request->validate([
                'status' => ['required', 'string', Rule::in(self::STATUSES)],
                'notes' => 'nullable|string',
            ]);
        } catch (ValidationException $error) {
            throw $returnUrl === null ? $error : $error->redirectTo($returnUrl);
        }

        $oldStatus = $creator->status;
        $creator->update($validated);

        ActivityLogger::log(
            'admin.creator_update',
            "Updated Creator Application #{$creator->id} (@{$creator->handle}) status from '{$oldStatus}' to '{$creator->status}'",
            [
                'id' => $creator->id,
                'handle' => $creator->handle,
                'old_status' => $oldStatus,
                'new_status' => $creator->status,
            ]
        );

        return ($returnUrl === null ? back() : redirect()->to($returnUrl))
            ->with('success', "Creator application for @{$creator->handle} updated successfully.");
    }

    private function recordFilters(Request $request): array
    {
        $filters = Validator::make($request->query(), [
            'list_status' => ['nullable', 'string', Rule::in(['all', ...self::STATUSES])],
            'list_search' => ['nullable', 'string'],
            'list_niche' => ['nullable', 'string'],
        ])->validate();

        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    public function export()
    {
        $creators = CreatorApplication::latest()->get();

        $csvHeader = ['ID', 'Name', 'Platform', 'Handle', 'Niche', 'Audience Size', 'Email', 'Status', 'Notes', 'Submitted At'];
        $handle = fopen('php://temp', 'r+');
        SpreadsheetCsv::writeRow($handle, $csvHeader);

        foreach ($creators as $c) {
            SpreadsheetCsv::writeRow($handle, [
                $c->id,
                $c->name,
                $c->platform,
                $c->handle,
                $c->niche,
                $c->audience_size,
                $c->email,
                $c->status,
                $c->notes,
                $c->created_at->format('Y-m-d H:i:s'),
            ]);
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        ActivityLogger::log('admin.export_creators', 'Exported Creator Network CSV');

        return response($content, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="famewoven-creators-' . date('Ymd-His') . '.csv"',
        ]);
    }
}

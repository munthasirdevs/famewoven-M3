<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StrategyInquiryRequest;
use App\Models\StrategyCall;
use App\Services\ActivityLogger;
use App\Support\DashboardDateRange;
use App\Support\SpreadsheetCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StrategyCallController extends Controller
{
    private const STATUSES = ['pending', 'reviewed', 'contacted', 'closed'];

    public function index(Request $request)
    {
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $base = StrategyCall::query();
        $dashboardDateRange?->apply($base);
        $query = (clone $base)->latest();

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('company_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $calls = $query->paginate(15)->withQueryString();

        $counts = [
            'all' => (clone $base)->count(),
            'pending' => (clone $base)->where('status', 'pending')->count(),
            'reviewed' => (clone $base)->where('status', 'reviewed')->count(),
            'contacted' => (clone $base)->where('status', 'contacted')->count(),
            'closed' => (clone $base)->where('status', 'closed')->count(),
        ];

        $recordParameters = ($dashboardDateRange?->destinationParameters() ?? []) + array_filter([
            'list_status' => $request->query('status'),
            'list_search' => $request->query('search'),
        ], fn ($value) => is_string($value) && $value !== '');

        return view('admin.strategy-calls.index', compact('calls', 'counts', 'dashboardDateRange', 'recordParameters'));
    }

    public function store(StrategyInquiryRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $call = StrategyCall::create($request->validated());
            ActivityLogger::log('admin.strategy_call_add', 'Added a client inquiry', ['id' => $call->id]);
        });

        return redirect()->route('admin.strategy-calls.index')->with('success', 'Client added.');
    }

    public function show(Request $request, StrategyCall $strategyCall)
    {
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $filters = $this->recordFilters($request);
        $dates = $dashboardDateRange?->destinationParameters() ?? [];
        $recordParameters = $dates + $filters;
        $listParameters = $dates + array_filter([
            'status' => $filters['list_status'] ?? null,
            'search' => $filters['list_search'] ?? null,
        ], fn ($value) => $value !== null);

        return view('admin.strategy-calls.show', compact('strategyCall', 'dashboardDateRange', 'recordParameters', 'listParameters'));
    }

    public function update(Request $request, StrategyCall $strategyCall)
    {
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $recordParameters = ($dashboardDateRange?->destinationParameters() ?? []) + $this->recordFilters($request);
        $returnUrl = $recordParameters === [] ? null : route('admin.strategy-calls.show', ['strategyCall' => $strategyCall] + $recordParameters);

        try {
            $validated = $request->validate([
                'status' => ['required', 'string', Rule::in(self::STATUSES)],
                'notes' => 'nullable|string',
            ]);
        } catch (ValidationException $error) {
            throw $returnUrl === null ? $error : $error->redirectTo($returnUrl);
        }

        $oldStatus = $strategyCall->status;
        $strategyCall->update($validated);

        ActivityLogger::log(
            'admin.strategy_call_update',
            "Updated Strategy Call #{$strategyCall->id} ({$strategyCall->company_name}) status from '{$oldStatus}' to '{$strategyCall->status}'",
            [
                'id' => $strategyCall->id,
                'old_status' => $oldStatus,
                'new_status' => $strategyCall->status,
            ]
        );

        return ($returnUrl === null ? back() : redirect()->to($returnUrl))
            ->with('success', "Strategy Call #{$strategyCall->id} updated successfully.");
    }

    private function recordFilters(Request $request): array
    {
        $filters = Validator::make($request->query(), [
            'list_status' => ['nullable', 'string', Rule::in(['all', ...self::STATUSES])],
            'list_search' => ['nullable', 'string'],
        ])->validate();

        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    public function export()
    {
        $calls = StrategyCall::latest()->get();

        $csvHeader = ['ID', 'Name', 'Company', 'Email', 'Phone', 'Goal', 'Budget', 'Status', 'Notes', 'Submitted At'];
        $handle = fopen('php://temp', 'r+');
        SpreadsheetCsv::writeRow($handle, $csvHeader);

        foreach ($calls as $call) {
            SpreadsheetCsv::writeRow($handle, [
                $call->id,
                $call->name,
                $call->company_name,
                $call->email,
                $call->phone,
                $call->goal,
                $call->budget,
                $call->status,
                $call->notes,
                $call->created_at->format('Y-m-d H:i:s'),
            ]);
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        ActivityLogger::log('admin.export_strategy_calls', 'Exported Strategy Calls CSV');

        return response($content, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="famewoven-strategy-calls-' . date('Ymd-His') . '.csv"',
        ]);
    }
}

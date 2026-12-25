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
        [$query, $base, $dashboardDateRange, $exportParameters] = $this->filteredRecords($request);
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
            'list_service' => $request->query('service'),
        ], fn ($value) => is_string($value) && $value !== '');

        return view('admin.strategy-calls.index', compact('calls', 'counts', 'dashboardDateRange', 'exportParameters', 'recordParameters'));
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
            'service' => $filters['list_service'] ?? null,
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
            'list_service' => ['nullable', 'string', Rule::in(array_keys(config('service_catalog')))],
        ])->validate();

        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    private function filteredRecords(Request $request): array
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['all', ...self::STATUSES])],
            'search' => ['nullable', 'string', 'max:255'],
            'service' => ['nullable', 'string', Rule::in(array_keys(config('service_catalog')))],
        ]);
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $base = StrategyCall::query();
        $dashboardDateRange?->apply($base);
        if (! empty($filters['service'])) {
            $base->where('service', $filters['service']);
        }
        $query = (clone $base)->latest()->orderByDesc('id');

        if ($request->filled('status') && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        if ($request->filled('search')) {
            $search = trim($filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('company_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $parameters = ($dashboardDateRange?->destinationParameters() ?? []) + $filters;

        return [$query, $base, $dashboardDateRange, $parameters];
    }

    public function export(Request $request)
    {
        [$query] = $this->filteredRecords($request);
        ActivityLogger::log('admin.export_strategy_calls', 'Exported Strategy Calls CSV');

        return SpreadsheetCsv::download(
            'famewoven-strategy-calls-'.date('Ymd-His').'.csv',
            $query,
            ['ID', 'Name', 'Company', 'Email', 'Phone', 'Goal', 'Budget', 'Status', 'Notes', 'Submitted At', 'Service'],
            static fn (StrategyCall $call) => [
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
                $call->service,
            ],
        );
    }
}

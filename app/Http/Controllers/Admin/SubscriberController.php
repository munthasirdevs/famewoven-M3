<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscription;
use App\Services\ActivityLogger;
use App\Support\DashboardDateRange;
use App\Support\SpreadsheetCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SubscriberController extends Controller
{
    public function index(Request $request)
    {
        [$query, $base, $dashboardDateRange, $exportParameters] = $this->filteredRecords($request);
        $subscribers = $query->paginate(20)->withQueryString();

        $counts = [
            'all' => (clone $base)->count(),
            'subscribed' => (clone $base)->subscribed()->count(),
            'unsubscribed' => (clone $base)->where('status', NewsletterSubscription::STATUS_UNSUBSCRIBED)->count(),
        ];

        return view('admin.subscribers.index', compact('subscribers', 'counts', 'dashboardDateRange', 'exportParameters'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'consent' => ['accepted'],
        ]);

        DB::transaction(function () use ($validated): void {
            $subscriber = NewsletterSubscription::firstOrCreate(
                ['email' => strtolower(trim($validated['email']))],
                ['status' => NewsletterSubscription::STATUS_SUBSCRIBED],
            );

            if (! $subscriber->wasRecentlyCreated) {
                throw ValidationException::withMessages(['email' => 'This email already has a subscription record.']);
            }

            ActivityLogger::log('admin.subscriber_add', 'Added a subscriber with confirmed consent', ['id' => $subscriber->id]);
        });

        return redirect()->route('admin.subscribers.index')->with('success', 'Subscriber added.');
    }

    public function toggle(NewsletterSubscription $subscriber)
    {
        $newStatus = $subscriber->status === 'subscribed' ? 'unsubscribed' : 'subscribed';
        $subscriber->update(['status' => $newStatus]);

        ActivityLogger::log(
            'admin.subscriber_toggle',
            "Toggled newsletter subscriber {$subscriber->email} to {$newStatus}",
            ['id' => $subscriber->id, 'email' => $subscriber->email, 'status' => $newStatus]
        );

        return back()->with('success', "Subscriber {$subscriber->email} marked as {$newStatus}.");
    }

    public function destroy(NewsletterSubscription $subscriber)
    {
        $email = $subscriber->email;
        $subscriber->delete();

        ActivityLogger::log('admin.subscriber_delete', "Deleted subscriber {$email}");

        return back()->with('success', "Subscriber {$email} removed.");
    }

    private function filteredRecords(Request $request): array
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['all', NewsletterSubscription::STATUS_SUBSCRIBED, NewsletterSubscription::STATUS_UNSUBSCRIBED])],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $base = NewsletterSubscription::query();
        $dashboardDateRange?->apply($base);
        $query = (clone $base)->latest()->orderByDesc('id');

        if ($request->filled('status') && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        if ($request->filled('search')) {
            $query->where('email', 'like', '%' . trim($filters['search']) . '%');
        }

        $parameters = ($dashboardDateRange?->destinationParameters() ?? []) + $filters;

        return [$query, $base, $dashboardDateRange, $parameters];
    }

    public function export(Request $request)
    {
        [$query] = $this->filteredRecords($request);
        ActivityLogger::log('admin.export_subscribers', 'Exported Newsletter Subscribers CSV');

        return SpreadsheetCsv::download(
            'famewoven-subscribers-'.date('Ymd-His').'.csv',
            $query,
            ['ID', 'Email', 'Status', 'IP Address', 'Subscribed At'],
            static fn (NewsletterSubscription $s) => [
                $s->id,
                $s->email,
                $s->status,
                $s->ip_address,
                $s->created_at->format('Y-m-d H:i:s'),
            ],
        );
    }
}

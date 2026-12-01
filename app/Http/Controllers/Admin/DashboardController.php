<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\CreatorApplication;
use App\Models\NewsletterSubscription;
use App\Models\OnboardingRequest;
use App\Models\StrategyCall;
use App\Models\User;
use App\Models\VisitorTraffic;
use App\Models\Workspace;
use App\Support\DashboardDateRange;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $dashboardMode = match ($request->user()?->staffRole()) {
            User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN => 'administrator',
            User::ROLE_EDITOR => 'editor',
            User::ROLE_VIEWER => 'viewer',
            default => abort(403),
        };

        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $dates = $dashboardDateRange?->destinationParameters() ?? [];
        $strategyCalls = StrategyCall::query();
        $creators = CreatorApplication::query();
        $dashboardDateRange?->apply($strategyCalls);
        $dashboardDateRange?->apply($creators);
        $pendingCalls = (clone $strategyCalls)->where('status', 'pending');
        $pendingCreators = (clone $creators)->where('status', 'pending');
        $pending = ['status' => 'pending', ...$dates];

        $subscribers = NewsletterSubscription::subscribed();
        $dashboardDateRange?->apply($subscribers);

        $cards = $dashboardMode === 'viewer'
            ? [
                $this->card(
                    'strategy-total',
                    'Strategy calls',
                    $dashboardDateRange ? 'Strategy calls submitted during the selected dates, including closed calls.' : 'All saved strategy calls, including closed calls.',
                    $strategyCalls->count(),
                    'admin.strategy-calls.index',
                    $dates,
                ),
                $this->card(
                    'creator-total',
                    'Creator applications',
                    $dashboardDateRange ? 'Creator applications submitted during the selected dates, including rejected applications.' : 'All saved creator applications, including rejected applications.',
                    $creators->count(),
                    'admin.creators.index',
                    $dates,
                ),
                $this->card(
                    'subscriber-active',
                    'Active subscribers',
                    $dashboardDateRange ? 'Email addresses saved during the selected dates and currently marked Subscribed.' : 'Saved email addresses marked Subscribed, across all saved dates.',
                    $subscribers->count(),
                    'admin.subscribers.index',
                    ['status' => NewsletterSubscription::STATUS_SUBSCRIBED, ...$dates],
                ),
            ]
            : [
                $this->card(
                    'strategy-review',
                    'Strategy calls awaiting review',
                    $dashboardDateRange ? 'Strategy calls submitted during the selected dates and currently marked Pending.' : 'Strategy calls marked Pending, across all saved dates.',
                    $pendingCalls->count(),
                    'admin.strategy-calls.index',
                    $pending,
                ),
                $this->card(
                    'creator-review',
                    'Creator applications awaiting review',
                    $dashboardDateRange ? 'Creator applications submitted during the selected dates and currently marked Pending.' : 'Creator applications marked Pending, across all saved dates.',
                    $pendingCreators->count(),
                    'admin.creators.index',
                    $pending,
                ),
            ];

        if ($dashboardMode === 'administrator') {
            $waiting = OnboardingRequest::query()->awaitingReview(Workspace::defaultId());
            $dashboardDateRange?->apply($waiting, 'verified_at');
            array_unshift($cards, $this->card(
                'access-requests',
                'Access requests awaiting review',
                $dashboardDateRange ? 'Access requests verified during the selected dates and still awaiting approval in the default workspace.' : 'Verified access requests awaiting approval in the default workspace, across all saved dates.',
                $waiting->count(),
                'admin.onboarding.index',
                $dates,
            ));

            $staff = User::staff()->where('status', AccountStatus::Active->value)->count();
            $cards[] = $this->card(
                'active-staff',
                'Active staff',
                'People with an active account and at least one staff role in the default workspace. Each person counts once. This is a current snapshot regardless of the selected dates.',
                $staff,
                'admin.users.index',
                ['status' => AccountStatus::Active->value, ...$dates],
            );
        }

        $trafficRecordedAt = null;
        if ($dashboardMode !== 'editor') {
            $trafficQuery = VisitorTraffic::query()->humans();
            $traffic = ($dashboardDateRange?->apply($trafficQuery) ?? $trafficQuery->period('today'))->toBase()
                ->selectRaw('COUNT(*) AS request_count, MAX(created_at) AS recorded_at')->first();

            $timezone = $dashboardDateRange?->start->timezoneName ?? today()->timezoneName;
            $when = $dashboardDateRange ? 'during the selected dates' : 'today';
            $cards[] = $this->card(
                'traffic-today',
                'Recorded non-bot requests',
                "Requests recorded {$when} in the application time zone ({$timezone}). Each request counts separately. Requests classified as bots are excluded.",
                (int) $traffic->request_count,
                'admin.traffic.visitors',
                ['bot_filter' => 'humans', ...($dashboardDateRange ? $dates : ['period' => 'today'])],
            );
            $trafficRecordedAt = $traffic->recorded_at === null ? null : Date::parse($traffic->recorded_at, $timezone);
        }

        $recentStrategyCalls = ($dashboardMode === 'editor' ? $pendingCalls : $strategyCalls)
            ->latest()->orderByDesc('id')->limit(5)->get(['id', 'name', 'company_name', 'status', 'created_at']);
        $recentCreators = ($dashboardMode === 'editor' ? $pendingCreators : $creators)
            ->latest()->orderByDesc('id')->limit(5)->get(['id', 'name', 'handle', 'status', 'created_at']);

        return view('admin.dashboard', compact(
            'dashboardMode',
            'dashboardDateRange',
            'cards',
            'recentStrategyCalls',
            'recentCreators',
            'trafficRecordedAt',
        ));
    }

    private function card(string $key, string $label, string $definition, int $value, string $route, array $parameters = []): array
    {
        return compact('key', 'label', 'definition', 'value', 'route', 'parameters');
    }
}

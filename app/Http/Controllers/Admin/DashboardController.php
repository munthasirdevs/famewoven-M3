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

        $pendingCalls = StrategyCall::query()->where('status', 'pending');
        $pendingCreators = CreatorApplication::query()->where('status', 'pending');
        $pending = ['status' => 'pending'];

        $cards = $dashboardMode === 'viewer'
            ? [
                $this->card('strategy-total', 'Strategy calls', StrategyCall::count(), 'admin.strategy-calls.index'),
                $this->card('creator-total', 'Creator applications', CreatorApplication::count(), 'admin.creators.index'),
                $this->card('subscriber-active', 'Active subscribers', NewsletterSubscription::subscribed()->count(),
                    'admin.subscribers.index', ['status' => NewsletterSubscription::STATUS_SUBSCRIBED]),
            ]
            : [
                $this->card('strategy-review', 'Strategy calls awaiting review', $pendingCalls->count(), 'admin.strategy-calls.index', $pending),
                $this->card('creator-review', 'Creator applications awaiting review', $pendingCreators->count(), 'admin.creators.index', $pending),
            ];

        if ($dashboardMode === 'administrator') {
            $waiting = OnboardingRequest::query()->awaitingReview(Workspace::defaultId())->count();
            array_unshift($cards, $this->card('access-requests', 'Access requests awaiting review', $waiting, 'admin.onboarding.index'));

            $staff = User::staff()->where('status', AccountStatus::Active->value)->count();
            $cards[] = $this->card('active-staff', 'Active staff', $staff, 'admin.users.index');
        }

        $trafficRecordedAt = null;
        if ($dashboardMode !== 'editor') {
            $traffic = VisitorTraffic::query()->humans()->period('today')->toBase()
                ->selectRaw('COUNT(*) AS request_count, MAX(created_at) AS recorded_at')->first();

            $cards[] = $this->card('traffic-today', 'Recorded non-bot requests', (int) $traffic->request_count,
                'admin.traffic.index', ['period' => 'today']);
            $trafficRecordedAt = $traffic->recorded_at === null ? null : Date::parse($traffic->recorded_at);
        }

        $recentStrategyCalls = ($dashboardMode === 'editor' ? $pendingCalls : StrategyCall::query())
            ->latest()->orderByDesc('id')->limit(5)->get(['id', 'name', 'company_name', 'status', 'created_at']);
        $recentCreators = ($dashboardMode === 'editor' ? $pendingCreators : CreatorApplication::query())
            ->latest()->orderByDesc('id')->limit(5)->get(['id', 'name', 'handle', 'status', 'created_at']);

        return view('admin.dashboard', compact(
            'dashboardMode',
            'cards',
            'recentStrategyCalls',
            'recentCreators',
            'trafficRecordedAt',
        ));
    }

    private function card(string $key, string $label, int $value, string $route, array $parameters = []): array
    {
        return compact('key', 'label', 'value', 'route', 'parameters');
    }
}

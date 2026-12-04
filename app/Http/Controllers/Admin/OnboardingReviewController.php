<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\OnboardingRequest;
use App\Models\Workspace;
use App\Services\OnboardingService;
use App\Support\DashboardDateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OnboardingReviewController extends Controller
{
    public function index(Request $request)
    {
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $query = OnboardingRequest::query()->awaitingReview(Workspace::defaultId());
        $portal = $this->reviewPortal($request);
        if ($portal !== null) {
            $query->forExternalPortal($portal);
        }
        $dashboardDateRange?->apply($query, 'verified_at');
        $requests = $query->latest('verified_at')->paginate(20)->withQueryString();

        return view('admin.onboarding.index', compact('requests', 'dashboardDateRange', 'portal'));
    }

    public function portalRequests(Request $request, string $intakePortal): View
    {
        $portal = Portal::from($intakePortal);
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $query = OnboardingRequest::query()
            ->where('workspace_id', Workspace::defaultId())
            ->forExternalPortal($portal);
        $dashboardDateRange?->apply($query);
        $requests = $query->latest()->orderByDesc('id')->paginate(20)->withQueryString();

        return view('admin.intake.access', compact('requests', 'dashboardDateRange', 'portal'));
    }

    public function approve(Request $request, OnboardingRequest $onboarding, OnboardingService $service): RedirectResponse
    {
        return $this->review($request, $onboarding, $service, true);
    }

    public function deny(Request $request, OnboardingRequest $onboarding, OnboardingService $service): RedirectResponse
    {
        return $this->review($request, $onboarding, $service, false);
    }

    private function review(Request $request, OnboardingRequest $onboarding, OnboardingService $service, bool $approve): RedirectResponse
    {
        $parameters = DashboardDateRange::fromRequest($request)?->destinationParameters() ?? [];
        $portal = $this->reviewPortal($request);
        if ($portal !== null) {
            $parameters['portal'] = $portal->value;
        }

        try {
            $service->review($request->user(), $onboarding, $approve);
        } catch (ValidationException $error) {
            throw $parameters === [] ? $error : $error->redirectTo(route('admin.onboarding.index', $parameters));
        }

        return redirect()->route('admin.onboarding.index', $parameters)
            ->with('success', $approve ? 'Access request approved.' : 'Access request denied.');
    }

    private function reviewPortal(Request $request): ?Portal
    {
        return match ($request->query('portal')) {
            Portal::Client->value => Portal::Client,
            Portal::Partner->value => Portal::Partner,
            Portal::Influencer->value => Portal::Influencer,
            default => null,
        };
    }
}

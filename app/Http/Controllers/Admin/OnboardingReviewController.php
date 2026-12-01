<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnboardingRequest;
use App\Models\Workspace;
use App\Services\OnboardingService;
use App\Support\DashboardDateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OnboardingReviewController extends Controller
{
    public function index(Request $request)
    {
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $query = OnboardingRequest::query()->awaitingReview(Workspace::defaultId());
        $dashboardDateRange?->apply($query, 'verified_at');
        $requests = $query->latest('verified_at')->paginate(20)->withQueryString();

        return view('admin.onboarding.index', compact('requests', 'dashboardDateRange'));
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

        try {
            $service->review($request->user(), $onboarding, $approve);
        } catch (ValidationException $error) {
            throw $parameters === [] ? $error : $error->redirectTo(route('admin.onboarding.index', $parameters));
        }

        return redirect()->route('admin.onboarding.index', $parameters)
            ->with('success', $approve ? 'Access request approved.' : 'Access request denied.');
    }
}

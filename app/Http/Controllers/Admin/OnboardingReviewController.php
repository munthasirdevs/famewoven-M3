<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnboardingRequest;
use App\Models\Workspace;
use App\Services\OnboardingService;
use App\Support\DashboardDateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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
        $service->review($request->user(), $onboarding, true);

        return redirect()->route('admin.onboarding.index')->with('success', 'Access request approved.');
    }

    public function deny(Request $request, OnboardingRequest $onboarding, OnboardingService $service): RedirectResponse
    {
        $service->review($request->user(), $onboarding, false);

        return redirect()->route('admin.onboarding.index')->with('success', 'Access request denied.');
    }
}

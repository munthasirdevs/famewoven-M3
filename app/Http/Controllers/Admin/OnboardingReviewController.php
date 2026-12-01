<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnboardingRequest;
use App\Models\Workspace;
use App\Services\OnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OnboardingReviewController extends Controller
{
    public function index()
    {
        $requests = OnboardingRequest::query()
            ->awaitingReview(Workspace::defaultId())
            ->latest('verified_at')
            ->paginate(20);

        return view('admin.onboarding.index', ['requests' => $requests]);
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

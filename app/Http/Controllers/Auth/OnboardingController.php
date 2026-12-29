<?php

namespace App\Http\Controllers\Auth;

use App\Enums\OnboardingStatus;
use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Services\OnboardingService;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;

class OnboardingController extends Controller
{
    public function __construct(
        private readonly OnboardingService $onboarding,
        private readonly PortalSession $sessions,
    ) {}

    public function showSignup(Request $request): Response
    {
        $portal = Portal::forRequest($request);

        return response()->view('onboarding.signup', [
            'portal' => $portal,
            'identity' => $request->session()->get('collaboration.'.$portal->value),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function signup(Request $request): RedirectResponse
    {
        $portal = Portal::forRequest($request);
        $details = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
        ]);
        $submission = $portal === Portal::Influencer ? $request->session()->pull('creator_submission') : null;
        $this->onboarding->requestExternal($portal, $details['email'], $details['name'], $submission);

        return redirect()->route($portal->routeName('signup'))
            ->with('success', 'If your request can continue, you will receive an email with the next step.');
    }

    public function showClaim(Request $request, string $token): Response
    {
        $onboarding = $this->onboarding->liveRequest($token);
        $existing = $this->onboarding->matchingIdentity($onboarding->email);
        $signedIn = $this->sessions->authenticatedUser($request);
        $requiresCurrentPassword = $existing && ! $signedIn && $this->onboarding->mayVerifyWithPassword($existing);

        return response()->view('onboarding.claim', [
            'token' => $token,
            'onboarding' => $onboarding,
            'requiresPassword' => $existing === null,
            'requiresCurrentPassword' => $requiresCurrentPassword,
            'requiresSignIn' => $existing ? ! $requiresCurrentPassword && ! $signedIn?->is($existing) : $signedIn !== null,
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'strict-origin');
    }

    public function claim(Request $request, string $token): RedirectResponse
    {
        $onboarding = $this->onboarding->liveRequest($token);
        $existing = $this->onboarding->matchingIdentity($onboarding->email);
        $signedIn = $this->sessions->authenticatedUser($request);
        $details = $existing ? ($signedIn ? [] : $request->validate([
            'current_password' => ['required', 'string', 'max:1024'],
        ])) : $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::min(15),
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (config('hashing.driver') === 'bcrypt' && is_string($value) && strlen($value) > 72) {
                        $fail('The password is too long for the configured password protection.');
                    }
                },
            ],
        ]);
        $claimed = $this->onboarding->claim($token, $signedIn, $details);
        if ($claimed->status === OnboardingStatus::Accepted && $signedIn) {
            $this->sessions->end($request);
        }
        $portal = Portal::tryFrom($claimed->purpose) ?? Portal::Admin;
        $notice = $claimed->status === OnboardingStatus::PendingApproval
            ? 'Email verified. Your access request is awaiting workspace approval.'
            : 'Invitation accepted. Sign in to access the workspace.';

        return redirect()->route($portal->routeName('login'))->with('success', $notice)
            ->header('Referrer-Policy', 'no-referrer');
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginAttempt;
use App\Models\User;
use App\Services\AuthAudit;
use App\Services\Authenticator;
use App\Services\IpSecurityService;
use App\Services\MultiFactorRecoveryCodes;
use App\Services\MultiFactorSession;
use App\Services\PasskeyVerifier;
use App\Services\PortalSignIn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;

class MultiFactorController extends Controller
{
    public function __construct(
        private readonly MultiFactorSession $state,
        private readonly MultiFactorRecoveryCodes $recovery,
        private readonly PasskeyVerifier $passkeys,
        private readonly PortalSignIn $signIn,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $portal = $this->state->portal($request);
        $user = $this->state->pendingUser($request);
        if (! $user || ! $this->state->hasEnrollment($user)) {
            $request->session()->forget('mfa.pending');

            return redirect()->route($portal->routeName('login'))->with('error', 'Sign in again to continue.');
        }

        return response()->view('auth.mfa.challenge', [
            'portal' => $portal,
            'canUseRecovery' => true,
            'canUsePasskey' => $this->state->hasPasskey($user),
            'canUseAuthenticator' => $this->state->hasAuthenticator($user),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function assertionOptions(Request $request): JsonResponse
    {
        $user = $this->pending($request);
        abort_unless($this->state->hasPasskey($user), 403);

        try {
            $options = $this->passkeys->assertionOptions($user);
        } catch (InvalidPasskeyException) {
            throw $this->invalidCredential();
        }

        return $this->issueOptions($request, 'assertion', $options);
    }

    public function verify(Request $request): JsonResponse
    {
        $user = $this->pending($request);
        abort_unless($this->state->hasPasskey($user), 403);

        $options = $this->consumeOptions($request, 'assertion');
        $credential = $this->credential($request);
        try {
            $method = $this->passkeys->verify($user, $credential, $options);
            if ($method->verified_at === null) {
                throw InvalidPasskeyException::make();
            }
        } catch (InvalidPasskeyException) {
            $portal = $this->state->portal($request);
            AuthAudit::failedMfa($portal, $user);
            app(IpSecurityService::class)->recordAttempt(
                $request,
                $portal,
                (string) $user->email,
                LoginAttempt::STATUS_FAILURE,
                $user,
                'invalid_passkey'
            );

            throw $this->invalidCredential();
        }

        $redirect = $this->complete($request, $user);

        return $this->privateJson(['redirect' => $redirect->getTargetUrl()]);
    }

    public function authenticateCode(Request $request, Authenticator $authenticator): RedirectResponse
    {
        $user = $this->pending($request);
        abort_unless($this->state->hasAuthenticator($user), 403);
        $code = $request->validate(['otp' => ['required', 'string', 'regex:/^[0-9]{6}$/D']])['otp'];
        if (! $authenticator->consume($user, $code)) {
            $portal = $this->state->portal($request);
            AuthAudit::failedMfa($portal, $user);
            app(IpSecurityService::class)->recordAttempt(
                $request, $portal, (string) $user->email, LoginAttempt::STATUS_FAILURE, $user, 'invalid_authenticator_code'
            );
            throw ValidationException::withMessages(['otp' => 'Enter a fresh code from your authenticator app.']);
        }

        return $this->complete($request, $user);
    }

    public function recover(Request $request): RedirectResponse
    {
        $user = $this->pending($request);
        abort_unless($this->state->hasEnrollment($user), 403);

        $validated = $request->validate(['recovery_code' => ['required', 'string', 'max:64']]);
        $consumed = DB::transaction(function () use ($user, $validated): bool {
            if (! $this->recovery->consume($user, $validated['recovery_code'])) {
                return false;
            }

            AuthAudit::mfaRecovery($user);

            return true;
        });

        if (! $consumed) {
            $portal = $this->state->portal($request);
            AuthAudit::failedMfa($portal, $user);
            app(IpSecurityService::class)->recordAttempt(
                $request,
                $portal,
                (string) $user->email,
                LoginAttempt::STATUS_FAILURE,
                $user,
                'invalid_recovery_code'
            );

            throw ValidationException::withMessages(['recovery_code' => 'This recovery code could not be used.']);
        }

        return $this->complete($request, $user);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $portal = $this->state->portal($request);
        if ($request->session()->has('mfa.pending')) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route($portal->routeName('login'));
    }

    private function pending(Request $request): User
    {
        return $this->state->pendingUser($request) ?? abort(419, 'Sign in again to continue.');
    }

    private function issueOptions(Request $request, string $type, string $json): JsonResponse
    {
        $request->session()->put('mfa.pending.challenge', [
            'type' => $type,
            'json' => $json,
            'expires_at' => now()->addMinutes(3)->timestamp,
        ]);

        return $this->privateJson(['options' => json_decode($json, flags: JSON_THROW_ON_ERROR)]);
    }

    private function consumeOptions(Request $request, string $type): string
    {
        $challenge = $request->session()->pull('mfa.pending.challenge');
        if (! is_array($challenge) || $challenge['type'] !== $type || $challenge['expires_at'] <= now()->timestamp) {
            throw ValidationException::withMessages(['credential' => 'Start a new passkey check and try again.']);
        }

        return $challenge['json'];
    }

    private function credential(Request $request): string
    {
        $validated = $request->validate(['credential' => ['required', 'string', 'max:65536', 'json']]);

        return $validated['credential'];
    }

    private function complete(Request $request, User $user): RedirectResponse
    {
        $current = $this->pending($request);
        abort_unless($current->is($user), 403);

        return $this->signIn->complete(
            $request,
            $current,
            $this->state->portal($request),
            verified: true,
            remember: $request->session()->get('mfa.pending.remember') === true,
            google: $request->session()->get('mfa.pending.provider') === 'google',
        );
    }

    private function invalidCredential(): ValidationException
    {
        return ValidationException::withMessages(['credential' => 'This passkey could not be verified.']);
    }

    private function privateJson(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}

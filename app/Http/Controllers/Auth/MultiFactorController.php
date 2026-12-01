<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SecurityMethod;
use App\Models\User;
use App\Services\AuthAudit;
use App\Services\MultiFactorRecoveryCodes;
use App\Services\MultiFactorSession;
use App\Services\MultiFactorSetupCodes;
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
        private readonly MultiFactorSetupCodes $setup,
        private readonly MultiFactorRecoveryCodes $recovery,
        private readonly PasskeyVerifier $passkeys,
        private readonly PortalSignIn $signIn,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $portal = $this->state->portal($request);
        $user = $this->state->pendingUser($request);
        if (! $user) {
            $request->session()->forget('mfa.pending');

            return redirect()->route($portal->routeName('login'))->with('error', 'Sign in again to continue.');
        }

        $enrolled = $this->state->hasEnrollment($user);
        $mode = match (true) {
            $enrolled || $this->provisionalMethod($request, $user) !== null => 'verify',
            $request->session()->get('mfa.pending.setup_verified') === true => 'register',
            default => 'setup',
        };

        return response()->view('auth.mfa.challenge', [
            'mode' => $mode,
            'portal' => $portal,
            'setupEmailSent' => $request->session()->has('mfa.pending.setup_code'),
            'canUseRecovery' => $enrolled,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function email(Request $request): RedirectResponse
    {
        $user = $this->pending($request);
        $this->requireUnenrolled($user);
        if (! $this->setup->email($request, $user)) {
            return redirect()->route('mfa.show')->with('error', 'A code could not be sent. Try again shortly or use a code from your workspace administrator.');
        }

        return redirect()->route('mfa.show')->with('success', 'Check your email for the sign-in setup code.');
    }

    public function verifySetup(Request $request): RedirectResponse
    {
        $user = $this->pending($request);
        $this->requireUnenrolled($user);
        $validated = $request->validate(['setup_code' => ['required', 'digits:8']]);
        if (! $this->setup->verify($request, $user, (string) $validated['setup_code'])) {
            throw ValidationException::withMessages(['setup_code' => 'This code could not be used. Request a new code if it has expired.']);
        }

        $request->session()->forget('mfa.pending.setup_code');
        $request->session()->put('mfa.pending.setup_verified', true);

        return redirect()->route('mfa.show');
    }

    public function registrationOptions(Request $request): JsonResponse
    {
        $user = $this->pending($request);
        $this->requireSetupProof($request, $user);

        return $this->issueOptions($request, 'registration', $this->passkeys->registrationOptions($user));
    }

    public function register(Request $request): JsonResponse
    {
        $user = $this->pending($request);
        $this->requireSetupProof($request, $user);
        $options = $this->consumeOptions($request, 'registration');
        try {
            $method = $this->passkeys->register($user, $this->credential($request), $options);
        } catch (InvalidPasskeyException) {
            throw $this->invalidCredential();
        }

        $request->session()->put('mfa.pending.provisional_method', $method->getKey());

        return $this->privateJson(['redirect' => route('mfa.show')]);
    }

    public function assertionOptions(Request $request): JsonResponse
    {
        $user = $this->pending($request);
        $method = $this->assertionMethod($request, $user);
        try {
            $options = $method ? $this->passkeys->assertionOptions($user, $method) : $this->passkeys->assertionOptions($user);
        } catch (InvalidPasskeyException) {
            throw $this->invalidCredential();
        }

        return $this->issueOptions($request, 'assertion', $options);
    }

    public function verify(Request $request): JsonResponse
    {
        $user = $this->pending($request);
        $enrollment = $this->assertionMethod($request, $user);
        $options = $this->consumeOptions($request, 'assertion');
        $credential = $this->credential($request);
        try {
            $recoveryCodes = DB::transaction(function () use ($user, $enrollment, $credential, $options): array {
                $method = $this->passkeys->verify($user, $credential, $options);
                if ($method->verified_at === null || ($enrollment && ! $enrollment->is($method))) {
                    throw InvalidPasskeyException::make();
                }

                if ($enrollment) {
                    AuthAudit::passkeyEnrolled($user, (int) $method->getKey());

                    return $this->recovery->issue($user);
                }

                return [];
            });
        } catch (InvalidPasskeyException) {
            AuthAudit::failedMfa($this->state->portal($request), $user);

            throw $this->invalidCredential();
        }

        $redirect = $this->complete($request, $user);
        $data = ['redirect' => $redirect->getTargetUrl()];
        if ($recoveryCodes !== []) {
            $data['recovery_codes'] = $recoveryCodes;
        }

        return $this->privateJson($data);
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
            AuthAudit::failedMfa($this->state->portal($request), $user);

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

    private function requireUnenrolled(User $user): void
    {
        abort_if($this->state->hasEnrollment($user), 403);
    }

    private function requireSetupProof(Request $request, User $user): void
    {
        $this->requireUnenrolled($user);
        abort_unless($request->session()->get('mfa.pending.setup_verified') === true, 403);
    }

    private function provisionalMethod(Request $request, User $user): ?SecurityMethod
    {
        $methodId = $request->session()->get('mfa.pending.provisional_method');
        if ($methodId === null) {
            return null;
        }

        return $user->securityMethods()->whereNull('verified_at')->whereNull('revoked_at')->find($methodId);
    }

    private function assertionMethod(Request $request, User $user): ?SecurityMethod
    {
        if ($this->state->hasEnrollment($user)) {
            return null;
        }

        $this->requireSetupProof($request, $user);

        return $this->provisionalMethod($request, $user) ?? abort(403);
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

        return $this->signIn->complete($request, $current, $this->state->portal($request), verified: true);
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

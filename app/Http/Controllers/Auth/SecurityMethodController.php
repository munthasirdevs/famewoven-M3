<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuthAudit;
use App\Services\Authenticator;
use App\Services\GoogleIdentity;
use App\Services\MultiFactorRecoveryCodes;
use App\Services\MultiFactorSession;
use App\Services\PasskeyVerifier;
use App\Services\SecurityChange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;

final class SecurityMethodController extends Controller
{
    public function __construct(
        private readonly MultiFactorSession $mfa,
        private readonly SecurityChange $changes,
        private readonly Authenticator $authenticator,
        private readonly PasskeyVerifier $passkeys,
        private readonly MultiFactorRecoveryCodes $codes,
    ) {}

    private function grant(Request $request, string $operation, array $data = []): array
    {
        return [
            'binding' => SecurityChange::binding($request, Portal::forRequest($request)),
            'operation' => $operation,
            'expires' => now()->addMinutes(5)->timestamp,
            ...$data,
        ];
    }

    private function consume(Request $request, string $key, string $operation): array
    {
        $grant = $request->session()->pull('security_change.'.$key);
        abort_unless($grant && $grant['expires'] > now()->timestamp && $grant['operation'] === $operation
            && $grant['binding'] === SecurityChange::binding($request, Portal::forRequest($request)), 419);

        return $grant;
    }

    public function proofOptions(Request $request)
    {
        $operation = $request->validate(['operation' => 'required|string|max:64'])['operation'];
        abort_unless($this->mfa->hasPasskey($request->user()), 403);
        $options = $this->passkeys->assertionOptions($request->user());
        $request->session()->put('security_change.proof', $this->grant($request, $operation, ['options' => $options]));

        return response()->json(['options' => json_decode($options, true, flags: JSON_THROW_ON_ERROR)]);
    }

    private function confirmIdentity(Request $request, string $operation): void
    {
        $user = $request->user();
        $input = $request->validate([
            'password' => 'required|string|max:1024',
            'credential' => 'nullable|string|json|max:65536',
            'otp' => 'nullable|string|max:6',
            'recovery_code' => 'nullable|string|max:64',
        ]);

        if (! Hash::check($input['password'], $user->getAuthPassword())) {
            throw ValidationException::withMessages(['password' => 'Confirm your current password to continue.']);
        }
        if (! $this->mfa->hasEnrollment($user)) {
            return;
        }

        if (! empty($input['credential'])) {
            $proof = $this->consume($request, 'proof', $operation);
            try {
                $method = $this->passkeys->verify($user, $input['credential'], $proof['options']);
                if ($method->verified_at && ! $method->revoked_at) {
                    return;
                }
            } catch (InvalidPasskeyException) {
                // Use the same message as other factor failures.
            }
        } elseif ($this->authenticator->consume($user, $input['otp'] ?? '')) {
            return;
        } elseif (! empty($input['recovery_code']) && $this->codes->consume($user, $input['recovery_code'])) {
            AuthAudit::mfaRecovery($user);

            return;
        }

        AuthAudit::failedMfa(Portal::forRequest($request), $user);
        throw ValidationException::withMessages(['otp' => 'Confirm your identity with a current sign-in method or a recovery code.']);
    }

    public function change(Request $request, GoogleIdentity $google)
    {
        $portal = Portal::forRequest($request);
        $user = $request->user();
        $operation = $request->validate(['operation' => ['required', 'string', 'regex:/^(link|unlink|passkey|authenticator|codes|remove-app|remove-key-[0-9]+)$/D']])['operation'];
        $this->confirmIdentity($request, $operation);
        $request->session()->forget('security_change');

        if ($operation === 'link') {
            abort_unless(GoogleIdentity::enabled() && ! $user->google_subject_hash, 403);
            if ($user->requiresMultiFactor() && ! $this->mfa->hasEnrollment($user)) {
                throw ValidationException::withMessages(['operation' => 'Set up a second factor before linking Google.']);
            }

            return response()->view('auth.google-continue', [
                'url' => $google->begin($request, $portal, true),
            ])->header('Referrer-Policy', 'no-referrer');
        }
        if ($operation === 'authenticator') {
            abort_unless(config('security.authenticator_enrollment'), 404);
            $setup = $this->authenticator->setup($user);
            $request->session()->put('security_change.setup', $this->grant($request, $operation, [
                'secret' => Crypt::encryptString($setup['secret']),
            ]));

            return response()->view('auth.mfa.setup', ['portal' => $portal, ...$setup]);
        }
        if ($operation === 'passkey') {
            abort_unless(config('security.passkey_enrollment'), 404);
            $options = $this->passkeys->registrationOptions($user);
            $request->session()->put('security_change.setup', $this->grant($request, $operation, ['options' => $options]));

            return response()->view('auth.mfa.setup', ['portal' => $portal, 'options' => $options]);
        }

        $description = match ($operation) {
            'unlink' => 'Google sign-in was disconnected.',
            'codes' => 'New recovery codes were issued.',
            'remove-app' => 'The authenticator app was removed.',
            default => 'A passkey was removed.',
        };
        $codes = $this->changes->apply($request, $portal, $description, function (User $current) use ($operation) {
            if ($operation === 'unlink') {
                abort_unless($current->google_subject_hash, 409);
                $current->google_subject_hash = null;
            } elseif ($operation === 'codes') {
                abort_unless($this->mfa->hasEnrollment($current), 409);
            } elseif ($operation === 'remove-app') {
                abort_unless($this->mfa->hasAuthenticator($current), 409);
                $current->authenticator_secret = null;
                $current->authenticator_last_step = null;
            } else {
                $current->securityMethods()->whereKey(substr($operation, 11))->where('type', 'passkey')
                    ->whereNotNull('verified_at')->whereNull('revoked_at')->firstOrFail()
                    ->forceFill(['revoked_at' => now()])->save();
            }
        }, $operation === 'codes');

        return $this->result($portal, $description, $codes);
    }

    public function confirmApp(Request $request)
    {
        abort_unless(config('security.authenticator_enrollment'), 404);
        $portal = Portal::forRequest($request);
        $setup = $this->consume($request, 'setup', 'authenticator');
        $secret = Crypt::decryptString($setup['secret']);
        $code = $request->input('setup_code');
        $step = is_string($code) ? $this->authenticator->step($secret, $code) : null;
        if ($step === null) {
            return redirect()->route($portal->routeName('security'))->with('error', 'That code did not match. Restart authenticator setup.');
        }

        $description = 'An authenticator app was verified.';
        $codes = $this->changes->apply($request, $portal, $description, function (User $current) use ($secret, $step) {
            $current->authenticator_secret = $secret;
            $current->authenticator_last_step = $step;
        });

        return $this->result($portal, $description, $codes);
    }

    public function registerKey(Request $request)
    {
        abort_unless(config('security.passkey_enrollment'), 404);
        $grant = $this->consume($request, 'setup', 'passkey');
        $user = $request->user();
        $credential = $request->validate(['credential' => 'required|string|json|max:65536'])['credential'];
        try {
            $user->securityMethods()->where('type', 'passkey')->whereNull('verified_at')
                ->where('created_at', '<', now()->subMinutes(10))->delete();
            $method = $this->passkeys->register($user, $credential, $grant['options']);
            $options = $this->passkeys->assertionOptions($user, $method);
        } catch (InvalidPasskeyException) {
            throw ValidationException::withMessages(['credential' => 'Restart passkey registration.']);
        }

        $request->session()->put('security_change.verify', [
            ...$grant, 'options' => $options, 'method' => $method->getKey(),
        ]);

        return response()->json(['options' => json_decode($options, true, flags: JSON_THROW_ON_ERROR)]);
    }

    public function confirmKey(Request $request)
    {
        abort_unless(config('security.passkey_enrollment'), 404);
        $portal = Portal::forRequest($request);
        $grant = $this->consume($request, 'verify', 'passkey');
        $credential = $request->validate(['credential' => 'required|string|json|max:65536'])['credential'];
        $description = 'A new passkey was verified.';
        try {
            $codes = $this->changes->apply($request, $portal, $description, function (User $user) use ($grant, $credential) {
                $method = $this->passkeys->verify($user, $credential, $grant['options']);
                abort_unless($method->getKey() === $grant['method'] && $method->verified_at && ! $method->revoked_at, 403);
                AuthAudit::passkeyEnrolled($user, $method->getKey());
            });
        } catch (InvalidPasskeyException) {
            return redirect()->route($portal->routeName('security'))->with('error', 'Restart passkey registration.');
        }

        return $this->result($portal, $description, $codes);
    }

    private function result(Portal $portal, string $description, array $codes)
    {
        if ($codes) {
            return response()->view('auth.mfa.codes', compact('portal', 'description', 'codes'));
        }

        return redirect()->route($portal->routeName('security'))->with('success', $description);
    }
}

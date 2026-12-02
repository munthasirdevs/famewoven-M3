<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccountStatus;
use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Jobs\SendPasswordRecoveryLink;
use App\Models\User;
use App\Notifications\PasswordChangedNotice;
use App\Services\AuthAudit;
use App\Services\LoginThrottle;
use App\Services\PasswordRecoveryThrottle;
use App\Services\PasswordRecoveryTransactions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Throwable;

class PasswordRecoveryController extends Controller
{
    public function showRequest(Request $request): Response
    {
        return response()->view('auth.password-request', ['portal' => $this->portal($request)]);
    }

    public function sendLink(Request $request, PasswordRecoveryThrottle $throttle, LoginThrottle $availability): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = Str::lower($validated['email']);
        $portal = $this->portal($request);

        if ($throttle->allows($email, $request->ip() ?? '', $portal)) {
            try {
                Bus::dispatch(new SendPasswordRecoveryLink($email, $portal?->value));
            } catch (Throwable $error) {
                $availability->reportUnavailable($error);
            }
        }

        return redirect()->route('password.request', $this->portalParameters($request))
            ->with('success', 'If an active account has a verified email address, a password reset link will be sent.');
    }

    public function showReset(Request $request, string $token): Response
    {
        return $this->resetForm($request, $token, $request->query('email'));
    }

    public function reset(Request $request, PasswordRecoveryTransactions $transactions, LoginThrottle $availability): Response|RedirectResponse
    {
        $this->portal($request);

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'max:255', 'confirmed', PasswordRule::min(15),
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (config('hashing.driver') === 'bcrypt' && is_string($value) && strlen($value) > 72) {
                        $fail('The password is too long for the configured password protection.');
                    }
                },
            ],
        ]);

        if ($validator->fails()) {
            $errors = (new ViewErrorBag)->put('default', $validator->errors());

            return $this->resetForm($request, $request->input('token'), $request->input('email'), $errors);
        }

        $validated = $validator->validated();
        $email = Str::lower($validated['email']);
        try {
            [$status, $recipient] = $transactions->locked($email, function () use ($validated, $email): array {
                $recipient = null;
                $status = Password::reset([
                    ...$validated,
                    ...$this->accountCredentials($email),
                ], function (User $user, #[\SensitiveParameter] string $password) use (&$recipient): void {
                    $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                    AuthAudit::passwordReset($user);
                    $recipient = $user->email;
                });

                return [$status, $recipient];
            });
        } catch (Throwable $error) {
            $availability->reportUnavailable($error);

            return redirect()->route('password.request', $this->portalParameters($request))
                ->withErrors(['email' => 'Password recovery is temporarily unavailable. Try again shortly.']);
        }

        if ($status !== Password::PASSWORD_RESET || $recipient === null) {
            return redirect()->route('password.request', $this->portalParameters($request))
                ->withErrors(['email' => 'This reset link could not be used. Request a new link and try again.']);
        }

        $notice = 'Your password has been updated. You can now return to sign in.';
        try {
            Notification::route('mail', $recipient)->notify(new PasswordChangedNotice);
        } catch (Throwable $error) {
            $availability->reportUnavailable($error);
            $notice = 'Your password has been updated. The confirmation email is temporarily unavailable.';
        }

        return redirect()->route('password.request', $this->portalParameters($request))->with('success', $notice);
    }

    private function resetForm(Request $request, mixed $token, mixed $email, ?ViewErrorBag $errors = null): Response
    {
        return response()->view('auth.password-reset', [
            'token' => is_string($token) ? $token : '',
            'email' => is_string($email) ? $email : '',
            'portal' => $this->portal($request),
            'errors' => $errors ?? new ViewErrorBag,
        ], $errors === null ? 200 : 422)
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'strict-origin');
    }

    private function portal(Request $request): ?Portal
    {
        $slug = $request->input('portal');
        $portal = is_string($slug) ? Portal::tryFrom($slug) : null;

        abort_if($portal === Portal::Admin, 404);

        return $portal;
    }

    private function portalParameters(Request $request): array
    {
        $portal = $this->portal($request);

        return $portal ? ['portal' => $portal->value] : [];
    }

    private function accountCredentials(string $email): array
    {
        return [
            'email' => $email,
            'status' => AccountStatus::Active->value,
            static fn (Builder $query) => $query->whereNotNull('email_verified_at')->lockForUpdate(),
        ];
    }
}

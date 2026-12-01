<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccountStatus;
use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PasswordRecoveryThrottle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PasswordRecoveryController extends Controller
{
    public function showRequest(Request $request): Response
    {
        return response()->view('auth.password-request', ['portal' => $this->portal($request)]);
    }

    public function sendLink(Request $request, PasswordRecoveryThrottle $throttle): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = $validated['email'];

        // The shipped failover mailer can also write mail bodies to the application log.
        if ($throttle->allows($email, $request->ip() ?? '') && ! in_array(config('mail.default'), ['log', 'failover'], true)) {
            Cache::lock($this->lockKey($email), 30)->get(function () use ($email): void {
                try {
                    Password::sendResetLink($this->accountCredentials($email));
                } catch (TransportExceptionInterface) {
                    Log::warning('A password recovery email could not be delivered.');
                }
            });
        }

        return redirect()->route('password.request', $this->portalParameters($request))
            ->with('success', 'If an active account has a verified email address, a password reset link will be sent.');
    }

    public function showReset(Request $request, string $token): Response
    {
        return $this->resetForm($request, $token, $request->query('email'));
    }

    public function reset(Request $request): Response|RedirectResponse
    {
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
        $email = $validated['email'];
        $status = Cache::lock($this->lockKey($email), 30)->get(fn () => DB::transaction(
            fn () => Password::reset([
                ...$validated,
                ...$this->accountCredentials($email),
            ], function (User $user, #[\SensitiveParameter] string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            }),
        ));

        if ($status !== Password::PASSWORD_RESET) {
            return redirect()->route('password.request', $this->portalParameters($request))
                ->withErrors(['email' => 'This reset link could not be used. Request a new link and try again.']);
        }

        return redirect()->route('password.request', $this->portalParameters($request))
            ->with('success', 'Your password has been updated. You can now return to sign in.');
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
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function portal(Request $request): ?Portal
    {
        $slug = $request->input('portal');

        return is_string($slug) ? Portal::tryFrom($slug) : null;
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
            static fn (Builder $query) => $query->whereNotNull('email_verified_at'),
        ];
    }

    private function lockKey(string $email): string
    {
        return 'password-recovery:'.hash('sha256', Str::lower($email));
    }
}

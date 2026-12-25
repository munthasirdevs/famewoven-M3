<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuthAudit;
use App\Services\GoogleIdentity;
use App\Services\IpSecurityService;
use App\Services\MultiFactorSession;
use App\Services\PortalSession;
use App\Services\PortalSignIn;
use App\Services\SecurityChange;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

final class GoogleController extends Controller
{
    public function __construct(
        private readonly GoogleIdentity $google,
        private readonly SecurityChange $changes,
        private readonly MultiFactorSession $mfa,
        private readonly PortalSession $sessions,
        private readonly IpSecurityService $ips,
    ) {}

    public function start(Request $request): RedirectResponse
    {
        $portal = Portal::forRequest($request);
        abort_unless(GoogleIdentity::enabled(), 404);
        abort_if($request->user() || $request->session()->has('mfa.pending'), 409);

        return redirect()->away($this->google->begin($request, $portal, false));
    }

    public function callback(Request $request, PortalSignIn $signIn): RedirectResponse
    {
        $state = $request->query('state');
        $code = $request->query('code');
        $cancelled = $request->query->has('error');
        // Do not save provider query parameters as Laravel's previous URL.
        $request->query->replace([]);
        $request->server->set('QUERY_STRING', '');
        $request->server->set('REQUEST_URI', $request->getPathInfo());

        abort_unless(is_string($state) && preg_match('/^[a-zA-Z0-9]{64}$/D', $state), 419);
        $key = hash('sha256', $state);
        $flow = $request->session()->pull('google.pending.'.$key);
        abort_unless(is_array($flow), 419);
        $portal = Portal::from($flow['binding']['portal']);
        $link = $flow['purpose'] === 'link';
        $return = $portal->routeName($link ? 'security' : 'login');
        $failure = 'Google sign-in could not be completed. Sign in with your password and check Account security.';

        if ($flow['expires'] <= now()->timestamp || ! GoogleIdentity::enabled()
            || $flow['binding'] !== SecurityChange::binding($request, $portal)
            || $link !== (bool) $request->user() || $request->session()->has('mfa.pending')
            || ! Cache::add('google.used.'.$key, true, 300)) {
            return redirect()->route($return)->with('error', 'This Google request expired. Please start again.');
        }
        if ($cancelled || ! is_string($code) || $code === '' || strlen($code) > 4096) {
            return redirect()->route($return)->with('error', 'Google authorization was cancelled or incomplete.');
        }

        $ip = (string) $request->ip();
        if ($portal === Portal::Admin && ! $this->ips->isAllowedForAdmin($ip)) {
            return redirect()->route($return)->with('error', $failure);
        }
        if ($link && (! $this->sessions->authenticatedUser($request, $portal)?->hasRole($portal->roles())
            || $request->user()->google_subject_hash)) {
            return redirect()->route($return)->with('error', $failure);
        }

        try {
            $subject = $this->google->exchange($code, Crypt::decryptString($flow['verifier']), $flow['nonce']);
        } catch (Throwable) {
            // Provider exceptions may contain credentials or response bodies.
            AuthAudit::failedSignIn($portal);

            return redirect()->route($return)->with('error', $failure);
        }

        if ($link) {
            try {
                $this->changes->apply($request, $portal, 'Google sign-in was linked to your account.', function (User $user) use ($subject) {
                    abort_if($user->google_subject_hash || ($user->requiresMultiFactor() && ! $this->mfa->hasEnrollment($user)), 403);
                    $user->google_subject_hash = $subject;
                });
            } catch (UniqueConstraintViolationException) {
                return redirect()->route($return)->with('error', 'This Google account cannot be linked.');
            }

            return redirect()->route($return)->with('success', 'Google sign-in is connected.');
        }

        $user = User::where('google_subject_hash', $subject)->first();
        if (! $user?->isActive() || ! $user->hasRole($portal->roles())
            || ! $this->ips->isAllowedLoginIpForUser($user, $ip)
            || ($user->requiresMultiFactor() && ! $this->mfa->hasEnrollment($user))) {
            AuthAudit::failedSignIn($portal);

            return redirect()->route($return)->with('error', $failure);
        }

        return $signIn->begin($request, $user, $portal, google: true);
    }
}

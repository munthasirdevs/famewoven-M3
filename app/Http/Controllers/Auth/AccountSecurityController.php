<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Services\PortalSession;
use App\Services\PortalSessionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountSecurityController extends Controller
{
    public function __construct(
        private readonly PortalSession $sessions,
        private readonly PortalSessionRegistry $registry,
    ) {}

    public function show(Request $request): View
    {
        return view('portals.security', [
            'portal' => Portal::forRequest($request),
            'records' => $this->registry->active($request->user(), now()->timestamp),
            'currentSessionId' => $this->sessions->recordId($request),
            'googleAvailable' => \App\Services\GoogleIdentity::enabled(),
            'hasApp' => app(\App\Services\MultiFactorSession::class)->hasAuthenticator($request->user()),
            'passkeys' => $request->user()->securityMethods()->where('type', 'passkey')
                ->whereNotNull('verified_at')->whereNull('revoked_at')->whereNotNull('credential_record')
                ->get(['id', 'verified_at']),
        ]);
    }

    public function revoke(Request $request, string $sessionRecord): RedirectResponse
    {
        $sessionRecord = strtolower($sessionRecord);
        abort_if($sessionRecord === $this->sessions->recordId($request), 404);
        abort_unless($this->registry->revoke($request->user(), $sessionRecord, now()->timestamp), 404);

        return redirect()->route(Portal::forRequest($request)->routeName('security'))
            ->with('success', 'The session was ended.');
    }

    public function revokeAll(Request $request): RedirectResponse
    {
        $this->registry->revokeAll($request->user());
        $this->sessions->end($request);

        return redirect()->route(Portal::forRequest($request)->routeName('login'))
            ->with('success', 'All sessions ended. Sign in again to continue.');
    }
}

<?php

namespace App\Http\Middleware;

use App\Enums\Portal;
use App\Models\LoginAttempt;
use App\Services\IpSecurityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceIpSecurity
{
    public function __construct(
        private readonly IpSecurityService $ipSecurity
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $ip = trim((string) ($request->ip() ?: '0.0.0.0'));
        $blockReason = $this->ipSecurity->isBlockedIp($ip);

        if ($blockReason !== null) {
            if ($this->isLoginSubmission($request)) {
                $this->ipSecurity->recordAttempt(
                    $request,
                    Portal::forRequest($request),
                    (string) $request->input('email', ''),
                    LoginAttempt::STATUS_BLOCKED,
                    failureReason: 'ip_blocked'
                );
            }

            return $this->deny($request, 'Access from your IP address has been restricted.');
        }

        if ($this->isAdminPath($request) && ! $this->ipSecurity->isAllowedForAdmin($ip)) {
            if ($this->isLoginSubmission($request)) {
                $this->ipSecurity->recordAttempt(
                    $request,
                    Portal::Admin,
                    (string) $request->input('email', ''),
                    LoginAttempt::STATUS_BLOCKED,
                    failureReason: 'admin_ip_allowlist'
                );
            }

            return $this->deny($request, 'Admin access is restricted to allowlisted IP addresses.');
        }

        return $next($request);
    }

    private function isAdminPath(Request $request): bool
    {
        $path = trim($request->path(), '/');

        return $path === 'admin' || str_starts_with($path, 'admin/');
    }

    private function isLoginSubmission(Request $request): bool
    {
        if (! $request->isMethod('POST')) {
            return false;
        }

        $path = trim($request->path(), '/');

        return in_array($path, ['admin/login', 'client/login', 'partner/login', 'influencer/login'], true);
    }

    private function deny(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403, ['Cache-Control' => 'no-store, private']);
        }

        return response($message, 403, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}

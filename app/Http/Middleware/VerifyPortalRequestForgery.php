<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\TokenMismatchException;

class VerifyPortalRequestForgery extends PreventRequestForgery
{
    protected function hasValidOrigin($request): bool
    {
        $fetchSites = $request->headers->all('Sec-Fetch-Site');

        if ($request->headers->has('Sec-Fetch-Site') && (
            count($fetchSites) !== 1
            || ! is_string($fetchSites[0])
            || ! in_array(strtolower(trim($fetchSites[0])), ['same-origin', 'same-site', 'none'], true)
        )) {
            throw new TokenMismatchException('CSRF token mismatch.');
        }

        $approvedOrigins = $this->approvedOrigins();

        foreach (['Origin', 'Referer'] as $header) {
            if (! $request->headers->has($header)) {
                continue;
            }

            $values = $request->headers->all($header);

            if (count($values) !== 1 || ! is_string($values[0]) || str_contains($values[0], '#')) {
                throw new TokenMismatchException('CSRF token mismatch.');
            }

            $origin = $this->normalizeOrigin($values[0], $header === 'Origin');

            if ($origin === null || ! in_array($origin, $approvedOrigins, true)) {
                throw new TokenMismatchException('CSRF token mismatch.');
            }
        }

        // Returning false makes Laravel verify the session token for every write.
        return false;
    }

    /** @return list<string> */
    private function approvedOrigins(): array
    {
        $configured = array_values(array_filter(array_map($this->normalizeOrigin(...), [
            config('app.url'),
            ...(array) config('app.trusted_origins', []),
        ])));

        if (! $this->app->isLocal()) {
            return $configured;
        }

        $loopbacks = ['localhost', '127.0.0.1', '[::1]'];
        $expanded = $configured;

        foreach ($configured as $origin) {
            $host = parse_url($origin, PHP_URL_HOST);
            $scheme = parse_url($origin, PHP_URL_SCHEME);
            $port = parse_url($origin, PHP_URL_PORT);

            if (is_string($host) && in_array($host, $loopbacks, true) && is_string($scheme) && is_int($port)) {
                foreach ($loopbacks as $alias) {
                    $expanded[] = "{$scheme}://{$alias}:{$port}";
                    $expanded[] = "http://{$alias}:80";
                    $expanded[] = "https://{$alias}:443";
                }
            }
        }

        return array_values(array_unique($expanded));
    }

    private function normalizeOrigin(mixed $url, bool $originOnly = false): ?string
    {
        if (
            ! is_string($url)
            || str_contains($url, '\\')
            || preg_match('/[\x00-\x20\x7f]|\s/u', $url) !== 0
            || preg_match('~\A(https?)://(\[[a-f0-9:.]+\]|[a-z0-9.-]+)(?::([0-9]{1,5}))?([/?#].*)?\z~i', $url, $parts, PREG_UNMATCHED_AS_NULL) !== 1
            || ($originOnly && $parts[4] !== null)
            || preg_match('/%(?![a-f0-9]{2})/i', $url) !== 0
        ) {
            return null;
        }

        $scheme = strtolower($parts[1]);
        $host = strtolower($parts[2]);
        $port = $parts[3] === null ? ($scheme === 'https' ? 443 : 80) : (int) $parts[3];

        if ($port < 1 || $port > 65535) {
            return null;
        }

        if (str_starts_with($host, '[')) {
            $packedHost = inet_pton(substr($host, 1, -1));

            if ($packedHost === false || strlen($packedHost) !== 16) {
                return null;
            }

            $host = '['.inet_ntop($packedHost).']';
        } elseif (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return null;
        }

        return $scheme.'://'.$host.':'.$port;
    }
}

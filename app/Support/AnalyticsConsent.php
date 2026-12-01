<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie as Cookies;
use Symfony\Component\HttpFoundation\Cookie;

class AnalyticsConsent
{
    public const ANALYTICS = 'analytics';

    public const ESSENTIAL = 'essential';

    public const CHOICES = [self::ANALYTICS, self::ESSENTIAL];

    public const COOKIE_NAME = 'famewoven_analytics_preference';

    public const VISITOR_COOKIE = 'famewoven_vid';

    private const VERSION = '1';

    private const LIFETIME_MINUTES = 60 * 24 * 365;

    public static function policyVersion(): string
    {
        return self::VERSION;
    }

    public static function choice(Request $request): ?string
    {
        $value = $request->cookie(self::COOKIE_NAME);
        if (! is_string($value)) {
            return null;
        }

        $parts = explode(':', $value);
        if (count($parts) !== 3) {
            return null;
        }

        [$version, $choice, $timestamp] = $parts;
        if ($version !== self::VERSION || ! in_array($choice, self::CHOICES, true) || ! ctype_digit($timestamp)) {
            return null;
        }

        $issuedAt = (int) $timestamp;
        $now = now()->timestamp;
        if ($issuedAt <= 0 || $issuedAt > $now || $now - $issuedAt >= self::LIFETIME_MINUTES * 60) {
            return null;
        }

        return $choice;
    }

    public static function signalsBlock(Request $request): bool
    {
        return in_array('1', $request->headers->all('DNT'), true)
            || in_array('1', $request->headers->all('Sec-GPC'), true);
    }

    public static function issue(Request $request, string $choice): Cookie
    {
        return Cookies::make(
            self::COOKIE_NAME,
            implode(':', [self::VERSION, $choice, now()->timestamp]),
            self::LIFETIME_MINUTES,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'Lax',
        )->withDomain(null);
    }

    public static function expireVisitor(Request $request): Cookie
    {
        return Cookies::forget(self::VISITOR_COOKIE, '/')->withSecure($request->isSecure());
    }
}

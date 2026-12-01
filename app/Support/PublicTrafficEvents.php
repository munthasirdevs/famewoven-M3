<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicTrafficEvents
{
    public const SITE_ID = 'famewoven';

    public const INQUIRY_ACCEPTED = 'traffic.public_inquiry_accepted';

    public const EVENT_TYPES = ['page_view', 'inquiry_submitted', 'creator_application_submitted'];

    public const CONVERSION_TYPES = ['inquiry_submitted', 'creator_application_submitted'];

    private const PUBLIC_PAGES = [
        'home' => '/',
        'about' => '/about',
        'contact' => '/contact',
        'creators' => '/creators',
        'services.index' => '/services',
        'work.index' => '/work',
        'work.case-study' => '/work/case-study',
        'insights' => '/insights',
    ];

    private const SERVICE_PAGES = [
        'creator-seeding',
        'custom-x-campaigns',
        'founder-ceo-campaigns',
        'influencer-outreach',
        'launch-campaigns',
        'long-term-creator-partnerships',
        'multi-creator-campaigns',
        'organic-amplification',
        'performance-campaigns',
        'product-promotion',
        'quote-reposts',
        'sponsored-x-posts',
        'trend-narrative-campaigns',
        'x-threads',
    ];

    private const PUBLIC_INQUIRIES = [
        'contact.store' => ['path' => '/contact', 'type' => 'inquiry_submitted'],
        'creators.store' => ['path' => '/creators', 'type' => 'creator_application_submitted'],
    ];

    /** @return array{path: string, type: string}|null */
    public static function forRequest(Request $request): ?array
    {
        $route = $request->route();
        $name = $route?->getName();
        if ($request->isMethod('POST')) {
            return self::PUBLIC_INQUIRIES[$name] ?? null;
        }
        if (! $request->isMethod('GET')) {
            return null;
        }
        if ($name === 'services.show') {
            $slug = $route->parameter('slug');

            return in_array($slug, self::SERVICE_PAGES, true) ? ['path' => '/services/'.$slug, 'type' => 'page_view'] : null;
        }
        $path = self::PUBLIC_PAGES[$name] ?? null;

        return $path !== null ? ['path' => $path, 'type' => 'page_view'] : null;
    }

    public static function acceptsResponse(Request $request, Response $response, string $eventType): bool
    {
        $contentType = strtolower(trim(explode(';', $response->headers->get('Content-Type', ''), 2)[0]));
        if ($eventType === 'page_view') {
            return $response->isSuccessful() && $contentType === 'text/html';
        }

        return $request->attributes->get(self::INQUIRY_ACCEPTED) === true
            && (($response->isSuccessful() && $contentType === 'application/json')
                || in_array($response->getStatusCode(), [302, 303], true));
    }

    public static function isKnownPublicPath(string $path): bool
    {
        if (in_array($path, self::PUBLIC_PAGES, true)) {
            return true;
        }

        if (str_starts_with($path, '/services/')) {
            $slug = substr($path, strlen('/services/'));

            return in_array($slug, self::SERVICE_PAGES, true);
        }

        return false;
    }
}

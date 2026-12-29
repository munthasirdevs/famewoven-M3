<?php

namespace App\Support;

use Illuminate\Http\Request;

final class PublicSeo
{
    public const ORIGIN = 'https://famewoven.com';

    public const IMAGE = self::ORIGIN.'/images/namelogo.png';

    private const PAGES = [
        'home' => 'Home',
        'services.index' => 'Services',
        'work.index' => 'Work',
        'work.case-study' => 'HeyGen campaign breakdown',
        'insights' => 'Insights',
        'creators' => 'Collaboration',
        'about' => 'About',
        'contact' => 'Contact',
        'legal.privacy' => 'Privacy Policy',
        'legal.terms' => 'Terms of Service',
    ];

    private const COLLECTIONS = [
        'services.show' => 'service_catalog',
        'work.show' => 'case_studies',
        'insights.show' => 'insights',
    ];

    public static function url(string $name, array $parameters = []): string
    {
        return self::ORIGIN.'/'.ltrim(route($name, $parameters, false), '/');
    }

    public static function canonical(Request $request): ?string
    {
        $name = $request->route()?->getName();
        if (isset(self::PAGES[$name])) {
            return self::url($name);
        }

        $slug = $request->route('slug');
        if (isset(self::COLLECTIONS[$name]) && isset(config(self::COLLECTIONS[$name])[$slug])) {
            return self::url($name, ['slug' => $slug]);
        }

        return null;
    }

    /** @return list<string> */
    public static function sitemapUrls(): array
    {
        $urls = [];
        foreach (self::PAGES as $name => $label) {
            if (PageAccess::state($name) === 'live') {
                $urls[] = self::url($name);
            }
        }
        foreach (self::COLLECTIONS as $name => $catalog) {
            if (PageAccess::state($name) !== 'live') {
                continue;
            }
            foreach (array_keys(config($catalog)) as $slug) {
                $urls[] = self::url($name, ['slug' => $slug]);
            }
        }

        return $urls;
    }

    /** @return list<array<string, mixed>> */
    public static function pageNodes(Request $request, string $url, string $title, string $description): array
    {
        $name = $request->route()->getName();
        $slug = $request->route('slug');
        $organization = ['@id' => self::ORIGIN.'/#organization'];
        $website = self::ORIGIN.'/#website';
        $nodes = [[
            '@type' => 'WebSite',
            '@id' => $website,
            'url' => self::ORIGIN.'/',
            'name' => 'Famewoven',
            'publisher' => $organization,
            'inLanguage' => 'en-US',
        ]];

        $page = [
            '@type' => match ($name) {
                'about' => 'AboutPage',
                'contact' => 'ContactPage',
                'creators', 'work.index', 'services.index', 'insights' => 'CollectionPage',
                default => 'WebPage',
            },
            '@id' => $url.'#webpage',
            'url' => $url,
            'name' => $title,
            'description' => $description,
            'inLanguage' => 'en-US',
            'isPartOf' => ['@id' => $website],
            'about' => $organization,
        ];

        $label = self::PAGES[$name] ?? null;
        if ($name === 'services.show') {
            $label = config('service_catalog')[$slug];
            $page['about'] = ['@id' => $url.'#service'];
            $nodes[] = [
                '@type' => 'Service',
                '@id' => $url.'#service',
                'name' => $label,
                'url' => $url,
                'description' => $description,
                'serviceType' => 'Creator Marketing',
                'provider' => $organization,
                'areaServed' => 'Global',
                'audience' => ['@type' => 'Audience', 'audienceType' => 'AI, SaaS, and Technology Companies'],
            ];
        }

        if ($request->routeIs('work.case-study', 'work.show', 'insights.show')) {
            $headline = match ($name) {
                'work.case-study' => config('case_studies.heygen.headline'),
                'work.show' => config('case_studies')[$slug]['headline'],
                'insights.show' => config('insights')[$slug]['title'],
            };
            $label ??= $headline;
            $page['mainEntity'] = ['@id' => $url.'#article'];
            $nodes[] = [
                '@type' => 'Article',
                '@id' => $url.'#article',
                'headline' => $headline,
                'url' => $url,
                'description' => $description,
                'inLanguage' => 'en-US',
                'publisher' => $organization,
                'mainEntityOfPage' => ['@id' => $page['@id']],
            ];
        }

        if ($name !== 'home') {
            $parent = match ($name) {
                'services.show' => 'services.index',
                'work.show', 'work.case-study' => 'work.index',
                'insights.show' => 'insights',
                default => null,
            };
            $links = [self::url('home') => self::PAGES['home']];
            if ($parent) {
                $links[self::url($parent)] = self::PAGES[$parent];
            }
            $links[$url] = $label;
            $items = [];
            foreach ($links as $item => $text) {
                $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'name' => $text, 'item' => $item];
            }
            $page['breadcrumb'] = ['@id' => $url.'#breadcrumb'];
            $nodes[] = ['@type' => 'BreadcrumbList', '@id' => $url.'#breadcrumb', 'itemListElement' => $items];
        }

        $nodes[] = $page;

        return $nodes;
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class InfrastructureAndCrawlingTest extends TestCase
{
    /** @return list<string> */
    private function expectedPublicUrls(): array
    {
        $paths = ['/', '/services', '/work', '/work/case-study', '/insights', '/collaboration',
            '/about', '/contact', '/privacy', '/terms'];
        foreach (['services' => 'service_catalog', 'insights' => 'insights', 'work' => 'case_studies'] as $prefix => $catalog) {
            foreach (array_keys(config($catalog)) as $slug) {
                $paths[] = "/{$prefix}/{$slug}";
            }
        }

        return array_map(static fn (string $path): string => 'https://famewoven.com'.$path, $paths);
    }

    public function test_robots_txt_advertises_the_public_sitemap(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertStatus(200);
        $this->assertStringContainsString('text/plain', $response->headers->get('Content-Type') ?? '');

        $content = $response->getContent();

        $this->assertStringContainsString('User-agent: *', $content, 'robots.txt must specify User-agent: *');
        $this->assertStringContainsString('Allow: /', $content, 'robots.txt must allow public root crawling');
        $this->assertMatchesRegularExpression(
            '/Disallow:\s*\/admin/i',
            $content,
            'robots.txt must protect administrative paths with Disallow: /admin'
        );
        $this->assertStringContainsString('Sitemap: https://famewoven.com/sitemap.xml', $content);
    }

    public function test_sitemap_lists_only_canonical_indexable_pages(): void
    {
        $this->assertFileDoesNotExist(public_path('sitemap.xml'), 'A static sitemap would shadow the route.');
        $response = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringStartsWith('application/xml', $response->headers->get('Content-Type'));
        $xml = simplexml_load_string($response->getContent(), options: LIBXML_NONET);
        $this->assertNotFalse($xml);
        $this->assertSame('urlset', $xml->getName());
        $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $xml->getDocNamespaces()['']);
        $urls = [];
        foreach ($xml->url as $entry) {
            $urls[] = (string) $entry->loc;
        }
        $this->assertEqualsCanonicalizing($this->expectedPublicUrls(), $urls);
        $this->assertSame(array_unique($urls), $urls);

        foreach ($urls as $url) {
            $path = parse_url($url, PHP_URL_PATH);
            $response = $this->get('https://preview.example.test'.$path.'?utm_source=test')
                ->assertOk()->assertHeaderMissing('X-Robots-Tag')
                ->assertSee('<html lang="en"', false)
                ->assertSee('<link rel="canonical" href="'.$url.'">', false)
                ->assertSee('<meta property="og:url" content="'.$url.'">', false);
            $html = $response->getContent();
            $this->assertSame(1, substr_count($html, 'rel="canonical"'));
            $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches));
            $graph = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR)['@graph'];
            $this->assertStringNotContainsString('preview.example.test', $matches[1]);
            $page = collect($graph)->firstWhere('@id', $url.'#webpage');
            $this->assertSame($url, $page['url']);
            $this->assertSame('en-US', $page['inLanguage']);
            $this->assertSame('https://famewoven.com/#website', $page['isPartOf']['@id']);
        }
    }

    public function test_portal_and_error_pages_are_excluded_from_search(): void
    {
        foreach (['/admin/login', '/client/login', '/influencer/login', '/partner/signup', '/forgot-password'] as $path) {
            $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $this->get('/missing-example')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDontSee('rel="canonical"', false);
    }

    /**
     * Tier 2: Assert Google Search Console verification meta tag renders if and only if
     * a verification token is configured in services.google.site_verification.
     */
    public function test_google_search_console_meta_tag_renders_when_configured(): void
    {
        // Scenario A: Configured Token
        config(['services.google.site_verification' => 'test-gsc-token-famewoven-12345']);

        $response = $this->get('/');
        $response->assertStatus(200);

        $html = $response->getContent();
        $this->assertMatchesRegularExpression(
            '/<meta\b(?=[^>]*\bname=["\']google-site-verification["\'])(?=[^>]*\bcontent=["\']test-gsc-token-famewoven-12345["\'])[^>]*>/i',
            $html,
            'Google Search Console meta tag not found when services.google.site_verification is set.'
        );

        // Scenario B: Null / Unconfigured Token
        config(['services.google.site_verification' => null]);

        $responseUnset = $this->get('/');
        $responseUnset->assertStatus(200);

        $this->assertStringNotContainsString(
            'google-site-verification',
            $responseUnset->getContent(),
            'Google Search Console meta tag should not render when token is null.'
        );
    }

    /**
     * Tier 2 & 4: Assert HTTPS enforcement redirects insecure HTTP requests to HTTPS with 301
     * and sets Strict-Transport-Security header on secure requests when app.force_https is enabled.
     */
    public function test_https_enforcement_redirects_insecure_requests_when_enabled(): void
    {
        config(['app.force_https' => true]);

        // Insecure request to root
        $insecureResponse = $this->get('/');
        $this->assertSame(
            301,
            $insecureResponse->getStatusCode(),
            'Insecure request did not return 301 redirect when app.force_https is enabled.'
        );

        $location = $insecureResponse->headers->get('Location') ?? '';
        $this->assertStringStartsWith(
            'https://',
            $location,
            "Expected 301 redirect Location header to start with 'https://', got '{$location}'."
        );

        // Secure request (simulated with HTTPS=on)
        $secureResponse = $this->call('GET', 'https://famewoven.com/', [], [], [], [
            'HTTPS' => 'on',
        ]);

        $this->assertSame(200, $secureResponse->getStatusCode());
        $hstsHeader = $secureResponse->headers->get('Strict-Transport-Security');
        $this->assertNotNull(
            $hstsHeader,
            'Strict-Transport-Security header was not set on secure request with force_https enabled.'
        );
        $this->assertStringContainsString('max-age=31536000', $hstsHeader);
    }

    /**
     * Tier 2: Assert HTTPS enforcement does NOT break testing environment by default
     * (config('app.force_https') is false by default in testing).
     */
    public function test_https_enforcement_does_not_break_testing_environment_by_default(): void
    {
        // Assert testing default configuration
        $this->assertFalse(
            (bool) config('app.force_https', false),
            'app.force_https should default to false in the testing environment.'
        );

        // Standard test GET request must succeed with 200 without redirect
        $response = $this->get('/');
        $response->assertStatus(200);

        $aboutResponse = $this->get('/about');
        $aboutResponse->assertStatus(200);
    }

    /**
     * Tier 4: Full Crawler Emulation Scenario
     * Simulates a crawler inspecting robots.txt and public pages.
     */
    public function test_full_crawler_emulation_scenario(): void
    {
        // 1. Crawler fetches robots.txt
        $robotsResponse = $this->get('/robots.txt');
        $robotsResponse->assertStatus(200);
        $robotsBody = $robotsResponse->getContent();

        $this->assertStringContainsString('Sitemap: https://famewoven.com/sitemap.xml', $robotsBody);

        // Crawler accesses each known public URL and asserts indexing metadata.
        foreach ($this->expectedPublicUrls() as $url) {
            $pagePath = parse_url($url, PHP_URL_PATH) ?: '/';
            $page = $this->get($pagePath);

            $this->assertSame(200, $page->getStatusCode(), "Crawler encountered non-200 on {$pagePath}");

            // Verify crawler indexability (meta robots contains index, follow and not noindex)
            $pageHtml = $page->getContent();
            preg_match('/<meta\b(?=[^>]*\bname=["\']robots["\'])(?=[^>]*\bcontent=["\']([^"\']*)["\'])[^>]*>/is', $pageHtml, $robotsMeta);

            if (!empty($robotsMeta[1])) {
                $this->assertStringContainsString('index', $robotsMeta[1], "Page {$pagePath} should allow indexing.");
                $this->assertStringNotContainsString('noindex', $robotsMeta[1], "Public page {$pagePath} should not have noindex directive.");
            }
        }
    }
}

<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackVisitorTraffic;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_footer_links_to_three_separate_policy_pages(): void
    {
        $this->withoutMiddleware(TrackVisitorTraffic::class);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.route('legal.cookies').'"', false)
            ->assertSee('href="'.route('legal.privacy').'"', false)
            ->assertSee('href="'.route('legal.terms').'"', false)
            ->assertDontSee('Sitemap');

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('<loc>https://famewoven.com/privacy</loc>', false)
            ->assertSee('<loc>https://famewoven.com/terms</loc>', false)
            ->assertDontSee('/cookie-preferences');
    }

    public function test_policy_pages_render_their_own_content(): void
    {
        $this->withoutMiddleware(TrackVisitorTraffic::class);

        $this->get(route('legal.cookies'))
            ->assertOk()
            ->assertSee('name="robots" content="noindex, follow"', false)
            ->assertSee('<h1>Cookie Preferences</h1>', false)
            ->assertSee('id="cookie-page-save"', false)
            ->assertSee('id="cookie-page-erase"', false);

        $this->get(route('legal.privacy'))
            ->assertOk()
            ->assertSee('<h1>Privacy Policy</h1>', false)
            ->assertSeeText('Retention and requests');

        $this->get(route('legal.terms'))
            ->assertOk()
            ->assertSee('<h1>Terms of Service</h1>', false)
            ->assertSeeText('Accounting responsibilities.');
    }
}

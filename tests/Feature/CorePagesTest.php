<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorePagesTest extends TestCase
{
    public function test_home_page_is_successful(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee('Famewoven', false);
        $response->assertSee('Where Influence Is Woven', false);
    }

    public function test_about_page_is_successful(): void
    {
        $response = $this->get('/about');
        $response->assertStatus(200);
        $response->assertSee('Creator partnerships,', false);
        $response->assertSee('built for measurable growth.', false);
        $response->assertSee('Munthasir Rahman', false);
    }

    public function test_only_home_and_contact_show_the_intro_and_the_home_inquiry_uses_the_existing_endpoint(): void
    {
        $home = $this->get('/')->assertOk()->assertSee('id="site-loader"', false)
            ->assertSee('data-woven-ribbon="intro"', false)->assertDontSee('site-loader__bar')
            ->assertSeeInOrder(['id="final-cta"', 'id="launch-inquiry"', 'id="strategy-call-form"', 'class="fw-foot-banner"'], false)
            ->assertSee('action="'.route('contact.store').'"', false);
        foreach (\App\Http\Requests\StrategyInquiryRequest::BUDGETS as $budget) {
            $home->assertSee('value="'.$budget.'"', false);
        }

        $this->get('/contact')->assertOk()->assertSee('id="site-loader"', false);
        foreach (['/about', '/collaboration', '/work', '/cookie-preferences'] as $path) {
            $this->get($path)->assertOk()->assertDontSee('id="site-loader"', false);
        }
        $this->get('/about')->assertSee('data-woven-ribbon="timeline"', false)
            ->assertSeeInOrder(['Dhaka', '500+', 'HeyGen', 'Higgsfield', 'ImagineArt', 'Flot.ai', '30+', '18.4M+'], false);
    }

    public function test_404_page_is_rendered_for_unknown_routes(): void
    {
        $response = $this->get('/this-route-does-not-exist');
        $response->assertStatus(404);
        $response->assertSee("This page didn't get woven in", false);
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaunchPlannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_order_and_destinations(): void
    {
        $this->get('/')->assertOk()
            ->assertSeeInOrder(['Plan your AI launch', 'See our work', 'trust-marquee-track', 'Organic impressions',
                'Inside the launches', 'launch-planner', 'The Weave System', 'Map', 'Match', 'Make', 'Measure', 'What’s your stage?', 'Are you an influencer?',
                'From our clients', 'Zayven Knox', 'Dhaka, Bangladesh', 'For brands', 'For creators', 'footer-newsletter-form'], false)
            ->assertSee(route('portal.influencer.login'), false)
            ->assertSee(route('work.show', 'heygen'), false)
            ->assertDontSee('<canvas', false)->assertDontSee('brand-video')->assertDontSee('famewoven.mp4')
            ->assertDontSee('Rigorous Quality')->assertDontSee('Industry Flaw');
        $this->get(route('portal.influencer.login'))->assertOk()->assertSee(route('portal.influencer.signup'), false);
    }

    public function test_launch_details_are_rebuilt_from_the_rates_and_can_be_edited(): void
    {
        $this->get('/contact?format=demo&plan=monthly&creators=5&timeline=priority&total=1')
            ->assertOk()->assertSee('name="service" value="launch-campaigns"', false)
            ->assertSee('value="new-launch" selected', false)
            ->assertSee('value="$2K to $5K" selected', false)
            ->assertSee('5 creators and priority delivery')->assertSee('$4,050 per month');
        $this->get('/contact?format=ready&plan=once&creators=1&timeline=standard')
            ->assertOk()->assertSee('1 creator and standard delivery')->assertSee('$500.');
        foreach (['creators=77', 'creators[]=1', 'plan=bad', 'timeline=tomorrow', 'format[]=demo'] as $invalid) {
            $this->get('/contact?format=ready&plan=once&creators=1&timeline=standard&'.$invalid)
                ->assertOk()->assertDontSee('Please quote');
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPagesAndLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_insights_and_case_study_pages_render(): void
    {
        $insights = $this->get(route('insights'))->assertOk();
        foreach (config('insights', []) as $slug => $article) {
            $url = route('insights.show', $slug);
            $insights->assertSee($url, false);
            $this->get($url)
                ->assertOk()
                ->assertSee($article['title']);
        }
        $this->get('/insights/non-existent-article')->assertNotFound();

        $work = $this->get(route('work.index'))->assertOk();
        foreach (config('case_studies', []) as $slug => $study) {
            $url = route('work.show', $slug);
            $work->assertSee($url, false);
            $this->get($url)
                ->assertOk()
                ->assertSee($study['company'])
                ->assertSee($study['headline']);
        }
        $this->get('/work/non-existent-study')->assertNotFound();
    }

    public function test_public_metadata_uses_the_team_config_and_excludes_disputed_heygen_financial_claims(): void
    {
        $founder = collect(config('site.leadership'))->firstWhere('role', 'Founder');
        $paths = ['/', '/about', '/work', '/work/case-study', '/work/heygen', '/insights'];
        foreach (array_keys(config('service_catalog')) as $service) {
            $paths[] = '/services/'.$service;
        }
        foreach (array_keys(config('insights')) as $article) {
            $paths[] = '/insights/'.$article;
        }
        foreach ($paths as $path) {
            $page = $this->get($path)->assertOk()->assertDontSee('4.6x')->assertDontSee('3.84M');
            $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $page->getContent(), $schema));
            $graph = json_decode($schema[1], true, 512, JSON_THROW_ON_ERROR)['@graph'];
            $organization = collect($graph)->firstWhere('@type', 'Organization');
            $this->assertSame($founder['name'], $organization['founder']['name'], $path);
        }
    }

    public function test_admin_system_log_routes_and_presence_settings_do_not_error(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $temporaryLog = $this->useTemporaryLog();
        file_put_contents($temporaryLog, 'Local log fixture');

        $this->get(route('admin.work.presence.settings'))->assertOk();
        $this->get(route('admin.logs.system'))->assertOk();

        // Download and clear should not throw 500 MethodNotFound
        $download = $this->from(route('admin.logs.system'))->get(route('admin.logs.system.download'));
        $download->assertOk()->assertDownload();
        $this->assertSame('Local log fixture', file_get_contents($download->getFile()->getPathname()));

        $this->from(route('admin.logs.system'))
            ->post(route('admin.logs.system.clear'))
            ->assertRedirect(route('admin.logs.system'));
        $this->assertSame('', file_get_contents($temporaryLog));
    }
}

<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use App\Models\Workspace;
use DOMDocument;
use DOMXPath;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InvoiceTemplateTest extends TestCase
{
    use RefreshDatabase;

    private const MONEY = ['subtotal' => '25,000.00', 'discount' => '2,500.00', 'tax' => '1,125.00', 'total' => '23,625.00'];

    public function test_gallery_offers_one_design_and_preserves_legacy_template_previews(): void
    {
        $this->actingAsWithMfa($this->owner());
        $gallery = $this->get(route('admin.invoice-templates.index'))->assertOk();
        $this->assertPrivateNoStore($gallery);
        $xpath = $this->document($gallery);
        $this->assertCount(1, $xpath->query('//*[@data-invoice-template-gallery]'));
        $this->assertCount(1, $xpath->query('//*[@data-invoice-template-gallery]//*[@data-invoice-template]'));
        $this->assertCount(1, $xpath->query('//*[@data-invoice-template-gallery]//*[@data-invoice-template="standard"]'));

        $options = [
            'standard' => ['roomy', 'project_reference'],
            'detailed' => ['standard', 'service_period'],
            'compact' => ['compact', 'notes'],
        ];
        $previews = [];
        foreach ($options as $layout => [$spacing, $optional]) {
            $link = '//*[@data-invoice-template="'.$layout.'"]//a[@href="'.route('admin.invoice-templates.edit', $layout).'"]';
            $this->assertCount($layout === 'standard' ? 1 : 0, $xpath->query($link));

            $edit = $this->get(route('admin.invoice-templates.edit', $layout))->assertOk();
            $action = $this->attribute($edit, '//form[@data-invoice-template-edit and @method="POST"]/@action');
            $this->assertSame(route('admin.invoice-templates.preview.store', $layout), $action);
            $settings = array_replace($this->settings($layout), ['spacing' => $spacing, 'optional_fields' => [$optional]]);
            $stored = $this->post($action, ['settings' => $settings, 'base_revision' => 0])->assertStatus(303);
            $previews[$layout] = $stored->headers->get('Location');
            $page = $this->get($previews[$layout])->assertOk();
            $this->assertPrivateNoStore($page);
            $page->assertSee($settings['terms'])->assertDontSee($settings['terms'], false);
            $page->assertSeeText($settings['labels']['title'])->assertSeeText($settings['labels']['lines'])->assertSeeText($settings['labels']['terms']);

            $sample = '//*[@data-invoice-template-sample and @data-invoice-layout="'.$layout.'" and @data-invoice-spacing="'.$spacing.'"]';
            $preview = $this->document($page);
            $this->assertCount(1, $preview->query($sample));
            foreach (['seller', 'customer', 'number', 'issue_date', 'due_date', 'currency', 'line_items', 'terms'] as $field) {
                $this->assertCount(1, $preview->query($sample.'//*[@data-invoice-required="'.$field.'" and normalize-space(.)]'), $field);
            }
            $this->assertCount(1, $preview->query($sample.'//*[@data-invoice-optional]'));
            $this->assertCount(1, $preview->query($sample.'//*[@data-invoice-optional="'.$optional.'"]'));
            $this->assertSampleMoney($page, $sample);
        }
        $this->get($previews['standard'])->assertOk()->assertSeeText('standard invoice');
        $this->assertDatabaseCount('invoice_template_revisions', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_publishing_requires_a_viewed_preview_and_never_rewrites_a_revision(): void
    {
        Notification::fake();
        Mail::fake();
        Queue::fake();
        $owner = $this->owner();
        $this->actingAsWithMfa($owner);
        $layout = 'standard';
        $this->post(route('admin.invoice-templates.publish', [$layout, Str::uuid()->toString()]))->assertNotFound();

        $settings = $this->settings('First published');
        $unviewed = $this->prepare($layout, $settings, 0);
        $unviewedPublish = route('admin.invoice-templates.publish', [$layout, basename(parse_url($unviewed, PHP_URL_PATH))]);
        $this->call('HEAD', $unviewed)->assertNoContent(200);
        $this->post($unviewedPublish)->assertStatus(409);
        $this->assertDatabaseCount('invoice_template_revisions', 0);

        $preview = $this->prepare($layout, $settings, 0);
        $this->get($unviewed)->assertNotFound();
        $firstView = $this->get($preview)->assertOk();
        $firstAction = $this->attribute($firstView, '//form[@data-invoice-template-publish and @method="POST"]/@action');
        $this->assertSame(route('admin.invoice-templates.publish', [$layout, basename(parse_url($preview, PHP_URL_PATH))]), $firstAction);
        $firstRevision = route('admin.invoice-templates.revisions.show', [$layout, 1]);
        $this->postJson($firstAction, ['settings' => ['labels' => ['title' => 'Unreviewed submitted edit'], 'total' => '0.01']])
            ->assertUnprocessable()->assertJsonValidationErrors('settings');
        $this->assertDatabaseCount('invoice_template_revisions', 0);
        $this->post($firstAction)->assertStatus(303)->assertRedirect($firstRevision);
        $this->assertDatabaseHas('invoice_template_revisions', [
            'workspace_id' => Workspace::defaultId(), 'layout' => $layout, 'layout_version' => 1, 'revision' => 1, 'created_by' => $owner->id,
        ]);
        $snapshot = DB::table('invoice_template_revisions')->where('workspace_id', Workspace::defaultId())->where('revision', 1)->value('settings');
        $this->assertEquals($settings, json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR));

        $nextSettings = array_replace($this->settings('Second published'), ['spacing' => 'compact']);
        $nextPreview = $this->get($this->prepare($layout, $nextSettings, 1))->assertOk();
        $nextAction = $this->attribute($nextPreview, '//form[@data-invoice-template-publish]/@action');
        $secondRevision = route('admin.invoice-templates.revisions.show', [$layout, 2]);
        $this->post($nextAction)->assertStatus(303)->assertRedirect($secondRevision);
        $this->post($firstAction)->assertStatus(303)->assertRedirect($firstRevision);
        $this->assertDatabaseCount('invoice_template_revisions', 2);
        $this->assertSame(2, DB::table('activity_logs')->where('event', 'invoice_template.published')->count());
        $this->assertSame($snapshot, DB::table('invoice_template_revisions')->where('workspace_id', Workspace::defaultId())->where('revision', 1)->value('settings'));

        $this->get(route('admin.invoice-templates.index'))->assertOk()->assertSee($firstRevision)->assertSee($secondRevision);
        $first = $this->get($firstRevision)->assertOk()->assertSeeText('First published invoice')->assertDontSee('Second published invoice');
        $second = $this->get($secondRevision)->assertOk()->assertSeeText('Second published invoice')->assertDontSee('Unreviewed submitted edit');
        $this->assertSampleMoney($first, '//*[@data-invoice-template-sample]');
        $this->assertSampleMoney($second, '//*[@data-invoice-template-sample]');
        foreach (['invoices', 'invoice_items', 'invoice_payments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_other_sessions_cannot_use_a_preview_and_a_later_publication_rejects_it_as_stale(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
        $firstBrowser = $this->persistOwnerBrowser($this->owner());
        $secondBrowser = $this->persistOwnerBrowser($this->owner());
        $this->assertNotSame($firstBrowser, $secondBrowser);

        $this->useBrowser($firstBrowser);
        $firstPreview = $this->prepare('detailed', $this->settings('First reviewer'), 0);
        $firstAction = $this->attribute($this->get($firstPreview)->assertOk(), '//form[@data-invoice-template-publish]/@action');

        $this->useBrowser($secondBrowser);
        $this->get($firstPreview)->assertNotFound();
        $this->post($firstAction)->assertNotFound();
        $secondPreview = $this->prepare('detailed', $this->settings('Second reviewer'), 0);
        $secondAction = $this->attribute($this->get($secondPreview)->assertOk(), '//form[@data-invoice-template-publish]/@action');
        $revision = route('admin.invoice-templates.revisions.show', ['detailed', 1]);
        $this->post($secondAction)->assertStatus(303)->assertRedirect($revision);

        $this->useBrowser($firstBrowser);
        $conflict = $this->post($firstAction)->assertStatus(409)->assertViewHas('publicationConflict', true);
        $conflict->assertSeeText('First reviewer invoice')->assertDontSee('data-invoice-template-publish', false);
        $this->assertPrivateNoStore($conflict);
        $this->assertDatabaseCount('invoice_template_revisions', 1);
        $this->get($revision)->assertOk()->assertSeeText('Second reviewer invoice')->assertDontSee('First reviewer invoice');
    }

    public function test_template_routes_require_both_staff_grants_and_the_admin_portal(): void
    {
        $index = route('admin.invoice-templates.index');
        $preview = route('admin.invoice-templates.preview.store', 'standard');
        $payload = ['base_revision' => 0, 'settings' => $this->settings()];
        $this->get($index)->assertRedirect(route('admin.login'));

        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $mayEdit = false;
        Gate::define('access-finance', static fn (User $user): bool => $user->is($editor));
        Gate::define('edit-invoice-templates', static function (User $user) use ($editor, &$mayEdit): bool {
            return $user->is($editor) && $mayEdit;
        });
        $this->actingAsWithMfa($editor);
        $this->get(route('admin.invoices.index'))->assertOk();
        $this->get($index)->assertForbidden();
        $this->post($preview, $payload)->assertForbidden();

        $mayEdit = true;
        $this->get($index)->assertOk();
        $prepared = $this->prepare('standard', $this->settings(), 0);
        $publish = $this->attribute($this->get($prepared)->assertOk(), '//form[@data-invoice-template-publish]/@action');
        Gate::define('access-finance', static fn (): bool => false);
        $this->get($prepared)->assertForbidden();
        $this->post($publish)->assertForbidden();

        $hybrid = $this->owner();
        $hybrid->grantWorkspaceRole('client');
        $this->actingAsWithMfa($hybrid)->get($index)->assertOk();
        $this->actingAsInPortal($hybrid, Portal::Client);
        $this->get($index)->assertForbidden();
        $this->post($preview, $payload)->assertForbidden();
        $this->assertDatabaseCount('invoice_template_revisions', 0);
    }

    public function test_revisions_are_workspace_scoped_even_when_a_request_supplies_another_workspace(): void
    {
        $outside = Workspace::query()->create(['slug' => 'private-template-workspace', 'name' => 'Private template workspace']);
        $foreign = $this->settings('Hidden tenant design');
        DB::table('invoice_template_revisions')->insert([
            'workspace_id' => $outside->id, 'layout' => 'compact', 'revision' => 1, 'layout_version' => 1,
            'settings' => json_encode($foreign, JSON_THROW_ON_ERROR), 'preview_id' => Str::uuid()->toString(), 'created_at' => now(),
        ]);
        $this->actingAsWithMfa($this->owner());
        $this->get(route('admin.invoice-templates.index', ['workspace_id' => $outside->id]))->assertOk()->assertDontSee('Hidden tenant design');
        $this->get(route('admin.invoice-templates.revisions.show', ['compact', 1, 'workspace_id' => $outside->id]))
            ->assertNotFound()->assertDontSee('Hidden tenant design');
        $settings = $this->settings('Local template sample');
        $preview = $this->get($this->prepare('compact', $settings, 0))->assertOk()->assertDontSee('Hidden tenant design');
        $publish = $this->attribute($preview, '//form[@data-invoice-template-publish]/@action');
        $this->postJson($publish, ['workspace_id' => $outside->id])->assertUnprocessable()->assertJsonValidationErrors('settings');
        $this->post($publish)->assertStatus(303)->assertRedirect(route('admin.invoice-templates.revisions.show', ['compact', 1]));
        $this->assertDatabaseHas('invoice_template_revisions', ['workspace_id' => Workspace::defaultId(), 'layout' => 'compact', 'revision' => 1]);
        $this->assertDatabaseHas('invoice_template_revisions', ['workspace_id' => $outside->id, 'settings' => json_encode($foreign, JSON_THROW_ON_ERROR)]);
    }

    public function test_unknown_settings_and_required_field_removal_fail_validation(): void
    {
        $this->actingAsWithMfa($this->owner());
        $url = route('admin.invoice-templates.preview.store', 'standard');
        $cases = [
            [['labels' => ['title' => 'Ordinary title', 'lines' => 'Lines', 'terms' => 'Terms', 'total' => 'Hidden']], 'settings.labels'],
            [['optional_fields' => ['currency']], 'settings.optional_fields.0'],
            [['spacing' => '4rem'], 'settings.spacing'],
            [['terms' => ['unexpected' => 'text']], 'settings.terms'],
            [['total' => '0.00'], 'settings'],
        ];
        foreach ($cases as [$settings, $error]) {
            $this->postJson($url, ['base_revision' => 0, 'settings' => array_replace($this->settings(), $settings)])
                ->assertUnprocessable()->assertJsonValidationErrors($error);
        }
        $this->assertDatabaseCount('invoice_template_revisions', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_preview_and_publish_require_a_valid_csrf_token(): void
    {
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->actingAsWithMfa($this->owner());
        $endpoint = route('admin.invoice-templates.preview.store', 'standard');
        $payload = ['base_revision' => 0, 'settings' => $this->settings()];
        $this->post($endpoint, $payload)->assertStatus(419);
        $response = $this->post($endpoint, $payload + ['_token' => session()->token()])->assertStatus(303);
        $prepared = $this->get($response->headers->get('Location'))->assertOk();
        $publish = $this->attribute($prepared, '//form[@data-invoice-template-publish]/@action');
        $this->post($publish)->assertStatus(419);
        $this->assertDatabaseCount('invoice_template_revisions', 0);
        $this->post($publish, ['_token' => session()->token()])->assertStatus(303);
        $this->assertDatabaseCount('invoice_template_revisions', 1);
    }

    private function settings(string $label = 'Example'): array
    {
        return [
            'labels' => ['title' => $label.' invoice', 'lines' => 'Sample services', 'terms' => 'Terms for review'],
            'spacing' => 'standard', 'terms' => 'Review <em>example wording</em> & confirm billing dates.',
            'optional_fields' => ['project_reference', 'service_period', 'notes'],
        ];
    }

    private function prepare(string $layout, array $settings, int $baseRevision): string
    {
        $response = $this->post(route('admin.invoice-templates.preview.store', $layout), ['base_revision' => $baseRevision, 'settings' => $settings])
            ->assertStatus(303);
        $url = $response->headers->get('Location');
        $preview = basename(parse_url($url, PHP_URL_PATH));
        $this->assertTrue(Str::isUuid($preview));
        $this->assertSame(route('admin.invoice-templates.preview.show', [$layout, $preview]), $url);

        return $url;
    }

    private function assertSampleMoney(TestResponse $page, string $sample): void
    {
        $data = $page->viewData('sample');
        $this->assertSame('BDT', $data['currency']);
        $this->assertSame('SAMPLE-001', $data['number']);
        $xpath = $this->document($page);
        foreach (self::MONEY as $field => $amount) {
            $this->assertSame($amount, $data[$field]);
            $node = $xpath->query($sample.'//*[@data-invoice-amount="'.$field.'"]');
            $this->assertCount(1, $node);
            $this->assertContains(trim($node->item(0)->textContent), [$amount, 'BDT '.$amount, $amount.' BDT']);
        }
    }

    private function owner(): User
    {
        return User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
    }

    private function persistOwnerBrowser(User $owner): string
    {
        $this->useBrowser()->actingAsWithMfa($owner);
        $this->app['auth']->guard('web')->login($owner);
        session()->save();
        $cookie = session()->getId();
        $this->assertDatabaseHas('sessions', ['id' => $cookie, 'user_id' => $owner->id]);

        return $cookie;
    }

    private function useBrowser(?string $cookie = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        session()->flush();
        session()->setId($cookie);

        return $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    }

    private function attribute(TestResponse $response, string $query): string
    {
        $values = $this->document($response)->query($query);
        $this->assertCount(1, $values);

        return $values->item(0)->nodeValue;
    }

    private function document(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function assertPrivateNoStore(TestResponse $response): void
    {
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }
}

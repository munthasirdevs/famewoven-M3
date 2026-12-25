<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\User;
use App\Models\Workspace;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InvoiceDraftPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_link_displays_the_current_saved_draft_and_published_design_without_side_effects(): void
    {
        Mail::fake();
        Notification::fake();
        Queue::fake();
        $this->actingAsWithMfa($this->owner());
        $draft = $this->createDraft();
        $url = route('admin.invoice-drafts.preview', $draft);
        $firstLine = $this->line('Earlier saved line', '1', '30.00');
        $this->save($draft, 1, $this->draft('Earlier saved customer', [$firstLine]));
        $this->publish('Earlier published design', 0, 'standard', ['notes']);

        $editor = $this->html($this->get(route('admin.invoice-drafts.edit', $draft))->assertOk());
        $link = $editor->query('//a[@data-draft-preview-link]');
        $this->assertCount(1, $link);
        $this->assertSame($url, $link->item(0)->getAttribute('href'));
        $this->assertSame('_blank', $link->item(0)->getAttribute('target'));
        $this->assertStringContainsString('Preview saved draft', $link->item(0)->textContent);
        $before = $this->get($url)->assertOk()->assertSeeText('Earlier saved customer')->assertSeeText('Earlier published design');
        $this->assertCount(1, $this->html($before)->query('//*[@data-invoice-draft-preview and @data-draft-revision="2" and @data-template-revision="1"]'));

        $secondLine = $this->line('Latest delivery phase', '1.375000', '00019.250000');
        $thirdLine = $this->line('Latest planning phase', '0.250', '0.005');
        $latest = $this->draft('Current <em>example customer</em>', [$secondLine, $thirdLine]);
        $latest['terms'] = "First saved <strong>payment term</strong>\nSecond saved term";
        $this->save($draft, 2, $latest);
        $this->publish('Current published design', 1, 'compact', ['project_reference']);
        $foreign = Workspace::query()->create(['slug' => 'draft-preview-template-other', 'name' => 'Other template workspace']);
        DB::table('invoice_template_revisions')->insert([
            'workspace_id' => $foreign->id, 'layout' => 'detailed', 'revision' => 99, 'layout_version' => 1,
            'settings' => json_encode($this->settings('Foreign published design', 'roomy', []), JSON_THROW_ON_ERROR),
            'preview_id' => Str::uuid()->toString(), 'created_at' => now(),
        ]);
        $businessState = $this->businessState();

        $page = $this->get($url.'?revision=2&template_revision=1&currency=BDT&tax_rate=5')->assertOk();
        $this->assertPrivateNoStore($page);
        $page->assertSeeText('Draft')->assertSee($latest['customer_name'])->assertDontSee($latest['customer_name'], false)
            ->assertSeeText('Current published design')->assertSeeText('Review line items')->assertSeeText('Review payment terms')
            ->assertDontSee('Earlier saved customer')->assertDontSee('Earlier saved line')->assertDontSee('Earlier published design')
            ->assertDontSee('Foreign published design')->assertDontSee('SAMPLE-001')->assertDontSee('23,625.00')
            ->assertDontSee('Published default terms for the design.')->assertDontSee($latest['notes']);

        $html = $this->html($page);
        $scope = '//*[@data-invoice-draft-preview and @data-draft-revision="3" and @data-template-revision="2" and @data-portal-session-private]';
        $this->assertCount(1, $html->query($scope));
        $this->assertCount(1, $html->query('//*[@data-invoice-layout="detailed" and @data-invoice-spacing="compact"]'));
        $this->assertCount(1, $html->query($scope.'//*[@data-draft-preview-optional="project_reference"]'));
        $this->assertCount(0, $html->query($scope.'//*[@data-draft-preview-optional="notes"]'));
        $this->assertCount(0, $html->query($scope.'//form'));
        $this->assertSame($latest['terms'], trim($html->evaluate('string('.$scope.'//*[@data-draft-preview-terms])')));
        $this->assertCount(0, $html->query($scope.'//*[@data-draft-preview-terms]//strong'));
        $rows = $html->query($scope.'//*[@data-draft-preview-line]');
        $this->assertCount(2, $rows);
        foreach ($latest['items'] as $index => $item) {
            $row = $rows->item($index);
            $this->assertStringContainsString($item['description'], $row->textContent);
            $this->assertSame($item['quantity'], trim($html->evaluate('string(.//*[@data-draft-preview-quantity])', $row)));
            $this->assertSame($item['unit_price'], trim($html->evaluate('string(.//*[@data-draft-preview-unit-price])', $row)));
        }
        $this->assertStringContainsString('Totals are unavailable until an invoice calculation policy is approved.',
            $html->evaluate('string('.$scope.'//*[@data-draft-preview-totals])'));

        $this->assertPrivateNoStore($this->call('HEAD', $url)->assertNoContent(200));
        $this->get($url)->assertOk()->assertSeeText('Current published design');
        $this->assertEquals($businessState, $this->businessState());
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_an_empty_draft_can_be_previewed_without_a_published_template_or_sample_totals(): void
    {
        $this->actingAsWithMfa($this->owner());
        $draft = $this->createDraft();
        $page = $this->get(route('admin.invoice-drafts.preview', $draft))->assertOk();
        $this->assertPrivateNoStore($page);
        $page->assertSeeText('Draft')->assertSeeText('Not entered')->assertDontSee('SAMPLE-001')->assertDontSee('25,000.00');
        $html = $this->html($page);
        $this->assertCount(1, $html->query('//*[@data-invoice-draft-preview and @data-draft-revision="1" and @data-template-revision="0"]'));
        $this->assertCount(1, $html->query('//*[@data-invoice-layout="standard"]'));
        $this->assertCount(0, $html->query('//*[@data-draft-preview-line]'));
        $this->assertDatabaseCount('invoice_template_revisions', 0);
        $this->assertDatabaseCount('invoice_draft_saves', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_direct_preview_rechecks_staff_authority_admin_portal_and_workspace(): void
    {
        $missing = route('admin.invoice-drafts.preview', Str::uuid()->toString());
        $this->get($missing)->assertRedirect(route('admin.login'));
        $owner = $this->owner();
        $owner->grantWorkspaceRole('client');
        $this->actingAsWithMfa($owner);
        $draft = $this->createDraft();
        $this->save($draft, 1, $this->draft('Confidential workspace customer', []));
        $url = route('admin.invoice-drafts.preview', $draft);
        $this->get($url)->assertOk()->assertSeeText('Confidential workspace customer');

        $this->actingAsInPortal($owner, Portal::Client);
        $this->get($url)->assertForbidden()->assertDontSee('Confidential workspace customer');

        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        Gate::define('access-finance', static fn (User $user): bool => $user->is($editor));
        $this->actingAsWithMfa($editor);
        $this->get(route('admin.invoices.index'))->assertOk();
        $this->get($url)->assertForbidden()->assertDontSee('Confidential workspace customer');
        Gate::define('edit-invoice-drafts', static fn (User $user): bool => $user->is($editor));
        $this->get($url)->assertOk()->assertSeeText('Confidential workspace customer');
        Gate::define('edit-invoice-drafts', static fn (): bool => false);
        $this->get($url)->assertForbidden();

        $this->actingAsWithMfa($owner);
        $this->assertPrivateNoStore($this->get($missing)->assertNotFound());
        $foreign = Workspace::query()->create(['slug' => 'draft-preview-record-other', 'name' => 'Other draft workspace']);
        DB::table('invoice_drafts')->where('id', $draft)->update(['workspace_id' => $foreign->id]);
        $this->assertPrivateNoStore($this->get($url.'?workspace_id='.$foreign->id)->assertNotFound()->assertDontSee('Confidential workspace customer'));
    }

    private function owner(): User
    {
        return User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
    }

    private function createDraft(): string
    {
        $created = $this->post(route('admin.invoice-drafts.store'), ['creation_id' => Str::uuid()->toString()])->assertStatus(303);
        $id = basename(dirname(parse_url($created->headers->get('Location'), PHP_URL_PATH)));
        $this->assertTrue(Str::isUuid($id));

        return $id;
    }

    private function save(string $id, int $revision, array $document): void
    {
        $this->patchJson(route('admin.invoice-drafts.autosave', $id), [
            'base_revision' => $revision, 'save_id' => Str::uuid()->toString(), 'draft' => $document,
        ])->assertOk()->assertJsonPath('revision', $revision + 1);
    }

    private function draft(string $customer, array $items): array
    {
        return [
            'customer_name' => $customer, 'project_reference' => 'EXAMPLE PROJECT', 'currency' => 'USD', 'layout' => 'detailed',
            'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'terms' => 'Saved draft terms.',
            'notes' => 'A note hidden by the published design.', 'items' => $items,
        ];
    }

    private function line(string $description, string $quantity, string $unitPrice): array
    {
        return ['id' => Str::uuid()->toString(), 'description' => $description, 'quantity' => $quantity, 'unit_price' => $unitPrice];
    }

    private function publish(string $title, int $baseRevision, string $spacing, array $options): void
    {
        $prepared = $this->post(route('admin.invoice-templates.preview.store', 'detailed'), [
            'base_revision' => $baseRevision, 'settings' => $this->settings($title, $spacing, $options),
        ])->assertStatus(303);
        $preview = $prepared->headers->get('Location');
        $this->get($preview)->assertOk();
        $this->post(route('admin.invoice-templates.publish', ['detailed', basename(parse_url($preview, PHP_URL_PATH))]))
            ->assertStatus(303)->assertRedirect(route('admin.invoice-templates.revisions.show', ['detailed', $baseRevision + 1]));
    }

    private function settings(string $title, string $spacing, array $options): array
    {
        return [
            'labels' => ['title' => $title, 'lines' => 'Review line items', 'terms' => 'Review payment terms'],
            'spacing' => $spacing, 'terms' => 'Published default terms for the design.', 'optional_fields' => $options,
        ];
    }

    private function businessState(): array
    {
        $tables = ['invoices', 'invoice_items', 'invoice_payments', 'invoice_drafts', 'invoice_draft_saves', 'invoice_template_revisions', 'activity_logs'];

        return array_map(static fn (string $table): array => DB::table($table)->get()->all(), $tables);
    }

    private function html(TestResponse $response): DOMXPath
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

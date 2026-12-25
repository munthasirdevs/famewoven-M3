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

class InvoiceDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_register_opens_a_separate_editor_and_creates_a_draft_only_when_requested(): void
    {
        $this->actingAsWithMfa($this->owner());
        $url = route('admin.invoices.index');
        $register = $this->get($url)->assertOk()
            ->assertSeeTextInOrder(['Drafts', 'New entry', 'Search', 'Invoice list'])
            ->assertSee(route('admin.invoices.create'))
            ->assertSee('type="search"', false)
            ->assertDontSee('data-invoice-draft-editor', false)
            ->assertDontSee('aria-label="Billing sections"', false);
        $this->assertPrivateNoStore($register);

        $page = $this->get(route('admin.invoices.create'))->assertOk()->assertSeeText('Light mode')->assertSeeText('Dark mode')
            ->assertSeeTextInOrder(['Income', 'Expense', 'Pending', 'Paid'])
            ->assertSeeText('Save draft')->assertSeeText('Preview')->assertSeeText('Create invoice');
        $this->assertPrivateNoStore($page);
        $html = $this->html($page);
        $this->assertCount(1, $html->query('//*[@data-invoice-draft-editor]//form[@data-draft-form]'));
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d+$/', $html->evaluate('string(//*[@data-draft-field="invoice_number"]/@value)'));
        $this->assertCount(1, $html->query('//*[@data-draft-field="customer_name"]'));
        $this->assertDatabaseCount('invoice_drafts', 0);

        $creationId = $html->evaluate('string(//*[@data-invoice-draft-editor]/@data-draft-creation-id)');
        $created = $this->postJson(route('admin.invoice-drafts.store'), ['creation_id' => $creationId])->assertCreated();
        $this->postJson(route('admin.invoice-drafts.store'), ['creation_id' => $creationId])->assertCreated()->assertExactJson($created->json());
        $this->assertDatabaseCount('invoice_drafts', 1);

        $document = array_replace($page->viewData('draft')->document, [
            'customer_name' => 'Inline editor customer',
            'invoice_number' => 'fw-inline-01',
            'invoice_theme' => 'dark',
        ]);
        $this->patchJson($created->json('save_url'), $this->draftPayload(1, $document))
            ->assertOk()->assertJsonPath('revision', 2);
        $paidEditorUrl = $created->json('editor_url').'?payment_state=paid';
        $this->get($paidEditorUrl)->assertOk()
            ->assertSee('data-invoice-theme="dark"', false)->assertSee('FW-INLINE-01')->assertSee('Inline editor customer')
            ->assertSee('name="payment_state" form="invoice-issue-form" value="paid" checked', false);
        $this->get($created->json('preview_url').'?payment_state=paid')->assertOk()
            ->assertSeeText('Inline editor customer')->assertSee($paidEditorUrl);
        $this->get(route('admin.invoices.index', ['view' => 'register']))->assertOk()
            ->assertDontSee('data-invoice-draft-editor', false)->assertSeeText('Invoice list');
        $this->get(route('admin.invoices.create', ['entry_type' => 'expense', 'payment_state' => 'paid']))->assertOk()
            ->assertSee('name="payment_state" form="finance-expense-form" value="paid" checked', false)
            ->assertSeeText('Record expense')->assertDontSee('data-invoice-draft-editor', false);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_draft_autosaves_exact_values_and_line_item_changes_without_creating_an_invoice(): void
    {
        Mail::fake();
        Notification::fake();
        Queue::fake();
        $this->actingAsWithMfa($this->owner());
        $index = $this->get(route('admin.invoice-drafts.index'))->assertOk();
        $this->assertPrivateNoStore($index);
        $this->assertCount(1, $this->html($index)->query('//a[@href="'.route('admin.invoices.create').'"]'));
        $index->assertDontSee('aria-label="Billing sections"', false);
        $creationId = Str::uuid()->toString();
        $draftId = $this->createDraft($creationId);
        $this->assertSame($draftId, $this->createDraft($creationId));
        $this->assertDatabaseCount('invoice_drafts', 1);

        $editUrl = route('admin.invoice-drafts.edit', $draftId);
        $autosaveUrl = route('admin.invoice-drafts.autosave', $draftId);
        $initial = $this->get($editUrl)->assertOk();
        $this->assertPrivateNoStore($initial);
        $editor = $this->html($initial);
        $this->assertSame($autosaveUrl, $editor->evaluate('string(//*[@data-draft-save-url]/@data-draft-save-url)'));
        $this->assertCount(1, $editor->query('//*[@data-draft-status]'));
        $first = $this->line('Sample consulting', '1.250', '000.10');
        $second = $this->line('Sample production', '2', '27.00');
        $original = $this->draftPayload(1, $this->document('Sample project', [$first, $second]));
        $saved = $this->patchJson($autosaveUrl, $original)->assertOk()
            ->assertJsonPath('revision', 2)->assertJsonPath('save_id', $original['save_id']);
        $this->assertPrivateNoStore($saved);
        $this->assertNotEmpty($saved->json('saved_at'));
        $this->patchJson($autosaveUrl, $original)->assertOk()->assertExactJson($saved->json());
        $this->assertDatabaseCount('invoice_draft_saves', 1);

        $changedRetry = $original;
        $changedRetry['draft']['notes'] = 'A changed payload cannot reuse the accepted save ID';
        $this->patchJson($autosaveUrl, $changedRetry)->assertStatus(409)->assertJsonPath('type', 'save_id_reused')
            ->assertDontSee($changedRetry['draft']['notes']);
        $this->assertDatabaseCount('invoice_draft_saves', 1);

        $duplicate = array_replace($first, ['id' => Str::uuid()->toString()]);
        $reordered = $this->document('Sample project', [$second, $duplicate]);
        $this->patchJson($autosaveUrl, $this->draftPayload(2, $reordered))->assertOk()->assertJsonPath('revision', 3);
        $page = $this->get($editUrl)->assertOk();
        $this->assertSame(3, $page->viewData('draft')->revision);
        $this->assertSame($reordered, $page->viewData('draft')->document);
        $lines = $this->html($page)->query('//*[@data-draft-lines]/*[@data-draft-line]/@data-line-id');
        $this->assertSame([$second['id'], $duplicate['id']], array_map(static fn ($line): string => $line->nodeValue, iterator_to_array($lines)));
        $this->assertDatabaseCount('invoice_draft_saves', 2);

        foreach (['invoices', 'invoice_items', 'invoice_payments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_two_editors_preserve_both_conflict_versions_and_reopen_as_a_separate_draft(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
        $firstEditor = $this->owner();
        $secondEditor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        Gate::define('access-finance', static fn (User $user): bool => $user->is($secondEditor));
        Gate::define('edit-invoice-drafts', static fn (User $user): bool => $user->is($secondEditor));
        $firstBrowser = $this->persistBrowser($firstEditor);
        $secondBrowser = $this->persistBrowser($secondEditor);
        $this->assertNotSame($firstBrowser, $secondBrowser);

        $this->useBrowser($firstBrowser);
        $draftId = $this->createDraft();
        $editUrl = route('admin.invoice-drafts.edit', $draftId);
        $autosaveUrl = route('admin.invoice-drafts.autosave', $draftId);
        $this->assertSame(1, $this->get($editUrl)->assertOk()->viewData('draft')->revision);
        $this->useBrowser($secondBrowser);
        $this->assertSame(1, $this->get($editUrl)->assertOk()->viewData('draft')->revision);

        $winning = $this->draftPayload(1, $this->document('First saved proposal', [$this->line('First deliverable', '1.500', '8.00')]));
        $proposedDocument = $this->document('Second editor proposal', [$this->line("  Second deliverable\nUpdated wording  ", '0.750', '17.00')]);
        $proposedDocument['terms'] = "  First example term\nSecond example term  ";
        $proposedDocument['notes'] = "  Original draft note\nKeep both lines  ";
        $proposed = $this->draftPayload(1, $proposedDocument);
        $this->useBrowser($firstBrowser);
        $saved = $this->patchJson($autosaveUrl, $winning)->assertOk()->assertJsonPath('revision', 2);

        $this->useBrowser($secondBrowser);
        $conflictUrl = route('admin.invoice-drafts.conflicts.show', [$draftId, $proposed['save_id']]);
        $conflict = $this->patchJson($autosaveUrl, $proposed)->assertStatus(409)->assertJsonPath('type', 'conflict')
            ->assertJsonPath('revision', 2)->assertJsonPath('save_id', $proposed['save_id'])->assertJsonPath('conflict_url', $conflictUrl);
        $this->assertPrivateNoStore($conflict);
        $this->patchJson($autosaveUrl, $winning)->assertStatus(409)->assertJsonPath('type', 'save_id_reused');
        $this->assertSame($winning['draft'], $this->get($editUrl)->assertOk()->viewData('draft')->document);

        $this->useBrowser($firstBrowser);
        $current = $this->document('Later source revision', [$this->line('Third deliverable', '3.000', '79.00')]);
        $this->patchJson($autosaveUrl, $this->draftPayload(2, $current))->assertOk()->assertJsonPath('revision', 3);
        $this->patchJson($autosaveUrl, $winning)->assertOk()->assertExactJson($saved->json());

        $this->useBrowser($secondBrowser);
        $this->patchJson($autosaveUrl, $proposed)->assertStatus(409)->assertExactJson($conflict->json());
        $reloaded = $this->get($editUrl)->assertOk();
        $this->assertSame(3, $reloaded->viewData('draft')->revision);
        $this->assertCount(1, $this->html($reloaded)->query('//*[@data-draft-conflict-history]//a[@href="'.$conflictUrl.'"]'));
        $page = $this->get($conflictUrl)->assertOk()->assertSeeText('First saved proposal')->assertSeeText('Second editor proposal');
        $this->assertPrivateNoStore($page);
        $html = $this->html($page);
        $this->assertStringContainsString('First saved proposal', $html->evaluate('string(//*[@data-draft-snapshot="winning"])'));
        $this->assertStringContainsString('Second editor proposal', $html->evaluate('string(//*[@data-draft-snapshot="proposed"])'));
        $branch = $page->viewData('conflict');
        $this->assertSame(1, $branch->base_revision);
        $this->assertSame(2, $branch->current_revision);
        $this->assertSame($winning['draft'], $branch->winning_snapshot);
        $this->assertSame($proposed['draft'], $branch->proposed_snapshot);

        $reopenUrl = route('admin.invoice-drafts.conflicts.reopen', [$draftId, $proposed['save_id']]);
        $this->assertSame($reopenUrl, $html->evaluate('string(//form[@data-invoice-draft-reopen]/@action)'));
        $reopened = $this->post($reopenUrl)->assertStatus(303);
        $copyId = $this->editId($reopened);
        $this->assertNotSame($draftId, $copyId);
        $this->post($reopenUrl)->assertStatus(303)->assertRedirect(route('admin.invoice-drafts.edit', $copyId));
        $copy = $this->get(route('admin.invoice-drafts.edit', $copyId))->assertOk()->viewData('draft');
        $this->assertSame(1, $copy->revision);
        $this->assertSame($proposed['draft'], $copy->document);
        $source = $this->get($editUrl)->assertOk()->viewData('draft');
        $this->assertSame(3, $source->revision);
        $this->assertSame($current, $source->document);
        $this->assertDatabaseCount('invoice_drafts', 2);
        $this->assertDatabaseCount('invoice_draft_saves', 3);
        $this->assertDatabaseHas('invoice_draft_saves', [
            'draft_id' => $draftId, 'save_id' => $proposed['save_id'], 'actor_id' => $secondEditor->id,
            'base_revision' => 1, 'current_revision' => 2, 'outcome' => 'conflict',
        ]);
    }

    public function test_draft_actions_recheck_the_current_staff_grants_portal_and_workspace(): void
    {
        $index = route('admin.invoice-drafts.index');
        $store = route('admin.invoice-drafts.store');
        $creation = ['creation_id' => Str::uuid()->toString()];
        $this->get($index)->assertRedirect(route('admin.login'));

        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        Gate::define('access-finance', static fn (User $user): bool => $user->is($editor));
        $this->actingAsWithMfa($editor);
        $this->get(route('admin.invoices.index'))->assertOk();
        $this->get($index)->assertForbidden();
        $this->post($store, $creation)->assertForbidden();

        Gate::define('edit-invoice-drafts', static fn (User $user): bool => $user->is($editor));
        $this->get($index)->assertOk();
        $draftId = $this->createDraft();
        $edit = route('admin.invoice-drafts.edit', $draftId);
        $autosave = route('admin.invoice-drafts.autosave', $draftId);
        $payload = $this->draftPayload(1, $this->document('Workspace-only customer'));
        $this->patchJson($autosave, $payload)->assertOk();
        $stale = $this->draftPayload(1, $this->document('Workspace-only branch'));
        $conflict = route('admin.invoice-drafts.conflicts.show', [$draftId, $stale['save_id']]);
        $reopen = route('admin.invoice-drafts.conflicts.reopen', [$draftId, $stale['save_id']]);
        $this->patchJson($autosave, $stale)->assertStatus(409)->assertJsonPath('conflict_url', $conflict);
        Gate::define('access-finance', static fn (): bool => false);
        $this->get($edit)->assertForbidden();
        $this->patchJson($autosave, $payload)->assertForbidden();

        $owner = $this->owner();
        $owner->grantWorkspaceRole('client');
        $this->actingAsWithMfa($owner)->get($edit)->assertOk();
        $this->actingAsInPortal($owner, Portal::Client);
        $this->get($edit)->assertForbidden();
        $this->patchJson($autosave, $payload)->assertForbidden();

        $other = Workspace::query()->create(['slug' => 'private-draft-workspace', 'name' => 'Private draft workspace']);
        DB::table('invoice_drafts')->where('id', $draftId)->update(['workspace_id' => $other->id]);
        $this->actingAsWithMfa($owner);
        $this->get(route('admin.invoice-drafts.index', ['workspace_id' => $other->id]))->assertOk()->assertDontSee('Workspace-only customer');
        $this->get(route('admin.invoice-drafts.edit', [$draftId, 'workspace_id' => $other->id]))->assertNotFound()
            ->assertDontSee('Workspace-only customer');
        $this->patchJson($autosave, $payload)->assertNotFound()->assertDontSee('Workspace-only customer');
        $this->get($conflict)->assertNotFound()->assertDontSee('Workspace-only branch');
        $this->post($reopen)->assertNotFound()->assertDontSee('Workspace-only branch');
        $this->assertDatabaseHas('invoice_drafts', ['id' => $draftId, 'workspace_id' => $other->id, 'revision' => 2]);
        $this->assertDatabaseCount('invoice_drafts', 1);
        $this->assertDatabaseCount('invoice_draft_saves', 2);
    }

    public function test_draft_writes_enforce_csrf_and_reject_invoice_fields(): void
    {
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->actingAsWithMfa($this->owner());
        $creation = ['creation_id' => Str::uuid()->toString()];
        $this->post(route('admin.invoice-drafts.store'), $creation)->assertStatus(419);
        $this->assertDatabaseCount('invoice_drafts', 0);
        $created = $this->post(route('admin.invoice-drafts.store'), $creation + ['_token' => session()->token()])->assertStatus(303);
        $draftId = $this->editId($created);
        $autosave = route('admin.invoice-drafts.autosave', $draftId);
        $payload = $this->draftPayload(1, $this->document('Valid workspace customer'));
        $this->patchJson($autosave, $payload)->assertStatus(419);

        $headers = ['X-CSRF-TOKEN' => session()->token()];
        $this->call('PATCH', $autosave, server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $headers['X-CSRF-TOKEN'],
        ], content: '{"draft":')->assertUnprocessable();
        $invalid = $payload;
        $invalid['draft']['total'] = '0.01';
        $this->patchJson($autosave, $invalid, $headers)->assertUnprocessable()->assertJsonValidationErrors('draft');
        $invalid = $payload;
        $invalid['draft']['invoice_number'] = 'invalid / number';
        $this->patchJson($autosave, $invalid, $headers)->assertUnprocessable()->assertJsonValidationErrors('draft.invoice_number');
        $this->assertDatabaseCount('invoice_draft_saves', 0);
        $this->assertDatabaseHas('invoice_drafts', ['id' => $draftId, 'revision' => 1]);
        $this->patchJson($autosave, $payload, $headers)->assertOk()->assertJsonPath('revision', 2);
        $this->assertDatabaseCount('invoices', 0);
    }

    private function createDraft(?string $creationId = null): string
    {
        $response = $this->post(route('admin.invoice-drafts.store'), ['creation_id' => $creationId ?? Str::uuid()->toString()])->assertStatus(303);

        return $this->editId($response);
    }

    private function editId(TestResponse $response): string
    {
        $location = $response->headers->get('Location');
        $id = basename(dirname(parse_url($location, PHP_URL_PATH)));
        $this->assertTrue(Str::isUuid($id));
        $this->assertSame(route('admin.invoice-drafts.edit', $id), $location);

        return $id;
    }

    private function document(string $customer, array $items = []): array
    {
        return array_replace(\App\Support\InvoiceDrafts::DOCUMENT, [
            'customer_name' => $customer, 'project_reference' => 'SAMPLE-PROJECT', 'currency' => 'USD',
            'layout' => 'detailed', 'issue_date' => '2026-10-01', 'due_date' => '2026-10-31',
            'terms' => 'Example terms & delivery', 'notes' => 'Transfer draft service notes for review.', 'items' => $items,
            'customer_billing_address' => '', 'customer_contact_name' => '', 'customer_billing_email' => '',
            'customer_tax_id' => '', 'customer_reference' => '', 'service_start_date' => '', 'service_end_date' => '',
            'calculation_policy' => '', 'discount_kind' => '', 'discount_value' => '',
        ]);
    }

    private function line(string $description, string $quantity, string $unitPrice): array
    {
        return ['id' => Str::uuid()->toString(), 'description' => $description, 'quantity' => $quantity, 'unit_price' => $unitPrice, 'unit' => ''];
    }

    private function draftPayload(int $baseRevision, array $document): array
    {
        return ['base_revision' => $baseRevision, 'save_id' => Str::uuid()->toString(), 'draft' => $document];
    }

    private function owner(): User
    {
        return User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
    }

    private function persistBrowser(User $user): string
    {
        $this->useBrowser()->actingAsWithMfa($user);
        $this->app['auth']->guard('web')->login($user);
        session()->save();
        $cookie = session()->getId();
        $this->assertDatabaseHas('sessions', ['id' => $cookie, 'user_id' => $user->id]);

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

    private function assertPrivateNoStore(TestResponse $response): void
    {
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    private function html(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}

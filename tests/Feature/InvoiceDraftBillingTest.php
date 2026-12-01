<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InvoiceDraftBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_documents_and_conflict_snapshots_read_with_empty_billing_defaults(): void
    {
        $owner = $this->signIn();
        $id = $this->createDraft();
        $winner = $this->legacyDocument([$this->legacyLine('Earlier winning line')]);
        $proposal = $this->legacyDocument([$this->legacyLine('Earlier proposed line')]);
        $previousJson = json_encode($winner, JSON_THROW_ON_ERROR);
        DB::table('invoice_drafts')->where('id', $id)->update(['document' => $previousJson, 'revision' => 2]);
        $saveId = Str::uuid()->toString();
        DB::table('invoice_draft_saves')->insert([
            'draft_id' => $id, 'save_id' => $saveId, 'actor_id' => $owner->id, 'base_revision' => 1, 'current_revision' => 2,
            'outcome' => 'conflict', 'request_hash' => hash('sha256', 'legacy-billing-fixture'), 'created_at' => now(),
            'winning_snapshot' => $previousJson, 'proposed_snapshot' => json_encode($proposal, JSON_THROW_ON_ERROR),
        ]);

        $edit = $this->get(route('admin.invoice-drafts.edit', $id))->assertOk();
        $this->assertEmptyBilling($edit->viewData('draft')->document);
        $editor = $this->html($edit);
        $this->assertCount(1, $editor->query('//textarea[@name="customer_billing_address"]'));
        $this->assertCount(1, $editor->query('//input[@name="service_start_date" and @type="date"]'));
        $this->assertCount(1, $editor->query('//*[@data-draft-lines]//*[@data-line-field="unit" and @value=""]'));

        $preview = $this->get(route('admin.invoice-drafts.preview', $id))->assertOk()->assertSeeText('Earlier winning line');
        $this->assertEmptyBilling($preview->viewData('draft')->document);
        $branch = $this->get(route('admin.invoice-drafts.conflicts.show', [$id, $saveId]))->assertOk()
            ->assertSeeText('Earlier winning line')->assertSeeText('Earlier proposed line')->viewData('conflict');
        $this->assertEmptyBilling($branch->winning_snapshot);
        $this->assertEmptyBilling($branch->proposed_snapshot);
        $this->assertSame($previousJson, DB::table('invoice_drafts')->where('id', $id)->value('document'));
        $this->assertSame($previousJson, DB::table('invoice_draft_saves')->where('save_id', $saveId)->value('winning_snapshot'));

        $copy = $this->reopen($id, $saveId);
        $copiedPreview = $this->get(route('admin.invoice-drafts.preview', $copy))->assertOk()->assertSeeText('Earlier proposed line');
        $this->assertEmptyBilling($copiedPreview->viewData('draft')->document);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_billing_fields_are_preserved_by_line_identity_and_previewed_as_exact_plain_text(): void
    {
        Mail::fake();
        Notification::fake();
        Queue::fake();
        $this->signIn();
        $id = $this->createDraft();
        $first = $this->legacyLine('Creative planning');
        $second = $this->legacyLine('Media production');
        $billing = $this->billing();
        $document = $this->legacyDocument([$first + ['unit' => 'workshop'], $second + ['unit' => 'day']]) + $billing;
        $this->save($id, 1, $document)->assertOk()->assertJsonPath('revision', 2);
        $this->assertBilling($billing, $this->storedDocument($id));

        $preview = $this->get(route('admin.invoice-drafts.preview', $id))->assertOk();
        $this->assertBilling($billing, $preview->viewData('draft')->document);
        $this->assertTrue($preview->headers->hasCacheControlDirective('no-store'));
        $preview->assertSee($billing['customer_billing_address'])->assertDontSee($billing['customer_billing_address'], false);
        $html = $this->html($preview);
        foreach (['customer_billing_address', 'customer_contact_name', 'customer_billing_email', 'customer_tax_id', 'customer_reference'] as $field) {
            $this->assertSame($billing[$field], $html->evaluate('string(//dd[@data-draft-preview-field="'.$field.'"])'));
        }
        $serviceDates = $html->query('//*[@data-draft-preview-optional="service_period"]//time/@datetime');
        $this->assertSame([$billing['service_start_date'], $billing['service_end_date']], array_map(static fn ($node): string => $node->nodeValue, iterator_to_array($serviceDates)));
        $this->assertSame(['workshop', 'day'], $this->unitCells($preview));

        $replica = array_replace($first, ['id' => Str::uuid()->toString()]);
        $olderEditor = $this->legacyDocument([$second, $replica, $first]);
        $this->save($id, 2, $olderEditor)->assertOk()->assertJsonPath('revision', 3);
        $stored = $this->storedDocument($id);
        $this->assertBilling($billing, $stored);
        $this->assertSame([$second['id'], $replica['id'], $first['id']], array_column($stored['items'], 'id'));
        $this->assertSame(['day', '', 'workshop'], array_column($stored['items'], 'unit'));

        $duplicate = array_replace($replica, ['unit' => 'workshop']);
        $changed = $this->legacyDocument([$second + ['unit' => ''], $duplicate, $first]);
        $this->save($id, 3, $changed + ['customer_contact_name' => '', 'customer_billing_email' => null])
            ->assertOk()->assertJsonPath('revision', 4);
        $stored = $this->storedDocument($id);
        $this->assertBilling(array_replace($billing, ['customer_contact_name' => '', 'customer_billing_email' => '']), $stored);
        $this->assertSame(['', 'workshop', 'workshop'], array_column($stored['items'], 'unit'));
        $this->assertSame(['Not entered', 'workshop', 'workshop'], $this->unitCells($this->get(route('admin.invoice-drafts.preview', $id))->assertOk()));

        foreach (['invoices', 'invoice_items', 'invoice_payments', 'invoice_template_revisions'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_stale_older_snapshots_do_not_inherit_the_winning_billing_fields(): void
    {
        $this->signIn();
        $id = $this->createDraft();
        $line = $this->legacyLine('Shared item identity');
        $billing = $this->billing();
        $winning = $this->legacyDocument([$line + ['unit' => 'consultation']]) + $billing;
        $this->save($id, 1, $winning)->assertOk();

        $staleLine = array_replace($line, ['description' => 'Earlier editor proposal']);
        $saveId = Str::uuid()->toString();
        $this->save($id, 1, $this->legacyDocument([$staleLine]), $saveId)->assertStatus(409)->assertJsonPath('type', 'conflict');
        $history = $this->get(route('admin.invoice-drafts.conflicts.show', [$id, $saveId]))->assertOk();
        $branch = $history->viewData('conflict');
        $this->assertBilling($billing, $branch->winning_snapshot);
        $this->assertSame('consultation', $branch->winning_snapshot['items'][0]['unit']);
        $this->assertEmptyBilling($branch->proposed_snapshot);
        $html = $this->html($history);
        $this->assertStringContainsString($billing['customer_tax_id'], $html->evaluate('string(//*[@data-draft-snapshot="winning"])'));
        $this->assertStringNotContainsString($billing['customer_tax_id'], $html->evaluate('string(//*[@data-draft-snapshot="proposed"])'));

        $copy = $this->reopen($id, $saveId);
        $this->assertEmptyBilling($this->storedDocument($copy));
        $this->assertSame('Earlier editor proposal', $this->storedDocument($copy)['items'][0]['description']);
        $this->assertBilling($billing, $this->storedDocument($id));
        $this->assertSame('consultation', $this->storedDocument($id)['items'][0]['unit']);
    }

    public function test_optional_billing_fields_validate_bounds_and_the_effective_service_period(): void
    {
        $this->signIn();
        $id = $this->createDraft();
        $line = $this->legacyLine('Validated item');
        $legacy = $this->legacyDocument([$line]);
        $this->save($id, 1, $legacy + ['service_start_date' => '2026-12-01', 'service_end_date' => '2026-12-15'])->assertOk();
        $previous = $this->storedDocument($id);
        $cases = [
            ['customer_billing_address' => str_repeat('a', 1001), 'error' => 'customer_billing_address'],
            ['customer_contact_name' => str_repeat('a', 256), 'error' => 'customer_contact_name'],
            ['customer_contact_name' => "First contact\nSecond contact", 'error' => 'customer_contact_name'],
            ['customer_tax_id' => str_repeat('0', 81), 'error' => 'customer_tax_id'],
            ['customer_reference' => str_repeat('x', 101), 'error' => 'customer_reference'],
            ['customer_billing_email' => 'incomplete-address', 'error' => 'customer_billing_email'],
            ['customer_billing_email' => str_repeat('a', 242).'@example.test', 'error' => 'customer_billing_email'],
            ['service_start_date' => '2026-02-31', 'error' => 'service_start_date'],
            ['items' => [$line + ['unit' => str_repeat('s', 41)]], 'error' => 'items.0.unit'],
            ['items' => [$line + ['unit' => "half\nday"]], 'error' => 'items.0.unit'],
        ];
        foreach ($cases as $case) {
            $error = $case['error'];
            unset($case['error']);
            $this->save($id, 2, array_replace($legacy, $case))->assertUnprocessable()->assertJsonValidationErrors('draft.'.$error);
        }

        $this->save($id, 2, $legacy + ['service_start_date' => '2026-12-20'])
            ->assertUnprocessable()->assertJsonValidationErrors('draft.service_end_date');
        $this->save($id, 2, $legacy + ['service_start_date' => '2026-12-20', 'service_end_date' => '2026-12-19'])
            ->assertUnprocessable()->assertJsonValidationErrors('draft.service_end_date');
        $this->assertSame($previous, $this->storedDocument($id));
        $this->assertDatabaseHas('invoice_drafts', ['id' => $id, 'revision' => 2]);
        $this->assertDatabaseCount('invoice_draft_saves', 1);
        $this->save($id, 2, $legacy + ['service_start_date' => '2026-12-20', 'service_end_date' => ''])->assertOk()->assertJsonPath('revision', 3);
        $this->assertSame('2026-12-20', $this->storedDocument($id)['service_start_date']);
        $this->assertSame('', $this->storedDocument($id)['service_end_date']);
    }

    private function signIn(): User
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($owner);

        return $owner;
    }

    private function createDraft(): string
    {
        return $this->redirectId($this->post(route('admin.invoice-drafts.store'), ['creation_id' => Str::uuid()->toString()])->assertStatus(303));
    }

    private function reopen(string $id, string $saveId): string
    {
        $copy = $this->redirectId($this->post(route('admin.invoice-drafts.conflicts.reopen', [$id, $saveId]))->assertStatus(303));
        $this->assertNotSame($id, $copy);

        return $copy;
    }

    private function redirectId(TestResponse $response): string
    {
        $id = basename(dirname(parse_url($response->headers->get('Location'), PHP_URL_PATH)));
        $this->assertTrue(Str::isUuid($id));

        return $id;
    }

    private function save(string $id, int $revision, array $document, ?string $saveId = null): TestResponse
    {
        return $this->patchJson(route('admin.invoice-drafts.autosave', $id), [
            'base_revision' => $revision, 'save_id' => $saveId ?? Str::uuid()->toString(), 'draft' => $document,
        ]);
    }

    private function storedDocument(string $id): array
    {
        return json_decode(DB::table('invoice_drafts')->where('id', $id)->value('document'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function legacyDocument(array $items): array
    {
        return [
            'customer_name' => 'Example customer', 'project_reference' => 'EXAMPLE PROJECT', 'currency' => 'USD', 'layout' => 'detailed',
            'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'terms' => 'Saved draft terms.', 'notes' => '', 'items' => $items,
        ];
    }

    private function legacyLine(string $description): array
    {
        return ['id' => Str::uuid()->toString(), 'description' => $description, 'quantity' => '1.250', 'unit_price' => '000.10'];
    }

    private function billing(): array
    {
        return [
            'customer_billing_address' => "  Suite 003 <em>Billing</em>\n  Example Road & Annex  ",
            'customer_contact_name' => 'Example contact', 'customer_billing_email' => 'billing@example.test',
            'customer_tax_id' => '000-042/7', 'customer_reference' => 'PO-0009',
            'service_start_date' => '2026-12-01', 'service_end_date' => '2026-12-31',
        ];
    }

    private function assertBilling(array $expected, array $document): void
    {
        foreach ($expected as $field => $value) {
            $this->assertArrayHasKey($field, $document);
            $this->assertSame($value, $document[$field], $field);
        }
    }

    private function assertEmptyBilling(array $document): void
    {
        $this->assertBilling(array_fill_keys(array_keys($this->billing()), ''), $document);
        $this->assertSame([''], array_column($document['items'], 'unit'));
    }

    private function unitCells(TestResponse $response): array
    {
        $cells = $this->html($response)->query('//*[@data-draft-preview-unit]');

        return array_map(static fn ($cell): string => trim($cell->textContent), iterator_to_array($cells));
    }

    private function html(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}

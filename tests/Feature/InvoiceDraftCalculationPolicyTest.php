<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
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

class InvoiceDraftCalculationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_totals_require_its_own_workspace_policy_and_ignore_request_overrides(): void
    {
        $this->assertEmpty(config('invoices.calculation_policies'));
        $this->signIn();
        $id = $this->createDraft();
        $this->save($id, 1, $this->document('USD', [$this->line('1.25', '10.00')]) + ['calculation_policy' => 'synthetic-rule'])
            ->assertOk()->assertJsonPath('revision', 2);
        $url = route('admin.invoice-drafts.preview', $id);
        $this->assertUnavailable($this->get($url)->assertOk());

        $foreign = Workspace::query()->create(['slug' => 'policy-fixture-other', 'name' => 'Other policy workspace']);
        $this->configure($foreign->id, 'synthetic-rule', $this->policy('Foreign policy fixture', 'USD', 2, 'exclusive', '9'));
        $this->assertUnavailable($this->get($url.'?workspace_id='.$foreign->id.'&calculation_policy=synthetic-rule&tax_rate=0')->assertOk()
            ->assertDontSee('Foreign policy fixture'));
        $edit = route('admin.invoice-drafts.edit', $id);
        $this->get($edit)->assertOk()->assertViewHas('calculationPolicies', [])->assertDontSee('Foreign policy fixture');

        $this->configure(Workspace::defaultId(), 'other-local-rule', $this->policy('Other local rule fixture', 'USD', 2, 'none', null));
        $this->get($edit)->assertOk()->assertViewHas('calculationPolicies', ['other-local-rule' => 'Other local rule fixture (USD)']);
        $this->assertUnavailable($this->get($url.'?calculation_policy=other-local-rule')->assertOk()->assertDontSee('Other local rule fixture'));
        $this->assertSame('synthetic-rule', $this->stored($id)['calculation_policy']);
        $this->assertDatabaseCount('invoice_draft_saves', 1);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_synthetic_policies_calculate_exact_minor_units_and_tax_without_creating_financial_records(): void
    {
        Mail::fake();
        Notification::fake();
        Queue::fake();
        $this->signIn();
        $workspace = Workspace::defaultId();
        $cases = [
            'synthetic-zero' => [
                $this->policy('Synthetic zero-scale case', 'JPY', 0, 'none', null),
                [$this->line('1', '0.50'), $this->line('1', '1.49')], ['discount_kind' => 'fixed', 'discount_value' => '1'],
                ['line_amounts' => ['1', '1'], 'subtotal' => '2', 'discount' => '1', 'net' => '1', 'tax' => '0', 'total' => '1'],
            ],
            'synthetic-exclusive' => [
                $this->policy('Synthetic exclusive case', 'USD', 2, 'exclusive', '5'),
                [$this->line('0.125', '9.999'), $this->line('1', '0.005')], ['discount_kind' => 'percent', 'discount_value' => '10'],
                ['line_amounts' => ['1.25', '0.01'], 'subtotal' => '1.26', 'discount' => '0.13', 'net' => '1.13', 'tax' => '0.06', 'total' => '1.19'],
            ],
            'synthetic-inclusive' => [
                $this->policy('Synthetic inclusive case', 'BHD', 3, 'inclusive', '20'),
                [$this->line('0.125', '9.600')], ['discount_kind' => 'percent', 'discount_value' => '10'],
                ['line_amounts' => ['1.200'], 'subtotal' => '1.200', 'discount' => '0.120', 'net' => '0.900', 'tax' => '0.180', 'total' => '1.080'],
            ],
        ];
        foreach ($cases as $policyId => [$policy, $lines, $discount, $expected]) {
            $this->configure($workspace, $policyId, $policy);
            $draft = $this->createDraft();
            $document = $this->document($policy['currency'], $lines) + ['calculation_policy' => $policyId] + $discount;
            $this->save($draft, 1, $document)->assertOk()->assertJsonPath('revision', 2);
            $before = $this->businessState();
            $url = route('admin.invoice-drafts.preview', $draft);
            $page = $this->get($url.'?currency=EUR&discount_value=0&tax_rate=42')->assertOk()
                ->assertSeeText('Draft')->assertSeeText('Unassigned')->assertSeeText($policy['label'])->assertDontSee('SAMPLE-001');
            $this->assertTrue($page->headers->hasCacheControlDirective('private'));
            $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));
            $this->assertNull($page->viewData('calculationProblem'));
            $calculation = $page->viewData('calculation');
            $this->assertSame($policy['currency'], $calculation['currency']);
            $this->assertSame($policy['label'], $calculation['policy_label']);
            $this->assertSame($policy['tax_mode'], $calculation['tax_mode']);
            $html = $this->html($page);
            $this->assertSame($policy['label'], $html->evaluate('normalize-space(//*[@data-draft-calculation-policy])'));
            $lineAmounts = $html->query('//*[@data-draft-preview-line]//*[@data-draft-preview-line-amount]');
            $this->assertSame($expected['line_amounts'], array_map(static fn ($node): string => trim($node->textContent), iterator_to_array($lineAmounts)));
            foreach ($expected as $key => $value) {
                $this->assertSame($value, $calculation[$key], $key);
                if ($key !== 'line_amounts') {
                    $this->assertSame($value, $html->evaluate('normalize-space(//*[@data-draft-preview-total="'.$key.'"])'), $key);
                }
            }
            $this->call('HEAD', $url)->assertNoContent(200);
            $this->assertEquals($before, $this->businessState());
        }

        foreach (['invoices', 'invoice_items', 'invoice_payments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_calculation_is_unavailable_for_unapproved_retired_mismatched_or_unrepresentable_policies(): void
    {
        $this->signIn();
        $workspace = Workspace::defaultId();
        $valid = $this->policy('Synthetic approved fixture', 'USD', 2, 'none', null);
        $this->configure($workspace, 'synthetic-approved', $valid);
        $this->configure($workspace, 'synthetic-unapproved', array_replace($valid, ['approval_reference' => '']));
        $this->configure($workspace, 'synthetic-bad-scale', array_replace($valid, ['currency_scale' => 7]));
        $this->configure($workspace, 'synthetic-bad-tax', array_replace($valid, ['tax_mode' => 'inclusive', 'tax_rate' => 7.5]));
        $this->configure($workspace, 'synthetic-bad-method', array_replace($valid, ['method' => 'different-unapproved-stages']));
        $id = $this->createDraft();
        $preview = route('admin.invoice-drafts.preview', $id);
        $validLine = $this->line('1', '5.00');
        $cases = [
            ['USD', $validLine, 'synthetic-unapproved', []],
            ['USD', $validLine, 'synthetic-bad-scale', []],
            ['USD', $validLine, 'synthetic-bad-tax', []],
            ['USD', $validLine, 'synthetic-bad-method', []],
            ['EUR', $validLine, 'synthetic-approved', []],
            ['USD', $this->line('', '5.00'), 'synthetic-approved', []],
            ['USD', $validLine, 'synthetic-approved', ['discount_kind' => 'fixed', 'discount_value' => '0.001']],
        ];
        foreach ($cases as $index => [$currency, $line, $policy, $discount]) {
            $saved = $this->document($currency, [$line]) + ['calculation_policy' => $policy] + $discount;
            $this->save($id, $index + 1, $saved)->assertOk()->assertJsonPath('revision', $index + 2);
            $this->assertUnavailable($this->get($preview)->assertOk());
        }

        $approved = $this->document('USD', [$this->line('0', '5.00')]) + [
            'calculation_policy' => 'synthetic-approved', 'discount_kind' => '', 'discount_value' => '',
        ];
        $this->save($id, 8, $approved)->assertOk()->assertJsonPath('revision', 9);
        $page = $this->get($preview)->assertOk();
        $this->assertSame('0.00', $page->viewData('calculation')['total']);
        $this->assertNull($page->viewData('calculationProblem'));
        config(['invoices.calculation_policies' => []]);
        $this->assertUnavailable($this->get($preview)->assertOk());
        $this->assertSame('synthetic-approved', $this->stored($id)['calculation_policy']);
        $this->assertDatabaseHas('invoice_drafts', ['id' => $id, 'revision' => 9]);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_older_saves_preserve_policy_fields_only_at_the_current_revision_and_discount_inputs_are_validated(): void
    {
        $this->signIn();
        $this->configure(Workspace::defaultId(), 'synthetic-rule', $this->policy('Synthetic fixture', 'USD', 2, 'none', null));
        $id = $this->createDraft();
        $document = $this->document('USD', [$this->line('1', '19.95')]);
        $policyFields = ['calculation_policy' => 'synthetic-rule', 'discount_kind' => 'percent', 'discount_value' => '10.000000'];
        $this->save($id, 1, $document + $policyFields)->assertOk();
        foreach ([
            [['discount_value' => '-0.01'], 'discount_value'],
            [['discount_kind' => 'percent', 'discount_value' => '100.000001'], 'discount_value'],
            [['discount_value' => '100.01'], 'discount_value'],
            [['discount_value' => 1.5], 'discount_value'],
            [['discount_kind' => 'invented'], 'discount_kind'],
            [['calculation_policy' => 'invalid policy id'], 'calculation_policy'],
        ] as [$change, $invalid]) {
            $this->save($id, 2, $document + $change)->assertUnprocessable()->assertJsonValidationErrors('draft.'.$invalid);
        }
        $this->assertDatabaseCount('invoice_draft_saves', 1);
        $this->assertDatabaseHas('invoice_drafts', ['id' => $id, 'revision' => 2]);

        $older = array_replace($document, ['notes' => 'A compatible older editor saved these notes.']);
        $this->save($id, 2, $older)->assertOk()->assertJsonPath('revision', 3);
        $this->assertSame($policyFields, array_intersect_key($this->stored($id), $policyFields));
        $this->assertSame($older['notes'], $this->stored($id)['notes']);
        $stale = $this->save($id, 2, $document)->assertStatus(409)->assertJsonPath('type', 'conflict');
        $conflict = $this->get($stale->json('conflict_url'))->assertOk()->viewData('conflict');
        $this->assertSame($policyFields, array_intersect_key($conflict->winning_snapshot, $policyFields));
        $this->assertSame(array_fill_keys(array_keys($policyFields), ''), array_intersect_key($conflict->proposed_snapshot, $policyFields));

        $this->save($id, 3, $document + ['calculation_policy' => '', 'discount_kind' => '', 'discount_value' => null])
            ->assertOk()->assertJsonPath('revision', 4);
        $this->assertSame(array_fill_keys(array_keys($policyFields), ''), array_intersect_key($this->stored($id), $policyFields));
        $this->assertUnavailable($this->get(route('admin.invoice-drafts.preview', $id))->assertOk());
    }

    private function signIn(): void
    {
        $this->actingAsWithMfa(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']));
    }

    private function createDraft(): string
    {
        $response = $this->post(route('admin.invoice-drafts.store'), ['creation_id' => Str::uuid()->toString()])->assertStatus(303);
        $id = basename(dirname(parse_url($response->headers->get('Location'), PHP_URL_PATH)));
        $this->assertTrue(Str::isUuid($id));

        return $id;
    }

    private function save(string $id, int $revision, array $document): TestResponse
    {
        return $this->patchJson(route('admin.invoice-drafts.autosave', $id), [
            'base_revision' => $revision, 'save_id' => Str::uuid()->toString(), 'draft' => $document,
        ]);
    }

    private function document(string $currency, array $items): array
    {
        return [
            'customer_name' => 'Synthetic policy customer', 'project_reference' => 'SYNTHETIC POLICY EXAMPLE', 'currency' => $currency,
            'layout' => 'standard', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'terms' => '', 'notes' => '', 'items' => $items,
        ];
    }

    private function line(string $quantity, string $price): array
    {
        return ['id' => Str::uuid()->toString(), 'description' => 'Synthetic draft line', 'quantity' => $quantity, 'unit_price' => $price];
    }

    private function policy(string $label, string $currency, int $scale, string $mode, ?string $rate): array
    {
        return [
            'label' => $label, 'approval_reference' => 'TEST-ONLY-APPROVAL', 'currency' => $currency, 'currency_scale' => $scale,
            'money_rounding' => 'HalfUp', 'tax_rounding' => 'HalfUp', 'tax_mode' => $mode, 'tax_rate' => $rate,
            'method' => 'round_lines_discount_then_invoice_tax',
        ];
    }

    private function configure(int $workspace, string $id, array $policy): void
    {
        config(['invoices.calculation_policies.'.$workspace.'.'.$id => $policy]);
    }

    private function stored(string $id): array
    {
        return json_decode(DB::table('invoice_drafts')->where('id', $id)->value('document'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertUnavailable(TestResponse $page): void
    {
        $this->assertNull($page->viewData('calculation'));
        $this->assertNotEmpty($page->viewData('calculationProblem'));
        $html = $this->html($page);
        $this->assertCount(1, $html->query('//*[@data-draft-calculation-problem]'));
        $this->assertCount(0, $html->query('//*[@data-draft-preview-total or @data-draft-preview-line-amount]'));
    }

    private function businessState(): array
    {
        return array_map(static fn (string $table): array => DB::table($table)->get()->all(), [
            'invoice_drafts', 'invoice_draft_saves', 'invoice_template_revisions', 'invoices', 'invoice_items', 'invoice_payments', 'activity_logs',
        ]);
    }

    private function html(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}

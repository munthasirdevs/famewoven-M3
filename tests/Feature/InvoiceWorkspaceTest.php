<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\User;
use App\Models\Workspace;
use App\Services\FinanceService;
use App\Support\InvoiceWorkspace;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InvoiceWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_needs_current_invoice_authority_in_the_default_workspace(): void
    {
        $workspace = $this->otherWorkspace();
        $own = $this->invoice('INV-STAFF-READ-FIXTURE');
        $foreign = $this->invoice('INV-FOREIGN-STAFF-FIXTURE', ['workspace_id' => $workspace->id]);
        $legacy = $this->invoice('INV-NO-WORKSPACE-FIXTURE', ['workspace_id' => null]);
        $index = route('admin.invoices.index');
        $detail = route('admin.invoices.show', $own);

        $this->get($index)->assertRedirect(route('admin.login'));
        foreach ([User::ROLE_ADMIN, User::ROLE_EDITOR, User::ROLE_VIEWER] as $role) {
            $this->actingAsWithMfa($this->account($role));
            $this->get($index)->assertForbidden()->assertDontSee('INV-STAFF-READ-FIXTURE');
            $this->get($detail)->assertForbidden()->assertDontSee('INV-STAFF-READ-FIXTURE');
        }

        $outside = $this->account('client');
        $outside->memberships()->create(['workspace_id' => $workspace->id, 'role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAsWithMfa($outside)->get($index)->assertForbidden();
        $suspended = $this->account(User::ROLE_SUPER_ADMIN);
        $this->actingAsWithMfa($suspended)->get($index)->assertOk();
        $suspended->update(['status' => 'suspended']);
        $this->getJson($index)->assertUnauthorized()->assertDontSee('INV-STAFF-READ-FIXTURE');

        $owner = $this->account(User::ROLE_SUPER_ADMIN);
        $this->actingAsWithMfa($owner);
        $listing = $this->get(route('admin.invoices.index', ['workspace_id' => $workspace->id]))->assertOk();
        $this->assertSame([$own], $listing->viewData('invoices')->pluck('id')->all());
        $this->assertPrivateNoStore($listing);
        $this->assertPrivateNoStore($this->get($detail)->assertOk()->assertSee('INV-STAFF-READ-FIXTURE'));
        $this->assertPrivateNoStore($this->get(route('admin.invoices.show', $foreign))->assertNotFound()->assertDontSee('INV-FOREIGN-STAFF-FIXTURE'));
        $this->assertPrivateNoStore($this->get(route('admin.invoices.show', $legacy))->assertNotFound()->assertDontSee('INV-NO-WORKSPACE-FIXTURE'));

        $financeReader = $this->account(User::ROLE_EDITOR);
        $allowFinance = true;
        Gate::define('access-finance', static function (User $candidate) use ($financeReader, &$allowFinance): bool {
            return $allowFinance && $candidate->is($financeReader);
        });
        $this->actingAsWithMfa($financeReader)->get($detail)->assertOk()->assertSee('INV-STAFF-READ-FIXTURE');
        $this->get(route('admin.invoices.create'))->assertForbidden();
        $this->get(route('admin.invoices.create', ['entry_type' => 'expense']))->assertOk()->assertSeeText('Record expense');
        $allowFinance = false;
        $this->get($index)->assertForbidden()->assertDontSee('INV-STAFF-READ-FIXTURE');
        $this->get($detail)->assertForbidden()->assertDontSee('INV-STAFF-READ-FIXTURE');
    }

    public function test_client_can_only_open_invoices_explicitly_shared_with_the_exact_linked_account(): void
    {
        $client = $this->account('client');
        $other = $this->account('client');
        $workspace = $this->otherWorkspace();
        $shared = ['client_id' => $client->id, 'client_email' => $client->email, 'shared_with_client_at' => now()];
        $visible = $this->invoice('INV-OWN-SHARED-FIXTURE', $shared);
        $this->invoice('INV-SECOND-SHARED-FIXTURE', array_replace($shared, ['currency' => 'EUR', 'total' => '6.35']));
        $hidden = [
            'INV-FOREIGN-CLIENT-FIXTURE' => $this->invoice('INV-FOREIGN-CLIENT-FIXTURE', array_replace($shared, ['client_id' => $other->id])),
            'INV-SAME-ADDRESS-FIXTURE' => $this->invoice('INV-SAME-ADDRESS-FIXTURE', array_replace($shared, ['client_id' => null])),
            'INV-UNSHARED-FIXTURE' => $this->invoice('INV-UNSHARED-FIXTURE', array_replace($shared, ['shared_with_client_at' => null])),
            'INV-UNISSUED-FIXTURE' => $this->invoice('INV-UNISSUED-FIXTURE', array_replace($shared, ['issued_at' => null])),
            'INV-DRAFT-FIXTURE' => $this->invoice('INV-DRAFT-FIXTURE', array_replace($shared, ['status' => 'draft'])),
            'INV-VOID-FIXTURE' => $this->invoice('INV-VOID-FIXTURE', array_replace($shared, ['status' => 'voided'])),
            'INV-FUTURE-ISSUE-FIXTURE' => $this->invoice('INV-FUTURE-ISSUE-FIXTURE', array_replace($shared, ['issued_at' => now()->addDay()])),
            'INV-FUTURE-SHARE-FIXTURE' => $this->invoice('INV-FUTURE-SHARE-FIXTURE', array_replace($shared, ['shared_with_client_at' => now()->addDay()])),
            'INV-MALFORMED-STATE-FIXTURE' => $this->invoice('INV-MALFORMED-STATE-FIXTURE', array_replace($shared, ['status' => 'ISSUED'])),
            'INV-OTHER-WORKSPACE-FIXTURE' => $this->invoice('INV-OTHER-WORKSPACE-FIXTURE', array_replace($shared, ['workspace_id' => $workspace->id])),
        ];

        $this->post(route('portal.client.login.submit'), ['email' => $client->email, 'password' => 'password'])->assertRedirect(route('portal.client.home'));
        $listUrl = route('portal.client.invoices.index', ['client' => $other->id, 'workspace_id' => $workspace->id]);
        $response = $this->get($listUrl)->assertOk()->assertSee('INV-OWN-SHARED-FIXTURE')->assertSee('INV-SECOND-SHARED-FIXTURE');
        $this->assertSame(2, $response->viewData('invoices')->total());
        $this->assertSame('6.35', $response->viewData('currencyTotals')['EUR']['issued_total']);
        $this->assertPrivateNoStore($response);

        foreach ($hidden as $number => $id) {
            $response->assertDontSee($number);
            $missing = $this->get(route('portal.client.invoices.show', [$id, 'client' => $client->id]))->assertNotFound()->assertDontSee($number);
            $this->assertPrivateNoStore($missing);
        }
        $this->assertPrivateNoStore($this->get(route('portal.client.invoices.show', '18446744073709551616'))->assertNotFound());
        $this->get(route('portal.client.invoices.index', ['state' => 'draft']))->assertOk()
            ->assertViewHas('invoices', fn ($invoices) => $invoices->total() === 0)->assertSeeText('No matching invoices.');
        $detail = $this->get(route('portal.client.invoices.show', $visible))->assertOk()->assertSee('INV-OWN-SHARED-FIXTURE');
        $this->assertPrivateNoStore($detail);
        $this->get(route('admin.invoices.index'))->assertForbidden();

        $client->forceFill(['status' => 'suspended'])->save();
        $this->getJson(route('portal.client.invoices.show', $visible))->assertUnauthorized()->assertDontSee('INV-OWN-SHARED-FIXTURE');
    }

    public function test_hybrid_account_must_use_the_matching_portal_to_read_invoices(): void
    {
        $hybrid = $this->account(User::ROLE_SUPER_ADMIN);
        $hybrid->grantWorkspaceRole('client');
        $invoice = $this->invoice('INV-HYBRID-FIXTURE', ['client_id' => $hybrid->id, 'shared_with_client_at' => now()]);

        $this->actingAsWithMfa($hybrid);
        $this->get(route('admin.invoices.show', $invoice))->assertOk();
        $this->get(route('portal.client.invoices.index'))->assertForbidden()->assertDontSee('INV-HYBRID-FIXTURE');
        $this->get(route('portal.client.invoices.show', $invoice))->assertForbidden()->assertDontSee('INV-HYBRID-FIXTURE');

        $this->actingAsInPortal($hybrid, Portal::Client);
        $this->get(route('portal.client.invoices.show', $invoice))->assertOk();
        $this->get(route('admin.invoices.index'))->assertForbidden()->assertDontSee('INV-HYBRID-FIXTURE');
        $this->get(route('admin.invoices.show', $invoice))->assertForbidden()->assertDontSee('INV-HYBRID-FIXTURE');
    }

    public function test_invoice_totals_use_confirmed_payments_and_never_combine_currencies_or_guess_a_legacy_balance(): void
    {
        $unpaid = $this->invoice('INV-USD-UNPAID-FIXTURE', ['total' => '0.10', 'balance_due' => '9999.99']);
        $partial = $this->invoice('INV-USD-PARTIAL-FIXTURE', ['total' => '0.30', 'status' => 'partially_paid']);
        $paid = $this->invoice('INV-USD-PAID-FIXTURE', ['total' => '10.00', 'status' => 'paid', 'paid_amount' => '10.00']);
        $draft = $this->invoice('INV-USD-DRAFT-FIXTURE', ['total' => '99.99', 'status' => 'draft', 'issued_at' => null]);
        $void = $this->invoice('INV-USD-VOID-FIXTURE', ['total' => '88.88', 'status' => 'voided']);
        $future = $this->invoice('INV-USD-FUTURE-FIXTURE', ['total' => '100.00', 'issued_at' => now()->addDay()]);
        $this->invoice('INV-EUR-UNPAID-FIXTURE', ['total' => '8.00', 'currency' => 'EUR']);
        $legacy = $this->invoice('INV-EUR-LEGACY-FIXTURE', ['total' => '4.20', 'currency' => 'EUR', 'status' => 'paid', 'paid_amount' => '4.20', 'balance_due' => '0.00']);
        $this->payment($partial, '0.20', 'USD', confirmed: true);
        $this->payment($partial, '0.07', 'USD', confirmed: false);
        $this->payment($paid, '0.10', 'USD', confirmed: true);
        $this->payment($paid, '9.90', 'USD', confirmed: true);
        $this->payment($legacy, '0.20', 'EUR', confirmed: true);
        $this->payment($legacy, '4.00', null, confirmed: false);
        $this->payment($unpaid, '0.10', 'USD', confirmed: true);
        DB::table('invoice_payments')->where('invoice_id', $unpaid)->update(['confirmed_at' => now()->addDay()]);

        $response = $this->actingAsWithMfa($this->account(User::ROLE_SUPER_ADMIN))->get(route('admin.invoices.index'))->assertOk();
        $rows = $response->viewData('invoices')->keyBy('id');
        $this->assertSame('unpaid', $rows[$unpaid]->payment_state);
        $this->assertSame('0.10', $rows[$unpaid]->outstanding);
        $this->assertSame('partially_paid', $rows[$partial]->payment_state);
        $this->assertSame('0.10', $rows[$partial]->outstanding);
        $this->assertSame('paid', $rows[$paid]->payment_state);
        $this->assertSame('0.00', $rows[$paid]->outstanding);
        $this->assertSame('draft', $rows[$draft]->document_state);
        $this->assertNull($rows[$draft]->payment_state);
        $this->assertNull($rows[$draft]->outstanding);
        $this->assertSame('voided', $rows[$void]->document_state);
        $this->assertNull($rows[$void]->payment_state);
        $this->assertNull($rows[$void]->outstanding);
        $this->assertSame('verification_required', $rows[$future]->document_state);
        $this->assertNull($rows[$future]->outstanding);
        $this->assertSame('verification_required', $rows[$legacy]->payment_state);
        $this->assertNull($rows[$legacy]->outstanding);

        $asOf = now()->toDateTimeString();
        $totals = InvoiceWorkspace::currencyTotals(InvoiceWorkspace::scope(null, $asOf), $asOf);
        $this->assertEqualsCanonicalizing(['EUR', 'USD'], array_keys($totals));
        $this->assertSame(['issued_total' => '10.40', 'outstanding' => '0.20', 'unverified_count' => 0], $totals['USD']);
        $this->assertSame(['issued_total' => '12.20', 'outstanding' => null, 'unverified_count' => 1], $totals['EUR']);
        $response->assertDontSeeText('Totals by currency')
            ->assertSeeText('Verification required')->assertDontSee('9999.99')->assertDontSee('9,999.99');
        $this->assertDatabaseHas('invoices', ['id' => $unpaid, 'balance_due' => '9999.99']);
    }

    public function test_invoice_search_and_filters_share_one_scoped_record_set(): void
    {
        $client = $this->account('client');
        $otherClient = $this->account('client');
        $trending = ['client_id' => $client->id, 'project_reference' => 'Spring campaign', 'client_name' => 'North_10%! customer', 'total' => '12.34'];
        $start = $this->invoice('INV-FILTER-START', array_replace($trending, ['issue_date' => '2026-03-01']));
        $end = $this->invoice('INV-FILTER-END', array_replace($trending, ['issue_date' => '2026-03-31']));
        $this->invoice('INV-FILTER-OUTSIDE-DATES', array_replace($trending, ['issue_date' => '2026-02-28', 'due_date' => '2026-03-15']));
        $this->invoice('INV-FILTER-DIFFERENT-PROJECT', array_replace($trending, ['project_reference' => 'Spring campaign extended']));
        $this->invoice('INV-FILTER-DIFFERENT-CLIENT', array_replace($trending, ['client_id' => $otherClient->id]));
        $this->invoice('INV-FILTER-DIFFERENT-STATE', array_replace($trending, ['status' => 'draft', 'issued_at' => null]));
        $this->invoice('INV-FILTER-WILDCARD-FIXTURE', array_replace($trending, ['client_name' => 'NorthX10-extra! customer']));

        $query = ['q' => 'North_10%!', 'from' => '2026-03-01', 'to' => '2026-03-31', 'client' => $client->id, 'project' => 'Spring campaign', 'state' => 'issued'];
        $this->actingAsWithMfa($this->account(User::ROLE_SUPER_ADMIN));
        $result = $this->get(route('admin.invoices.index', $query))->assertOk();
        $this->assertEqualsCanonicalizing([$start, $end], $result->viewData('invoices')->pluck('id')->all());
        $result->assertSee('name="q"', false)->assertSee('"North_10%!"', false);
        $this->get(route('admin.invoices.index', ['q' => 'INV-FILTER-START']))->assertOk()
            ->assertViewHas('invoices', fn ($invoices): bool => $invoices->pluck('id')->all() === [$start]);
    }

    public function test_overdue_is_a_separate_collection_indicator_for_verified_positive_balances_after_the_due_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-05-15 00:00:20', 'UTC'));
        $client = $this->account('client');
        $outsideClient = $this->account('client');
        $shared = ['client_id' => $client->id, 'shared_with_client_at' => now()->subDay()];
        $past = ['due_date' => '2026-05-14'];
        $unpaid = $this->invoice('INV-DATE-YESTERDAY', array_replace($shared, $past, ['client_id' => $outsideClient->id]));
        $partial = $this->invoice('INV-DATE-PARTIAL', $past + $shared + ['status' => 'partially_paid']);
        $today = $this->invoice('INV-DATE-TODAY', ['due_date' => '2026-05-15'] + $shared);
        $tomorrow = $this->invoice('INV-DATE-TOMORROW', ['due_date' => '2026-05-16']);
        $paid = $this->invoice('INV-DATE-PAID', $past + ['status' => 'paid', 'paid_amount' => '5.00']);
        $noBalance = $this->invoice('INV-DATE-ZERO-BALANCE', $past + ['total' => '0.00', 'balance_due' => '0.00']);
        $unverified = $this->invoice('INV-DATE-UNVERIFIED', $past + ['status' => 'partially_paid']);
        $draft = $this->invoice('INV-DATE-DRAFT', $past + ['status' => 'draft', 'issued_at' => null]);
        $void = $this->invoice('INV-DATE-VOID', $past + ['status' => 'voided']);
        $malformed = $this->invoice('INV-DATE-INVALID-DAY', ['due_date' => '2026-04-31']);
        $this->payment($partial, '2.00', 'USD', confirmed: true);
        $this->payment($paid, '5.00', 'USD', confirmed: true);
        $this->payment($unverified, '2.00', null, confirmed: false);

        $this->actingAsWithMfa($this->account(User::ROLE_SUPER_ADMIN));
        $register = $this->get(route('admin.invoices.index'))->assertOk();
        $xpath = $this->invoiceHtml($register);
        $indicator = '//*[@data-invoice-collection-state="overdue"]';
        $this->assertCount(2, $xpath->query($indicator));
        foreach ([
            $unpaid => [true, 'Unpaid', '5.00'], $partial => [true, 'Partially paid', '3.00'],
            $today => [false, 'Unpaid', '5.00'], $tomorrow => [false, 'Unpaid', '5.00'],
            $paid => [false, 'Paid', '0.00'], $noBalance => [false, 'No balance due', '0.00'],
            $unverified => [false, 'Verification required', 'Unknown'], $draft => [false, 'Not applicable', 'Not applicable'],
            $void => [false, 'Not applicable', 'Not applicable'], $malformed => [false, 'Unpaid', '5.00'],
        ] as $id => [$overdue, $payment, $outstanding]) {
            $url = route('admin.invoices.show', $id);
            $item = '//*[@data-invoice-list]//li[h3/a[@href="'.$url.'"]]';
            $this->assertCount(1, $xpath->query($item));
            $this->assertCount($overdue ? 1 : 0, $xpath->query($item.$indicator));
            $this->assertSame($payment, $xpath->evaluate('normalize-space('.$item.'//*[@data-invoice-payment-state])'));
            $this->assertSame($outstanding, $xpath->evaluate('normalize-space('.$item.'//*[@data-invoice-outstanding])'));

            $detail = $this->get($url)->assertOk();
            $detailHtml = $this->invoiceHtml($detail);
            $this->assertCount($overdue ? 1 : 0, $detailHtml->query($indicator));
            $this->assertSame($payment, $detailHtml->evaluate('normalize-space(//*[@data-invoice-payment-state])'));
            if ($overdue) {
                $this->assertSame('Overdue', $detailHtml->evaluate('normalize-space('.$indicator.')'));
            }
        }

        $this->actingAsInPortal($client, Portal::Client);
        $clientList = $this->get(route('portal.client.invoices.index'))->assertOk()->assertDontSee('INV-DATE-YESTERDAY');
        $this->assertEqualsCanonicalizing([$partial, $today], $clientList->viewData('invoices')->pluck('id')->all());
        $this->assertCount(1, $this->invoiceHtml($clientList)->query($indicator));
        $this->assertCount(1, $this->invoiceHtml($this->get(route('portal.client.invoices.show', $partial))->assertOk())->query($indicator));
        $this->get(route('portal.client.invoices.show', $unpaid))->assertNotFound()->assertDontSee('INV-DATE-YESTERDAY');
        $this->assertDatabaseHas('invoices', ['id' => $partial, 'status' => 'partially_paid', 'balance_due' => '5.00']);
    }

    public function test_invoice_storage_outage_is_reported_without_exposing_records_or_sql(): void
    {
        $invoice = $this->invoice('INV-UNAVAILABLE-SOURCE-FIXTURE');
        $this->actingAsWithMfa($this->account(User::ROLE_SUPER_ADMIN));
        Schema::rename('invoices', 'invoices_outage_fixture');
        try {
            foreach ([route('admin.invoices.index'), route('admin.invoices.show', $invoice)] as $url) {
                $response = $this->get($url)->assertStatus(503)->assertViewIs('invoices.unavailable')
                    ->assertHeader('Referrer-Policy', 'strict-origin')->assertDontSee('SQLSTATE')->assertDontSee('INV-UNAVAILABLE-SOURCE-FIXTURE');
                $this->assertPrivateNoStore($response);
            }
        } finally {
            Schema::rename('invoices_outage_fixture', 'invoices');
        }
    }

    public function test_staff_register_filters_invoices_and_expenses_and_only_offers_safe_completions(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-02 10:00:00'));
        $owner = $this->account(User::ROLE_SUPER_ADMIN);
        $pending = $this->invoice('INV-OPEN');
        $paid = $this->invoice('INV-CONFIRMED', ['status' => 'paid', 'paid_amount' => '5.00', 'balance_due' => '0.00']);
        $this->invoice('INV-LEGACY-PAID', ['status' => 'paid', 'paid_amount' => '5.00', 'balance_due' => '0.00']);
        $awaiting = $this->invoice('INV-AWAITING-RECEIPT');
        $legacyPending = $this->invoice('INV-LEGACY-OPEN');
        DB::table('finance_ledger_events')->insert([
            'workspace_id' => Workspace::defaultId(),
            'event_key' => 'issue:'.$pending,
            'event_type' => 'issue',
            'invoice_id' => $pending,
            'debit_account' => 'accounts_receivable',
            'credit_account' => 'earned_revenue',
            'currency' => 'USD',
            'amount' => '5.00',
            'reason' => 'Issued register fixture',
            'created_at' => now(),
        ]);
        $this->payment($paid, '5.00', 'USD', confirmed: true);
        $this->payment($awaiting, '2.00', 'USD', confirmed: false);

        $finance = app(FinanceService::class);
        $expenseData = [
            'incurred_date' => '2026-06-02',
            'amount' => '25.00',
            'currency' => 'BDT',
            'description' => 'Production expense',
        ];
        $unpaidExpense = $finance->createExpense($owner, $expenseData + ['vendor_name' => 'Awaiting supplier']);
        $paidExpense = $finance->createExpense($owner, $expenseData + ['vendor_name' => 'Settled supplier']);
        $finance->approveAndPostExpense($owner, $paidExpense->id);

        $this->actingAsWithMfa($owner);
        $pendingPage = $this->get(route('admin.invoices.index', ['payment' => 'pending']))->assertOk();
        $this->assertEqualsCanonicalizing([$pending, $awaiting, $legacyPending], $pendingPage->viewData('invoices')->pluck('id')->all());
        $this->assertNull($pendingPage->viewData('expenses'));
        $pendingPage
            ->assertSee('data-completion-amount="5.00"', false)
            ->assertSee(route('admin.invoices.complete-payment', $pending))
            ->assertDontSee(route('admin.invoices.complete-payment', $awaiting))
            ->assertDontSee(route('admin.invoices.complete-payment', $legacyPending))
            ->assertSeeText('Review payment');

        $paidPage = $this->get(route('admin.invoices.index', ['payment' => 'paid']))->assertOk();
        $this->assertSame([$paid], $paidPage->viewData('invoices')->pluck('id')->all());
        $this->assertNull($paidPage->viewData('expenses'));
        $paidPage->assertSee('data-register-status="paid"', false)->assertDontSee('data-billing-complete ', false);
        $pendingExpenses = $this->get(route('admin.invoices.index', ['entry_type' => 'expense', 'payment' => 'pending', 'q' => 'Awaiting supplier']))->assertOk()
            ->assertSeeText('Awaiting supplier')->assertDontSee('INV-OPEN')->assertDontSeeText('Settled supplier')
            ->assertSee(route('admin.finance.expenses.approve', $unpaidExpense->id));
        $this->assertSame([$unpaidExpense->id], $pendingExpenses->viewData('expenses')->pluck('id')->all());
        $paidExpenses = $this->get(route('admin.invoices.index', ['entry_type' => 'expense', 'payment' => 'paid']))->assertOk();
        $this->assertSame([$paidExpense->id], $paidExpenses->viewData('expenses')->pluck('id')->all());
        $this->get(route('admin.invoices.index', ['entry_type' => 'income']))->assertOk()
            ->assertSee('INV-OPEN')->assertDontSeeText('Awaiting supplier');

        $this->post(route('admin.invoices.complete-payment', $pending), [
            'expected_outstanding' => '5.00', 'register_entry_type' => 'income', 'register_payment' => 'pending',
        ], ['Referer' => url('/')])->assertRedirect(route('admin.invoices.index', [
            'view' => 'register', 'entry_type' => 'income', 'payment' => 'pending',
        ]))->assertSessionHasNoErrors();
        $this->post(route('admin.finance.expenses.approve', $unpaidExpense->id), [
            'register_entry_type' => 'expense', 'register_payment' => 'pending',
        ], ['Referer' => url('/')])->assertRedirect(route('admin.invoices.index', [
            'view' => 'register', 'entry_type' => 'expense', 'payment' => 'pending',
        ]))->assertSessionHasNoErrors();
    }

    private function account(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }

    private function otherWorkspace(): Workspace
    {
        return Workspace::query()->create(['slug' => 'private-invoice-workspace', 'name' => 'Private invoice workspace']);
    }

    private function invoice(string $number, array $overrides = []): int
    {
        return DB::table('invoices')->insertGetId(array_replace([
            'workspace_id' => Workspace::defaultId(),
            'invoice_number' => $number,
            'client_name' => 'Customer fixture '.$number,
            'issue_date' => '2026-03-12',
            'due_date' => '2026-04-12',
            'issued_at' => '2026-03-12 12:00:00',
            'status' => 'issued',
            'currency' => 'USD',
            'total' => '5.00',
            'balance_due' => '5.00',
        ], $overrides));
    }

    private function payment(int $invoice, string $amount, ?string $currency, bool $confirmed): void
    {
        DB::table('invoice_payments')->insert([
            'invoice_id' => $invoice, 'amount' => $amount, 'currency' => $currency, 'payment_date' => '2026-03-22',
            'confirmed_at' => $confirmed ? '2026-03-22 10:00:00' : null,
        ]);
    }

    private function assertPrivateNoStore(TestResponse $response): void
    {
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    private function invoiceHtml(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}

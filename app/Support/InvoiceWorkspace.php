<?php

namespace App\Support;

use App\Models\Workspace;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class InvoiceWorkspace
{
    private const ISSUED_STATUSES = ['issued', 'partially_paid', 'paid'];

    public static function registerReturnUrl(mixed $entryType, mixed $payment): string
    {
        return route('admin.invoices.index', [
            'view' => 'register',
            'entry_type' => in_array($entryType, ['all', 'income', 'expense'], true) ? $entryType : 'all',
            'payment' => in_array($payment, ['all', 'paid', 'pending'], true) ? $payment : 'all',
        ]);
    }

    public static function scope(?int $clientId, string $asOf): Builder
    {
        $query = DB::table('invoices')->where('workspace_id', Workspace::defaultId());
        if ($clientId === null) {
            return $query;
        }

        return self::issued($query, $asOf)
            ->where('client_id', $clientId)
            ->where('shared_with_client_at', '<=', $asOf);
    }

    public static function filter(Builder $scope, array $filters, string $asOf): Builder
    {
        $query = clone $scope;
        if (isset($filters['q'])) {
            $pattern = '%'.strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $search) => $search
                ->whereRaw("invoice_number LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("client_name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("project_reference LIKE ? ESCAPE '!'", [$pattern]));
        }
        if (isset($filters['from'])) {
            $query->where('issue_date', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->where('issue_date', '<=', $filters['to']);
        }
        if (isset($filters['client'])) {
            $query->where('client_id', $filters['client']);
        }
        if (isset($filters['project'])) {
            $query->where('project_reference', $filters['project']);
        }
        if (($filters['payment'] ?? null) === 'paid') {
            self::filterPaid($query, $asOf);
        }
        if (($filters['payment'] ?? null) === 'pending') {
            self::outstanding($query, $asOf);
        }
        if (($filters['state'] ?? null) === 'issued') {
            return self::issued($query, $asOf);
        }
        if (($filters['state'] ?? null) === 'outstanding') {
            return self::outstanding($query, $asOf);
        }
        if (isset($filters['state'])) {
            self::whereStatus($query, [$filters['state']]);
        }

        return $query;
    }

    private static function outstanding(Builder $query, string $asOf): Builder
    {
        return self::whereStatus($query, ['issued', 'partially_paid'])
            ->where('issued_at', '<=', $asOf)
            ->whereNull('written_off_at');
    }

    private static function filterPaid(Builder $query, string $asOf): void
    {
        $confirmed = DB::table('invoice_payments')
            ->selectRaw('COALESCE(SUM(amount), 0)')
            ->whereColumn('invoice_id', 'invoices.id')->whereColumn('currency', 'invoices.currency')
            ->whereNull('reversed_at')->where('confirmed_at', '<=', $asOf)->where('amount', '>', 0);
        $credits = DB::table('invoice_credits')
            ->selectRaw('COALESCE(SUM(amount), 0)')
            ->whereColumn('invoice_id', 'invoices.id')->whereColumn('currency', 'invoices.currency')
            ->where('status', 'applied');

        self::whereStatus($query, ['paid'])->where('issued_at', '<=', $asOf)->whereNull('written_off_at')
            ->where('total', '>', 0)->where($confirmed, '>', 0)
            ->where($confirmed, '>=', DB::raw('invoices.paid_amount'))
            ->whereRaw('invoices.total <= ('.$confirmed->toSql().') + ('.$credits->toSql().')', [
                ...$confirmed->getBindings(), ...$credits->getBindings(),
            ]);
    }

    public static function page(Builder $filter, array $filters, string $asOf, bool $paymentActions = false): LengthAwarePaginator
    {
        $invoices = self::rows($filter)->orderByDesc('issue_date')->orderByDesc('id')
            ->paginate(25)->appends($filters);
        $entries = self::project($invoices->getCollection(), $asOf);
        if ($paymentActions) {
            self::markCompletable($entries);
        }
        $invoices->setCollection($entries);

        return $invoices;
    }

    private static function markCompletable(Collection $invoices): void
    {
        $candidates = $invoices->filter(static fn (stdClass $invoice): bool => $invoice->document_state === 'issued'
            && ! $invoice->written_off && ! $invoice->has_payment_for_review
            && in_array($invoice->payment_state, ['unpaid', 'partially_paid'], true));
        if ($candidates->isEmpty()) {
            return;
        }

        $issued = DB::table('finance_ledger_events')
            ->where('workspace_id', Workspace::defaultId())
            ->where('event_type', 'issue')->where('debit_account', 'accounts_receivable')
            ->whereIn('event_key', $candidates->map(static fn (stdClass $invoice): string => 'issue:'.$invoice->id))
            ->pluck('event_key', 'invoice_id');
        foreach ($candidates as $invoice) {
            $invoice->can_complete_payment = $issued->get($invoice->id) === 'issue:'.$invoice->id;
        }
    }

    public static function find(Builder $scope, string $id, string $asOf): stdClass
    {
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404, '', ['Cache-Control' => 'private, no-store']);
        $invoice = self::rows($scope)->where('id', $id)->first();
        abort_if($invoice === null, 404, '', ['Cache-Control' => 'private, no-store']);

        return self::project(collect([$invoice]), $asOf)->first();
    }

    public static function clientOptions(Builder $scope): array
    {
        return (clone $scope)->whereNotNull('client_id')
            ->select('client_id')->selectRaw('MIN(client_name) AS option_name')->groupBy('client_id')
            ->orderBy('option_name')->orderBy('client_id')->pluck('option_name', 'client_id')->all();
    }

    public static function currencyTotals(Builder $filter, string $asOf): array
    {
        $totals = [];
        self::issued(self::rows($filter), $asOf)->chunkById(200, function (Collection $rows) use (&$totals, $asOf): void {
            foreach (self::project($rows, $asOf) as $invoice) {
                if ($invoice->currency === null) {
                    continue;
                }
                $currency = $invoice->currency;
                $totals[$currency] ??= ['issued_total' => BigDecimal::of('0.00'), 'outstanding' => BigDecimal::of('0.00'), 'unverified_count' => 0];

                $issued = self::money($invoice->total);
                if ($issued === null || $issued->isNegative()) {
                    $totals[$currency]['issued_total'] = null;
                } else {
                    $totals[$currency]['issued_total'] = $totals[$currency]['issued_total']?->plus($issued);
                }
                if ($invoice->outstanding === null) {
                    $totals[$currency]['outstanding'] = null;
                    $totals[$currency]['unverified_count']++;
                } else {
                    $totals[$currency]['outstanding'] = $totals[$currency]['outstanding']?->plus($invoice->outstanding);
                }
            }
        });
        ksort($totals);

        return array_map(static fn (array $total): array => [
            'issued_total' => $total['issued_total']?->__toString(),
            'outstanding' => $total['outstanding']?->__toString(),
            'unverified_count' => $total['unverified_count'],
        ], $totals);
    }

    private static function rows(Builder $query): Builder
    {
        $type = self::textCast($query);

        return (clone $query)->select([
            'id', 'invoice_number', 'client_name', 'issue_date', 'due_date', 'currency',
            'status', 'issued_at', 'project_reference', 'pdf_status', 'pdf_error',
            'written_off_at', 'written_off_reason', 'credit_applied_amount', 'overpayment_credit_amount',
        ])->selectRaw("CAST(total AS {$type}) AS total, CAST(paid_amount AS {$type}) AS paid_amount");
    }

    private static function issued(Builder $query, string $asOf): Builder
    {
        return self::whereStatus($query, self::ISSUED_STATUSES)->where('issued_at', '<=', $asOf);
    }

    private static function whereStatus(Builder $query, array $statuses): Builder
    {
        // MySQL's default collation can compare mixed-case strings as the same state.
        $column = self::usesMySql($query) ? DB::raw('CAST(status AS BINARY)') : 'status';

        return $query->whereIn($column, $statuses);
    }

    private static function textCast(Builder $query): string
    {
        return self::usesMySql($query) ? 'CHAR' : 'VARCHAR(64)';
    }

    private static function usesMySql(Builder $query): bool
    {
        return in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    private static function documentState(stdClass $invoice, string $asOf): string
    {
        if (in_array($invoice->status, ['draft', 'voided'], true)) {
            return $invoice->status;
        }

        return $invoice->issued_at !== null && $invoice->issued_at <= $asOf && in_array($invoice->status, self::ISSUED_STATUSES, true)
            ? 'issued' : 'verification_required';
    }

    private static function project(Collection $invoices, string $asOf): Collection
    {
        $issuedIds = $invoices->filter(static fn (stdClass $row): bool => self::documentState($row, $asOf) === 'issued')->pluck('id');
        $query = DB::table('invoice_payments');
        $type = self::textCast($query);
        $payments = $issuedIds->isEmpty() ? collect() : $query->whereIn('invoice_id', $issuedIds)
            ->get(['invoice_id', 'currency', 'confirmed_at', 'reversed_at', 'ambiguous_reference', DB::raw("CAST(amount AS {$type}) AS amount")])->groupBy('invoice_id');

        $credits = $issuedIds->isEmpty() ? collect() : DB::table('invoice_credits')
            ->whereIn('invoice_id', $issuedIds)
            ->where('status', 'applied')
            ->get(['invoice_id', 'currency', DB::raw("CAST(amount AS {$type}) AS amount")])->groupBy('invoice_id');

        return $invoices->map(static function (stdClass $row) use ($payments, $credits, $asOf): stdClass {
            $documentState = self::documentState($row, $asOf);
            $total = self::money($row->total);
            $currency = self::currency($row->currency);
            $invoicePayments = $payments->get($row->id, collect());
            [$paymentState, $outstanding] = $documentState === 'issued'
                ? self::paymentState($row, $total, $currency, $invoicePayments, $credits->get($row->id, collect()), $asOf)
                : [null, null];

            return (object) [
                'id' => $row->id,
                'invoice_number' => $row->invoice_number,
                'client_name' => $row->client_name,
                'issue_date' => $row->issue_date,
                'due_date' => $row->due_date,
                'currency' => $currency,
                'total' => $total?->__toString(),
                'outstanding' => $outstanding?->__toString(),
                'payment_state' => $paymentState,
                'has_payment_for_review' => $invoicePayments->contains(static fn (stdClass $payment): bool =>
                    $payment->reversed_at === null && ($payment->confirmed_at === null || $payment->confirmed_at > $asOf || $payment->ambiguous_reference)),
                'document_state' => $documentState,
                'collection_state' => $outstanding?->isPositive() && self::dueDateHasPassed($row->due_date, $asOf) ? 'overdue' : null,
                'written_off' => ($row->written_off_at ?? null) !== null,
                'written_off_reason' => $row->written_off_reason ?? null,
                'credit_applied' => $row->credit_applied_amount ?? '0.00',
                'overpayment_credit' => $row->overpayment_credit_amount ?? '0.00',
                'pdf_status' => $row->pdf_status ?? 'pending',
                'pdf_error' => $row->pdf_error ?? null,
                'project_reference' => $row->project_reference,
            ];
        });
    }

    private static function dueDateHasPassed(?string $dueDate, string $asOf): bool
    {
        if ($dueDate === null || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $dueDate) !== 1 || $dueDate >= substr($asOf, 0, 10)) {
            return false;
        }

        [$year, $month, $day] = explode('-', $dueDate);

        return checkdate((int) $month, (int) $day, (int) $year);
    }

    private static function paymentState(stdClass $invoice, ?BigDecimal $total, ?string $currency, Collection $payments, Collection $credits, string $asOf): array
    {
        $legacyPaid = self::money($invoice->paid_amount);
        if ($total === null || $total->isNegative() || $currency === null || $legacyPaid === null || $legacyPaid->isNegative()) {
            return ['verification_required', null];
        }

        $confirmed = BigDecimal::of('0.00');
        foreach ($payments as $payment) {
            if (($payment->reversed_at ?? null) !== null) {
                continue;
            }
            $paymentCurrency = self::currency($payment->currency);
            $confirmedAsOf = $payment->confirmed_at !== null && $payment->confirmed_at <= $asOf;
            if (! $confirmedAsOf && $paymentCurrency !== null) {
                continue;
            }
            $amount = self::money($payment->amount);
            if (! $confirmedAsOf || $currency !== $paymentCurrency || $amount === null || ! $amount->isPositive()) {
                return ['verification_required', null];
            }
            $confirmed = $confirmed->plus($amount);
        }

        $credited = BigDecimal::of('0.00');
        foreach ($credits as $credit) {
            if (self::currency($credit->currency) === $currency && ($amt = self::money($credit->amount)) !== null) {
                $credited = $credited->plus($amt);
            }
        }

        $settled = $confirmed->plus($credited);
        $outstanding = $total->minus($settled);
        if ($outstanding->isNegative()) {
            $outstanding = BigDecimal::of('0.00');
        }
        if ($legacyPaid->isGreaterThan($confirmed)
            || ($invoice->status === 'paid' && $outstanding->isPositive())
            || ($invoice->status === 'partially_paid' && $confirmed->isZero())) {
            return ['verification_required', null];
        }

        return [match (true) {
            $total->isZero() => 'no_balance_due',
            $confirmed->isZero() && $credited->isZero() => 'unpaid',
            $confirmed->isZero() && $credited->isPositive() && $outstanding->isZero() => 'settled_by_credits',
            $outstanding->isZero() => 'paid',
            default => 'partially_paid',
        }, $outstanding];
    }

    private static function currency(?string $value): ?string
    {
        $code = strtoupper(trim($value ?? ''));

        return preg_match('/\A[A-Z]{3}\z/', $code) === 1 ? $code : null;
    }

    private static function money(?string $value): ?BigDecimal
    {
        try {
            return $value === null ? null : BigDecimal::of($value)->toScale(2);
        } catch (MathException) {
            return null;
        }
    }
}

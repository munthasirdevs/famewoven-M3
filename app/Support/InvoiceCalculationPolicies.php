<?php

namespace App\Support;

use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

final class InvoiceCalculationPolicies
{
    public static function choices(int $workspace): array
    {
        return array_map(static fn (array $policy): string => $policy['label'].' ('.$policy['currency'].')', self::approved($workspace));
    }

    public static function preview(int $workspace, array $draft): array
    {
        $policies = self::approved($workspace);
        $policy = $policies[$draft['calculation_policy'] ?? ''] ?? null;
        if ($policy === null) {
            return self::unavailable($policies === []
                ? 'Totals are unavailable until an invoice calculation policy is approved.'
                : 'Select an approved calculation policy in the draft editor to calculate totals.');
        }
        if ($draft['currency'] !== $policy['currency']) {
            return self::unavailable('The selected calculation policy applies to '.$policy['currency'].'. Choose the matching currency or policy in the draft editor.');
        }

        $kind = $draft['discount_kind'] ?? '';
        $discountValue = $draft['discount_value'] ?? '';
        if (($kind === '') !== ($discountValue === '')) {
            return self::unavailable('Choose a discount type and enter its value, or clear both discount fields.');
        }

        $lines = array_map(static fn (array $line): array => [
            'quantity' => $line['quantity'] ?? '', 'unit_price' => $line['unit_price'] ?? '',
        ], $draft['items']);
        try {
            $calculation = InvoiceCalculator::calculate(
                $lines,
                $policy['currency'],
                $policy['currency_scale'],
                $policy['money_rounding'],
                $policy['tax_rounding'],
                $policy['tax_mode'],
                $policy['tax_rate'],
                $kind === '' ? null : ['kind' => $kind, 'value' => $discountValue],
            );
        } catch (InvalidArgumentException $error) {
            return self::unavailable($error->getMessage());
        }

        return [
            'calculation' => $calculation + ['policy_label' => $policy['label'], 'tax_mode' => $policy['tax_mode']],
            'calculationProblem' => null,
        ];
    }

    private static function unavailable(string $reason): array
    {
        return ['calculation' => null, 'calculationProblem' => $reason];
    }

    public static function resolvePolicy(int $workspace, string $policyKey): ?array
    {
        return self::approved($workspace)[$policyKey] ?? null;
    }

    private static function approved(int $workspace): array
    {
        $configured = config('invoices.calculation_policies.'.$workspace, []);
        if (! is_array($configured)) {
            $configured = [];
        }

        if (Schema::hasTable('invoice_calculation_policies')) {
            $rows = DB::table('invoice_calculation_policies')
                ->where('workspace_id', $workspace)
                ->where('status', 'approved')
                ->get();

            foreach ($rows as $row) {
                if (! array_key_exists($row->policy_key, $configured)) {
                    $configured[$row->policy_key] = [
                        'label' => $row->label,
                        'approval_reference' => $row->approval_reference,
                        'currency' => $row->currency,
                        'currency_scale' => (int) $row->currency_scale,
                        'method' => $row->method,
                        'money_rounding' => $row->money_rounding,
                        'tax_rounding' => $row->tax_rounding,
                        'tax_mode' => $row->tax_mode,
                        'tax_rate' => $row->tax_rate,
                        'revenue_recognition' => $row->revenue_recognition,
                    ];
                }
            }
        }

        $roundingModes = array_column(RoundingMode::cases(), null, 'name');
        $approved = [];
        foreach ($configured as $version => $policy) {
            if (preg_match('/\A[a-z0-9][a-z0-9._-]{0,63}\z/', (string) $version) !== 1 || ! is_array($policy)) {
                continue;
            }

            $label = $policy['label'] ?? null;
            $reference = $policy['approval_reference'] ?? null;
            $currency = $policy['currency'] ?? null;
            $scale = $policy['currency_scale'] ?? null;
            $mode = $policy['tax_mode'] ?? null;
            $rate = $policy['tax_rate'] ?? null;
            $money = $policy['money_rounding'] ?? null;
            $tax = $policy['tax_rounding'] ?? null;
            $recognition = $policy['revenue_recognition'] ?? 'earned';
            if (! is_string($label) || trim($label) === '' || mb_strlen($label) > 100
                || ! is_string($reference) || trim($reference) === ''
                || ! is_string($currency) || preg_match('/\A[A-Z]{3}\z/', $currency) !== 1
                || ! is_int($scale) || $scale < 0 || $scale > 6
                || ($policy['method'] ?? null) !== 'round_lines_discount_then_invoice_tax'
                || ! is_string($money) || ! isset($roundingModes[$money]) || ! is_string($tax) || ! isset($roundingModes[$tax])
                || ! in_array($recognition, ['earned', 'deferred'], true)
                || ! self::validTax($mode, $rate)) {
                continue;
            }

            $approved[$version] = [
                'label' => $label, 'currency' => $currency, 'currency_scale' => $scale, 'tax_mode' => $mode, 'tax_rate' => $rate,
                'money_rounding' => $roundingModes[$money], 'tax_rounding' => $roundingModes[$tax],
                'revenue_recognition' => $recognition,
            ];
        }

        return $approved;
    }

    private static function validTax(mixed $mode, mixed $rate): bool
    {
        return $mode === 'none' ? $rate === null
            : in_array($mode, ['inclusive', 'exclusive'], true) && is_string($rate)
                && preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,6})?\z/', $rate) === 1;
    }
}

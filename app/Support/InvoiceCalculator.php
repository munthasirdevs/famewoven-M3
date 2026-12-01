<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

class InvoiceCalculator
{
    /**
     * Round each line before summing, deduct the discount, then round tax once for the invoice.
     */
    public static function calculate(
        array $lines,
        string $currency,
        int $currencyScale,
        RoundingMode $moneyRounding,
        RoundingMode $taxRounding,
        string $taxMode,
        mixed $taxRate = null,
        ?array $discount = null,
    ): array {
        if (! array_is_list($lines) || $lines === [] || count($lines) > 100) {
            throw new InvalidArgumentException('An invoice must contain a list of one to 100 lines.');
        }
        if (preg_match('/\A[A-Z]{3}\z/', $currency) !== 1 || $currencyScale < 0 || $currencyScale > 6) {
            throw new InvalidArgumentException('Supply a three-letter currency code and a currency scale from zero to six.');
        }

        try {
            $rate = self::taxRate($taxMode, $taxRate);
            $zero = BigDecimal::of(0)->toScale($currencyScale);
            $subtotal = $zero;
            $lineAmounts = [];
            foreach ($lines as $line) {
                $amount = self::extension($line, $currency)->toScale($currencyScale, $moneyRounding);
                $lineAmounts[] = (string) $amount;
                $subtotal = $subtotal->plus($amount);
            }

            $discountAmount = $discount === null ? $zero : self::discountAmount($discount, $subtotal, $currencyScale, $moneyRounding);
            $discounted = $subtotal->minus($discountAmount);
            $inclusive = $taxMode === 'inclusive';
            $tax = $zero;
            if ($rate !== null) {
                $denominator = $inclusive ? BigDecimal::of(100)->plus($rate) : 100;
                $tax = $discounted->multipliedBy($rate)->dividedBy($denominator, $currencyScale, $taxRounding);
            }

            return [
                'currency' => $currency,
                'line_amounts' => $lineAmounts,
                'subtotal' => (string) $subtotal,
                'discount' => (string) $discountAmount,
                'net' => (string) ($inclusive ? $discounted->minus($tax) : $discounted),
                'tax' => (string) $tax,
                'total' => (string) ($inclusive ? $discounted : $discounted->plus($tax)),
            ];
        } catch (MathException $error) {
            throw new InvalidArgumentException('The amounts do not fit the specified precision and rounding policy.', previous: $error);
        }
    }

    private static function extension(mixed $line, string $currency): BigDecimal
    {
        if (! is_array($line) || array_diff_key($line, ['quantity' => true, 'unit_price' => true, 'currency' => true]) !== []) {
            throw new InvalidArgumentException('Each line accepts only quantity, unit price, and an optional currency.');
        }
        if (array_key_exists('currency', $line) && $line['currency'] !== $currency) {
            throw new InvalidArgumentException('Every line must use the invoice currency.');
        }

        return self::decimal($line['quantity'] ?? null, 'Quantity')
            ->multipliedBy(self::decimal($line['unit_price'] ?? null, 'Unit price'));
    }

    private static function discountAmount(array $discount, BigDecimal $subtotal, int $scale, RoundingMode $rounding): BigDecimal
    {
        if (array_diff_key($discount, ['kind' => true, 'value' => true]) !== []
            || ! in_array($discount['kind'] ?? null, ['fixed', 'percent'], true)) {
            throw new InvalidArgumentException('Specify a fixed or percentage discount.');
        }

        $value = self::decimal($discount['value'] ?? null, 'Discount');
        if ($discount['kind'] === 'fixed') {
            if ($value->isGreaterThan($subtotal)) {
                throw new InvalidArgumentException('The fixed discount cannot exceed the subtotal.');
            }

            return $value->toScale($scale, RoundingMode::Unnecessary);
        }
        if ($value->isGreaterThan(100)) {
            throw new InvalidArgumentException('A percentage discount cannot exceed 100 percent.');
        }

        return $subtotal->multipliedBy($value)->dividedBy(100, $scale, $rounding);
    }

    private static function taxRate(string $mode, mixed $rate): ?BigDecimal
    {
        if ($mode === 'none' && $rate === null) {
            return null;
        }
        if (! in_array($mode, ['inclusive', 'exclusive'], true)) {
            throw new InvalidArgumentException('Specify one tax mode. A tax rate is allowed only with inclusive or exclusive tax.');
        }

        return self::decimal($rate, 'Tax rate');
    }

    private static function decimal(mixed $value, string $label): BigDecimal
    {
        if (! is_string($value) || preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,6})?\z/', $value) !== 1) {
            throw new InvalidArgumentException("{$label} must be a nonnegative decimal string with at most 12 whole and six fractional digits.");
        }

        return BigDecimal::of($value);
    }
}

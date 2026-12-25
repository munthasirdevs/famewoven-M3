<?php

namespace Tests\Unit;

use App\Support\InvoiceCalculator;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InvoiceCalculatorTest extends TestCase
{
    public function test_the_specification_example_discounts_the_invoice_before_exclusive_tax(): void
    {
        $result = InvoiceCalculator::calculate([
            ['quantity' => '2', 'unit_price' => '10000'],
            ['quantity' => '1', 'unit_price' => '5000', 'currency' => 'BDT'],
        ], 'BDT', 2, RoundingMode::HalfUp, RoundingMode::HalfUp, 'exclusive', '5', ['kind' => 'percent', 'value' => '10']);

        $this->assertSame([
            'currency' => 'BDT', 'line_amounts' => ['20000.00', '5000.00'], 'subtotal' => '25000.00',
            'discount' => '2500.00', 'net' => '22500.00', 'tax' => '1125.00', 'total' => '23625.00',
        ], $result);
    }

    public function test_exclusive_tax_is_rounded_once_on_the_discounted_invoice_subtotal(): void
    {
        $lines = array_fill(0, 2, ['quantity' => '1', 'unit_price' => '0.05']);
        $undiscounted = InvoiceCalculator::calculate($lines, 'USD', 2, RoundingMode::HalfUp, RoundingMode::HalfUp, 'exclusive', '10');
        $this->assertSame([
            'currency' => 'USD', 'line_amounts' => ['0.05', '0.05'], 'subtotal' => '0.10',
            'discount' => '0.00', 'net' => '0.10', 'tax' => '0.01', 'total' => '0.11',
        ], $undiscounted);

        $discounted = InvoiceCalculator::calculate($lines, 'USD', 2, RoundingMode::HalfUp, RoundingMode::HalfUp, 'exclusive', '10', [
            'kind' => 'fixed', 'value' => '0.010000',
        ]);
        $this->assertSame([
            'currency' => 'USD', 'line_amounts' => ['0.05', '0.05'], 'subtotal' => '0.10',
            'discount' => '0.01', 'net' => '0.09', 'tax' => '0.01', 'total' => '0.10',
        ], $discounted);
    }

    public function test_inclusive_tax_is_extracted_from_the_discounted_gross_and_net_is_the_remainder(): void
    {
        $result = InvoiceCalculator::calculate([
            ['quantity' => '1', 'unit_price' => '120'],
        ], 'USD', 2, RoundingMode::HalfUp, RoundingMode::HalfUp, 'inclusive', '20', ['kind' => 'percent', 'value' => '10']);
        $this->assertSame([
            'currency' => 'USD', 'line_amounts' => ['120.00'], 'subtotal' => '120.00',
            'discount' => '12.00', 'net' => '90.00', 'tax' => '18.00', 'total' => '108.00',
        ], $result);

        $tie = InvoiceCalculator::calculate([
            ['quantity' => '1', 'unit_price' => '0.03'],
        ], 'USD', 2, RoundingMode::HalfUp, RoundingMode::HalfUp, 'inclusive', '20');
        $this->assertSame([
            'currency' => 'USD', 'line_amounts' => ['0.03'], 'subtotal' => '0.03',
            'discount' => '0.00', 'net' => '0.02', 'tax' => '0.01', 'total' => '0.03',
        ], $tie);
    }

    public function test_money_and_tax_can_use_different_rounding_modes(): void
    {
        $result = InvoiceCalculator::calculate([
            ['quantity' => '1', 'unit_price' => '1.005'],
        ], 'USD', 2, RoundingMode::HalfEven, RoundingMode::HalfUp, 'exclusive', '0.5', ['kind' => 'percent', 'value' => '0.5']);
        $this->assertSame([
            'currency' => 'USD', 'line_amounts' => ['1.00'], 'subtotal' => '1.00',
            'discount' => '0.00', 'net' => '1.00', 'tax' => '0.01', 'total' => '1.01',
        ], $result);
    }

    #[DataProvider('currencyPrecisionExamples')]
    public function test_exact_extensions_round_once_to_the_explicit_currency_precision(
        string $currency,
        int $scale,
        array $lines,
        array $extensions,
        string $subtotal,
        string $zero,
    ): void {
        $this->assertSame([
            'currency' => $currency, 'line_amounts' => $extensions, 'subtotal' => $subtotal,
            'discount' => $zero, 'net' => $subtotal, 'tax' => $zero, 'total' => $subtotal,
        ], InvoiceCalculator::calculate($lines, $currency, $scale, RoundingMode::HalfUp, RoundingMode::HalfUp, 'none'));
    }

    public static function currencyPrecisionExamples(): array
    {
        return [
            'zero decimal half-unit boundary' => ['JPY', 0, [
                ['quantity' => '1', 'unit_price' => '0.4999'],
                ['quantity' => '1', 'unit_price' => '0.50'],
                ['quantity' => '0.5', 'unit_price' => '1'],
            ], ['0', '1', '1'], '2', '0'],
            'multiply first and round each line' => ['USD', 2, [
                ['quantity' => '0.125', 'unit_price' => '9.999'],
                ['quantity' => '1', 'unit_price' => '0.0049'],
                ['quantity' => '1', 'unit_price' => '0.005'],
            ], ['1.25', '0.00', '0.01'], '1.26', '0.00'],
            'three decimal precision' => ['BHD', 3, [
                ['quantity' => '1', 'unit_price' => '0.0005'],
                ['quantity' => '1', 'unit_price' => '1.234567'],
            ], ['0.001', '1.235'], '1.236', '0.000'],
            'six decimals and precision beyond a float' => ['XTS', 6, [
                ['quantity' => '0.000001', 'unit_price' => '0.5'],
                ['quantity' => '1', 'unit_price' => '123456789012.123456'],
            ], ['0.000001', '123456789012.123456'], '123456789012.123457', '0.000000'],
        ];
    }

    public function test_full_discount_zero_rate_and_zero_quantity_are_supported(): void
    {
        $lines = array_fill(0, 100, ['quantity' => '0', 'unit_price' => '1.001']);
        $lines[0]['quantity'] = '2';
        $result = InvoiceCalculator::calculate($lines, 'USD', 2, RoundingMode::HalfUp, RoundingMode::HalfUp, 'inclusive', '0', [
            'kind' => 'percent', 'value' => '100',
        ]);
        $this->assertSame([
            'currency' => 'USD', 'line_amounts' => ['2.00', ...array_fill(0, 99, '0.00')], 'subtotal' => '2.00',
            'discount' => '2.00', 'net' => '0.00', 'tax' => '0.00', 'total' => '0.00',
        ], $result);
    }

    #[DataProvider('invalidCalculations')]
    public function test_invalid_shapes_and_unsupported_combinations_are_rejected(array $overrides): void
    {
        $criteria = array_replace([
            'lines' => [['quantity' => '1', 'unit_price' => '10.00']], 'currency' => 'USD', 'currencyScale' => 2,
            'moneyRounding' => RoundingMode::HalfUp, 'taxRounding' => RoundingMode::HalfUp,
            'taxMode' => 'none', 'taxRate' => null, 'discount' => null,
        ], $overrides);

        $this->expectException(InvalidArgumentException::class);
        InvoiceCalculator::calculate(...$criteria);
    }

    public static function invalidCalculations(): array
    {
        $line = ['quantity' => '1', 'unit_price' => '10.00'];

        return [
            'empty list' => [['lines' => []]],
            'associative list' => [['lines' => ['first' => $line]]],
            'more than 100 lines' => [['lines' => array_fill(0, 101, $line)]],
            'missing unit price' => [['lines' => [['quantity' => '1']]]],
            'caller-provided line tax' => [['lines' => [$line + ['tax_rate' => '10']]]],
            'negative quantity' => [['lines' => [array_replace($line, ['quantity' => '-1'])]]],
            'negative unit price' => [['lines' => [array_replace($line, ['unit_price' => '-1'])]]],
            'float input' => [['lines' => [array_replace($line, ['unit_price' => 1.2])]]],
            'integer input' => [['lines' => [array_replace($line, ['unit_price' => 1])]]],
            'scientific notation' => [['lines' => [array_replace($line, ['unit_price' => '1e-2'])]]],
            'comma decimal' => [['lines' => [array_replace($line, ['unit_price' => '1,2'])]]],
            'too many fractional digits' => [['lines' => [array_replace($line, ['quantity' => '1.0000001'])]]],
            'too many whole digits' => [['lines' => [array_replace($line, ['unit_price' => '1000000000000'])]]],
            'mixed currency' => [['lines' => [$line, $line + ['currency' => 'CAD']]]],
            'lowercase invoice currency' => [['currency' => 'usd']],
            'lowercase line currency' => [['lines' => [$line + ['currency' => 'usd']]]],
            'malformed invoice currency' => [['currency' => 'US']],
            'negative currency scale' => [['currencyScale' => -1]],
            'excess currency scale' => [['currencyScale' => 7]],
            'unknown tax mode' => [['taxMode' => 'compound', 'taxRate' => '5']],
            'tax rate with no tax mode' => [['taxRate' => '0']],
            'no rate for exclusive tax' => [['taxMode' => 'exclusive']],
            'negative tax rate' => [['taxMode' => 'inclusive', 'taxRate' => '-0.5']],
            'non-string tax rate' => [['taxMode' => 'inclusive', 'taxRate' => 7]],
            'multiple tax rates' => [['taxMode' => 'exclusive', 'taxRate' => ['5', '1']]],
            'unknown discount kind' => [['discount' => ['kind' => 'tiered', 'value' => '7']]],
            'negative discount' => [['discount' => ['kind' => 'fixed', 'value' => '-0.01']]],
            'fixed discount exceeds subtotal' => [['discount' => ['kind' => 'fixed', 'value' => '10.01']]],
            'fixed discount in fractional minor units' => [['discount' => ['kind' => 'fixed', 'value' => '0.001']]],
            'percentage exceeds 100' => [['discount' => ['kind' => 'percent', 'value' => '100.000001']]],
            'numeric discount value' => [['discount' => ['kind' => 'percent', 'value' => 3]]],
            'unexpected discount fields' => [['discount' => ['kind' => 'fixed', 'value' => '1', 'currency' => 'USD']]],
            'money rounding needed but forbidden by policy' => [[
                'lines' => [array_replace($line, ['unit_price' => '0.001'])], 'moneyRounding' => RoundingMode::Unnecessary,
            ]],
            'tax rounding needed but forbidden by policy' => [[
                'taxMode' => 'exclusive', 'taxRate' => '0.01', 'taxRounding' => RoundingMode::Unnecessary,
            ]],
        ];
    }
}

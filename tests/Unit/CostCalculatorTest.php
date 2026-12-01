<?php

namespace Tests\Unit;

use App\Pixelforge\DTO\RatesDTO;
use App\Pixelforge\DTO\TokenUsageDTO;
use App\Pricing\CostCalculator;
use App\Pricing\PricingTable;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

class CostCalculatorTest extends TestCase
{
    private CostCalculator $costs;

    private RatesDTO $rates;

    protected function setUp(): void
    {
        $this->costs = new CostCalculator('0.25');
        $this->rates = new RatesDTO(inputTextTokens: '5.00', inputImageTokens: '10.00', outputTokens: '40.00', reasoningTokens: '12.50');
    }

    public function test_provider_cost_matches_the_pixelforge_docs_usage_example(): void
    {
        $usage = new TokenUsageDTO(inputTextTokens: 41, outputTokens: 3300, reasoningTokens: 2950);

        $this->assertSame('0.169080000', Money::toDecimalString($this->costs->providerCost($usage, $this->rates)));
    }

    public function test_provider_cost_matches_the_pixelforge_docs_worst_case_example(): void
    {
        $usage = new TokenUsageDTO(inputTextTokens: 115, inputImageTokens: 1530, outputTokens: 6450, reasoningTokens: 8000);

        $this->assertSame('0.373875000', Money::toDecimalString($this->costs->providerCost($usage, $this->rates)));
    }

    public function test_a_single_token_is_priced_in_fractions_of_a_cent_without_rounding(): void
    {
        $cost = $this->costs->providerCost(new TokenUsageDTO(inputTextTokens: 1), $this->rates);

        $this->assertSame(5_000, $cost);
        $this->assertSame(6_250, $this->costs->userCharge($cost));
    }

    public function test_user_charge_adds_25_percent(): void
    {
        $this->assertSame(211_350_000, $this->costs->userCharge(169_080_000));
        $this->assertSame(0, $this->costs->userCharge(0));
    }

    public function test_user_charge_rounds_half_up_to_the_nanodollar_when_needed(): void
    {
        $this->assertSame(1, $this->costs->userCharge(1));
        $this->assertSame(3, $this->costs->userCharge(2));
    }

    public function test_estimate_brackets_the_actual_cost(): void
    {
        $estimate = $this->costs->estimate($this->pricing(), 400, '1536x1024', 'high', 2);

        $this->assertSame($this->costs->userCharge(Money::toNanos('0.373875000')), $estimate->max);
        $this->assertEquals(new TokenUsageDTO(85, 1530, 6450, 1000), $estimate->minTokens);
        $this->assertEquals(new TokenUsageDTO(100, 1530, 6450, 4500), $estimate->expectedTokens);
        $this->assertEquals(new TokenUsageDTO(115, 1530, 6450, 8000), $estimate->maxTokens);
        $this->assertLessThan($estimate->expected, $estimate->min);
        $this->assertLessThan($estimate->max, $estimate->expected);
    }

    public function test_estimate_array_has_a_range_per_token_type_for_the_ui(): void
    {
        $tokens = $this->costs->estimate($this->pricing(), 400, '1536x1024', 'high', 2)->toArray()['tokens'];

        $this->assertSame(['min' => 85, 'expected' => 100, 'max' => 115], $tokens['input_text_tokens']);
        $this->assertSame(['min' => 1000, 'expected' => 4500, 'max' => 8000], $tokens['reasoning_tokens']);
    }

    public function test_estimate_for_an_empty_prompt_has_no_text_tokens(): void
    {
        $estimate = $this->costs->estimate($this->pricing(), 0, '1024x1024', 'low', 0);

        $this->assertSame(0, $estimate->maxTokens->inputTextTokens);
        $this->assertSame($this->costs->chargeForUsage(new TokenUsageDTO(outputTokens: 280), $this->rates), $estimate->min);
    }

    public function test_money_formatting_keeps_every_significant_digit(): void
    {
        $this->assertSame('$0.21135', Money::format(211_350_000));
        $this->assertSame('$5.00', Money::format(5 * Money::NANOS_PER_USD));
        $this->assertSame('-$0.000006', Money::format(-6_000));
        $this->assertSame('$1,234.50', Money::format(1_234_500_000_000));
        $this->assertSame('$0.211350000', Money::format(211_350_000, 9));
    }

    private function pricing(): PricingTable
    {
        return PricingTable::fromArray((require __DIR__.'/../../config/pixelforge.php')['fallback_pricing']);
    }
}

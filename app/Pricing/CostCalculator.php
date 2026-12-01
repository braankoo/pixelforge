<?php

namespace App\Pricing;

use App\Pixelforge\DTO\RatesDTO;
use App\Pixelforge\DTO\TokenUsageDTO;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class CostCalculator
{
    public function __construct(private readonly string $markup) {}

    public function providerCost(TokenUsageDTO $usage, RatesDTO $rates): int
    {
        $total = BigDecimal::zero();

        foreach ($usage->toArray() as $type => $tokens) {
            $total = $total->plus(BigDecimal::of($tokens)->multipliedBy($rates->for($type)));
        }

        return Money::toNanos($total->dividedBy(1_000_000, Money::SCALE, RoundingMode::Unnecessary));
    }

    public function userCharge(int $providerCostNanos): int
    {
        return BigDecimal::of($providerCostNanos)
            ->multipliedBy(BigDecimal::one()->plus($this->markup))
            ->toScale(0, RoundingMode::HalfUp)
            ->toInt();
    }

    public function chargeForUsage(TokenUsageDTO $usage, RatesDTO $rates): int
    {
        return $this->userCharge($this->providerCost($usage, $rates));
    }

    public function estimate(PricingTable $pricing, int $promptCharacters, string $size, string $quality, int $referenceImages): PriceEstimate
    {
        $text = $this->textTokenRange($pricing, $promptCharacters);
        $reasoning = $pricing->reasoningRange($quality);

        $tokens = fn (int $textTokens, int $reasoningTokens) => new TokenUsageDTO(
            inputTextTokens: $textTokens,
            inputImageTokens: $referenceImages * $pricing->tokensPerReferenceImage(),
            outputTokens: $pricing->outputTokens($quality, $size),
            reasoningTokens: $reasoningTokens,
        );

        $min = $tokens($text['min'], $reasoning['min']);
        $expected = $tokens($text['expected'], intdiv($reasoning['min'] + $reasoning['max'], 2));
        $max = $tokens($text['max'], $reasoning['max']);

        return new PriceEstimate(
            min: $this->chargeForUsage($min, $pricing->rates),
            expected: $this->chargeForUsage($expected, $pricing->rates),
            max: $this->chargeForUsage($max, $pricing->rates),
            minTokens: $min,
            expectedTokens: $expected,
            maxTokens: $max,
        );
    }

    /** @return array{min: int, expected: int, max: int} */
    private function textTokenRange(PricingTable $pricing, int $promptCharacters): array
    {
        $expected = (int) ceil($promptCharacters / $pricing->charactersPerTextToken());
        $variance = BigDecimal::of($pricing->textTokenVariance());

        return [
            'min' => BigDecimal::of($expected)->multipliedBy(BigDecimal::one()->minus($variance))->toScale(0, RoundingMode::Floor)->toInt(),
            'expected' => $expected,
            'max' => BigDecimal::of($expected)->multipliedBy(BigDecimal::one()->plus($variance))->toScale(0, RoundingMode::Ceiling)->toInt(),
        ];
    }
}

<?php

namespace App\Pricing;

use App\Pixelforge\DTO\TokenUsageDTO;
use App\Support\Money;

final readonly class PriceEstimate
{
    public function __construct(
        public int $min,
        public int $expected,
        public int $max,
        public TokenUsageDTO $minTokens,
        public TokenUsageDTO $expectedTokens,
        public TokenUsageDTO $maxTokens,
    ) {}

    public function toArray(): array
    {
        $min = $this->minTokens->toArray();
        $max = $this->maxTokens->toArray();
        $tokens = [];

        foreach ($this->expectedTokens->toArray() as $type => $expected) {
            $tokens[$type] = ['min' => $min[$type], 'expected' => $expected, 'max' => $max[$type]];
        }

        return [
            'min' => Money::format($this->min),
            'expected' => Money::format($this->expected),
            'max' => Money::format($this->max),
            'max_nanos' => $this->max,
            'tokens' => $tokens,
        ];
    }
}

<?php

namespace App\Pricing;

use App\Pixelforge\DTO\RatesDTO;

final readonly class PricingTable
{
    /**
     * @param  array<string, mixed>  $tokens
     */
    public function __construct(
        public RatesDTO $rates,
        public array $tokens,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(RatesDTO::fromArray($data['rates']), $data['tokens']);
    }

    public function outputTokens(string $quality, string $size): int
    {
        return (int) $this->tokens['output'][$quality][$size];
    }

    /** @return array{min: int, max: int} */
    public function reasoningRange(string $quality): array
    {
        $range = $this->tokens['reasoning'][$quality];

        return ['min' => (int) $range['min'], 'max' => (int) $range['max']];
    }

    public function tokensPerReferenceImage(): int
    {
        return (int) $this->tokens['per_reference_image'];
    }

    public function charactersPerTextToken(): int
    {
        return (int) $this->tokens['characters_per_text_token'];
    }

    public function textTokenVariance(): string
    {
        return (string) $this->tokens['text_token_variance'];
    }
}

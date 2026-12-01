<?php

namespace App\Pixelforge\DTO;

use App\Support\Money;

final readonly class UsageDayDTO
{
    public function __construct(
        public ?string $date,
        public int $generations,
        public TokenUsageDTO $tokens,
        public int $costNanos,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            date: Payload::nullableString($data, 'date'),
            generations: Payload::int($data, 'generations'),
            tokens: TokenUsageDTO::fromArray($data),
            costNanos: Money::toNanos(Payload::string($data, 'cost_usd')),
        );
    }
}

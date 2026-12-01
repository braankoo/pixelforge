<?php

namespace App\Pixelforge\DTO;

final readonly class TokenUsageDTO
{
    public function __construct(
        public int $inputTextTokens = 0,
        public int $inputImageTokens = 0,
        public int $outputTokens = 0,
        public int $reasoningTokens = 0,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            inputTextTokens: Payload::int($data, 'input_text_tokens'),
            inputImageTokens: Payload::int($data, 'input_image_tokens'),
            outputTokens: Payload::int($data, 'output_tokens'),
            reasoningTokens: Payload::int($data, 'reasoning_tokens'),
        );
    }

    /** @return array<string, int> */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputTextTokens,
            'input_image_tokens' => $this->inputImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
        ];
    }

    public function total(): int
    {
        return array_sum($this->toArray());
    }
}

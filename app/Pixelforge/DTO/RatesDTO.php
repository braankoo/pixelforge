<?php

namespace App\Pixelforge\DTO;

use InvalidArgumentException;

final readonly class RatesDTO
{
    public function __construct(
        public string $inputTextTokens,
        public string $inputImageTokens,
        public string $outputTokens,
        public string $reasoningTokens,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            inputTextTokens: Payload::string($data, 'input_text_tokens'),
            inputImageTokens: Payload::string($data, 'input_image_tokens'),
            outputTokens: Payload::string($data, 'output_tokens'),
            reasoningTokens: Payload::string($data, 'reasoning_tokens'),
        );
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputTextTokens,
            'input_image_tokens' => $this->inputImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
        ];
    }

    public function for(string $tokenType): string
    {
        return $this->toArray()[$tokenType] ?? throw new InvalidArgumentException("Unknown token type '{$tokenType}'.");
    }
}

<?php

namespace App\Pixelforge\DTO;

final readonly class GenerationErrorDTO
{
    public function __construct(
        public string $code,
        public string $message,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            code: Payload::string($data, 'code'),
            message: Payload::string($data, 'message'),
        );
    }
}

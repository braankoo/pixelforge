<?php

namespace App\Pixelforge\DTO;

use Carbon\CarbonImmutable;

final readonly class WebhookEventDTO
{
    public function __construct(
        public string $id,
        public string $type,
        public ?CarbonImmutable $createdAt,
        public ?GenerationDTO $generation,
    ) {}

    public static function fromArray(array $data): self
    {
        $type = Payload::string($data, 'type');
        $object = $data['data']['object'] ?? null;

        return new self(
            id: Payload::string($data, 'id'),
            type: $type,
            createdAt: Payload::time($data, 'created_at'),
            generation: str_starts_with($type, 'generation.') && is_array($object) ? GenerationDTO::fromArray($object) : null,
        );
    }
}

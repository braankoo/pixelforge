<?php

namespace App\Pixelforge\DTO;

use App\Enums\GenerationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final readonly class GenerationDTO
{
    /**
     * @param  list<string>  $referenceImages
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public string $id,
        public GenerationStatus $status,
        public string $prompt,
        public string $size,
        public string $quality,
        public array $referenceImages,
        public array $metadata,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?TokenUsageDTO $usage,
        public ?RatesDTO $rates,
        public ?GenerationErrorDTO $error,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {}

    public static function fromArray(array $data): self
    {
        $usage = Payload::nullableArray($data, 'usage');
        $rates = Payload::nullableArray($data, 'rates');
        $error = Payload::nullableArray($data, 'error');

        return new self(
            id: Payload::string($data, 'id'),
            status: GenerationStatus::from(Payload::string($data, 'status')),
            prompt: Payload::string($data, 'prompt'),
            size: Payload::string($data, 'size'),
            quality: Payload::string($data, 'quality'),
            referenceImages: $data['reference_images'] ?? [],
            metadata: $data['metadata'] ?? [],
            imageUrl: Payload::nullableString($data, 'image_url'),
            imageUrlExpiresAt: Payload::time($data, 'image_url_expires_at'),
            usage: $usage === null ? null : TokenUsageDTO::fromArray($usage),
            rates: $rates === null ? null : RatesDTO::fromArray($rates),
            error: $error === null ? null : GenerationErrorDTO::fromArray($error),
            createdAt: Payload::time($data, 'created_at'),
            startedAt: Payload::time($data, 'started_at'),
            completedAt: Payload::time($data, 'completed_at'),
        );
    }

    public function ourGenerationId(): ?string
    {
        $id = $this->metadata['generation_id'] ?? null;

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }
}

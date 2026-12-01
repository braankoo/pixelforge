<?php

namespace Tests\Unit;

use App\Enums\GenerationStatus;
use App\Pixelforge\DTO\GenerationDTO;
use App\Pixelforge\DTO\TokenUsageDTO;
use App\Pixelforge\DTO\UsageReportDTO;
use App\Pixelforge\DTO\WebhookEventDTO;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class PixelforgeDTOTest extends TestCase
{
    private const UUID = '01a23136-5351-7e04-a418-04f4096c3d88';

    public function test_a_queued_generation_has_no_usage_image_or_error(): void
    {
        $generation = GenerationDTO::fromArray($this->generation('queued'));

        $this->assertSame('gen_123', $generation->id);
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertNull($generation->usage);
        $this->assertNull($generation->imageUrl);
        $this->assertNull($generation->error);
        $this->assertNull($generation->completedAt);
        $this->assertSame('5.00', $generation->rates->inputTextTokens);
        $this->assertSame(self::UUID, $generation->ourGenerationId());
    }

    public function test_a_succeeded_generation_carries_usage_image_and_utc_timestamps(): void
    {
        $generation = GenerationDTO::fromArray($this->generation('succeeded', [
            'usage' => ['input_text_tokens' => 41, 'input_image_tokens' => 0, 'output_tokens' => 3300, 'reasoning_tokens' => 2950, 'total_tokens' => 6291],
            'image_url' => 'https://pixelforge.test/i.png?expires=1&signature=x',
            'image_url_expires_at' => '2026-12-02T10:00:20Z',
            'completed_at' => '2026-12-01T10:00:20Z',
        ]));

        $this->assertEquals(new TokenUsageDTO(41, 0, 3300, 2950), $generation->usage);
        $this->assertSame(6291, $generation->usage->total());
        $this->assertSame('2026-12-01 10:00:20 UTC', $generation->completedAt->format('Y-m-d H:i:s T'));
        $this->assertSame('https://pixelforge.test/i.png?expires=1&signature=x', $generation->imageUrl);
    }

    public function test_a_failed_generation_carries_its_error(): void
    {
        $generation = GenerationDTO::fromArray($this->generation('failed', [
            'error' => ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'],
        ]));

        $this->assertSame('generation_failed', $generation->error->code);
        $this->assertSame('The model could not produce an image.', $generation->error->message);
    }

    public function test_metadata_that_is_not_our_uuid_is_ignored(): void
    {
        $generation = GenerationDTO::fromArray($this->generation('queued', ['metadata' => ['generation_id' => 'nope']]));

        $this->assertNull($generation->ourGenerationId());
    }

    public function test_a_malformed_generation_is_rejected_at_the_boundary(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage("'output_tokens' must be an integer");

        GenerationDTO::fromArray($this->generation('succeeded', [
            'usage' => ['input_text_tokens' => 1, 'input_image_tokens' => 0, 'output_tokens' => '280', 'reasoning_tokens' => 0],
        ]));
    }

    public function test_a_webhook_event_wraps_the_generation_and_a_ping_has_none(): void
    {
        $event = WebhookEventDTO::fromArray([
            'id' => 'evt_1', 'object' => 'event', 'type' => 'generation.processing', 'created_at' => '2026-12-01T10:00:03Z',
            'data' => ['object' => $this->generation('processing')],
        ]);
        $ping = WebhookEventDTO::fromArray(['id' => 'evt_2', 'object' => 'event', 'type' => 'ping', 'created_at' => '2026-12-01T10:00:03Z']);

        $this->assertSame(GenerationStatus::Processing, $event->generation->status);
        $this->assertNull($ping->generation);
    }

    public function test_usage_report_converts_cost_to_exact_nanodollars_per_day(): void
    {
        $day = ['generations' => 1, 'input_text_tokens' => 41, 'input_image_tokens' => 0, 'output_tokens' => 3300, 'reasoning_tokens' => 2950, 'cost_usd' => '0.169080000'];
        $empty = ['generations' => 0, 'input_text_tokens' => 0, 'input_image_tokens' => 0, 'output_tokens' => 0, 'reasoning_tokens' => 0, 'cost_usd' => '0.000000000'];

        $report = UsageReportDTO::fromArray([
            'object' => 'usage',
            'start_date' => '2026-11-30',
            'end_date' => '2026-12-01',
            'data' => [['date' => '2026-11-30'] + $empty, ['date' => '2026-12-01'] + $day],
            'total' => $day,
        ]);

        $this->assertSame(169_080_000, $report->day('2026-12-01')->costNanos);
        $this->assertSame(0, $report->day('2026-11-30')->costNanos);
        $this->assertNull($report->day('2026-12-02'));
        $this->assertSame(169_080_000, $report->total->costNanos);
        $this->assertSame(3300, $report->total->tokens->outputTokens);
    }

    private function generation(string $status, array $overrides = []): array
    {
        return array_replace([
            'id' => 'gen_123',
            'object' => 'generation',
            'status' => $status,
            'prompt' => 'A red kite',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_images' => [],
            'metadata' => ['generation_id' => self::UUID],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
            'error' => null,
            'created_at' => '2026-12-01T10:00:00Z',
            'started_at' => null,
            'completed_at' => null,
        ], $overrides);
    }
}

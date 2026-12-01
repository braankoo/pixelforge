<?php

namespace Tests;

use App\Models\Generation;
use App\Models\User;
use App\Services\Billing\Ledger;
use App\Support\Money;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

trait InteractsWithPixelforge
{
    protected const RATES = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ];

    protected const USAGE = [
        'input_text_tokens' => 41,
        'input_image_tokens' => 0,
        'output_tokens' => 3300,
        'reasoning_tokens' => 2950,
        'total_tokens' => 6291,
    ];

    protected const PROVIDER_COST = 169_080_000;

    protected const CHARGE = 211_350_000;

    protected function userWithCredits(int $dollars = 10): User
    {
        $user = User::factory()->create();
        app(Ledger::class)->purchase($user, $dollars * Money::NANOS_PER_USD, (string) Str::uuid());

        return $user->fresh();
    }

    protected function heldGeneration(User $user, array $attributes = []): Generation
    {
        $generation = Generation::factory()->for($user)->create($attributes);
        app(Ledger::class)->hold($generation);

        return $generation;
    }

    protected function remoteGeneration(Generation $generation, string $status, array $overrides = []): array
    {
        $object = [
            'id' => $generation->provider_id ?? 'gen_'.Str::lower(Str::random(16)),
            'object' => 'generation',
            'status' => $status,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images,
            'metadata' => ['generation_id' => $generation->id],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => self::RATES,
            'error' => null,
            'created_at' => '2026-12-01T10:00:00Z',
            'started_at' => in_array($status, ['processing', 'succeeded', 'failed']) ? '2026-12-01T10:00:03Z' : null,
            'completed_at' => null,
        ];

        if ($status === 'succeeded') {
            $object['usage'] = self::USAGE;
            $object['image_url'] = 'https://pixelforge.test/images/'.$object['id'].'.png?expires=1&signature=x';
            $object['image_url_expires_at'] = now()->addDay()->toIso8601ZuluString();
            $object['completed_at'] = '2026-12-01T10:00:20Z';
        }

        if ($status === 'failed') {
            $object['error'] = ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'];
            $object['completed_at'] = '2026-12-01T10:00:20Z';
        }

        return array_replace($object, $overrides);
    }

    protected function webhookEvent(array $remote, ?string $type = null, ?string $id = null): array
    {
        return [
            'id' => $id ?? 'evt_'.Str::lower(Str::random(16)),
            'object' => 'event',
            'type' => $type ?? 'generation.'.$remote['status'],
            'created_at' => now()->toIso8601ZuluString(),
            'data' => ['object' => $remote],
        ];
    }

    protected function sendWebhook(array $event, ?string $secret = null, ?int $timestamp = null, ?string $signature = null): TestResponse
    {
        $body = json_encode($event);
        $timestamp ??= time();
        $signature ??= hash_hmac('sha256', $timestamp.'.'.$body, $secret ?? config('pixelforge.webhook_secret'));

        return $this->call('POST', '/webhooks/pixelforge', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'HTTP_PIXELFORGE_EVENT_ID' => $event['id'],
            'HTTP_PIXELFORGE_EVENT_TYPE' => $event['type'],
        ], content: $body);
    }
}

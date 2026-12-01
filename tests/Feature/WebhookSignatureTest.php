<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\InteractsWithPixelforge;
use Tests\TestCase;

class WebhookSignatureTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    public function test_a_correctly_signed_webhook_is_accepted(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'processing')))->assertNoContent();

        $this->assertSame(GenerationStatus::Processing, $generation->fresh()->status);
    }

    public function test_a_webhook_signed_with_the_wrong_secret_is_rejected(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'succeeded')), secret: 'whsec_wrong')->assertStatus(400);

        $this->assertSame(GenerationStatus::Pending, $generation->fresh()->status);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_a_tampered_body_is_rejected(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());
        $event = $this->webhookEvent($this->remoteGeneration($generation, 'succeeded'));
        $timestamp = time();
        $signatureOfOtherBody = hash_hmac('sha256', $timestamp.'.{"id":"evt_other"}', 'whsec_test');

        $this->sendWebhook($event, timestamp: $timestamp, signature: $signatureOfOtherBody)->assertStatus(400);
    }

    public function test_a_replayed_webhook_with_an_old_timestamp_is_rejected(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'succeeded')), timestamp: time() - 301)->assertStatus(400);
    }

    public function test_a_webhook_without_a_signature_is_rejected(): void
    {
        $this->postJson('/webhooks/pixelforge', ['id' => 'evt_1', 'type' => 'ping'])->assertStatus(400);
    }
}

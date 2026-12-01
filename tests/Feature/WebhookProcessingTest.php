<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Enums\LedgerEntryType;
use App\Generations\GenerationSync;
use App\Models\LedgerEntry;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\InteractsWithPixelforge;
use Tests\TestCase;

class WebhookProcessingTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    public function test_a_succeeded_generation_is_charged_its_exact_cost_plus_25_percent(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user);

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'succeeded')))->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(self::PROVIDER_COST, $generation->provider_cost_nanos);
        $this->assertSame(self::CHARGE, $generation->charge_nanos);
        $this->assertNotNull($generation->image_url);
        $this->assertSame('2026-12-01 10:00:20', $generation->completed_at->format('Y-m-d H:i:s'));
        $this->assertSame(10 * Money::NANOS_PER_USD - self::CHARGE, $user->fresh()->balance_nanos);
    }

    public function test_the_same_event_delivered_twice_is_only_recorded_once(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user);
        $event = $this->webhookEvent($this->remoteGeneration($generation, 'succeeded'));

        $this->sendWebhook($event)->assertNoContent();
        $this->sendWebhook($event)->assertNoContent();

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertSame(1, LedgerEntry::query()->where('type', LedgerEntryType::Charge)->count());
        $this->assertSame(10 * Money::NANOS_PER_USD - self::CHARGE, $user->fresh()->balance_nanos);
    }

    public function test_two_different_succeeded_events_for_one_generation_charge_once(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user);
        $remote = $this->remoteGeneration($generation, 'succeeded');

        $this->sendWebhook($this->webhookEvent($remote))->assertNoContent();
        $this->sendWebhook($this->webhookEvent($remote))->assertNoContent();

        $this->assertDatabaseCount('webhook_events', 2);
        $this->assertSame(10 * Money::NANOS_PER_USD - self::CHARGE, $user->fresh()->balance_nanos);
    }

    public function test_a_late_processing_event_does_not_move_a_finished_generation_back(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());
        $remoteId = 'gen_abc';

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'succeeded', ['id' => $remoteId])));
        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'processing', ['id' => $remoteId])))->assertNoContent();
        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'queued', ['id' => $remoteId])))->assertNoContent();

        $this->assertSame(GenerationStatus::Succeeded, $generation->fresh()->status);
        $this->assertSame(self::CHARGE, $generation->fresh()->charge_nanos);
    }

    public function test_processing_then_succeeded_in_order_works(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'processing', ['id' => 'gen_1'])));
        $this->assertSame(GenerationStatus::Processing, $generation->fresh()->status);

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'succeeded', ['id' => 'gen_1'])));
        $this->assertSame(GenerationStatus::Succeeded, $generation->fresh()->status);
    }

    public function test_a_failed_generation_costs_nothing(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user);
        $this->assertSame(10 * Money::NANOS_PER_USD - $generation->estimate_max_nanos, $user->fresh()->balance_nanos);

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'failed')))->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertNull($generation->charge_nanos);
        $this->assertSame('generation_failed', $generation->error_code);
        $this->assertSame(10 * Money::NANOS_PER_USD, $user->fresh()->balance_nanos);
    }

    public function test_a_generation_we_gave_up_on_is_charged_if_pixelforge_created_it_after_all(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user);
        app(GenerationSync::class)->failSubmission($generation->id, 'submission_failed', 'Could not reach Pixelforge to submit this generation.');
        $this->assertSame(10 * Money::NANOS_PER_USD, $user->fresh()->balance_nanos);

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'succeeded', ['id' => 'gen_late'])))->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame('gen_late', $generation->provider_id);
        $this->assertSame(self::CHARGE, $generation->charge_nanos);
        $this->assertNull($generation->error_code);
        $this->assertSame(10 * Money::NANOS_PER_USD - self::CHARGE, $user->fresh()->balance_nanos);
        $this->assertSame(1, LedgerEntry::query()->where('type', LedgerEntryType::Release)->count());
        $this->assertSame(1, LedgerEntry::query()->where('type', LedgerEntryType::Charge)->count());
    }

    public function test_a_generation_pixelforge_failed_is_never_revived(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user);
        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'failed', ['id' => 'gen_f'])))->assertNoContent();

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'succeeded', ['id' => 'gen_f'])))->assertNoContent();

        $this->assertSame(GenerationStatus::Failed, $generation->fresh()->status);
        $this->assertSame(10 * Money::NANOS_PER_USD, $user->fresh()->balance_nanos);
    }

    public function test_a_webhook_does_not_start_a_session(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'processing')))
            ->assertNoContent()
            ->assertCookieMissing(config('session.cookie'));
    }

    public function test_a_webhook_that_beats_the_post_response_is_matched_through_metadata(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());
        $this->assertNull($generation->provider_id);

        $this->sendWebhook($this->webhookEvent($this->remoteGeneration($generation, 'processing', ['id' => 'gen_early'])))->assertNoContent();

        $this->assertSame('gen_early', $generation->fresh()->provider_id);
        $this->assertSame(GenerationStatus::Processing, $generation->fresh()->status);
    }

    public function test_an_event_for_an_unknown_generation_is_acknowledged_and_ignored(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());
        $remote = $this->remoteGeneration($generation, 'succeeded', ['id' => 'gen_unknown', 'metadata' => ['generation_id' => 'not-a-uuid']]);

        $this->sendWebhook($this->webhookEvent($remote))->assertNoContent();

        $this->assertSame(GenerationStatus::Pending, $generation->fresh()->status);
    }

    public function test_a_malformed_event_is_rejected(): void
    {
        $this->sendWebhook(['id' => 'evt_x'] + ['type' => null])->assertStatus(400);
    }

    public function test_a_ping_is_acknowledged(): void
    {
        $this->sendWebhook(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping', 'data' => []])->assertNoContent();
    }
}

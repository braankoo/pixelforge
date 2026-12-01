<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\InteractsWithPixelforge;
use Tests\TestCase;

class ReconcileGenerationsTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    public function test_a_generation_whose_webhook_never_arrived_is_settled_by_polling(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user, ['status' => GenerationStatus::Processing, 'provider_id' => 'gen_lost']);
        $generation->forceFill(['updated_at' => now()->subMinutes(10)])->saveQuietly();

        Http::fake(['pixelforge.test/v1/generations/gen_lost' => Http::response($this->remoteGeneration($generation, 'succeeded'))]);

        $this->artisan('generations:reconcile')->assertSuccessful();

        $this->assertSame(GenerationStatus::Succeeded, $generation->fresh()->status);
        $this->assertSame(10 * Money::NANOS_PER_USD - self::CHARGE, $user->fresh()->balance_nanos);
    }

    public function test_a_generation_pixelforge_does_not_know_is_failed_and_refunded(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user, ['status' => GenerationStatus::Queued, 'provider_id' => 'gen_gone']);
        $generation->forceFill(['updated_at' => now()->subMinutes(10)])->saveQuietly();

        Http::fake(['pixelforge.test/v1/generations/gen_gone' => Http::response(
            ['error' => ['type' => 'invalid_request_error', 'code' => 'not_found', 'message' => 'No such generation: gen_gone']],
            404,
        )]);

        $this->artisan('generations:reconcile')->assertSuccessful();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('not_found', $generation->error_code);
        $this->assertSame('No such generation: gen_gone', $generation->error_message);
        $this->assertNull($generation->charge_nanos);
        $this->assertSame(10 * Money::NANOS_PER_USD, $user->fresh()->balance_nanos);
    }

    public function test_a_temporary_error_while_polling_leaves_the_generation_alone(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user, ['status' => GenerationStatus::Processing, 'provider_id' => 'gen_busy']);
        $generation->forceFill(['updated_at' => now()->subMinutes(10)])->saveQuietly();

        Http::fake(['pixelforge.test/v1/generations/gen_busy' => Http::response(
            ['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Pixelforge is overloaded.']],
            503,
        )]);

        $this->artisan('generations:reconcile')->assertSuccessful();

        $this->assertSame(GenerationStatus::Processing, $generation->fresh()->status);
        $this->assertSame(10 * Money::NANOS_PER_USD - $generation->estimate_max_nanos, $user->fresh()->balance_nanos);
    }

    public function test_recently_updated_generations_are_left_alone(): void
    {
        $this->heldGeneration($this->userWithCredits(), ['status' => GenerationStatus::Processing, 'provider_id' => 'gen_fresh']);

        $this->artisan('generations:reconcile')->assertSuccessful();

        Http::assertNothingSent();
    }
}

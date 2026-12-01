<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Generations\GenerationSync;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\PixelforgeApiException;
use App\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Http;
use Tests\InteractsWithPixelforge;
use Tests\TestCase;

class SubmitGenerationTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    public function test_it_submits_with_an_idempotency_key_and_our_id_in_metadata(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());
        Http::fake(['pixelforge.test/v1/generations' => Http::response($this->remoteGeneration($generation, 'queued', ['id' => 'gen_123']), 202)]);

        $this->runJob($generation);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://pixelforge.test/v1/generations'
            && $request->hasHeader('Idempotency-Key', $generation->id)
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && $request['metadata'] === ['generation_id' => $generation->id]
            && $request['prompt'] === $generation->prompt);

        $this->assertSame(GenerationStatus::Queued, $generation->fresh()->status);
        $this->assertSame('gen_123', $generation->fresh()->provider_id);
    }

    public function test_an_idempotent_replay_that_already_finished_is_settled(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user);
        Http::fake(['pixelforge.test/v1/generations' => Http::response($this->remoteGeneration($generation, 'succeeded'), 202, ['Idempotent-Replayed' => 'true'])]);

        $this->runJob($generation);

        $this->assertSame(GenerationStatus::Succeeded, $generation->fresh()->status);
        $this->assertSame(10 * Money::NANOS_PER_USD - self::CHARGE, $user->fresh()->balance_nanos);
    }

    public function test_an_overload_is_retried_after_retry_after(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());
        Http::fake(['pixelforge.test/v1/generations' => $this->error(503, 'api_error', 'overloaded', ['Retry-After' => '2'])]);

        $job = $this->runJob($generation);

        $job->assertReleased(delay: 2);
        $this->assertSame(GenerationStatus::Pending, $generation->fresh()->status);
    }

    public function test_hitting_the_concurrency_limit_is_retried(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());
        Http::fake(['pixelforge.test/v1/generations' => $this->error(429, 'rate_limit_error', 'concurrency_limit_exceeded', ['Retry-After' => '5'])]);

        $this->runJob($generation)->assertReleased(delay: 5);
    }

    public function test_it_waits_without_calling_pixelforge_while_three_generations_are_in_flight(): void
    {
        $user = $this->userWithCredits();
        Generation::factory()->for($user)->count(3)->create(['status' => GenerationStatus::Processing]);
        $generation = $this->heldGeneration($user);
        Http::fake(['pixelforge.test/v1/generations' => Http::response([], 500)]);

        $this->runJob($generation)->assertReleased(delay: 5);

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/generations'));
    }

    public function test_a_content_policy_rejection_fails_the_generation_and_refunds_the_hold(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user);
        Http::fake(['pixelforge.test/v1/generations' => $this->error(400, 'invalid_request_error', 'content_policy_violation', message: 'The prompt was rejected by the content policy.')]);

        $this->runJob($generation)->assertNotReleased();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('content_policy_violation', $generation->error_code);
        $this->assertSame('The prompt was rejected by the content policy.', $generation->error_message);
        $this->assertSame(10 * Money::NANOS_PER_USD, $user->fresh()->balance_nanos);
    }

    public function test_a_generation_that_is_no_longer_pending_is_not_resubmitted(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits(), ['status' => GenerationStatus::Queued, 'provider_id' => 'gen_1']);

        $this->runJob($generation);

        Http::assertNothingSent();
    }

    public function test_giving_up_after_the_retry_window_refunds_the_user(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user);

        (new SubmitGeneration($generation))->failed(new PixelforgeApiException(503, 'overloaded', 'Pixelforge is overloaded.', 2));

        $this->assertSame(GenerationStatus::Failed, $generation->fresh()->status);
        $this->assertSame('overloaded', $generation->fresh()->error_code);
        $this->assertSame('Pixelforge is overloaded.', $generation->fresh()->error_message);
        $this->assertSame(10 * Money::NANOS_PER_USD, $user->fresh()->balance_nanos);
    }

    public function test_a_temporary_error_is_remembered_while_pending(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());
        Http::fake(['pixelforge.test/v1/generations' => $this->error(503, 'api_error', 'overloaded', ['Retry-After' => '2'], 'Pixelforge is overloaded.')]);

        $this->runJob($generation)->assertReleased(delay: 2);

        $generation->refresh();
        $this->assertSame(GenerationStatus::Pending, $generation->status);
        $this->assertSame('overloaded', $generation->error_code);
        $this->assertSame('Pixelforge is overloaded.', $generation->error_message);
    }

    public function test_giving_up_shows_the_last_pixelforge_error_not_a_generic_one(): void
    {
        $user = $this->userWithCredits(10);
        $generation = $this->heldGeneration($user);
        Http::fake(['pixelforge.test/v1/generations' => $this->error(429, 'rate_limit_error', 'rate_limit_exceeded', ['Retry-After' => '3'], 'Too many requests.')]);
        $this->runJob($generation);

        (new SubmitGeneration($generation))->failed(new MaxAttemptsExceededException('SubmitGeneration has been attempted too many times.'));

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('rate_limit_exceeded', $generation->error_code);
        $this->assertSame('Too many requests.', $generation->error_message);
        $this->assertSame(10 * Money::NANOS_PER_USD, $user->fresh()->balance_nanos);
    }

    public function test_giving_up_without_any_pixelforge_error_uses_the_generic_message(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());

        (new SubmitGeneration($generation))->failed(new MaxAttemptsExceededException('SubmitGeneration has been attempted too many times.'));

        $this->assertSame('submission_failed', $generation->fresh()->error_code);
    }

    public function test_the_remembered_error_is_cleared_once_pixelforge_accepts(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());
        Http::fakeSequence('pixelforge.test/v1/generations')
            ->push(['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Pixelforge is overloaded.']], 503, ['Retry-After' => '2'])
            ->push($this->remoteGeneration($generation, 'queued', ['id' => 'gen_ok']), 202);

        $this->runJob($generation);
        $this->runJob($generation);

        $generation->refresh();
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertNull($generation->error_code);
        $this->assertNull($generation->error_message);
    }

    public function test_the_unique_lock_expires_shortly_after_the_retry_window(): void
    {
        $generation = $this->heldGeneration($this->userWithCredits());

        $this->assertSame((config('pixelforge.submit_retry_minutes') + 5) * 60, (new SubmitGeneration($generation))->uniqueFor());
    }

    private function runJob(Generation $generation): SubmitGeneration
    {
        $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
        $job->handle(app(PixelforgeClient::class), app(GenerationSync::class));

        return $job;
    }

    private function error(int $status, string $type, string $code, array $headers = [], ?string $message = null)
    {
        return Http::response(['error' => ['type' => $type, 'code' => $code, 'message' => $message ?? $code]], $status, $headers);
    }
}

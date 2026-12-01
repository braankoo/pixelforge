<?php

namespace App\Jobs;

use App\Enums\GenerationStatus;
use App\Generations\GenerationSync;
use App\Models\Generation;
use App\Pixelforge\PixelforgeApiException;
use App\Pixelforge\PixelforgeClient;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SubmitGeneration implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    /** @var list<int> */
    public array $backoff = [2, 5, 10, 30, 60];

    public function __construct(public Generation $generation) {}

    public function uniqueId(): string
    {
        return $this->generation->id;
    }

    public function uniqueFor(): int
    {
        return (config('pixelforge.submit_retry_minutes') + 5) * 60;
    }

    public function retryUntil(): DateTimeInterface
    {
        return $this->generation->created_at->toImmutable()->addMinutes(config('pixelforge.submit_retry_minutes'));
    }

    public function handle(PixelforgeClient $client, GenerationSync $sync): void
    {
        $generation = $this->generation->fresh();

        if ($generation->status !== GenerationStatus::Pending) {
            return;
        }

        if ($this->inFlightAtPixelforge() >= config('pixelforge.concurrency_limit')) {
            $this->release(5);

            return;
        }

        try {
            $remote = $client->createGeneration($generation->providerRequest(), $generation->id);
        } catch (PixelforgeApiException $e) {
            if ($e->isTemporary()) {
                $this->rememberError($generation, $e);
                $this->release($e->retryAfter ?? 5);

                return;
            }

            $sync->failSubmission($generation->id, $e->errorCode, $e->getMessage());

            return;
        }

        $sync->apply($generation->id, $remote);
    }

    public function failed(?Throwable $e): void
    {
        $lastError = Generation::query()->whereKey($this->generation->id)->first(['error_code', 'error_message']);

        [$code, $message] = match (true) {
            $e instanceof PixelforgeApiException => [$e->errorCode, $e->getMessage()],
            $lastError?->error_code !== null => [$lastError->error_code, $lastError->error_message],
            default => ['submission_failed', 'Could not reach Pixelforge to submit this generation.'],
        };

        app(GenerationSync::class)->failSubmission($this->generation->id, $code, $message);
    }

    private function rememberError(Generation $generation, PixelforgeApiException $e): void
    {
        Generation::query()
            ->whereKey($generation->id)
            ->where('status', GenerationStatus::Pending)
            ->update(['error_code' => $e->errorCode, 'error_message' => $e->getMessage()]);
    }

    private function inFlightAtPixelforge(): int
    {
        return Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->count();
    }
}

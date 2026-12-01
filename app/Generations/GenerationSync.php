<?php

namespace App\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pixelforge\DTO\GenerationDTO;
use App\Pricing\CostCalculator;
use App\Services\Billing\Ledger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

class GenerationSync
{
    public function __construct(
        private readonly Ledger $ledger,
        private readonly CostCalculator $costs,
    ) {}

    public function apply(string $generationId, GenerationDTO $remote): Generation
    {
        return DB::transaction(function () use ($generationId, $remote) {
            $generation = Generation::query()->whereKey($generationId)->lockForUpdate()->firstOrFail();
            $incoming = $remote->status;

            $currentRank = $this->failedOnlyLocally($generation)
                ? GenerationStatus::Pending->rank()
                : $generation->status->rank();

            $generation->provider_id ??= $remote->id;

            if ($incoming->rank() <= $currentRank) {
                if ($generation->status->isTerminal() && $incoming->isTerminal() && $incoming !== $generation->status) {
                    Log::error('Pixelforge reported a different final status than we recorded.', [
                        'generation_id' => $generation->id,
                        'ours' => $generation->status->value,
                        'theirs' => $incoming->value,
                    ]);
                }
                $generation->save();

                return $generation;
            }

            if ($generation->status === GenerationStatus::Failed) {
                Log::warning('Pixelforge has a generation we had given up on submitting; settling it as Pixelforge reports it.', [
                    'generation_id' => $generation->id,
                    'theirs' => $incoming->value,
                ]);
                $generation->completed_at = null;
            }

            $generation->status = $incoming;
            $generation->started_at = $remote->startedAt ?? $generation->started_at;
            $generation->error_code = null;
            $generation->error_message = null;

            match ($incoming) {
                GenerationStatus::Succeeded => $this->settleSucceeded($generation, $remote),
                GenerationStatus::Failed => $this->settleFailed(
                    $generation,
                    $remote->error->code ?? 'generation_failed',
                    $remote->error->message ?? 'The generation failed.',
                    $remote->completedAt,
                ),
                default => null,
            };

            $generation->save();

            return $generation;
        });
    }

    public function failSubmission(string $generationId, string $errorCode, string $message): void
    {
        $this->failLocally($generationId, [GenerationStatus::Pending], $errorCode, $message);
    }

    public function failMissingAtProvider(string $generationId, string $errorCode, string $message): void
    {
        $this->failLocally($generationId, [GenerationStatus::Queued, GenerationStatus::Processing], $errorCode, $message);
    }

    private function failLocally(string $generationId, array $onlyFrom, string $errorCode, string $message): void
    {
        DB::transaction(function () use ($generationId, $onlyFrom, $errorCode, $message) {
            $generation = Generation::query()->whereKey($generationId)->lockForUpdate()->firstOrFail();

            if (! in_array($generation->status, $onlyFrom, true)) {
                return;
            }

            $generation->status = GenerationStatus::Failed;
            $this->settleFailed($generation, $errorCode, $message);
            $generation->save();
        });
    }

    private function failedOnlyLocally(Generation $generation): bool
    {
        return $generation->status === GenerationStatus::Failed && $generation->provider_id === null;
    }

    private function settleSucceeded(Generation $generation, GenerationDTO $remote): void
    {
        if ($remote->usage === null || $remote->rates === null) {
            throw new UnexpectedValueException("Pixelforge generation {$remote->id} succeeded without usage or rates.");
        }

        $providerCost = $this->costs->providerCost($remote->usage, $remote->rates);

        $generation->fill([
            'usage' => $remote->usage->toArray(),
            'rates' => $remote->rates->toArray(),
            'provider_cost_nanos' => $providerCost,
            'charge_nanos' => $this->costs->userCharge($providerCost),
            'image_url' => $remote->imageUrl,
            'image_url_expires_at' => $remote->imageUrlExpiresAt,
            'completed_at' => $remote->completedAt ?? now(),
        ]);

        $this->ledger->release($generation);
        $this->ledger->charge($generation, $generation->charge_nanos);
    }

    private function settleFailed(Generation $generation, string $errorCode, string $message, ?CarbonImmutable $completedAt = null): void
    {
        $generation->fill([
            'error_code' => $errorCode,
            'error_message' => $message,
            'completed_at' => $completedAt ?? now(),
        ]);

        $this->ledger->release($generation);
    }
}

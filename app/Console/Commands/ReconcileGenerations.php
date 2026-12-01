<?php

namespace App\Console\Commands;

use App\Enums\GenerationStatus;
use App\Generations\GenerationSync;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\PixelforgeApiException;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Console\Command;
use Throwable;

class ReconcileGenerations extends Command
{
    protected $signature = 'generations:reconcile';

    protected $description = 'Poll Pixelforge for generations that have not been updated recently';

    public function handle(PixelforgeClient $client, GenerationSync $sync): int
    {
        $staleBefore = now()->subSeconds(config('pixelforge.reconcile_after_seconds'));

        $stuck = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('provider_id')
            ->where('updated_at', '<', $staleBefore)
            ->limit(20)
            ->get();

        foreach ($stuck as $generation) {
            try {
                $updated = $sync->apply($generation->id, $client->getGeneration($generation->provider_id));
                $this->line("{$generation->id}: {$updated->status->value}");
            } catch (PixelforgeApiException $e) {
                if ($e->errorCode !== 'not_found') {
                    $this->warn("{$generation->id}: {$e->getMessage()}");

                    continue;
                }

                $sync->failMissingAtProvider($generation->id, $e->errorCode, $e->getMessage());
                $this->warn("{$generation->id}: not found at Pixelforge, marked failed");
            } catch (Throwable $e) {
                $this->warn("{$generation->id}: {$e->getMessage()}");
            }
        }

        Generation::query()
            ->where('status', GenerationStatus::Pending)
            ->where('updated_at', '<', now()->subMinutes(5))
            ->each(fn (Generation $generation) => SubmitGeneration::dispatch($generation));

        return self::SUCCESS;
    }
}

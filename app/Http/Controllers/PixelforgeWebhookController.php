<?php

namespace App\Http\Controllers;

use App\Generations\GenerationSync;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pixelforge\DTO\GenerationDTO;
use App\Pixelforge\DTO\WebhookEventDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;
use ValueError;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, GenerationSync $sync): Response
    {
        $payload = $request->json()->all();

        try {
            $event = WebhookEventDTO::fromArray($payload);
        } catch (UnexpectedValueException|ValueError $e) {
            Log::warning('Malformed Pixelforge webhook.', ['error' => $e->getMessage()]);

            return response('Malformed event.', 400);
        }

        if ($event->generation === null) {
            return response()->noContent();
        }

        DB::transaction(function () use ($event, $payload, $sync) {
            $isNew = WebhookEvent::query()->insertOrIgnore([
                'id' => $event->id,
                'type' => $event->type,
                'provider_generation_id' => $event->generation->id,
                'payload' => json_encode($payload),
                'created_at' => now(),
            ]) === 1;

            if (! $isNew) {
                return;
            }

            $generationId = $this->findGeneration($event->generation);

            if ($generationId === null) {
                Log::warning('Pixelforge webhook for an unknown generation.', ['event' => $event->id, 'generation' => $event->generation->id]);

                return;
            }

            $sync->apply($generationId, $event->generation);
        });

        return response()->noContent();
    }

    private function findGeneration(GenerationDTO $remote): ?string
    {
        $ourId = $remote->ourGenerationId();

        if ($ourId !== null && Generation::query()->whereKey($ourId)->exists()) {
            return $ourId;
        }

        return Generation::query()->where('provider_id', $remote->id)->value('id');
    }
}

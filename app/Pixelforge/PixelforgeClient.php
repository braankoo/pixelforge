<?php

namespace App\Pixelforge;

use App\Pixelforge\DTO\GenerationDTO;
use App\Pixelforge\DTO\UsageReportDTO;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class PixelforgeClient
{
    /** @throws PixelforgeApiException|ConnectionException */
    public function createGeneration(array $params, string $idempotencyKey): GenerationDTO
    {
        $response = Http::pixelforge()
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->post('/generations', $params);

        return GenerationDTO::fromArray($this->json($response));
    }

    /** @throws PixelforgeApiException|ConnectionException */
    public function getGeneration(string $id): GenerationDTO
    {
        return GenerationDTO::fromArray($this->json(Http::pixelforge()->get('/generations/'.urlencode($id))));
    }

    /** @throws PixelforgeApiException|ConnectionException */
    public function usage(string $startDate, string $endDate): UsageReportDTO
    {
        $response = Http::pixelforge()->get('/usage', [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        return UsageReportDTO::fromArray($this->json($response));
    }

    /** @throws PixelforgeApiException|ConnectionException */
    public function pricing(): array
    {
        return $this->json(Http::pixelforge()->get('/pricing'));
    }

    private function json(Response $response): array
    {
        if ($response->failed()) {
            throw PixelforgeApiException::fromResponse($response);
        }

        return $response->json();
    }
}

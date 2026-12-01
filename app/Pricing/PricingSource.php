<?php

namespace App\Pricing;

use App\Pixelforge\PixelforgeClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class PricingSource
{
    public function __construct(private readonly PixelforgeClient $client) {}

    public function current(): PricingTable
    {
        $data = Cache::get('pixelforge.pricing');

        if ($data === null) {
            try {
                $data = $this->client->pricing();
                Cache::put('pixelforge.pricing', $data, config('pixelforge.pricing_cache_seconds'));
            } catch (Throwable $e) {
                Log::warning('Could not fetch Pixelforge pricing, using fallback table.', ['error' => $e->getMessage()]);
                $data = config('pixelforge.fallback_pricing');
            }
        }

        return PricingTable::fromArray($data);
    }
}

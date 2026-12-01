<?php

namespace App\Providers;

use App\Pricing\CostCalculator;
use App\Services\Billing\Ledger;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CostCalculator::class, fn () => new CostCalculator(config('pixelforge.markup')));

        $this->app->singleton(Ledger::class);
    }

    public function boot(): void
    {
        Http::macro('pixelforge', fn (): PendingRequest => Http::baseUrl(config('pixelforge.base_url'))
            ->withToken((string) config('pixelforge.api_key'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(20));
    }
}

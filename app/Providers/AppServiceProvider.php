<?php

namespace App\Providers;

use App\Services\SatuSehat\FhirBuilder;
use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SatuSehatClient::class, fn () => new SatuSehatClient(config('satusehat')));

        $this->app->singleton(FhirBuilder::class, fn () => new FhirBuilder(
            (string) config('satusehat.organization_id'),
            config('satusehat.timezone'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}

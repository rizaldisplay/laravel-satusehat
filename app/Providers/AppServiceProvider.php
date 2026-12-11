<?php

namespace App\Providers;

use App\Services\Bpjs\AntreanFktpService;
use App\Services\Bpjs\AntreanRsService;
use App\Services\Bpjs\AplicaresService;
use App\Services\Bpjs\BpjsClient;
use App\Services\Bpjs\MobileJknAuth;
use App\Services\Bpjs\PCareService;
use App\Services\Bpjs\QueueService;
use App\Services\Bpjs\VClaimService;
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

        // BPJS: satu client per layanan, bisa di-resolve lewat app('bpjs.vclaim') dst.
        foreach (['vclaim', 'antrean_rs', 'pcare', 'antrean_fktp', 'aplicares'] as $service) {
            $this->app->singleton("bpjs.{$service}", fn () => new BpjsClient(config('bpjs'), $service));
        }

        $this->app->singleton(VClaimService::class, fn ($app) => new VClaimService($app['bpjs.vclaim']));
        $this->app->singleton(PCareService::class, fn ($app) => new PCareService($app['bpjs.pcare']));
        $this->app->singleton(AntreanRsService::class, fn ($app) => new AntreanRsService($app['bpjs.antrean_rs']));
        $this->app->singleton(AntreanFktpService::class, fn ($app) => new AntreanFktpService($app['bpjs.antrean_fktp']));
        $this->app->singleton(AplicaresService::class, fn ($app) => new AplicaresService($app['bpjs.aplicares'], config('bpjs.kode_ppk')));
        $this->app->singleton(MobileJknAuth::class, fn () => new MobileJknAuth(config('bpjs.mobile_jkn')));
        $this->app->bind(QueueService::class, fn ($app) => new QueueService(
            $app[AntreanRsService::class],
            $app[AntreanFktpService::class],
            config('bpjs'),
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

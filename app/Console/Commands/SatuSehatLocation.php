<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('satusehat:location {code : Kode lokasi unik, mis. POLI-UMUM} {name? : Nama ruang/poli} {--description=}')]
#[Description('Daftarkan lokasi (ruang/poli) klinik ke SatuSehat')]
class SatuSehatLocation extends Command
{
    public function handle(SatuSehatService $service): int
    {
        $location = Location::firstOrNew(['code' => $this->argument('code')]);

        if (! $location->exists) {
            $location->name = $this->argument('name') ?? $this->ask('Nama ruang/poli');
            $location->description = $this->option('description');
            $location->save();
        }

        try {
            $service->registerLocation($location);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Lokasi '{$location->name}' terdaftar: Location/{$location->satusehat_id}");

        return self::SUCCESS;
    }
}

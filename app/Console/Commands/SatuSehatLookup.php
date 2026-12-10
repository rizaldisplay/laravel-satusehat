<?php

namespace App\Console\Commands;

use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('satusehat:lookup {type : patient|practitioner} {nik}')]
#[Description('Cari IHS number pasien atau tenaga kesehatan berdasarkan NIK')]
class SatuSehatLookup extends Command
{
    public function handle(SatuSehatClient $client): int
    {
        $nik = $this->argument('nik');

        try {
            $resource = match ($this->argument('type')) {
                'patient' => $client->findPatientByNik($nik),
                'practitioner' => $client->findPractitionerByNik($nik),
                default => throw new \InvalidArgumentException('type harus patient atau practitioner'),
            };
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $resource) {
            $this->warn('Tidak ditemukan.');

            return self::FAILURE;
        }

        $this->info('IHS number: '.$resource['id']);
        $this->line('Nama      : '.($resource['name'][0]['text'] ?? '-'));

        return self::SUCCESS;
    }
}

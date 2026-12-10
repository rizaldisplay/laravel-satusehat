<?php

namespace App\Console\Commands;

use App\Models\Visit;
use App\Services\SatuSehat\SatuSehatClient;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('satusehat:verify {visit : ID kunjungan atau nomor registrasi}')]
#[Description('Baca ulang dari server SatuSehat semua resource milik satu kunjungan, untuk memastikan data benar-benar tersimpan')]
class SatuSehatVerify extends Command
{
    public function handle(SatuSehatService $service, SatuSehatClient $client): int
    {
        $visit = Visit::where('registration_number', $this->argument('visit'))->first()
            ?? (ctype_digit((string) $this->argument('visit')) ? Visit::find($this->argument('visit')) : null);

        if (! $visit) {
            $this->error('Kunjungan tidak ditemukan.');

            return self::FAILURE;
        }

        if (! $visit->satusehat_resources) {
            $this->warn("Kunjungan {$visit->registration_number} belum terkirim (status: {$visit->sync_status}).");

            return self::FAILURE;
        }

        $this->line("Kunjungan {$visit->registration_number} – server: ".$client->url('fhir'));

        $rows = $service->verifyVisit($visit);

        $this->table(['Resource', 'ID SatuSehat', 'Status', 'Isi'], array_map(fn ($r) => [
            $r['type'], $r['id'], $r['found'] ? '<info>ADA</info>' : '<error>TIDAK ADA</error>', $r['summary'],
        ], $rows));

        $missing = count(array_filter($rows, fn ($r) => ! $r['found']));

        if ($missing) {
            $this->error("{$missing} resource tidak ditemukan di SatuSehat.");

            return self::FAILURE;
        }

        $this->info('Semua resource kunjungan ini tersimpan di SatuSehat.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Bpjs\BpjsClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('bpjs:check {service? : vclaim|antrean_rs|pcare|antrean_fktp|aplicares (kosong = semua yang dikonfigurasi)}')]
#[Description('Uji credential & koneksi ke web service BPJS dengan memanggil endpoint referensi ringan')]
class BpjsCheck extends Command
{
    /**
     * Endpoint baca-saja yang aman untuk uji koneksi.
     */
    protected function probe(string $service): string
    {
        $today = now()->toDateString();

        return match ($service) {
            'vclaim' => 'referensi/propinsi',
            'antrean_rs' => 'ref/poli',
            'pcare' => 'kesadaran',
            'antrean_fktp' => "ref/poli/tanggal/{$today}",
            'aplicares' => 'rest/ref/kelas',
        };
    }

    public function handle(): int
    {
        $services = $this->argument('service')
            ? [$this->argument('service')]
            : ['vclaim', 'antrean_rs', 'pcare', 'antrean_fktp', 'aplicares'];

        $this->line('BPJS_ENV: <info>'.config('bpjs.env').'</info>');
        $failed = false;

        foreach ($services as $service) {
            if (! app()->bound("bpjs.{$service}")) {
                $this->error("Layanan '{$service}' tidak dikenal.");

                return self::FAILURE;
            }

            /** @var BpjsClient $client */
            $client = app("bpjs.{$service}");

            if (! $client->isConfigured()) {
                $this->line(sprintf('  %-13s <comment>dilewati</comment> (belum diisi: %s)', $service, implode(', ', $client->missingConfig())));

                continue;
            }

            try {
                $response = $client->get($this->probe($service));
                $status = $response->ok() ? '<info>OK</info>' : '<error>GAGAL</error>';
                $failed = $failed || $response->failed();
                $this->line(sprintf('  %-13s %s [%s] %s', $service, $status, $response->code ?? $response->httpStatus, $response->message));
            } catch (Throwable $e) {
                $failed = true;
                $this->line(sprintf('  %-13s <error>GAGAL</error> %s', $service, $e->getMessage()));
            }
        }

        $this->newLine();
        $this->line('Log lengkap request/response ada di tabel bpjs_logs.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

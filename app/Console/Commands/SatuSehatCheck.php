<?php

namespace App\Console\Commands;

use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('satusehat:check')]
#[Description('Uji koneksi, credential, dan Organization ID SatuSehat')]
class SatuSehatCheck extends Command
{
    public function handle(SatuSehatClient $client): int
    {
        $this->line('Environment : '.config('satusehat.env').' ('.$client->url('fhir').')');

        try {
            $client->token(fresh: true);
            $this->info('Token       : OK');

            $org = $client->get('Organization/'.$client->organizationId());
            $this->info('Organization: '.($org['name'] ?? '-').' ['.$org['id'].']');
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

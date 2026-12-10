<?php

namespace App\Console\Commands;

use App\Models\Visit;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('satusehat:sync {visit? : ID kunjungan (kosongkan untuk semua yang tertunda)} {--limit=50}')]
#[Description('Kirim kunjungan yang sudah selesai ke SatuSehat (termasuk percobaan ulang yang gagal)')]
class SatuSehatSync extends Command
{
    public function handle(SatuSehatService $service): int
    {
        $visits = $this->argument('visit')
            ? Visit::whereKey($this->argument('visit'))->get()
            : Visit::whereNotNull('finished_at')
                ->whereIn('sync_status', ['pending', 'failed'])
                ->where('sync_attempts', '<', config('satusehat.max_attempts'))
                ->oldest('finished_at')
                ->limit((int) $this->option('limit'))
                ->get();

        if ($visits->isEmpty()) {
            $this->info('Tidak ada kunjungan untuk dikirim.');

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($visits as $visit) {
            try {
                $service->syncVisit($visit);
                $this->info("[OK]    {$visit->registration_number} -> Encounter/{$visit->satusehat_encounter_id}");
            } catch (Throwable $e) {
                $failed++;
                $this->error("[GAGAL] {$visit->registration_number}: {$e->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

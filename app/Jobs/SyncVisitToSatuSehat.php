<?php

namespace App\Jobs;

use App\Models\Visit;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncVisitToSatuSehat implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public Visit $visit) {}

    public function uniqueId(): string
    {
        return (string) $this->visit->id;
    }

    public function handle(SatuSehatService $service): void
    {
        try {
            $service->syncVisit($this->visit);
        } catch (SatuSehatException $e) {
            // Data tidak valid tidak akan berhasil walau diulang: hentikan percobaan.
            if ($e->isPermanent()) {
                $this->fail($e);

                return;
            }

            throw $e;
        }
    }
}

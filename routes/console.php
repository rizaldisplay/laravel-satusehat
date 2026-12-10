<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Kirim ulang kunjungan SatuSehat yang tertunda/gagal. Butuh cron: php artisan schedule:run (tiap menit).
Schedule::command('satusehat:sync')->everyTenMinutes()->withoutOverlapping();

<?php

use App\Http\Controllers\Api\BpjsController;
use App\Http\Controllers\Api\BpjsQueueController;
use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\SatuSehatController;
use App\Http\Controllers\Api\VisitController;
use App\Http\Controllers\MobileJkn\FktpController;
use App\Http\Controllers\MobileJkn\RsController;
use App\Http\Middleware\VerifyApiKey;
use App\Http\Middleware\VerifyMobileJknToken;
use Illuminate\Support\Facades\Route;

Route::middleware(VerifyApiKey::class)->group(function () {
    // Pencarian langsung ke SatuSehat
    Route::prefix('satusehat')->controller(SatuSehatController::class)->group(function () {
        Route::get('status', 'status');
        Route::get('patients', 'patient');          // ?nik=
        Route::get('practitioners', 'practitioner'); // ?nik=
        Route::get('kfa', 'kfa');                    // ?keyword=
    });

    // Master data klinik
    Route::post('patients', [MasterDataController::class, 'storePatient']);
    Route::post('practitioners', [MasterDataController::class, 'storePractitioner']);
    Route::get('locations', [MasterDataController::class, 'locations']);
    Route::post('locations', [MasterDataController::class, 'storeLocation']);

    // Kunjungan rawat jalan
    Route::get('visits', [VisitController::class, 'index']);
    Route::post('visits', [VisitController::class, 'store']);
    Route::get('visits/{visit}', [VisitController::class, 'show']);
    Route::post('visits/{visit}/sync', [VisitController::class, 'sync']);

    // Bridging BPJS
    Route::prefix('bpjs')->group(function () {
        Route::get('status', [BpjsController::class, 'status']);
        Route::get('peserta', [BpjsController::class, 'peserta']);   // ?nik= | ?nokartu= [&service=vclaim|pcare]

        // Proxy ke endpoint BPJS mana pun, mis. GET /api/bpjs/vclaim/ws/referensi/diagnosa/A09
        Route::any('{service}/ws/{path}', [BpjsController::class, 'proxy'])
            ->whereIn('service', BpjsController::SERVICES)
            ->where('path', '.*');

        // Antrean poli (onsite + Mobile JKN)
        Route::get('queues', [BpjsQueueController::class, 'index']);
        Route::post('queues', [BpjsQueueController::class, 'store']);
        Route::get('queues/{queue}', [BpjsQueueController::class, 'show']);
        Route::post('queues/{queue}/task', [BpjsQueueController::class, 'task']);
        Route::post('queues/{queue}/cancel', [BpjsQueueController::class, 'cancel']);
        Route::post('queues/{queue}/push', [BpjsQueueController::class, 'push']);
    });
});

/*
| Web service yang dipanggil Mobile JKN (BPJS). Didaftarkan ke BPJS dengan
| username/password MOBILEJKN_*; tidak memakai X-API-Key.
*/
Route::prefix('mobilejkn/rs')->controller(RsController::class)->group(function () {
    Route::get('token', 'getToken');
    Route::middleware(VerifyMobileJknToken::class)->group(function () {
        Route::post('statusantrean', 'status');
        Route::post('ambilantrean', 'ambil');
        Route::post('sisaantrean', 'sisa');
        Route::post('batalantrean', 'batal');
        Route::post('checkin', 'checkin');
        Route::post('pasienbaru', 'pasienBaru');
        Route::post('jadwaloperasirs', 'jadwalOperasiRs');
        Route::post('jadwaloperasipasien', 'jadwalOperasiPasien');
    });
});

Route::prefix('mobilejkn/fktp')->controller(FktpController::class)->group(function () {
    Route::get('auth', 'auth');
    Route::middleware(VerifyMobileJknToken::class)->group(function () {
        Route::get('antrean/status/{kodepoli}/{tanggalperiksa}', 'status');
        Route::post('antrean', 'ambil');
        Route::get('antrean/sisapeserta/{nomorkartu}/{kodepoli}/{tanggalperiksa}', 'sisa');
        Route::put('antrean/batal', 'batal');
        Route::post('peserta', 'pesertaBaru');
    });
});

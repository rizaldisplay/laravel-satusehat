<?php

use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\SatuSehatController;
use App\Http\Controllers\Api\VisitController;
use App\Http\Middleware\VerifyApiKey;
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
});

<?php

use App\Http\Controllers\TesterController;
use App\Http\Middleware\ProtectTester;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('tester.dashboard');
});

// Halaman uji coba integrasi SatuSehat
Route::prefix('satusehat')->name('tester.')->middleware(ProtectTester::class)->controller(TesterController::class)->group(function () {
    Route::get('/', 'dashboard')->name('dashboard');

    Route::get('lookup', 'lookup')->name('lookup');
    Route::get('kfa.json', 'kfa')->name('kfa');

    Route::get('master', 'master')->name('master');
    Route::post('locations', 'storeLocation')->name('locations.store');
    Route::post('locations/{location}/register', 'registerLocation')->name('locations.register');
    Route::post('patients', 'storePatient')->name('patients.store');
    Route::post('patients/{patient}/resolve', 'resolvePatient')->name('patients.resolve');
    Route::post('practitioners', 'storePractitioner')->name('practitioners.store');
    Route::post('practitioners/{practitioner}/resolve', 'resolvePractitioner')->name('practitioners.resolve');

    Route::get('visits', 'visits')->name('visits.index');
    Route::get('visits/create', 'createVisit')->name('visits.create');
    Route::post('visits', 'storeVisit')->name('visits.store');
    Route::get('visits/{visit}', 'showVisit')->name('visits.show');
    Route::post('visits/{visit}/sync', 'syncVisit')->name('visits.sync');
    Route::post('visits/{visit}/verify', 'verifyVisit')->name('visits.verify');

    Route::get('logs', 'logs')->name('logs');
});

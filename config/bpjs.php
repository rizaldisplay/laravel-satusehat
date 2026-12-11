<?php

/*
|--------------------------------------------------------------------------
| Bridging BPJS Kesehatan
|--------------------------------------------------------------------------
|
| Layanan:
|   vclaim        : VClaim v2 (FKRTL: SEP, rujukan, rencana kontrol, monitoring)
|   antrean_rs    : Antrean Online FKRTL / Mobile JKN (WS BPJS)
|   pcare         : P-Care (FKTP: pendaftaran, kunjungan, obat, tindakan)
|   antrean_fktp  : Antrean Online FKTP / Mobile JKN (WS BPJS)
|   aplicares     : Aplicares (ketersediaan tempat tidur)
|
| Cons ID & secret key biasanya sama untuk satu faskes, sedangkan user_key
| berbeda per layanan. Semua nilai bisa di-override per layanan.
| Base URL bisa di-override lewat BPJS_<LAYANAN>_URL bila BPJS mengubahnya;
| cocokkan selalu dengan katalog/dokumen teknis yang diberikan BPJS ke faskes.
|
*/

$service = fn (string $name, array $urls, array $extra = []) => [
    'cons_id' => env("BPJS_{$name}_CONS_ID"),
    'secret_key' => env("BPJS_{$name}_SECRET_KEY"),
    'user_key' => env("BPJS_{$name}_USER_KEY"),
    'url' => env("BPJS_{$name}_URL"),
    'urls' => $urls,
    ...$extra,
];

return [

    // development | production
    'env' => env('BPJS_ENV', 'development'),

    // Kode faskes (PPK) dari BPJS, dipakai Aplicares dan pencatatan.
    'kode_ppk' => env('BPJS_KODE_PPK'),

    // fkrtl (Klinik Utama/RS) | fktp (Klinik Pratama/Puskesmas): menentukan
    // layanan antrean yang dipakai saat antrean onsite dikirim ke BPJS.
    'faskes_type' => env('BPJS_FASKES_TYPE', 'fkrtl'),

    'cons_id' => env('BPJS_CONS_ID'),
    'secret_key' => env('BPJS_SECRET_KEY'),

    'timeout' => (int) env('BPJS_TIMEOUT', 30),

    // Opsional, sama seperti SATUSEHAT_CA_BUNDLE.
    'ca_bundle' => env('BPJS_CA_BUNDLE', env('SATUSEHAT_CA_BUNDLE')),

    // Simpan request/response (sudah didekripsi) ke tabel bpjs_logs.
    'log_requests' => (bool) env('BPJS_LOG_REQUESTS', true),

    'services' => [
        'vclaim' => $service('VCLAIM', [
            'development' => 'https://apijkn-dev.bpjs-kesehatan.go.id/vclaim-rest-dev',
            'production' => 'https://apijkn.bpjs-kesehatan.go.id/vclaim-rest',
        ], [
            'content_type' => 'Application/x-www-form-urlencoded',
            'success_codes' => [200],
        ]),

        'antrean_rs' => $service('ANTREAN_RS', [
            'development' => 'https://apijkn-dev.bpjs-kesehatan.go.id/antreanrs_dev',
            'production' => 'https://apijkn.bpjs-kesehatan.go.id/antreanrs',
        ], [
            'content_type' => 'application/json',
            'success_codes' => [200],
        ]),

        'pcare' => $service('PCARE', [
            'development' => 'https://apijkn-dev.bpjs-kesehatan.go.id/pcare-rest-dev',
            'production' => 'https://apijkn.bpjs-kesehatan.go.id/pcare-rest',
        ], [
            'content_type' => 'text/plain',
            'success_codes' => [200, 201],
            // Akun P-Care faskes (header X-Authorization).
            'username' => env('BPJS_PCARE_USERNAME'),
            'password' => env('BPJS_PCARE_PASSWORD'),
            'app_code' => env('BPJS_PCARE_APP_CODE', '095'),
        ]),

        'antrean_fktp' => $service('ANTREAN_FKTP', [
            'development' => 'https://apijkn-dev.bpjs-kesehatan.go.id/antreanfktp_dev',
            'production' => 'https://apijkn.bpjs-kesehatan.go.id/antreanfktp',
        ], [
            'content_type' => 'application/json',
            'success_codes' => [200],
        ]),

        'aplicares' => $service('APLICARES', [
            'development' => 'https://dvlp.bpjs-kesehatan.go.id:8888/aplicaresws',
            'production' => 'https://new-api.bpjs-kesehatan.go.id/aplicaresws',
        ], [
            'content_type' => 'application/json',
            'success_codes' => [1, 200],
        ]),
    ],

    /*
    | Web service yang disediakan faskes untuk dipanggil Mobile JKN.
    | Username/password ini didaftarkan ke BPJS bersama base URL:
    |   FKRTL: {APP_URL}/api/mobilejkn/rs
    |   FKTP : {APP_URL}/api/mobilejkn/fktp
    */
    'mobile_jkn' => [
        'username' => env('MOBILEJKN_USERNAME'),
        'password' => env('MOBILEJKN_PASSWORD'),
        'token_ttl' => (int) env('MOBILEJKN_TOKEN_TTL', 3600),
        // Estimasi lama layanan per pasien (menit) untuk estimasi waktu tunggu.
        'minutes_per_patient' => (int) env('MOBILEJKN_MINUTES_PER_PATIENT', 10),
        // Kuota per dokter per hari bila jadwal HFIS tidak bisa diambil.
        'default_quota' => (int) env('MOBILEJKN_DEFAULT_QUOTA', 30),
    ],

];

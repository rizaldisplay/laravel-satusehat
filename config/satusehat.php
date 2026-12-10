<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Environment SatuSehat
    |--------------------------------------------------------------------------
    |
    | staging    : sandbox (credential "api-sandbox")
    | production : data riil, hanya untuk credential production
    | dev        : environment development lama
    |
    */

    'env' => env('SATUSEHAT_ENV', 'staging'),

    'environments' => [
        'dev' => [
            'auth' => 'https://api-satusehat-dev.dto.kemkes.go.id/oauth2/v1',
            'fhir' => 'https://api-satusehat-dev.dto.kemkes.go.id/fhir-r4/v1',
            'kfa' => 'https://api-satusehat-dev.dto.kemkes.go.id/kfa-v2',
        ],
        'staging' => [
            'auth' => 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1',
            'fhir' => 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1',
            'kfa' => 'https://api-satusehat-stg.dto.kemkes.go.id/kfa-v2',
        ],
        'production' => [
            'auth' => 'https://api-satusehat.kemkes.go.id/oauth2/v1',
            'fhir' => 'https://api-satusehat.kemkes.go.id/fhir-r4/v1',
            'kfa' => 'https://api-satusehat.kemkes.go.id/kfa-v2',
        ],
    ],

    'organization_id' => env('SATUSEHAT_ORGANIZATION_ID'),
    'client_id' => env('SATUSEHAT_CLIENT_ID'),
    'client_secret' => env('SATUSEHAT_CLIENT_SECRET'),

    // Semua datetime dikirim dalam ISO 8601 dengan offset zona waktu ini.
    'timezone' => env('SATUSEHAT_TIMEZONE', 'Asia/Jakarta'),

    'timeout' => (int) env('SATUSEHAT_TIMEOUT', 30),

    // Opsional: path CA bundle khusus (mis. bila antivirus melakukan HTTPS scanning).
    // Path relatif dihitung dari root proyek. Kosongkan untuk memakai CA default PHP.
    'ca_bundle' => env('SATUSEHAT_CA_BUNDLE'),

    // Kirim kunjungan ke SatuSehat (via queue) begitu kunjungan selesai.
    'auto_sync' => (bool) env('SATUSEHAT_AUTO_SYNC', true),

    // Batas percobaan ulang oleh scheduler untuk kunjungan yang gagal.
    'max_attempts' => (int) env('SATUSEHAT_MAX_ATTEMPTS', 5),

    // Simpan request/response ke tabel satusehat_logs.
    'log_requests' => (bool) env('SATUSEHAT_LOG_REQUESTS', true),

    // API key untuk endpoint /api aplikasi ini (header X-API-Key).
    'api_key' => env('API_KEY'),

    // Halaman web uji coba di /satusehat. Default hanya aktif bila bukan production.
    'tester_enabled' => (bool) env('SATUSEHAT_TESTER', env('SATUSEHAT_ENV', 'staging') !== 'production'),

];

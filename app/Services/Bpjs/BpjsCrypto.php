<?php

namespace App\Services\Bpjs;

/**
 * Signature & enkripsi standar web service BPJS Kesehatan.
 *
 * - X-signature = base64(HMAC-SHA256("{consId}&{timestamp}", secretKey))
 * - Respons terenkripsi: AES-256-CBC, key = SHA256("{consId}{secretKey}{timestamp}"),
 *   IV = 16 byte pertama key, lalu didekompresi dengan LZString (EncodedURIComponent).
 */
class BpjsCrypto
{
    public static function signature(string $consId, string $secretKey, string $timestamp): string
    {
        return base64_encode(hash_hmac('sha256', $consId.'&'.$timestamp, $secretKey, true));
    }

    public static function decrypt(string $payload, string $consId, string $secretKey, string $timestamp): ?string
    {
        $key = hash('sha256', $consId.$secretKey.$timestamp, true);

        $decrypted = openssl_decrypt(base64_decode($payload, true) ?: '', 'AES-256-CBC', $key, OPENSSL_RAW_DATA, substr($key, 0, 16));

        if ($decrypted === false || $decrypted === '') {
            return null;
        }

        return LzString::decompressFromEncodedURIComponent($decrypted);
    }

    /**
     * Kebalikan decrypt(); dipakai untuk pengujian (simulasi respons BPJS).
     */
    public static function encrypt(string $plain, string $consId, string $secretKey, string $timestamp): string
    {
        $key = hash('sha256', $consId.$secretKey.$timestamp, true);

        return base64_encode(openssl_encrypt(
            LzString::compressToEncodedURIComponent($plain),
            'AES-256-CBC', $key, OPENSSL_RAW_DATA, substr($key, 0, 16),
        ));
    }
}

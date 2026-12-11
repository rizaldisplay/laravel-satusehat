<?php

namespace App\Services\Bpjs;

use RuntimeException;

/**
 * Gagal di level transport/HTTP/konfigurasi, atau metaData BPJS bukan sukses
 * (saat BpjsResponse::throw() dipanggil).
 */
class BpjsException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly mixed $response = null,
        public readonly ?string $service = null,
        public readonly ?string $bpjsCode = null,
    ) {
        parent::__construct($message, $status ?? 0);
    }
}

<?php

namespace App\Services\SatuSehat;

use RuntimeException;

class SatuSehatException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null, public readonly mixed $response = null)
    {
        parent::__construct($message, $status ?? 0);
    }

    /**
     * Error yang tidak akan berhasil walau diulang (data tidak valid, dsb).
     */
    public function isPermanent(): bool
    {
        return $this->status !== null
            && $this->status >= 400 && $this->status < 500
            && ! in_array($this->status, [401, 408, 429], true);
    }

    /**
     * Ambil pesan yang bisa dibaca dari OperationOutcome / error SatuSehat.
     */
    public static function messageFrom(mixed $body, string $fallback): string
    {
        if (! is_array($body)) {
            return $fallback;
        }

        if (($body['resourceType'] ?? null) === 'OperationOutcome') {
            $messages = collect($body['issue'] ?? [])
                ->map(fn ($issue) => $issue['details']['text'] ?? $issue['diagnostics'] ?? $issue['code'] ?? null)
                ->filter()
                ->unique()
                ->implode('; ');

            return $messages !== '' ? $messages : $fallback;
        }

        return $body['message'] ?? $body['error_description'] ?? $body['error'] ?? $body['fault']['faultstring'] ?? $fallback;
    }
}

<?php

namespace App\Services\Bpjs;

use Illuminate\Support\Arr;
use JsonSerializable;

/**
 * Respons BPJS yang sudah dinormalisasi: metaData/metadata disatukan,
 * field "response" sudah didekripsi & di-decode bila terenkripsi.
 */
class BpjsResponse implements JsonSerializable
{
    public function __construct(
        public readonly string $service,
        public readonly int $httpStatus,
        public readonly ?string $code,
        public readonly ?string $message,
        public readonly mixed $data,
        public readonly array $successCodes,
    ) {}

    public function ok(): bool
    {
        return $this->httpStatus < 400
            && $this->code !== null
            && in_array((int) $this->code, $this->successCodes, true);
    }

    public function failed(): bool
    {
        return ! $this->ok();
    }

    /**
     * Ambil nilai dari data dengan notasi titik, mis. "peserta.nama".
     */
    public function get(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? $this->data : data_get($this->data, $key, $default);
    }

    public function throw(): static
    {
        if ($this->failed()) {
            throw new BpjsException(
                "BPJS {$this->service}: ".($this->message ?: "kode {$this->code}"),
                $this->httpStatus,
                $this->data,
                $this->service,
                $this->code,
            );
        }

        return $this;
    }

    public function toArray(): array
    {
        return [
            'metadata' => ['code' => $this->code, 'message' => $this->message],
            'response' => $this->data,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Ambil metaData dari body BPJS (penamaan berbeda-beda antar layanan).
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function metadataFrom(mixed $body): array
    {
        if (! is_array($body)) {
            return [null, null];
        }

        $meta = Arr::first(
            [$body['metaData'] ?? null, $body['metadata'] ?? null],
            fn ($m) => is_array($m),
        ) ?? [];

        $code = $meta['code'] ?? $meta['Code'] ?? null;
        $message = $meta['message'] ?? $meta['Message'] ?? null;

        return [$code === null ? null : (string) $code, $message === null ? null : (string) $message];
    }
}

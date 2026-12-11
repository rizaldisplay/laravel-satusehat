<?php

namespace App\Services\Bpjs;

use App\Models\BpjsLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Client generik untuk satu layanan BPJS (vclaim, antrean_rs, pcare, antrean_fktp, aplicares).
 */
class BpjsClient
{
    protected array $service;

    public function __construct(protected array $config, public readonly string $name)
    {
        if (! isset($config['services'][$name])) {
            throw new BpjsException("Layanan BPJS '{$name}' tidak dikenal.");
        }

        if (! in_array($config['env'], ['development', 'production'], true)) {
            throw new BpjsException("BPJS_ENV '{$config['env']}' tidak dikenal (development|production).");
        }

        $this->service = $config['services'][$name];
    }

    public function baseUrl(): string
    {
        return rtrim($this->service['url'] ?: $this->service['urls'][$this->config['env']], '/');
    }

    public function consId(): string
    {
        return (string) ($this->service['cons_id'] ?: $this->config['cons_id']);
    }

    protected function secretKey(): string
    {
        return (string) ($this->service['secret_key'] ?: $this->config['secret_key']);
    }

    protected function userKey(): ?string
    {
        return $this->service['user_key'] ?: null;
    }

    /**
     * Daftar konfigurasi yang belum diisi (kosong = siap dipakai).
     */
    public function missingConfig(): array
    {
        $missing = [];
        $prefix = 'BPJS_'.strtoupper($this->name).'_';

        if ($this->consId() === '') {
            $missing[] = 'BPJS_CONS_ID';
        }
        if ($this->secretKey() === '') {
            $missing[] = 'BPJS_SECRET_KEY';
        }
        if ($this->name !== 'aplicares' && ! $this->userKey()) {
            $missing[] = $prefix.'USER_KEY';
        }
        if ($this->name === 'pcare') {
            foreach (['username', 'password'] as $field) {
                if (blank($this->service[$field] ?? null)) {
                    $missing[] = $prefix.strtoupper($field);
                }
            }
        }

        return $missing;
    }

    public function isConfigured(): bool
    {
        return $this->missingConfig() === [];
    }

    public function get(string $path, array $query = []): BpjsResponse
    {
        return $this->request('GET', $path, null, $query);
    }

    public function post(string $path, array $body = []): BpjsResponse
    {
        return $this->request('POST', $path, $body);
    }

    public function put(string $path, array $body = []): BpjsResponse
    {
        return $this->request('PUT', $path, $body);
    }

    public function delete(string $path, ?array $body = null): BpjsResponse
    {
        return $this->request('DELETE', $path, $body);
    }

    /**
     * Header otentikasi BPJS untuk timestamp tertentu.
     */
    public function headers(string $timestamp): array
    {
        $headers = [
            'X-cons-id' => $this->consId(),
            'X-timestamp' => $timestamp,
            'X-signature' => BpjsCrypto::signature($this->consId(), $this->secretKey(), $timestamp),
        ];

        if ($userKey = $this->userKey()) {
            $headers['user_key'] = $userKey;
        }

        if ($this->name === 'pcare') {
            $headers['X-Authorization'] = 'Basic '.base64_encode(
                $this->service['username'].':'.$this->service['password'].':'.$this->service['app_code']
            );
        }

        return $headers;
    }

    public function request(string $method, string $path, ?array $body = null, array $query = []): BpjsResponse
    {
        $method = strtoupper($method);

        if (! $this->isConfigured()) {
            throw new BpjsException("Konfigurasi BPJS {$this->name} belum lengkap: ".implode(', ', $this->missingConfig()), service: $this->name);
        }

        $url = $this->baseUrl().'/'.ltrim($path, '/');
        $timestamp = (string) time();
        $payload = $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $request = $this->http()
            ->withHeaders($this->headers($timestamp))
            ->accept('application/json');

        if ($payload !== null) {
            $request = $request->withBody($payload, $this->service['content_type']);
        }

        $started = microtime(true);

        try {
            $response = $method === 'GET' ? $request->get($url, $query) : $request->send($method, $url);
        } catch (ConnectionException $e) {
            $this->log($method, $url, $query, $payload, null, null, $e->getMessage(), $started);

            throw new BpjsException("Gagal terhubung ke BPJS {$this->name}: ".$e->getMessage(), service: $this->name);
        }

        $result = $this->parse($response, $timestamp);

        $this->log($method, $url, $query, $payload, $response->status(), $result->code, json_encode(
            $response->json() !== null ? $result->toArray() : $response->body(),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ), $started);

        if ($response->serverError() && $result->code === null) {
            throw new BpjsException("HTTP {$response->status()} dari BPJS {$this->name}", $response->status(), $response->body(), $this->name);
        }

        return $result;
    }

    protected function parse(Response $response, string $timestamp): BpjsResponse
    {
        $json = $response->json();
        [$code, $message] = BpjsResponse::metadataFrom($json);

        $data = is_array($json) ? ($json['response'] ?? null) : null;

        // Respons terenkripsi berupa string base64; yang lain (Aplicares, error) sudah JSON.
        if (is_string($data) && $data !== '') {
            $data = $this->decode($data, $timestamp);
        }

        if ($code === null && ! is_array($json)) {
            $message = trim(strip_tags($response->body())) ?: "HTTP {$response->status()}";
        }

        return new BpjsResponse($this->name, $response->status(), $code, $message, $data, $this->service['success_codes']);
    }

    protected function decode(string $data, string $timestamp): mixed
    {
        $plain = BpjsCrypto::decrypt($data, $this->consId(), $this->secretKey(), $timestamp);

        if ($plain === null || $plain === '') {
            return $data; // bukan payload terenkripsi, kembalikan apa adanya
        }

        $decoded = json_decode($plain, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $plain;
    }

    protected function http(): PendingRequest
    {
        $request = Http::timeout($this->config['timeout']);

        if ($bundle = $this->config['ca_bundle'] ?? null) {
            $request->withOptions(['verify' => str_starts_with($bundle, '/') || preg_match('/^[A-Za-z]:/', $bundle) ? $bundle : base_path($bundle)]);
        }

        return $request;
    }

    protected function log(string $method, string $url, array $query, ?string $payload, ?int $status, ?string $code, string $response, float $started): void
    {
        if (! $this->config['log_requests']) {
            return;
        }

        try {
            BpjsLog::create([
                'service' => $this->name,
                'method' => $method,
                'url' => $query ? $url.'?'.http_build_query($query) : $url,
                'status' => $status,
                'code' => $code,
                'request' => $payload,
                'response' => $response,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Gagal menyimpan bpjs_logs: '.$e->getMessage());
        }
    }
}

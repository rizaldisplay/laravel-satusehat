<?php

namespace App\Services\SatuSehat;

use App\Models\SatuSehatLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SatuSehatClient
{
    public function __construct(protected array $config)
    {
        if (! isset($config['environments'][$config['env']])) {
            throw new SatuSehatException("SATUSEHAT_ENV '{$config['env']}' tidak dikenal (dev|staging|production).");
        }
    }

    public function organizationId(): string
    {
        return (string) $this->config['organization_id'];
    }

    public function timezone(): string
    {
        return $this->config['timezone'];
    }

    public function url(string $service): string
    {
        return $this->config['environments'][$this->config['env']][$service];
    }

    /**
     * Access token OAuth2 (client credentials), disimpan di cache sampai 5 menit sebelum kedaluwarsa.
     */
    public function token(bool $fresh = false): string
    {
        $key = 'satusehat:token:'.md5($this->config['env'].'|'.$this->config['client_id']);

        if (! $fresh && ($token = Cache::get($key))) {
            return $token;
        }

        if (blank($this->config['client_id']) || blank($this->config['client_secret'])) {
            throw new SatuSehatException('SATUSEHAT_CLIENT_ID / SATUSEHAT_CLIENT_SECRET belum diisi.');
        }

        try {
            $response = $this->http()->asForm()
                ->retry(2, 500, fn ($e) => $e instanceof ConnectionException, throw: false)
                ->post($this->url('auth').'/accesstoken?grant_type=client_credentials', [
                    'client_id' => $this->config['client_id'],
                    'client_secret' => $this->config['client_secret'],
                ]);
        } catch (ConnectionException $e) {
            throw new SatuSehatException('Gagal terhubung ke server otentikasi SatuSehat: '.$e->getMessage());
        }

        $token = $response->json('access_token');

        if ($response->failed() || ! $token) {
            throw new SatuSehatException(
                'Gagal mendapatkan access token: '.SatuSehatException::messageFrom($response->json(), $response->body()),
                $response->status(),
                $response->json(),
            );
        }

        $ttl = max(60, (int) $response->json('expires_in', 3600) - 300);
        Cache::put($key, $token, $ttl);

        return $token;
    }

    protected function http(): PendingRequest
    {
        $request = Http::timeout($this->config['timeout']);

        if ($bundle = $this->config['ca_bundle'] ?? null) {
            $request->withOptions(['verify' => str_starts_with($bundle, '/') || preg_match('/^[A-Za-z]:/', $bundle) ? $bundle : base_path($bundle)]);
        }

        return $request;
    }

    public function get(string $path, array $query = [], string $service = 'fhir'): array
    {
        return $this->request('GET', $path, $query, null, $service);
    }

    public function post(string $path, array $body, string $service = 'fhir'): array
    {
        return $this->request('POST', $path, [], $body, $service);
    }

    public function put(string $path, array $body): array
    {
        return $this->request('PUT', $path, [], $body);
    }

    public function patch(string $path, array $operations): array
    {
        return $this->request('PATCH', $path, [], $operations);
    }

    /**
     * Kirim request ke SatuSehat. Token diperbarui otomatis sekali bila mendapat 401.
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, string $service = 'fhir'): array
    {
        $url = rtrim($this->url($service).'/'.ltrim($path, '/'), '/');

        $response = $this->send($method, $url, $query, $body, $this->token());

        if ($response->status() === 401) {
            $response = $this->send($method, $url, $query, $body, $this->token(fresh: true));
        }

        $json = $response->json();

        if ($response->failed()) {
            throw new SatuSehatException(
                SatuSehatException::messageFrom($json, "HTTP {$response->status()} dari SatuSehat"),
                $response->status(),
                $json ?? $response->body(),
            );
        }

        return is_array($json) ? $json : [];
    }

    protected function send(string $method, string $url, array $query, ?array $body, string $token): Response
    {
        $request = $this->http()->withToken($token)
            ->acceptJson()
            ->retry(2, 1000, fn ($e) => $e instanceof ConnectionException, throw: false);

        if ($method === 'PATCH') {
            $request = $request->withBody(json_encode($body), 'application/json-patch+json');
        }

        $started = microtime(true);

        try {
            $response = match ($method) {
                'GET' => $request->get($url, $query),
                'PATCH' => $request->send('PATCH', $url),
                default => $request->send($method, $url, ['json' => $body]),
            };
        } catch (ConnectionException $e) {
            $this->log($method, $url, $query, $body, null, $e->getMessage(), $started);

            throw new SatuSehatException('Gagal terhubung ke SatuSehat: '.$e->getMessage());
        }

        $this->log($method, $url, $query, $body, $response->status(), $response->body(), $started);

        return $response;
    }

    protected function log(string $method, string $url, array $query, ?array $body, ?int $status, string $response, float $started): void
    {
        if (! $this->config['log_requests']) {
            return;
        }

        try {
            SatuSehatLog::create([
                'method' => $method,
                'url' => $query ? $url.'?'.http_build_query($query) : $url,
                'status' => $status,
                'request' => $body ? json_encode($body, JSON_UNESCAPED_SLASHES) : null,
                'response' => $response,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Gagal menyimpan satusehat_logs: '.$e->getMessage());
        }
    }

    /* ------------------------------------------------------------------
     | Helper master data
     | ------------------------------------------------------------------ */

    /**
     * Cari pasien berdasarkan NIK. Mengembalikan resource Patient pertama atau null.
     */
    public function findPatientByNik(string $nik): ?array
    {
        $bundle = $this->get('Patient', ['identifier' => 'https://fhir.kemkes.go.id/id/nik|'.$nik]);

        return $bundle['entry'][0]['resource'] ?? null;
    }

    /**
     * Cari tenaga kesehatan berdasarkan NIK. Mengembalikan resource Practitioner pertama atau null.
     */
    public function findPractitionerByNik(string $nik): ?array
    {
        $bundle = $this->get('Practitioner', ['identifier' => 'https://fhir.kemkes.go.id/id/nik|'.$nik]);

        return $bundle['entry'][0]['resource'] ?? null;
    }

    /**
     * Cari obat di Kamus Farmasi dan Alat Kesehatan (KFA).
     */
    public function searchKfa(string $keyword, int $page = 1, int $size = 10, string $productType = 'farmasi'): array
    {
        return $this->get('products/all', [
            'page' => $page,
            'size' => $size,
            'product_type' => $productType,
            'keyword' => $keyword,
        ], 'kfa');
    }
}

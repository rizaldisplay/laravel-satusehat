<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Bpjs\BpjsClient;
use App\Services\Bpjs\PCareService;
use App\Services\Bpjs\VClaimService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BpjsController extends Controller
{
    public const SERVICES = ['vclaim', 'antrean_rs', 'pcare', 'antrean_fktp', 'aplicares'];

    public function status(): JsonResponse
    {
        return response()->json([
            'environment' => config('bpjs.env'),
            'faskes_type' => config('bpjs.faskes_type'),
            'kode_ppk' => config('bpjs.kode_ppk'),
            'services' => collect(self::SERVICES)->mapWithKeys(function ($name) {
                $client = app("bpjs.{$name}");

                return [$name => [
                    'base_url' => $client->baseUrl(),
                    'configured' => $client->isConfigured(),
                    'missing' => $client->missingConfig(),
                ]];
            }),
            'mobile_jkn' => [
                'configured' => filled(config('bpjs.mobile_jkn.username')) && filled(config('bpjs.mobile_jkn.password')),
                'base_url_fkrtl' => url('api/mobilejkn/rs'),
                'base_url_fktp' => url('api/mobilejkn/fktp'),
            ],
        ]);
    }

    /**
     * Cek kepesertaan JKN via VClaim (FKRTL) atau P-Care (FKTP).
     */
    public function peserta(Request $request, VClaimService $vclaim, PCareService $pcare): JsonResponse
    {
        $data = $request->validate([
            'nik' => 'required_without:nokartu|nullable|digits:16',
            'nokartu' => 'required_without:nik|nullable|digits:13',
            'service' => 'nullable|in:vclaim,pcare',
            'tanggal' => 'nullable|date_format:Y-m-d',
        ]);

        $service = $data['service'] ?? (config('bpjs.faskes_type') === 'fktp' ? 'pcare' : 'vclaim');

        $result = match ($service) {
            'pcare' => ! empty($data['nik']) ? $pcare->pesertaByNik($data['nik']) : $pcare->pesertaByNoKartu($data['nokartu']),
            default => ! empty($data['nik'])
                ? $vclaim->pesertaByNik($data['nik'], $data['tanggal'] ?? null)
                : $vclaim->pesertaByNoKartu($data['nokartu'], $data['tanggal'] ?? null),
        };

        return $this->respond($result);
    }

    /**
     * Proxy ke endpoint BPJS mana pun: /api/bpjs/{service}/ws/{path}.
     * Method, query string, dan body JSON diteruskan; header & enkripsi diurus client.
     */
    public function proxy(Request $request, string $service, string $path): JsonResponse
    {
        /** @var BpjsClient $client */
        $client = app("bpjs.{$service}");

        $result = $client->request(
            $request->method(),
            $path,
            $request->isMethod('GET') ? null : ($request->json()->all() ?: null),
            $request->query(),
        );

        return $this->respond($result);
    }

    protected function respond($result): JsonResponse
    {
        return response()->json($result->toArray() + ['ok' => $result->ok()], $result->ok() ? 200 : 422);
    }
}

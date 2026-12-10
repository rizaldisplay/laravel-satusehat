<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint pencarian langsung ke SatuSehat (proxy master data).
 */
class SatuSehatController extends Controller
{
    public function __construct(protected SatuSehatClient $client) {}

    public function status(): JsonResponse
    {
        $org = $this->client->get('Organization/'.$this->client->organizationId());

        return response()->json([
            'environment' => config('satusehat.env'),
            'organization' => ['id' => $org['id'] ?? null, 'name' => $org['name'] ?? null],
        ]);
    }

    public function patient(Request $request): JsonResponse
    {
        $nik = $request->validate(['nik' => 'required|digits:16'])['nik'];

        $resource = $this->client->findPatientByNik($nik);

        return $resource
            ? response()->json(['ihs_number' => $resource['id'], 'name' => $resource['name'][0]['text'] ?? null])
            : response()->json(['message' => 'Pasien tidak ditemukan di SatuSehat.'], 404);
    }

    public function practitioner(Request $request): JsonResponse
    {
        $nik = $request->validate(['nik' => 'required|digits:16'])['nik'];

        $resource = $this->client->findPractitionerByNik($nik);

        return $resource
            ? response()->json(['ihs_number' => $resource['id'], 'name' => $resource['name'][0]['text'] ?? null])
            : response()->json(['message' => 'Tenaga kesehatan tidak ditemukan di SatuSehat.'], 404);
    }

    public function kfa(Request $request): JsonResponse
    {
        $data = $request->validate([
            'keyword' => 'required|string|min:3',
            'page' => 'nullable|integer|min:1',
            'size' => 'nullable|integer|min:1|max:100',
        ]);

        $result = $this->client->searchKfa($data['keyword'], $data['page'] ?? 1, $data['size'] ?? 10);

        return response()->json([
            'total' => $result['total'] ?? 0,
            'data' => collect($result['items']['data'] ?? [])->map(fn ($item) => [
                'kfa_code' => $item['kfa_code'],
                'name' => $item['name'],
                'form_code' => $item['dosage_form']['code'] ?? null,
                'form_name' => $item['dosage_form']['name'] ?? null,
                'manufacturer' => $item['manufacturer'] ?? null,
            ]),
        ]);
    }
}

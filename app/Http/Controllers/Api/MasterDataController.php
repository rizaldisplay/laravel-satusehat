<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Practitioner;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Master data lokal klinik, otomatis dipetakan ke ID SatuSehat.
 */
class MasterDataController extends Controller
{
    public function __construct(protected SatuSehatService $satusehat) {}

    public function storePatient(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nik' => 'required|digits:16',
            'name' => 'required|string|max:255',
            'medical_record_number' => 'nullable|string|max:50',
            'gender' => 'nullable|in:male,female',
            'birth_date' => 'nullable|date|before_or_equal:today',
        ]);

        $patient = Patient::updateOrCreate(['nik' => $data['nik']], $data);

        return $this->withIhs($patient, fn () => $this->satusehat->resolvePatient($patient));
    }

    public function storePractitioner(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nik' => 'required|digits:16',
            'name' => 'required|string|max:255',
        ]);

        $practitioner = Practitioner::updateOrCreate(['nik' => $data['nik']], $data);

        return $this->withIhs($practitioner, fn () => $this->satusehat->resolvePractitioner($practitioner));
    }

    public function locations(): JsonResponse
    {
        return response()->json(Location::orderBy('name')->get());
    }

    public function storeLocation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:255',
        ]);

        $location = Location::updateOrCreate(['code' => $data['code']], $data);
        $this->satusehat->registerLocation($location);

        return response()->json($location, 201);
    }

    /**
     * Simpan data lokal walau IHS belum ditemukan; status pencarian dilaporkan di "satusehat".
     */
    protected function withIhs($model, callable $resolve): JsonResponse
    {
        try {
            $resolve();
            $status = ['found' => true];
        } catch (SatuSehatException $e) {
            $status = ['found' => false, 'message' => $e->getMessage()];
        }

        return response()->json([...$model->fresh()->toArray(), 'satusehat' => $status], 201);
    }
}

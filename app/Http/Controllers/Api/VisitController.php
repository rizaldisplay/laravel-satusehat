<?php

namespace App\Http\Controllers\Api;

use App\Actions\CreateVisit;
use App\Http\Controllers\Controller;
use App\Jobs\SyncVisitToSatuSehat;
use App\Models\Visit;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VisitController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $visits = Visit::with(['patient', 'practitioner', 'location'])
            ->when($request->query('sync_status'), fn ($q, $status) => $q->where('sync_status', $status))
            ->latest('arrived_at')
            ->paginate(25);

        return response()->json($visits);
    }

    public function show(Visit $visit): JsonResponse
    {
        return response()->json($visit->load(['patient', 'practitioner', 'location', 'diagnoses', 'procedures', 'medications']));
    }

    /**
     * Simpan kunjungan rawat jalan lengkap. Bila sudah selesai, otomatis dikirim ke SatuSehat lewat queue.
     */
    public function store(Request $request, CreateVisit $createVisit): JsonResponse
    {
        $data = validator(CreateVisit::prepare($request->all()), CreateVisit::rules())->validate();

        $visit = $createVisit->handle($data);

        if ($visit->finished_at && config('satusehat.auto_sync')) {
            SyncVisitToSatuSehat::dispatch($visit)->afterCommit();
        }

        return response()->json($visit->load(['diagnoses', 'procedures', 'medications']), 201);
    }

    /**
     * Kirim kunjungan ke SatuSehat sekarang juga (sinkron) dan kembalikan hasilnya.
     */
    public function sync(Visit $visit, SatuSehatService $service): JsonResponse
    {
        try {
            $visit = $service->syncVisit($visit);
        } catch (SatuSehatException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'satusehat_response' => $e->response,
            ], $e->status && $e->status < 500 ? 422 : 502);
        }

        return response()->json([
            'message' => 'Kunjungan berhasil dikirim ke SatuSehat.',
            'encounter_id' => $visit->satusehat_encounter_id,
            'resources' => $visit->satusehat_resources,
        ]);
    }
}

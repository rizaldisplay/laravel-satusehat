<?php

namespace App\Services\SatuSehat;

use App\Models\Location;
use App\Models\Patient;
use App\Models\Practitioner;
use App\Models\Visit;
use Throwable;

/**
 * Alur bisnis integrasi SatuSehat untuk klinik: master data dan pengiriman kunjungan.
 */
class SatuSehatService
{
    public function __construct(protected SatuSehatClient $client, protected FhirBuilder $builder) {}

    /**
     * Pastikan pasien memiliki IHS number (dicari dari NIK).
     */
    public function resolvePatient(Patient $patient): Patient
    {
        if ($patient->ihs_number) {
            return $patient;
        }

        $resource = $this->client->findPatientByNik($patient->nik)
            ?? throw new SatuSehatException("Pasien dengan NIK {$patient->nik} tidak ditemukan di SatuSehat.", 404);

        $patient->update(['ihs_number' => $resource['id']]);

        return $patient;
    }

    /**
     * Pastikan tenaga kesehatan memiliki IHS number (dicari dari NIK).
     */
    public function resolvePractitioner(Practitioner $practitioner): Practitioner
    {
        if ($practitioner->ihs_number) {
            return $practitioner;
        }

        $resource = $this->client->findPractitionerByNik($practitioner->nik)
            ?? throw new SatuSehatException("Tenaga kesehatan dengan NIK {$practitioner->nik} tidak ditemukan di SatuSehat.", 404);

        $practitioner->update(['ihs_number' => $resource['id']]);

        return $practitioner;
    }

    /**
     * Daftarkan lokasi (ruang/poli) ke SatuSehat, bila belum.
     */
    public function registerLocation(Location $location): Location
    {
        if ($location->satusehat_id) {
            return $location;
        }

        $response = $this->client->post('Location', $this->builder->location($location));
        $location->update(['satusehat_id' => $response['id']]);

        return $location;
    }

    /**
     * Kirim seluruh data kunjungan sebagai satu Bundle transaction.
     * Kunjungan yang sudah berhasil terkirim tidak dikirim ulang (mencegah data ganda).
     */
    public function syncVisit(Visit $visit): Visit
    {
        if ($visit->isSynced()) {
            return $visit;
        }

        $visit->loadMissing(['patient', 'practitioner', 'location', 'diagnoses', 'procedures', 'medications']);

        try {
            $this->validateVisit($visit);
            $this->resolvePatient($visit->patient);
            $this->resolvePractitioner($visit->practitioner);

            if (! $visit->location->satusehat_id) {
                throw new SatuSehatException("Lokasi '{$visit->location->name}' belum terdaftar di SatuSehat. Jalankan: php artisan satusehat:location {$visit->location->code}", 422);
            }

            ['bundle' => $bundle, 'map' => $map] = $this->builder->visitBundle($visit);

            $response = $this->client->post('', $bundle);

            $this->storeResourceIds($visit, $map, $response['entry'] ?? []);
        } catch (Throwable $e) {
            $visit->update([
                'sync_status' => 'failed',
                'sync_attempts' => $visit->sync_attempts + 1,
                'sync_error' => mb_substr($e->getMessage(), 0, 5000),
            ]);

            throw $e;
        }

        return $visit->refresh();
    }

    /**
     * Baca ulang dari server SatuSehat setiap resource milik kunjungan.
     *
     * @return list<array{type: string, id: string, found: bool, summary: string}>
     */
    public function verifyVisit(Visit $visit): array
    {
        $rows = [];

        foreach ($visit->satusehat_resources ?? [] as $type => $ids) {
            foreach ($ids as $id) {
                try {
                    $resource = $this->client->get("{$type}/{$id}");
                    $rows[] = ['type' => $type, 'id' => $id, 'found' => true, 'summary' => $this->summarize($resource)];
                } catch (Throwable $e) {
                    $rows[] = ['type' => $type, 'id' => $id, 'found' => false, 'summary' => $e->getMessage()];
                }
            }
        }

        return $rows;
    }

    public function summarize(array $r): string
    {
        $coding = $r['code']['coding'][0] ?? null;

        return match ($r['resourceType'] ?? null) {
            'Encounter' => "{$r['status']} | {$r['period']['start']} s/d ".($r['period']['end'] ?? '-'),
            'Observation' => ($coding['display'] ?? '').': '.($r['valueQuantity']['value'] ?? '').' '.($r['valueQuantity']['unit'] ?? ''),
            'Condition', 'Procedure', 'Medication' => trim(($coding['code'] ?? '').' '.($coding['display'] ?? '')),
            'MedicationRequest' => $r['dosageInstruction'][0]['text'] ?? '',
            default => '',
        };
    }

    protected function validateVisit(Visit $visit): void
    {
        $errors = [];

        if (! $visit->finished_at) {
            $errors[] = 'kunjungan belum selesai (finished_at kosong)';
        }
        if ($visit->diagnoses->isEmpty()) {
            $errors[] = 'minimal satu diagnosis ICD-10 wajib diisi';
        }
        if ($visit->finished_at && $visit->finished_at->isFuture()) {
            $errors[] = 'finished_at tidak boleh di masa depan';
        }
        if ($visit->in_progress_at && $visit->in_progress_at->lt($visit->arrived_at)) {
            $errors[] = 'in_progress_at tidak boleh sebelum arrived_at';
        }
        if ($visit->finished_at && $visit->finished_at->lt($visit->in_progress_at ?? $visit->arrived_at)) {
            $errors[] = 'finished_at tidak boleh sebelum waktu pemeriksaan';
        }

        if ($errors) {
            throw new SatuSehatException('Data kunjungan belum lengkap: '.implode('; ', $errors).'.', 422);
        }
    }

    protected function storeResourceIds(Visit $visit, array $map, array $entries): void
    {
        $resources = [];

        foreach ($map as $i => ['type' => $type, 'key' => $key]) {
            $id = $entries[$i]['response']['resourceID']
                ?? $this->idFromLocation($entries[$i]['response']['location'] ?? null);

            if (! $id) {
                continue;
            }

            $resources[$type][] = $id;

            match ($type) {
                'Condition' => $visit->diagnoses->firstWhere('id', $key)?->update(['satusehat_id' => $id]),
                'Procedure' => $visit->procedures->firstWhere('id', $key)?->update(['satusehat_id' => $id]),
                'Medication' => $visit->medications->firstWhere('id', $key)?->update(['satusehat_medication_id' => $id]),
                'MedicationRequest' => $visit->medications->firstWhere('id', $key)?->update(['satusehat_request_id' => $id]),
                default => null,
            };
        }

        $encounterId = $resources['Encounter'][0]
            ?? throw new SatuSehatException('Response Bundle SatuSehat tidak berisi ID Encounter.', null, $entries);

        $visit->update([
            'satusehat_encounter_id' => $encounterId,
            'satusehat_resources' => $resources,
            'sync_status' => 'success',
            'sync_attempts' => $visit->sync_attempts + 1,
            'sync_error' => null,
            'synced_at' => now(),
        ]);
    }

    protected function idFromLocation(?string $location): ?string
    {
        // Format: "Encounter/{id}/_history/{version}"
        return $location ? (explode('/', $location)[1] ?? null) : null;
    }
}

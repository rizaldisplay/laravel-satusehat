<?php

namespace App\Actions;

use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menyimpan kunjungan rawat jalan lengkap. Dipakai oleh API dan tampilan web.
 */
class CreateVisit
{
    public static function rules(): array
    {
        return [
            'registration_number' => 'required|string|max:50|unique:visits,registration_number',
            'patient_id' => 'required|exists:patients,id',
            'practitioner_id' => 'required|exists:practitioners,id',
            'location_id' => 'required|exists:locations,id',

            'arrived_at' => 'required|date|before_or_equal:now',
            'in_progress_at' => 'nullable|date|after_or_equal:arrived_at|before_or_equal:now',
            'finished_at' => 'nullable|date|after_or_equal:arrived_at|before_or_equal:now',

            'vital_signs' => 'nullable|array',
            'vital_signs.heart_rate' => 'nullable|integer|between:20,300',
            'vital_signs.respiratory_rate' => 'nullable|integer|between:5,80',
            'vital_signs.systolic' => 'nullable|integer|between:40,300',
            'vital_signs.diastolic' => 'nullable|integer|between:20,200',
            'vital_signs.temperature' => 'nullable|numeric|between:30,45',
            'vital_signs.weight' => 'nullable|numeric|between:0.3,400',
            'vital_signs.height' => 'nullable|numeric|between:20,250',

            'diagnoses' => 'required_with:finished_at|array',
            'diagnoses.*.code' => 'required|string|max:10',
            'diagnoses.*.display' => 'required|string|max:255',

            'procedures' => 'nullable|array',
            'procedures.*.code' => 'required|string|max:10',
            'procedures.*.display' => 'required|string|max:255',

            'medications' => 'nullable|array',
            'medications.*.kfa_code' => 'required|string|max:20',
            'medications.*.name' => 'required|string|max:255',
            'medications.*.form_code' => 'nullable|string|max:20',
            'medications.*.form_name' => 'nullable|string|max:100',
            'medications.*.dosage_text' => 'required|string|max:255',
            'medications.*.frequency' => 'nullable|integer|min:1|max:24',
            'medications.*.period' => 'nullable|integer|min:1',
            'medications.*.period_unit' => 'nullable|in:h,d,wk,mo',
            'medications.*.dose' => 'nullable|numeric|min:0',
            'medications.*.dose_unit' => 'nullable|string|max:10',
            'medications.*.quantity' => 'nullable|numeric|min:0',
            'medications.*.quantity_unit' => 'nullable|string|max:10',
        ];
    }

    /**
     * Buang baris kosong dari form (mis. baris obat yang tidak diisi).
     */
    public static function prepare(array $input): array
    {
        foreach (['diagnoses' => 'code', 'procedures' => 'code', 'medications' => 'kfa_code'] as $list => $key) {
            if (isset($input[$list]) && is_array($input[$list])) {
                $input[$list] = array_values(array_filter($input[$list], fn ($row) => filled($row[$key] ?? null)));
            }
        }

        return $input;
    }

    public function handle(array $data): Visit
    {
        // Simpan waktu dalam zona waktu aplikasi walau dikirim dengan offset lain (mis. Z / +08:00).
        foreach (['arrived_at', 'in_progress_at', 'finished_at'] as $field) {
            if (! empty($data[$field])) {
                $data[$field] = Carbon::parse($data[$field])->setTimezone(config('app.timezone'));
            }
        }

        return DB::transaction(function () use ($data) {
            $visit = Visit::create([
                ...collect($data)->only(['registration_number', 'patient_id', 'practitioner_id', 'location_id', 'arrived_at', 'in_progress_at', 'finished_at'])->all(),
                ...array_filter($data['vital_signs'] ?? [], fn ($v) => $v !== null),
            ]);

            foreach (array_values($data['diagnoses'] ?? []) as $i => $diagnosis) {
                $visit->diagnoses()->create([...$diagnosis, 'rank' => $i + 1]);
            }
            $visit->procedures()->createMany($data['procedures'] ?? []);
            $visit->medications()->createMany(array_map(
                fn ($m) => array_filter($m, fn ($v) => $v !== null),
                $data['medications'] ?? [],
            ));

            return $visit;
        });
    }
}

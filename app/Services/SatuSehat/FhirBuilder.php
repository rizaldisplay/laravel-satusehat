<?php

namespace App\Services\SatuSehat;

use App\Models\Location;
use App\Models\Visit;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Menyusun resource FHIR R4 sesuai profil SatuSehat untuk kunjungan rawat jalan klinik.
 */
class FhirBuilder
{
    /** Tanda vital: kolom visit => [LOINC, display, unit, UCUM code] */
    public const VITAL_SIGNS = [
        'heart_rate' => ['8867-4', 'Heart rate', 'beats/minute', '/min'],
        'respiratory_rate' => ['9279-1', 'Respiratory rate', 'breaths/minute', '/min'],
        'systolic' => ['8480-6', 'Systolic blood pressure', 'mm[Hg]', 'mm[Hg]'],
        'diastolic' => ['8462-4', 'Diastolic blood pressure', 'mm[Hg]', 'mm[Hg]'],
        'temperature' => ['8310-5', 'Body temperature', 'C', 'Cel'],
        'weight' => ['29463-7', 'Body weight', 'kg', 'kg'],
        'height' => ['8302-2', 'Body height', 'cm', 'cm'],
    ];

    public function __construct(protected string $organizationId, protected string $timezone) {}

    public function datetime(CarbonInterface $value): string
    {
        return $value->copy()->setTimezone($this->timezone)->toIso8601String();
    }

    /**
     * Bundle transaction berisi seluruh data kunjungan.
     *
     * @return array{bundle: array, map: list<array{type: string, key: mixed}>}
     *                                                                          map[i] menjelaskan entry ke-i (untuk memetakan ID hasil response)
     */
    public function visitBundle(Visit $visit): array
    {
        $visit->loadMissing(['patient', 'practitioner', 'location', 'diagnoses', 'procedures', 'medications']);

        $entries = [];
        $map = [];

        $add = function (array $resource, string $type, mixed $key = null) use (&$entries, &$map): string {
            $fullUrl = 'urn:uuid:'.Str::uuid();
            $entries[] = [
                'fullUrl' => $fullUrl,
                'resource' => $resource,
                'request' => ['method' => 'POST', 'url' => $resource['resourceType']],
            ];
            $map[] = ['type' => $type, 'key' => $key];

            return $fullUrl;
        };

        $encounterUrl = 'urn:uuid:'.Str::uuid();
        $conditionUrls = $visit->diagnoses->mapWithKeys(fn ($d) => [$d->id => 'urn:uuid:'.Str::uuid()])->all();

        // Encounter (ditambahkan langsung agar fullUrl bisa direferensikan resource lain)
        $entries[] = [
            'fullUrl' => $encounterUrl,
            'resource' => $this->encounter($visit, $conditionUrls),
            'request' => ['method' => 'POST', 'url' => 'Encounter'],
        ];
        $map[] = ['type' => 'Encounter', 'key' => null];

        foreach ($visit->diagnoses as $diagnosis) {
            $entries[] = [
                'fullUrl' => $conditionUrls[$diagnosis->id],
                'resource' => $this->condition($visit, $diagnosis->code, $diagnosis->display, $encounterUrl),
                'request' => ['method' => 'POST', 'url' => 'Condition'],
            ];
            $map[] = ['type' => 'Condition', 'key' => $diagnosis->id];
        }

        foreach (self::VITAL_SIGNS as $field => $definition) {
            if ($visit->{$field} !== null) {
                $add($this->vitalSign($visit, $field, $encounterUrl), 'Observation', $field);
            }
        }

        foreach ($visit->procedures as $procedure) {
            $add($this->procedure($visit, $procedure->code, $procedure->display, $encounterUrl), 'Procedure', $procedure->id);
        }

        foreach ($visit->medications->values() as $i => $medication) {
            $medicationUrl = $add($this->medication($visit, $medication, $i + 1), 'Medication', $medication->id);
            $add($this->medicationRequest($visit, $medication, $i + 1, $medicationUrl, $encounterUrl), 'MedicationRequest', $medication->id);
        }

        return [
            'bundle' => [
                'resourceType' => 'Bundle',
                'type' => 'transaction',
                'entry' => $entries,
            ],
            'map' => $map,
        ];
    }

    public function encounter(Visit $visit, array $conditionUrls = []): array
    {
        $arrived = $this->datetime($visit->arrived_at);
        $inProgress = $this->datetime($visit->in_progress_at ?? $visit->arrived_at);
        $finished = $visit->finished_at ? $this->datetime($visit->finished_at) : null;

        $statusHistory = [
            ['status' => 'arrived', 'period' => array_filter(['start' => $arrived, 'end' => $visit->in_progress_at ? $inProgress : null])],
        ];

        if ($visit->in_progress_at || $finished) {
            $statusHistory[] = ['status' => 'in-progress', 'period' => array_filter(['start' => $inProgress, 'end' => $finished])];
        }

        if ($finished) {
            $statusHistory[] = ['status' => 'finished', 'period' => ['start' => $finished, 'end' => $finished]];
        }

        $encounter = [
            'resourceType' => 'Encounter',
            'identifier' => [[
                'system' => 'http://sys-ids.kemkes.go.id/encounter/'.$this->organizationId,
                'value' => $visit->registration_number,
            ]],
            'status' => $finished ? 'finished' : ($visit->in_progress_at ? 'in-progress' : 'arrived'),
            'class' => [
                'system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
                'code' => 'AMB',
                'display' => 'ambulatory',
            ],
            'subject' => $this->patientRef($visit),
            'participant' => [[
                'type' => [[
                    'coding' => [[
                        'system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType',
                        'code' => 'ATND',
                        'display' => 'attender',
                    ]],
                ]],
                'individual' => $this->practitionerRef($visit),
            ]],
            'period' => array_filter(['start' => $arrived, 'end' => $finished]),
            'location' => [[
                'location' => [
                    'reference' => 'Location/'.$visit->location->satusehat_id,
                    'display' => $visit->location->name,
                ],
            ]],
            'statusHistory' => $statusHistory,
            'serviceProvider' => ['reference' => 'Organization/'.$this->organizationId],
        ];

        if ($conditionUrls) {
            $encounter['diagnosis'] = $visit->diagnoses->values()->map(fn ($d, $i) => [
                'condition' => ['reference' => $conditionUrls[$d->id], 'display' => $d->display],
                'use' => ['coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
                    'code' => 'DD',
                    'display' => 'Discharge diagnosis',
                ]]],
                'rank' => $i + 1,
            ])->all();
        }

        return $encounter;
    }

    public function condition(Visit $visit, string $icd10, string $display, string $encounterRef): array
    {
        return [
            'resourceType' => 'Condition',
            'clinicalStatus' => ['coding' => [[
                'system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical',
                'code' => 'active',
                'display' => 'Active',
            ]]],
            'category' => [['coding' => [[
                'system' => 'http://terminology.hl7.org/CodeSystem/condition-category',
                'code' => 'encounter-diagnosis',
                'display' => 'Encounter Diagnosis',
            ]]]],
            'code' => ['coding' => [[
                'system' => 'http://hl7.org/fhir/sid/icd-10',
                'code' => $icd10,
                'display' => $display,
            ]]],
            'subject' => $this->patientRef($visit),
            'encounter' => ['reference' => $encounterRef],
            'onsetDateTime' => $this->datetime($visit->in_progress_at ?? $visit->arrived_at),
            'recordedDate' => $this->datetime($visit->finished_at ?? $visit->in_progress_at ?? $visit->arrived_at),
        ];
    }

    public function vitalSign(Visit $visit, string $field, string $encounterRef): array
    {
        [$loinc, $display, $unit, $ucum] = self::VITAL_SIGNS[$field];
        $at = $this->datetime($visit->in_progress_at ?? $visit->arrived_at);

        return [
            'resourceType' => 'Observation',
            'status' => 'final',
            'category' => [['coding' => [[
                'system' => 'http://terminology.hl7.org/CodeSystem/observation-category',
                'code' => 'vital-signs',
                'display' => 'Vital Signs',
            ]]]],
            'code' => ['coding' => [[
                'system' => 'http://loinc.org',
                'code' => $loinc,
                'display' => $display,
            ]]],
            'subject' => $this->patientRef($visit),
            'performer' => [['reference' => 'Practitioner/'.$visit->practitioner->ihs_number]],
            'encounter' => ['reference' => $encounterRef],
            'effectiveDateTime' => $at,
            'issued' => $at,
            'valueQuantity' => [
                'value' => is_float($visit->{$field}) ? $visit->{$field} : (int) $visit->{$field},
                'unit' => $unit,
                'system' => 'http://unitsofmeasure.org',
                'code' => $ucum,
            ],
        ];
    }

    public function procedure(Visit $visit, string $icd9, string $display, string $encounterRef): array
    {
        $resource = [
            'resourceType' => 'Procedure',
            'status' => 'completed',
            'code' => ['coding' => [[
                'system' => 'http://hl7.org/fhir/sid/icd-9-cm',
                'code' => $icd9,
                'display' => $display,
            ]]],
            'subject' => $this->patientRef($visit),
            'encounter' => ['reference' => $encounterRef],
            'performedPeriod' => [
                'start' => $this->datetime($visit->in_progress_at ?? $visit->arrived_at),
                'end' => $this->datetime($visit->finished_at ?? $visit->in_progress_at ?? $visit->arrived_at),
            ],
            'performer' => [['actor' => $this->practitionerRef($visit)]],
        ];

        if ($primary = $visit->diagnoses->first()) {
            $resource['reasonCode'] = [['coding' => [[
                'system' => 'http://hl7.org/fhir/sid/icd-10',
                'code' => $primary->code,
                'display' => $primary->display,
            ]]]];
        }

        return $resource;
    }

    public function medication(Visit $visit, $medication, int $sequence): array
    {
        $resource = [
            'resourceType' => 'Medication',
            'meta' => ['profile' => ['https://fhir.kemkes.go.id/r4/StructureDefinition/Medication']],
            'identifier' => [[
                'system' => 'http://sys-ids.kemkes.go.id/medication/'.$this->organizationId,
                'use' => 'official',
                'value' => $visit->registration_number.'-'.$sequence,
            ]],
            'code' => ['coding' => [[
                'system' => 'http://sys-ids.kemkes.go.id/kfa',
                'code' => $medication->kfa_code,
                'display' => $medication->name,
            ]]],
            'status' => 'active',
            'extension' => [[
                'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType',
                'valueCodeableConcept' => ['coding' => [[
                    'system' => 'http://terminology.kemkes.go.id/CodeSystem/medication-type',
                    'code' => 'NC',
                    'display' => 'Non-compound',
                ]]],
            ]],
        ];

        if ($medication->form_code) {
            $resource['form'] = ['coding' => [array_filter([
                'system' => 'http://terminology.kemkes.go.id/CodeSystem/medication-form',
                'code' => $medication->form_code,
                'display' => $medication->form_name,
            ])]];
        }

        return $resource;
    }

    public function medicationRequest(Visit $visit, $medication, int $sequence, string $medicationRef, string $encounterRef): array
    {
        $dosage = ['sequence' => 1, 'text' => $medication->dosage_text];

        if ($medication->frequency) {
            $dosage['timing'] = ['repeat' => [
                'frequency' => $medication->frequency,
                'period' => $medication->period,
                'periodUnit' => $medication->period_unit,
            ]];
        }

        if ($medication->dose && $medication->dose_unit) {
            $dosage['doseAndRate'] = [['doseQuantity' => $this->drugQuantity($medication->dose, $medication->dose_unit)]];
        }

        $resource = [
            'resourceType' => 'MedicationRequest',
            'identifier' => [
                [
                    'system' => 'http://sys-ids.kemkes.go.id/prescription/'.$this->organizationId,
                    'use' => 'official',
                    'value' => $visit->registration_number,
                ],
                [
                    'system' => 'http://sys-ids.kemkes.go.id/prescription-item/'.$this->organizationId,
                    'use' => 'official',
                    'value' => $visit->registration_number.'-'.$sequence,
                ],
            ],
            'status' => 'completed',
            'intent' => 'order',
            'category' => [['coding' => [[
                'system' => 'http://terminology.hl7.org/CodeSystem/medicationrequest-category',
                'code' => 'outpatient',
                'display' => 'Outpatient',
            ]]]],
            'medicationReference' => ['reference' => $medicationRef, 'display' => $medication->name],
            'subject' => $this->patientRef($visit),
            'encounter' => ['reference' => $encounterRef],
            'authoredOn' => $this->datetime($visit->finished_at ?? $visit->in_progress_at ?? $visit->arrived_at),
            'requester' => $this->practitionerRef($visit),
            'dosageInstruction' => [$dosage],
        ];

        if ($medication->quantity && $medication->quantity_unit) {
            $resource['dispenseRequest'] = [
                'quantity' => $this->drugQuantity($medication->quantity, $medication->quantity_unit),
                'performer' => ['reference' => 'Organization/'.$this->organizationId],
            ];
        }

        return $resource;
    }

    public function location(Location $location): array
    {
        return [
            'resourceType' => 'Location',
            'identifier' => [[
                'system' => 'http://sys-ids.kemkes.go.id/location/'.$this->organizationId,
                'value' => $location->code,
            ]],
            'status' => 'active',
            'name' => $location->name,
            'description' => $location->description ?: $location->name,
            'mode' => 'instance',
            'physicalType' => ['coding' => [[
                'system' => 'http://terminology.hl7.org/CodeSystem/location-physical-type',
                'code' => 'ro',
                'display' => 'Room',
            ]]],
            'managingOrganization' => ['reference' => 'Organization/'.$this->organizationId],
        ];
    }

    protected function drugQuantity(float $value, string $unit): array
    {
        return [
            'value' => $value == (int) $value ? (int) $value : $value,
            'unit' => $unit,
            'system' => 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm',
            'code' => $unit,
        ];
    }

    protected function patientRef(Visit $visit): array
    {
        return ['reference' => 'Patient/'.$visit->patient->ihs_number, 'display' => $visit->patient->name];
    }

    protected function practitionerRef(Visit $visit): array
    {
        return ['reference' => 'Practitioner/'.$visit->practitioner->ihs_number, 'display' => $visit->practitioner->name];
    }
}

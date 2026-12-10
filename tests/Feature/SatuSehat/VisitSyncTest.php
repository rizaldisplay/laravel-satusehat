<?php

namespace Tests\Feature\SatuSehat;

use App\Models\Location;
use App\Models\Patient;
use App\Models\Practitioner;
use App\Models\Visit;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VisitSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'satusehat.env' => 'staging',
            'satusehat.organization_id' => 'ORG-1',
            'satusehat.client_id' => 'id',
            'satusehat.client_secret' => 'secret',
            'satusehat.ca_bundle' => null,
            'satusehat.auto_sync' => false,
            'satusehat.api_key' => 'test-key',
        ]);
    }

    protected function makeVisit(array $overrides = []): Visit
    {
        $patient = Patient::create(['nik' => '9271060312000001', 'name' => 'Pasien Uji']);
        $practitioner = Practitioner::create(['nik' => '7209061211900001', 'name' => 'dr. Uji']);
        $location = Location::create(['code' => 'POLI-UMUM', 'name' => 'Poli Umum', 'satusehat_id' => 'LOC-1']);

        $visit = Visit::create([
            'registration_number' => 'REG-1',
            'patient_id' => $patient->id,
            'practitioner_id' => $practitioner->id,
            'location_id' => $location->id,
            'arrived_at' => now()->subHours(2),
            'in_progress_at' => now()->subHours(2)->addMinutes(10),
            'finished_at' => now()->subHour(),
            'heart_rate' => 80,
            'temperature' => 36.8,
            ...$overrides,
        ]);
        $visit->diagnoses()->create(['code' => 'J06.9', 'display' => 'ISPA', 'rank' => 1]);
        $visit->medications()->create([
            'kfa_code' => '93015366', 'name' => 'Paracetamol 500 mg', 'dosage_text' => '3x1',
            'frequency' => 3, 'dose' => 1, 'dose_unit' => 'TAB', 'quantity' => 10, 'quantity_unit' => 'TAB',
        ]);

        return $visit;
    }

    protected function fakeSatuSehat(): void
    {
        Http::fake([
            '*/oauth2/v1/accesstoken*' => Http::response(['access_token' => 'tok', 'expires_in' => '14399']),
            '*/fhir-r4/v1/Patient*' => Http::response(['entry' => [['resource' => ['id' => 'P001']]]]),
            '*/fhir-r4/v1/Practitioner*' => Http::response(['entry' => [['resource' => ['id' => 'N001']]]]),
            '*/fhir-r4/v1' => function (Request $request) {
                $entries = collect($request->data()['entry'])->map(fn ($e, $i) => ['response' => [
                    'status' => '201 Created',
                    'resourceType' => $e['resource']['resourceType'],
                    'resourceID' => strtolower($e['resource']['resourceType']).'-'.$i,
                ]]);

                return Http::response(['resourceType' => 'Bundle', 'type' => 'transaction-response', 'entry' => $entries->all()]);
            },
        ]);
    }

    public function test_visit_is_sent_as_single_bundle_and_ids_are_stored(): void
    {
        $this->fakeSatuSehat();
        $visit = $this->makeVisit();

        $this->withHeader('X-API-Key', 'test-key')
            ->postJson("/api/visits/{$visit->id}/sync")
            ->assertOk()
            ->assertJsonPath('encounter_id', 'encounter-0');

        $visit->refresh();
        $this->assertSame('success', $visit->sync_status);
        $this->assertSame('P001', $visit->patient->ihs_number);
        $this->assertSame('N001', $visit->practitioner->ihs_number);
        $this->assertSame('condition-1', $visit->diagnoses->first()->satusehat_id);
        $this->assertNotNull($visit->medications->first()->satusehat_request_id);

        Http::assertSent(function (Request $request) {
            if (! str_ends_with($request->url(), '/fhir-r4/v1')) {
                return false;
            }

            $resources = collect($request->data()['entry'])->pluck('resource');
            $encounter = $resources->firstWhere('resourceType', 'Encounter');

            return $request->hasHeader('Authorization', 'Bearer tok')
                && $resources->pluck('resourceType')->countBy()->all() === [
                    'Encounter' => 1, 'Condition' => 1, 'Observation' => 2, 'Medication' => 1, 'MedicationRequest' => 1,
                ]
                && $encounter['status'] === 'finished'
                && $encounter['subject']['reference'] === 'Patient/P001'
                && $encounter['identifier'][0]['system'] === 'http://sys-ids.kemkes.go.id/encounter/ORG-1'
                && str_ends_with($encounter['period']['start'], '+07:00')
                && str_starts_with($encounter['diagnosis'][0]['condition']['reference'], 'urn:uuid:');
        });
    }

    public function test_synced_visit_is_not_sent_twice(): void
    {
        $this->fakeSatuSehat();
        $visit = $this->makeVisit();
        $service = app(SatuSehatService::class);

        $service->syncVisit($visit);
        $service->syncVisit($visit->fresh());

        Http::assertSentCount(4); // token + Patient + Practitioner + 1 Bundle
    }

    public function test_unfinished_visit_fails_validation_without_calling_bundle(): void
    {
        $this->fakeSatuSehat();
        $visit = $this->makeVisit(['finished_at' => null]);

        try {
            app(SatuSehatService::class)->syncVisit($visit);
            $this->fail('Seharusnya gagal validasi.');
        } catch (SatuSehatException $e) {
            $this->assertTrue($e->isPermanent());
        }

        $this->assertSame('failed', $visit->fresh()->sync_status);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/fhir-r4/v1'));
    }

    public function test_api_requires_key(): void
    {
        $this->getJson('/api/visits')->assertUnauthorized();
        $this->withHeader('X-API-Key', 'test-key')->getJson('/api/visits')->assertOk();
    }

    public function test_expired_token_is_refreshed_once(): void
    {
        Http::fake([
            '*/oauth2/v1/accesstoken*' => Http::sequence()
                ->push(['access_token' => 'old', 'expires_in' => '14399'])
                ->push(['access_token' => 'new', 'expires_in' => '14399']),
            '*/fhir-r4/v1/Organization/*' => Http::sequence()
                ->push(['message' => 'expired'], 401)
                ->push(['id' => 'ORG-1', 'name' => 'Klinik']),
        ]);

        $this->withHeader('X-API-Key', 'test-key')
            ->getJson('/api/satusehat/status')
            ->assertOk()
            ->assertJsonPath('organization.name', 'Klinik');
    }
}

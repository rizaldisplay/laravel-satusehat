<?php

namespace Tests\Feature\SatuSehat;

use App\Models\Location;
use App\Models\Patient;
use App\Models\Practitioner;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TesterUiTest extends TestCase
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
            'satusehat.tester_enabled' => true,
        ]);

        Http::fake([
            '*/oauth2/v1/accesstoken*' => Http::response(['access_token' => 'tok', 'expires_in' => '14399']),
            '*/fhir-r4/v1/Organization/*' => Http::response(['id' => 'ORG-1', 'name' => 'Klinik Uji']),
        ]);
    }

    public function test_pages_render(): void
    {
        $this->get('/satusehat')->assertOk()->assertSee('Tersambung')->assertSee('Klinik Uji');

        foreach (['/satusehat/master', '/satusehat/visits', '/satusehat/visits/create', '/satusehat/logs', '/satusehat/lookup'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_visit_form_ignores_empty_rows(): void
    {
        $patient = Patient::create(['nik' => '9271060312000001', 'name' => 'Pasien', 'ihs_number' => 'P1']);
        $practitioner = Practitioner::create(['nik' => '7209061211900001', 'name' => 'Dokter', 'ihs_number' => 'N1']);
        $location = Location::create(['code' => 'POLI', 'name' => 'Poli', 'satusehat_id' => 'L1']);

        $this->post('/satusehat/visits', [
            'registration_number' => 'REG-UI-1',
            'patient_id' => $patient->id,
            'practitioner_id' => $practitioner->id,
            'location_id' => $location->id,
            'arrived_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'finished_at' => now()->subMinutes(5)->format('Y-m-d\TH:i'),
            'vital_signs' => ['heart_rate' => '80', 'weight' => ''],
            'diagnoses' => [['code' => 'I10', 'display' => 'Hipertensi'], ['code' => '', 'display' => '']],
            'procedures' => [['code' => '', 'display' => '']],
            'medications' => [['kfa_code' => '', 'name' => '', 'dosage_text' => '', 'period' => '1', 'period_unit' => 'd']],
        ])->assertRedirect();

        $visit = Visit::firstWhere('registration_number', 'REG-UI-1');
        $this->assertSame(80, (int) $visit->heart_rate);
        $this->assertNull($visit->weight);
        $this->assertCount(1, $visit->diagnoses);
        $this->assertCount(0, $visit->medications);
        $this->assertSame('pending', $visit->sync_status);
    }

    public function test_tester_is_hidden_when_disabled(): void
    {
        config(['satusehat.tester_enabled' => false]);

        $this->get('/satusehat')->assertNotFound();
    }
}

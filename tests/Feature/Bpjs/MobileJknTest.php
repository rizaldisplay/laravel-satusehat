<?php

namespace Tests\Feature\Bpjs;

use App\Models\BpjsQueue;
use App\Models\Location;
use App\Models\Patient;
use App\Services\Bpjs\AntreanRsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MobileJknTest extends TestCase
{
    use RefreshDatabase;

    protected string $date;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bpjs.cons_id' => '1234',
            'bpjs.secret_key' => 'rahasia',
            'bpjs.ca_bundle' => null,
            'bpjs.faskes_type' => 'fkrtl',
            'bpjs.services.antrean_rs.user_key' => null, // jadwal dari master data lokal
            'bpjs.mobile_jkn.username' => 'mjkn',
            'bpjs.mobile_jkn.password' => 's3cret',
            'bpjs.mobile_jkn.default_quota' => 2,
            'satusehat.api_key' => 'test-key',
        ]);

        $this->date = now()->addDay()->toDateString();
        Location::create(['code' => 'POLI-INT', 'name' => 'Poli Penyakit Dalam', 'bpjs_poli_code' => 'INT']);
        Http::preventStrayRequests();
    }

    protected function headers(string $type = 'rs'): array
    {
        $token = $this->getJson("/api/mobilejkn/{$type}/".($type === 'rs' ? 'token' : 'auth'), ['x-username' => 'mjkn', 'x-password' => 's3cret'])
            ->assertOk()->json('response.token');

        return ['x-token' => $token, 'x-username' => 'mjkn'];
    }

    protected function ambilRs(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/mobilejkn/rs/ambilantrean', [
            'nomorkartu' => '0001234567890', 'nik' => '3171000000000001', 'nohp' => '08123',
            'kodepoli' => 'INT', 'norm' => '', 'tanggalperiksa' => $this->date, 'kodedokter' => 12345,
            'jampraktek' => '08:00-12:00', 'jeniskunjungan' => 1, 'nomorreferensi' => '0101R0011226K000001',
            ...$overrides,
        ], $this->headers());
    }

    public function test_token_rejects_wrong_password_and_endpoints_require_token(): void
    {
        $this->getJson('/api/mobilejkn/rs/token', ['x-username' => 'mjkn', 'x-password' => 'salah'])
            ->assertStatus(201)->assertJsonPath('metadata.code', 201);

        $this->postJson('/api/mobilejkn/rs/sisaantrean', ['kodebooking' => 'X'], ['x-token' => 'palsu', 'x-username' => 'mjkn'])
            ->assertStatus(201)->assertJsonPath('metadata.code', 201);
    }

    public function test_rs_full_flow(): void
    {
        // Pasien belum terdaftar → Mobile JKN diarahkan ke pendaftaran pasien baru.
        $this->ambilRs()->assertJsonPath('metadata.code', 202);

        $norm = $this->postJson('/api/mobilejkn/rs/pasienbaru', [
            'nomorkartu' => '0001234567890', 'nik' => '3171000000000001', 'nomorkk' => '3171000000000009',
            'nama' => 'Budi', 'jeniskelamin' => 'L', 'tanggallahir' => '1990-01-01', 'nohp' => '08123',
        ], $this->headers())->assertOk()->json('response.norm');
        $this->assertSame($norm, Patient::sole()->medical_record_number);

        $booking = $this->ambilRs()
            ->assertOk()
            ->assertJsonPath('response.nomorantrean', 'INT-001')
            ->assertJsonPath('response.angkaantrean', 1)
            ->assertJsonPath('response.norm', $norm)
            ->assertJsonPath('response.kuotajkn', 2)
            ->assertJsonPath('response.sisakuotajkn', 1)
            ->json('response.kodebooking');

        // Tidak boleh dua kali di poli & tanggal yang sama.
        $this->ambilRs()->assertJsonPath('metadata.code', 201);

        $this->postJson('/api/mobilejkn/rs/statusantrean', [
            'kodepoli' => 'INT', 'kodedokter' => 12345, 'tanggalperiksa' => $this->date, 'jampraktek' => '08:00-12:00',
        ], $this->headers())->assertOk()->assertJsonPath('response.totalantrean', 1)->assertJsonPath('response.namapoli', 'Poli Penyakit Dalam');

        $this->postJson('/api/mobilejkn/rs/sisaantrean', ['kodebooking' => $booking], $this->headers())
            ->assertOk()->assertJsonPath('response.sisaantrean', 0);

        $this->postJson('/api/mobilejkn/rs/checkin', ['kodebooking' => $booking, 'waktu' => now()->getTimestampMs()], $this->headers())
            ->assertOk();
        $this->assertSame('checked_in', BpjsQueue::sole()->status);

        $this->postJson('/api/mobilejkn/rs/batalantrean', ['kodebooking' => $booking, 'keterangan' => 'Sembuh'], $this->headers())
            ->assertOk();
        $this->assertSame('cancelled', BpjsQueue::sole()->status);
    }

    public function test_rs_quota_and_unknown_poli(): void
    {
        foreach (['0001234567891', '0001234567892'] as $i => $noka) {
            Patient::create(['nik' => '317100000000000'.$i, 'name' => "P{$i}", 'bpjs_number' => $noka]);
            $this->ambilRs(['nomorkartu' => $noka, 'nik' => '317100000000000'.$i])->assertOk();
        }

        Patient::create(['nik' => '3171000000000009', 'name' => 'P9', 'bpjs_number' => '0001234567899']);
        $this->ambilRs(['nomorkartu' => '0001234567899', 'nik' => '3171000000000009'])
            ->assertJsonPath('metadata.message', 'Kuota antrean pada jadwal tersebut sudah penuh.');

        $this->ambilRs(['kodepoli' => 'XXX', 'nomorkartu' => '0001234567899', 'nik' => '3171000000000009'])
            ->assertJsonPath('metadata.message', 'Poli tidak ditemukan.');

        $this->ambilRs(['tanggalperiksa' => '11-12-2026'])->assertJsonPath('metadata.code', 201);
    }

    public function test_fktp_flow(): void
    {
        $h = $this->headers('fktp');

        $this->postJson('/api/mobilejkn/fktp/antrean', [
            'nomorkartu' => '0001234567890', 'nik' => '3171000000000001', 'kodepoli' => 'INT',
            'tanggalperiksa' => $this->date, 'keluhan' => 'demam',
        ], $h)->assertOk()->assertJsonPath('response.nomorantrean', 'INT-001')->assertJsonPath('response.sisaantrean', 0);

        $this->getJson("/api/mobilejkn/fktp/antrean/status/INT/{$this->date}", $h)
            ->assertOk()->assertJsonPath('response.0.totalantrean', 1);

        $this->getJson("/api/mobilejkn/fktp/antrean/sisapeserta/0001234567890/INT/{$this->date}", $h)
            ->assertOk()->assertJsonPath('response.nomorantrean', 'INT-001');

        $this->putJson('/api/mobilejkn/fktp/antrean/batal', [
            'tanggalperiksa' => $this->date, 'kodepoli' => 'INT', 'nomorkartu' => '0001234567890', 'alasan' => 'batal',
        ], $h)->assertOk();

        $this->assertSame('cancelled', BpjsQueue::sole()->status);
        Http::assertNothingSent();
    }

    public function test_onsite_queue_is_pushed_and_tasks_are_reported_to_bpjs(): void
    {
        config(['bpjs.services.antrean_rs.user_key' => 'uk-antrean']);
        $this->app->forgetInstance('bpjs.antrean_rs');
        $this->app->forgetInstance(AntreanRsService::class);

        Http::fake([
            '*/jadwaldokter/*' => BpjsClientTest::encrypted([
                ['kodedokter' => 12345, 'namadokter' => 'dr. Ani, Sp.PD', 'namapoli' => 'PENYAKIT DALAM', 'jadwal' => '08:00-12:00', 'kapasitaspasien' => 20],
            ], ['code' => 200, 'message' => 'Ok'], 'metadata'),
            '*' => Http::response(['metadata' => ['code' => 200, 'message' => 'Ok']]),
        ]);

        $queue = $this->postJson('/api/bpjs/queues', [
            'jenispasien' => 'JKN', 'nomorkartu' => '0001234567890', 'nik' => '3171000000000001',
            'kodepoli' => 'INT', 'kodedokter' => 12345, 'jampraktek' => '08:00-12:00', 'jeniskunjungan' => 1,
        ], ['X-API-Key' => 'test-key'])
            ->assertCreated()
            ->assertJsonPath('data.namadokter', 'dr. Ani, Sp.PD')
            ->assertJsonPath('data.bpjs_sync_status', 'success')
            ->json('data');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/antreanrs_dev/antrean/add')
            && $r['kodebooking'] === $queue['kodebooking'] && $r['kuotajkn'] === 20);

        $this->postJson("/api/bpjs/queues/{$queue['id']}/task", ['taskid' => 4], ['X-API-Key' => 'test-key'])
            ->assertOk()->assertJsonPath('data.status', 'called');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/antrean/updatewaktu') && $r['taskid'] === 4);

        $this->postJson("/api/bpjs/queues/{$queue['id']}/task", ['taskid' => 5], ['X-API-Key' => 'test-key'])
            ->assertOk()->assertJsonPath('data.status', 'served');

        // Sudah selesai dilayani: tidak bisa dibatalkan.
        $this->postJson("/api/bpjs/queues/{$queue['id']}/cancel", ['alasan' => 'x'], ['X-API-Key' => 'test-key'])
            ->assertStatus(422)->assertJsonPath('message', 'Pasien sudah dilayani, antrean tidak dapat dibatalkan.');
    }
}

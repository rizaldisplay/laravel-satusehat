<?php

namespace Tests\Feature\Bpjs;

use App\Models\BpjsLog;
use App\Services\Bpjs\AplicaresService;
use App\Services\Bpjs\BpjsCrypto;
use App\Services\Bpjs\BpjsException;
use App\Services\Bpjs\PCareService;
use App\Services\Bpjs\VClaimService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BpjsClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bpjs.env' => 'development',
            'bpjs.cons_id' => '1234',
            'bpjs.secret_key' => 'rahasia',
            'bpjs.kode_ppk' => '0101R001',
            'bpjs.ca_bundle' => null,
            'bpjs.services.vclaim.user_key' => 'uk-vclaim',
            'bpjs.services.pcare.user_key' => 'uk-pcare',
            'bpjs.services.pcare.username' => 'pcareuser',
            'bpjs.services.pcare.password' => 'pcarepass',
            'satusehat.api_key' => 'test-key',
        ]);
    }

    /**
     * Respons seperti server BPJS: "response" dienkripsi memakai timestamp dari request.
     */
    public static function encrypted(array $data, array $meta = ['code' => '200', 'message' => 'OK'], string $metaKey = 'metaData'): \Closure
    {
        return fn (Request $request) => Http::response([
            $metaKey => $meta,
            'response' => BpjsCrypto::encrypt(json_encode($data), '1234', 'rahasia', $request->header('X-timestamp')[0]),
        ]);
    }

    public function test_vclaim_request_is_signed_and_response_is_decrypted(): void
    {
        Http::fake(['*/vclaim-rest-dev/Peserta/nik/*' => self::encrypted(['peserta' => ['nama' => 'BUDI ÑOÑO', 'noKartu' => '0001234567890']])]);

        $result = app(VClaimService::class)->pesertaByNik('3171000000000001', '2026-12-11');

        $this->assertTrue($result->ok());
        $this->assertSame('BUDI ÑOÑO', $result->get('peserta.nama'));

        Http::assertSent(function (Request $request) {
            $ts = $request->header('X-timestamp')[0];

            return $request->url() === 'https://apijkn-dev.bpjs-kesehatan.go.id/vclaim-rest-dev/Peserta/nik/3171000000000001/tglSEP/2026-12-11'
                && $request->header('X-cons-id')[0] === '1234'
                && $request->header('user_key')[0] === 'uk-vclaim'
                && $request->header('X-signature')[0] === base64_encode(hash_hmac('sha256', "1234&{$ts}", 'rahasia', true));
        });

        $log = BpjsLog::sole();
        $this->assertSame('vclaim', $log->service);
        $this->assertStringContainsString('BUDI', $log->response); // tersimpan sudah didekripsi
    }

    public function test_bpjs_error_metadata_is_reported_without_exception(): void
    {
        Http::fake(['*' => Http::response(['metaData' => ['code' => '201', 'message' => 'Peserta Tidak Ditemukan'], 'response' => null])]);

        $result = app(VClaimService::class)->pesertaByNoKartu('0000000000000');

        $this->assertTrue($result->failed());
        $this->assertSame('201', $result->code);
        $this->assertSame('Peserta Tidak Ditemukan', $result->message);

        $this->expectException(BpjsException::class);
        $result->throw();
    }

    public function test_vclaim_insert_sep_sends_wrapped_body(): void
    {
        Http::fake(['*' => self::encrypted(['sep' => ['noSep' => '0101R0011226V000001']])]);

        $result = app(VClaimService::class)->insertSep(['noKartu' => '0001234567890']);

        $this->assertSame('0101R0011226V000001', $result->get('sep.noSep'));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), '/SEP/2.0/insert')
            && json_decode($r->body(), true) === ['request' => ['t_sep' => ['noKartu' => '0001234567890']]]);
    }

    public function test_pcare_sends_authorization_header_and_accepts_201(): void
    {
        Http::fake(['*' => self::encrypted(['message' => 'noUrut', 'field' => 'A1'], ['code' => 201, 'message' => 'CREATED'])]);

        $result = app(PCareService::class)->addPendaftaran(['noKartu' => '0001234567890']);

        $this->assertTrue($result->ok());
        Http::assertSent(fn (Request $r) => $r->header('X-Authorization')[0] === 'Basic '.base64_encode('pcareuser:pcarepass:095')
            && str_starts_with($r->header('Content-Type')[0], 'text/plain'));
    }

    public function test_pcare_converts_iso_dates(): void
    {
        Http::fake(['*' => self::encrypted(['list' => []])]);

        app(PCareService::class)->pendaftaranByTanggal('2026-12-11');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'pendaftaran/tglDaftar/11-12-2026/0/100'));
    }

    public function test_aplicares_plain_response(): void
    {
        Http::fake(['*' => Http::response(['response' => ['list' => [['kodekelas' => 'VIP']]], 'metadata' => ['code' => 1, 'message' => 'OK']])]);

        $result = app(AplicaresService::class)->read();

        $this->assertTrue($result->ok());
        $this->assertSame('VIP', $result->get('list.0.kodekelas'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/rest/bed/read/0101R001/1/100'));
    }

    public function test_missing_config_throws(): void
    {
        config(['bpjs.services.vclaim.user_key' => null]);
        $this->app->forgetInstance('bpjs.vclaim');
        $this->app->forgetInstance(VClaimService::class);

        $this->expectExceptionMessage('BPJS_VCLAIM_USER_KEY');
        app(VClaimService::class)->pesertaByNik('3171000000000001');
    }

    public function test_proxy_endpoint(): void
    {
        Http::fake(['*/vclaim-rest-dev/referensi/diagnosa/A09' => self::encrypted(['diagnosa' => [['kode' => 'A09']]])]);

        $this->getJson('/api/bpjs/vclaim/ws/referensi/diagnosa/A09', ['X-API-Key' => 'test-key'])
            ->assertOk()
            ->assertJsonPath('response.diagnosa.0.kode', 'A09')
            ->assertJsonPath('ok', true);
    }
}

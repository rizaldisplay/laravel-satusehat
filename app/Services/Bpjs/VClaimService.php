<?php

namespace App\Services\Bpjs;

use DateTimeInterface;

/**
 * VClaim v2 (FKRTL). Tanggal: Y-m-d. jnsPelayanan: 1 = rawat inap, 2 = rawat jalan.
 * Endpoint lain bisa dipanggil langsung lewat $service->client->get/post/put/delete().
 */
class VClaimService
{
    public function __construct(public readonly BpjsClient $client) {}

    protected static function date(DateTimeInterface|string|null $date): string
    {
        return $date instanceof DateTimeInterface ? $date->format('Y-m-d') : ($date ?? now()->format('Y-m-d'));
    }

    /* -------------------- Peserta -------------------- */

    public function pesertaByNoKartu(string $noKartu, DateTimeInterface|string|null $tglSep = null): BpjsResponse
    {
        return $this->client->get("Peserta/nokartu/{$noKartu}/tglSEP/".self::date($tglSep));
    }

    public function pesertaByNik(string $nik, DateTimeInterface|string|null $tglSep = null): BpjsResponse
    {
        return $this->client->get("Peserta/nik/{$nik}/tglSEP/".self::date($tglSep));
    }

    /* -------------------- Referensi -------------------- */

    public function referensi(string $jenis, string ...$params): BpjsResponse
    {
        // mis. referensi('diagnosa', 'A09'), referensi('poli', 'INT'), referensi('faskes', 'cempaka', '2'),
        // referensi('propinsi'), referensi('kabupaten/propinsi', '01'), referensi('dokter/pelayanan', ...)
        return $this->client->get(implode('/', array_map('rawurlencode', ['referensi', ...explode('/', $jenis), ...$params])));
    }

    public function dokterDpjp(int $jnsPelayanan, DateTimeInterface|string $tglPelayanan, string $kodeSpesialis): BpjsResponse
    {
        return $this->client->get("referensi/dokter/pelayanan/{$jnsPelayanan}/tglPelayanan/".self::date($tglPelayanan)."/Spesialis/{$kodeSpesialis}");
    }

    /* -------------------- Rujukan -------------------- */

    /**
     * @param  bool  $fromRs  true bila rujukan berasal dari RS (bukan FKTP)
     */
    public function rujukan(string $noRujukan, bool $fromRs = false): BpjsResponse
    {
        return $this->client->get(($fromRs ? 'Rujukan/RS/' : 'Rujukan/').$noRujukan);
    }

    public function rujukanByNoKartu(string $noKartu, bool $fromRs = false, bool $list = false): BpjsResponse
    {
        return $this->client->get(($fromRs ? 'Rujukan/RS/' : 'Rujukan/').($list ? 'List/' : '').'Peserta/'.$noKartu);
    }

    /* -------------------- SEP -------------------- */

    /**
     * @param  array  $tSep  isi "t_sep" sesuai katalog VClaim (noKartu, tglSep, ppkPelayanan, jnsPelayanan, ...)
     */
    public function insertSep(array $tSep): BpjsResponse
    {
        return $this->client->post('SEP/2.0/insert', ['request' => ['t_sep' => $tSep]]);
    }

    public function updateSep(array $tSep): BpjsResponse
    {
        return $this->client->put('SEP/2.0/update', ['request' => ['t_sep' => $tSep]]);
    }

    public function deleteSep(string $noSep, string $user): BpjsResponse
    {
        return $this->client->delete('SEP/2.0/delete', ['request' => ['t_sep' => ['noSep' => $noSep, 'user' => $user]]]);
    }

    public function sep(string $noSep): BpjsResponse
    {
        return $this->client->get("SEP/{$noSep}");
    }

    /* -------------------- Rencana kontrol / SPRI -------------------- */

    public function insertRencanaKontrol(array $request): BpjsResponse
    {
        return $this->client->post('RencanaKontrol/insert', ['request' => $request]);
    }

    public function suratKontrol(string $noSurat): BpjsResponse
    {
        return $this->client->get("RencanaKontrol/noSuratKontrol/{$noSurat}");
    }

    /* -------------------- Monitoring -------------------- */

    public function monitoringKunjungan(DateTimeInterface|string $tanggal, int $jnsPelayanan = 2): BpjsResponse
    {
        return $this->client->get('Monitoring/Kunjungan/Tanggal/'.self::date($tanggal)."/JnsPelayanan/{$jnsPelayanan}");
    }

    public function historiPelayanan(string $noKartu, DateTimeInterface|string $mulai, DateTimeInterface|string $akhir): BpjsResponse
    {
        return $this->client->get("Monitoring/HistoriPelayanan/NoKartu/{$noKartu}/tglMulai/".self::date($mulai).'/tglAkhir/'.self::date($akhir));
    }
}

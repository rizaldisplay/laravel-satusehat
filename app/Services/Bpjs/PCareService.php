<?php

namespace App\Services\Bpjs;

use DateTimeInterface;

/**
 * P-Care (FKTP). Tanggal dikirim dengan format d-m-Y sesuai katalog P-Care.
 * Endpoint lain bisa dipanggil langsung lewat $service->client.
 */
class PCareService
{
    public function __construct(public readonly BpjsClient $client) {}

    protected static function date(DateTimeInterface|string|null $date): string
    {
        if ($date instanceof DateTimeInterface) {
            return $date->format('d-m-Y');
        }

        // Terima juga Y-m-d agar konsisten dengan API aplikasi ini.
        return $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
            ? implode('-', array_reverse(explode('-', $date)))
            : ($date ?? now()->format('d-m-Y'));
    }

    public function pesertaByNoKartu(string $noKartu): BpjsResponse
    {
        return $this->client->get("peserta/{$noKartu}");
    }

    public function pesertaByNik(string $nik): BpjsResponse
    {
        return $this->client->get("peserta/nik/{$nik}");
    }

    /* -------------------- Referensi -------------------- */

    public function diagnosa(string $keyword, int $start = 0, int $limit = 10): BpjsResponse
    {
        return $this->client->get('diagnosa/'.rawurlencode($keyword)."/{$start}/{$limit}");
    }

    public function dokter(int $start = 0, int $limit = 100): BpjsResponse
    {
        return $this->client->get("dokter/{$start}/{$limit}");
    }

    public function poli(int $start = 0, int $limit = 100): BpjsResponse
    {
        return $this->client->get("poli/fktp/{$start}/{$limit}");
    }

    public function kesadaran(): BpjsResponse
    {
        return $this->client->get('kesadaran');
    }

    public function statusPulang(bool $rawatInap = false): BpjsResponse
    {
        return $this->client->get('statuspulang/rawatInap/'.($rawatInap ? 'true' : 'false'));
    }

    public function obat(string $keyword, int $start = 0, int $limit = 10): BpjsResponse
    {
        return $this->client->get('obat/dpho/'.rawurlencode($keyword)."/{$start}/{$limit}");
    }

    public function tindakan(string $kdTkp = '10', int $start = 0, int $limit = 100): BpjsResponse
    {
        return $this->client->get("tindakan/kdTkp/{$kdTkp}/{$start}/{$limit}");
    }

    /* -------------------- Pendaftaran -------------------- */

    /**
     * @param  array  $data  kdProviderPeserta, tglDaftar (d-m-Y), noKartu, kdPoli, keluhan, kunjSakit, sistole, ...
     */
    public function addPendaftaran(array $data): BpjsResponse
    {
        return $this->client->post('pendaftaran', $data);
    }

    public function pendaftaranByTanggal(DateTimeInterface|string|null $tanggal = null, int $start = 0, int $limit = 100): BpjsResponse
    {
        return $this->client->get('pendaftaran/tglDaftar/'.self::date($tanggal)."/{$start}/{$limit}");
    }

    public function deletePendaftaran(string $noKartu, DateTimeInterface|string $tglDaftar, string $noUrut, string $kdPoli): BpjsResponse
    {
        return $this->client->delete("pendaftaran/peserta/{$noKartu}/tglDaftar/".self::date($tglDaftar)."/noUrut/{$noUrut}/kdPoli/{$kdPoli}");
    }

    /* -------------------- Kunjungan -------------------- */

    public function addKunjungan(array $data): BpjsResponse
    {
        return $this->client->post('kunjungan', $data);
    }

    public function updateKunjungan(array $data): BpjsResponse
    {
        return $this->client->put('kunjungan', $data);
    }

    public function deleteKunjungan(string $noKunjungan): BpjsResponse
    {
        return $this->client->delete("kunjungan/{$noKunjungan}");
    }

    public function riwayatKunjungan(string $noKartu): BpjsResponse
    {
        return $this->client->get("kunjungan/peserta/{$noKartu}");
    }

    public function addObat(array $data): BpjsResponse
    {
        return $this->client->post('obat/kunjungan', $data);
    }

    public function addTindakan(array $data): BpjsResponse
    {
        return $this->client->post('tindakan', $data);
    }
}

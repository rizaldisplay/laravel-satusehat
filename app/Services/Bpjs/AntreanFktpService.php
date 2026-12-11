<?php

namespace App\Services\Bpjs;

use DateTimeInterface;

/**
 * Antrean Online FKTP (WS BPJS). Tanggal: Y-m-d, waktu: timestamp milidetik.
 */
class AntreanFktpService
{
    public function __construct(public readonly BpjsClient $client) {}

    protected static function date(DateTimeInterface|string $date): string
    {
        return $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;
    }

    public function refPoli(DateTimeInterface|string $tanggal): BpjsResponse
    {
        return $this->client->get('ref/poli/tanggal/'.self::date($tanggal));
    }

    public function refDokter(string $kodePoli, DateTimeInterface|string $tanggal): BpjsResponse
    {
        return $this->client->get("ref/dokter/kodepoli/{$kodePoli}/tanggal/".self::date($tanggal));
    }

    /**
     * @param  array  $data  nomorkartu, nik, nohp, kodepoli, namapoli, norm, tanggalperiksa, kodedokter,
     *                       namadokter, jampraktek, nomorantrean, angkaantrean, keterangan
     */
    public function addAntrean(array $data): BpjsResponse
    {
        return $this->client->post('antrean/add', $data);
    }

    /**
     * @param  int  $status  1 = hadir/dipanggil, 2 = tidak hadir
     */
    public function panggil(DateTimeInterface|string $tanggal, string $kodePoli, string $nomorKartu, int $status = 1, ?int $waktuMs = null): BpjsResponse
    {
        return $this->client->post('antrean/panggil', [
            'tanggalperiksa' => self::date($tanggal),
            'kodepoli' => $kodePoli,
            'nomorkartu' => $nomorKartu,
            'status' => $status,
            'waktu' => $waktuMs ?? (int) floor(microtime(true) * 1000),
        ]);
    }

    public function batal(DateTimeInterface|string $tanggal, string $kodePoli, string $nomorKartu, string $alasan): BpjsResponse
    {
        return $this->client->post('antrean/batal', [
            'tanggalperiksa' => self::date($tanggal),
            'kodepoli' => $kodePoli,
            'nomorkartu' => $nomorKartu,
            'alasan' => $alasan,
        ]);
    }
}

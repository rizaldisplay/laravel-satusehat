<?php

namespace App\Services\Bpjs;

use DateTimeInterface;

/**
 * Antrean Online FKRTL (WS BPJS). Tanggal: Y-m-d, waktu: timestamp milidetik.
 *
 * Task ID: 1 mulai tunggu admisi, 2 mulai layan admisi, 3 mulai tunggu poli,
 * 4 mulai layan poli, 5 selesai poli/mulai tunggu farmasi, 6 mulai buat obat,
 * 7 obat selesai, 99 tidak hadir/batal.
 */
class AntreanRsService
{
    public function __construct(public readonly BpjsClient $client) {}

    protected static function date(DateTimeInterface|string $date): string
    {
        return $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;
    }

    public function refPoli(): BpjsResponse
    {
        return $this->client->get('ref/poli');
    }

    public function refDokter(): BpjsResponse
    {
        return $this->client->get('ref/dokter');
    }

    public function jadwalDokter(string $kodePoli, DateTimeInterface|string $tanggal): BpjsResponse
    {
        return $this->client->get("jadwaldokter/kodepoli/{$kodePoli}/tanggal/".self::date($tanggal));
    }

    public function updateJadwalDokter(array $data): BpjsResponse
    {
        return $this->client->post('jadwaldokter/updatejadwaldokter', $data);
    }

    /**
     * @param  array  $data  kodebooking, jenispasien, nomorkartu, nik, nohp, kodepoli, namapoli, pasienbaru, norm,
     *                       tanggalperiksa, kodedokter, namadokter, jampraktek, jeniskunjungan, nomorreferensi,
     *                       nomorantrean, angkaantrean, estimasidilayani, sisakuotajkn, kuotajkn,
     *                       sisakuotanonjkn, kuotanonjkn, keterangan
     */
    public function addAntrean(array $data): BpjsResponse
    {
        return $this->client->post('antrean/add', $data);
    }

    public function updateWaktu(string $kodeBooking, int $taskId, ?int $waktuMs = null): BpjsResponse
    {
        return $this->client->post('antrean/updatewaktu', [
            'kodebooking' => $kodeBooking,
            'taskid' => $taskId,
            'waktu' => $waktuMs ?? (int) floor(microtime(true) * 1000),
        ]);
    }

    public function batal(string $kodeBooking, string $keterangan): BpjsResponse
    {
        return $this->client->post('antrean/batal', ['kodebooking' => $kodeBooking, 'keterangan' => $keterangan]);
    }

    public function listTask(string $kodeBooking): BpjsResponse
    {
        return $this->client->post('antrean/getlisttask', ['kodebooking' => $kodeBooking]);
    }

    public function addAntreanFarmasi(string $kodeBooking, string $jenisResep, int $nomorAntrean, string $keterangan = ''): BpjsResponse
    {
        return $this->client->post('antrean/farmasi/add', [
            'kodebooking' => $kodeBooking,
            'jenisresep' => $jenisResep, // racikan | non racikan
            'nomorantrean' => $nomorAntrean,
            'keterangan' => $keterangan,
        ]);
    }

    public function antreanPerTanggal(DateTimeInterface|string $tanggal): BpjsResponse
    {
        return $this->client->get('antrean/pendaftaran/tanggal/'.self::date($tanggal));
    }

    public function dashboardPerTanggal(DateTimeInterface|string $tanggal, string $waktu = 'rs'): BpjsResponse
    {
        return $this->client->get('dashboard/waktutunggu/tanggal/'.self::date($tanggal)."/waktu/{$waktu}");
    }
}

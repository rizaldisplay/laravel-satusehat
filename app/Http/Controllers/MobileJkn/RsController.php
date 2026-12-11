<?php

namespace App\Http\Controllers\MobileJkn;

use App\Models\BpjsQueue;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Web service FKRTL (Klinik Utama/RS) yang dipanggil Mobile JKN.
 * Base URL yang didaftarkan ke BPJS: {APP_URL}/api/mobilejkn/rs
 */
class RsController extends MobileJknController
{
    public function getToken(Request $request): JsonResponse
    {
        return $this->token($request);
    }

    public function status(Request $request): JsonResponse
    {
        return $this->handle($request, [
            'kodepoli' => 'required|string',
            'kodedokter' => 'required',
            'tanggalperiksa' => 'required|date_format:Y-m-d',
            'jampraktek' => 'required|string',
        ], function (array $d) {
            $schedule = $this->queues->schedule('fkrtl', $d['tanggalperiksa'], $d['kodepoli'], (string) $d['kodedokter'], $d['jampraktek']);
            $summary = $this->queues->summary($d['tanggalperiksa'], $d['kodepoli'], $schedule['kodedokter']);

            return $this->ok([
                'namapoli' => $schedule['namapoli'],
                'namadokter' => (string) $schedule['namadokter'],
                'totalantrean' => $summary['total'],
                'sisaantrean' => $summary['sisa'],
                'antreanpanggil' => $summary['antreanpanggil'],
                'sisakuotajkn' => max(0, $schedule['kuota'] - $summary['total']),
                'kuotajkn' => $schedule['kuota'],
                'sisakuotanonjkn' => max(0, $schedule['kuota'] - $summary['total']),
                'kuotanonjkn' => $schedule['kuota'],
                'keterangan' => '',
            ]);
        });
    }

    public function ambil(Request $request): JsonResponse
    {
        return $this->handle($request, [
            'nomorkartu' => 'required|digits:13',
            'nik' => 'required|digits:16',
            'nohp' => 'required|string|max:20',
            'kodepoli' => 'required|string',
            'norm' => 'nullable|string',
            'tanggalperiksa' => 'required|date_format:Y-m-d',
            'kodedokter' => 'required',
            'jampraktek' => 'required|string',
            'jeniskunjungan' => 'required|integer|between:1,4',
            'nomorreferensi' => 'nullable|string',
        ], function (array $d) {
            if (empty($d['norm']) && ! Patient::where('nik', $d['nik'])->orWhere('bpjs_number', $d['nomorkartu'])->exists()) {
                // Sesuai alur Mobile JKN: pasien baru wajib mengirim data lewat /pasienbaru dulu.
                return $this->fail('Data pasien ini tidak ditemukan, silahkan Melakukan Registrasi Pasien Baru', 202);
            }

            $queue = $this->queues->register($d + ['jenispasien' => 'JKN'], 'mobile_jkn', 'fkrtl');
            $summary = $this->queues->summary($queue->tanggalperiksa->toDateString(), $queue->kodepoli, $queue->kodedokter);
            $kuota = $this->queues->schedule('fkrtl', $queue->tanggalperiksa->toDateString(), $queue->kodepoli, $queue->kodedokter)['kuota'];

            return $this->ok([
                'nomorantrean' => $queue->nomorantrean,
                'angkaantrean' => $queue->angkaantrean,
                'kodebooking' => $queue->kodebooking,
                'norm' => (string) $queue->norm,
                'namapoli' => $queue->namapoli,
                'namadokter' => (string) $queue->namadokter,
                'estimasidilayani' => $queue->estimasidilayani,
                'sisakuotajkn' => max(0, $kuota - $summary['total']),
                'kuotajkn' => $kuota,
                'sisakuotanonjkn' => max(0, $kuota - $summary['total']),
                'kuotanonjkn' => $kuota,
                'keterangan' => 'Peserta harap 30 menit lebih awal guna pencatatan administrasi.',
            ]);
        });
    }

    public function sisa(Request $request): JsonResponse
    {
        return $this->handle($request, ['kodebooking' => 'required|string'], function (array $d) {
            $queue = BpjsQueue::where('kodebooking', $d['kodebooking'])->first();

            if (! $queue) {
                return $this->fail('Antrean tidak ditemukan.');
            }

            $summary = $this->queues->summary($queue->tanggalperiksa->toDateString(), $queue->kodepoli, $queue->kodedokter);
            $ahead = $this->queues->ahead($queue);

            return $this->ok([
                'nomorantrean' => $queue->nomorantrean,
                'namapoli' => $queue->namapoli,
                'namadokter' => (string) $queue->namadokter,
                'sisaantrean' => $ahead,
                'antreanpanggil' => $summary['antreanpanggil'],
                'waktutunggu' => $ahead * config('bpjs.mobile_jkn.minutes_per_patient') * 60, // detik
                'keterangan' => '',
            ]);
        });
    }

    public function batal(Request $request): JsonResponse
    {
        return $this->handle($request, ['kodebooking' => 'required|string', 'keterangan' => 'required|string'], function (array $d) {
            $queue = BpjsQueue::where('kodebooking', $d['kodebooking'])->first();

            if (! $queue) {
                return $this->fail('Antrean tidak ditemukan.');
            }

            // Pembatalan dari Mobile JKN sudah tercatat di BPJS, tidak perlu dikirim balik.
            $this->queues->cancel($queue, $d['keterangan'], notifyBpjs: false);

            return $this->ok();
        });
    }

    public function checkin(Request $request): JsonResponse
    {
        return $this->handle($request, ['kodebooking' => 'required|string', 'waktu' => 'required|integer'], function (array $d) {
            $queue = BpjsQueue::where('kodebooking', $d['kodebooking'])->first();

            if (! $queue) {
                return $this->fail('Antrean tidak ditemukan.');
            }

            $this->queues->checkIn($queue, (int) $d['waktu']);

            return $this->ok();
        });
    }

    public function pasienBaru(Request $request): JsonResponse
    {
        return $this->handle($request, [
            'nomorkartu' => 'required|digits:13',
            'nik' => 'required|digits:16',
            'nomorkk' => 'nullable|string',
            'nama' => 'required|string|max:255',
            'jeniskelamin' => 'required|in:L,P',
            'tanggallahir' => 'required|date_format:Y-m-d',
            'nohp' => 'nullable|string|max:20',
            'alamat' => 'nullable|string',
        ], function (array $d) {
            $patient = Patient::where('nik', $d['nik'])->orWhere('bpjs_number', $d['nomorkartu'])->first();

            if ($patient) {
                return $this->fail('Data peserta sudah pernah dientrikan.');
            }

            $patient = Patient::create([
                'nik' => $d['nik'],
                'bpjs_number' => $d['nomorkartu'],
                'name' => $d['nama'],
                'gender' => $d['jeniskelamin'] === 'L' ? 'male' : 'female',
                'birth_date' => $d['tanggallahir'],
                'phone' => $d['nohp'] ?? null,
            ]);
            $patient->update(['medical_record_number' => str_pad((string) $patient->id, 8, '0', STR_PAD_LEFT)]);

            return $this->ok(['norm' => $patient->medical_record_number], 'Harap datang ke admisi untuk melengkapi data rekam medis');
        });
    }

    /**
     * Klinik tanpa layanan operasi: kembalikan daftar kosong.
     */
    public function jadwalOperasiRs(Request $request): JsonResponse
    {
        return $this->handle($request, [
            'tanggalawal' => 'required|date_format:Y-m-d',
            'tanggalakhir' => 'required|date_format:Y-m-d|after_or_equal:tanggalawal',
        ], fn () => $this->ok(['list' => []]));
    }

    public function jadwalOperasiPasien(Request $request): JsonResponse
    {
        return $this->handle($request, ['nopeserta' => 'required|digits:13'], fn () => $this->ok(['list' => []]));
    }
}

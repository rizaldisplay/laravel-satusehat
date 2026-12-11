<?php

namespace App\Http\Controllers\MobileJkn;

use App\Models\BpjsQueue;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Web service FKTP (Klinik Pratama/Puskesmas) yang dipanggil Mobile JKN.
 * Base URL yang didaftarkan ke BPJS: {APP_URL}/api/mobilejkn/fktp
 */
class FktpController extends MobileJknController
{
    public function auth(Request $request): JsonResponse
    {
        return $this->token($request);
    }

    public function status(string $kodepoli, string $tanggalperiksa): JsonResponse
    {
        if (Validator::make(['t' => $tanggalperiksa], ['t' => 'date_format:Y-m-d'])->fails()) {
            return $this->fail('Format tanggal tidak sesuai, seharusnya yyyy-mm-dd.');
        }

        return $this->handle(new Request, [], function () use ($kodepoli, $tanggalperiksa) {
            $schedule = $this->queues->schedule('fktp', $tanggalperiksa, $kodepoli);
            $summary = $this->queues->summary($tanggalperiksa, $kodepoli);

            return $this->ok([[
                'namapoli' => $schedule['namapoli'],
                'totalantrean' => $summary['total'],
                'sisaantrean' => $summary['sisa'],
                'antreanpanggil' => $summary['antreanpanggil'],
                'keterangan' => '',
                'kodedokter' => $schedule['kodedokter'] === null ? null : (int) $schedule['kodedokter'],
                'namadokter' => (string) $schedule['namadokter'],
                'jampraktek' => (string) $schedule['jampraktek'],
            ]]);
        });
    }

    public function ambil(Request $request): JsonResponse
    {
        return $this->handle($request, [
            'nomorkartu' => 'required|digits:13',
            'nik' => 'required|digits:16',
            'kodepoli' => 'required|string',
            'tanggalperiksa' => 'required|date_format:Y-m-d',
            'keluhan' => 'nullable|string',
            'kodedokter' => 'nullable',
            'jampraktek' => 'nullable|string',
            'norm' => 'nullable|string',
            'nohp' => 'nullable|string|max:20',
        ], function (array $d) {
            $queue = $this->queues->register($d + ['jenispasien' => 'JKN'], 'mobile_jkn', 'fktp');
            $summary = $this->queues->summary($queue->tanggalperiksa->toDateString(), $queue->kodepoli);

            return $this->ok([
                'nomorantrean' => $queue->nomorantrean,
                'angkaantrean' => $queue->angkaantrean,
                'namapoli' => $queue->namapoli,
                'sisaantrean' => $this->queues->ahead($queue),
                'antreanpanggil' => $summary['antreanpanggil'],
                'keterangan' => 'Apabila antrean terlewat harap mengambil antrean kembali.',
            ]);
        });
    }

    public function sisa(string $nomorkartu, string $kodepoli, string $tanggalperiksa): JsonResponse
    {
        $queue = BpjsQueue::forSlot($tanggalperiksa, $kodepoli)
            ->where('nomorkartu', $nomorkartu)->whereIn('status', BpjsQueue::ACTIVE)->first();

        if (! $queue) {
            return $this->fail('Antrean tidak ditemukan.');
        }

        return $this->ok([
            'nomorantrean' => $queue->nomorantrean,
            'namapoli' => $queue->namapoli,
            'sisaantrean' => $this->queues->ahead($queue),
            'antreanpanggil' => $this->queues->summary($tanggalperiksa, $kodepoli)['antreanpanggil'],
            'keterangan' => '',
        ]);
    }

    public function batal(Request $request): JsonResponse
    {
        return $this->handle($request, [
            'tanggalperiksa' => 'required|date_format:Y-m-d',
            'kodepoli' => 'required|string',
            'nomorkartu' => 'required|digits:13',
            'alasan' => 'required|string',
        ], function (array $d) {
            $queue = BpjsQueue::forSlot($d['tanggalperiksa'], $d['kodepoli'])
                ->where('nomorkartu', $d['nomorkartu'])->whereIn('status', BpjsQueue::ACTIVE)->first();

            if (! $queue) {
                return $this->fail('Antrean tidak ditemukan atau sudah dibatalkan.');
            }

            $this->queues->cancel($queue, $d['alasan'], notifyBpjs: false);

            return $this->ok();
        });
    }

    public function pesertaBaru(Request $request): JsonResponse
    {
        return $this->handle($request, [
            'nomorkartu' => 'required|digits:13',
            'nik' => 'required|digits:16',
            'nama' => 'required|string|max:255',
            'jeniskelamin' => 'required|in:L,P',
            'tanggallahir' => 'required|date_format:Y-m-d',
            'nohp' => 'nullable|string|max:20',
        ], function (array $d) {
            $patient = Patient::where('nik', $d['nik'])->orWhere('bpjs_number', $d['nomorkartu'])->first();

            if (! $patient) {
                $patient = Patient::create([
                    'nik' => $d['nik'],
                    'bpjs_number' => $d['nomorkartu'],
                    'name' => $d['nama'],
                    'gender' => $d['jeniskelamin'] === 'L' ? 'male' : 'female',
                    'birth_date' => $d['tanggallahir'],
                    'phone' => $d['nohp'] ?? null,
                ]);
                $patient->update(['medical_record_number' => str_pad((string) $patient->id, 8, '0', STR_PAD_LEFT)]);
            }

            return $this->ok(null, 'Harap datang ke admisi untuk melengkapi data rekam medis');
        });
    }
}

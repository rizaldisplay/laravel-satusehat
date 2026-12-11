<?php

namespace App\Services\Bpjs;

use App\Models\BpjsQueue;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Practitioner;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Antrean poli untuk Mobile JKN dan pendaftaran onsite, baik FKRTL maupun FKTP.
 */
class QueueService
{
    public function __construct(
        protected AntreanRsService $antreanRs,
        protected AntreanFktpService $antreanFktp,
        protected array $config,
    ) {}

    /**
     * Jadwal & kuota satu poli/dokter pada suatu tanggal.
     * Sumber utama jadwal HFIS dari WS BPJS (di-cache 10 menit), cadangan master data lokal.
     *
     * @return array{namapoli: string, kodedokter: ?string, namadokter: ?string, jampraktek: ?string, kuota: int}
     */
    public function schedule(string $faskesType, string $tanggal, string $kodePoli, ?string $kodeDokter = null, ?string $jamPraktek = null): array
    {
        $schedules = $this->bpjsSchedules($faskesType, $tanggal, $kodePoli);

        if ($schedules) {
            $match = collect($schedules)->first(fn ($s) => ($kodeDokter === null || (string) $s['kodedokter'] === (string) $kodeDokter)
                && ($jamPraktek === null || $s['jampraktek'] === null || $s['jampraktek'] === $jamPraktek));

            if (! $match) {
                throw new QueueException('Jadwal dokter tidak tersedia pada tanggal tersebut.');
            }

            return $match;
        }

        $location = Location::where('bpjs_poli_code', $kodePoli)->first()
            ?? throw new QueueException('Poli tidak ditemukan.');

        $doctor = $kodeDokter ? Practitioner::where('bpjs_doctor_code', $kodeDokter)->first() : null;

        return [
            'namapoli' => $location->name,
            'kodedokter' => $kodeDokter,
            'namadokter' => $doctor?->name,
            'jampraktek' => $jamPraktek,
            'kuota' => $this->config['mobile_jkn']['default_quota'],
        ];
    }

    protected function bpjsSchedules(string $faskesType, string $tanggal, string $kodePoli): array
    {
        $service = $faskesType === 'fktp' ? $this->antreanFktp : $this->antreanRs;

        if (! $service->client->isConfigured()) {
            return [];
        }

        return Cache::remember("bpjs:jadwal:{$faskesType}:{$kodePoli}:{$tanggal}", 600, function () use ($service, $faskesType, $tanggal, $kodePoli) {
            try {
                $response = $faskesType === 'fktp'
                    ? $service->refDokter($kodePoli, $tanggal)
                    : $service->jadwalDokter($kodePoli, $tanggal);
            } catch (Throwable) {
                return [];
            }

            $list = $response->ok() ? $response->get('list', $response->get()) : [];

            return collect(is_array($list) ? $list : [])->map(fn ($s) => [
                'namapoli' => $s['namapoli'] ?? $s['namasubspesialis'] ?? $kodePoli,
                'kodedokter' => isset($s['kodedokter']) ? (string) $s['kodedokter'] : null,
                'namadokter' => $s['namadokter'] ?? null,
                'jampraktek' => $s['jadwal'] ?? $s['jampraktek'] ?? null,
                'kuota' => (int) ($s['kapasitaspasien'] ?? $s['kapasitas'] ?? $this->config['mobile_jkn']['default_quota']),
            ])->values()->all();
        });
    }

    /**
     * Daftarkan antrean baru.
     *
     * @param  array  $data  nomorkartu, nik, nohp, norm, kodepoli, kodedokter, jampraktek, tanggalperiksa,
     *                       jeniskunjungan, nomorreferensi, keluhan, jenispasien
     */
    public function register(array $data, string $channel, string $faskesType): BpjsQueue
    {
        $tz = config('app.timezone');
        $tanggal = Carbon::parse($data['tanggalperiksa'], $tz)->startOfDay();

        if ($tanggal->lt(Carbon::today($tz))) {
            throw new QueueException('Tanggal periksa tidak boleh tanggal yang sudah lewat.');
        }

        $date = $tanggal->toDateString();
        $kodeDokter = isset($data['kodedokter']) ? (string) $data['kodedokter'] : null;
        $schedule = $this->schedule($faskesType, $date, $data['kodepoli'], $kodeDokter, $data['jampraktek'] ?? null);

        if (! empty($data['nomorkartu']) && BpjsQueue::forSlot($date, $data['kodepoli'])
            ->where('nomorkartu', $data['nomorkartu'])->whereIn('status', BpjsQueue::ACTIVE)->exists()) {
            throw new QueueException('Nomor antrean hanya dapat diambil 1 kali pada tanggal dan poli yang sama.');
        }

        $taken = BpjsQueue::forSlot($date, $data['kodepoli'], $schedule['kodedokter'])->notCancelled()->count();

        if ($taken >= $schedule['kuota']) {
            throw new QueueException('Kuota antrean pada jadwal tersebut sudah penuh.');
        }

        $patient = $this->findPatient($data);

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($data, $channel, $faskesType, $date, $schedule, $patient) {
                    $angka = (int) BpjsQueue::whereDate('tanggalperiksa', $date)->where('kodepoli', $data['kodepoli'])->max('angkaantrean') + 1;

                    return BpjsQueue::create([
                        'kodebooking' => $this->newBookingCode($date),
                        'channel' => $channel,
                        'faskes_type' => $faskesType,
                        'jenispasien' => $data['jenispasien'] ?? (empty($data['nomorkartu']) ? 'NON JKN' : 'JKN'),
                        'patient_id' => $patient?->id,
                        'nomorkartu' => $data['nomorkartu'] ?? null,
                        'nik' => $data['nik'] ?? $patient?->nik,
                        'nohp' => $data['nohp'] ?? $patient?->phone,
                        'norm' => $data['norm'] ?? $patient?->medical_record_number,
                        'tanggalperiksa' => $date,
                        'kodepoli' => $data['kodepoli'],
                        'namapoli' => $schedule['namapoli'],
                        'kodedokter' => $schedule['kodedokter'],
                        'namadokter' => $schedule['namadokter'],
                        'jampraktek' => $schedule['jampraktek'],
                        'jeniskunjungan' => $data['jeniskunjungan'] ?? null,
                        'nomorreferensi' => $data['nomorreferensi'] ?? null,
                        'keluhan' => $data['keluhan'] ?? null,
                        'nomorantrean' => $data['kodepoli'].'-'.str_pad((string) $angka, 3, '0', STR_PAD_LEFT),
                        'angkaantrean' => $angka,
                        'estimasidilayani' => $this->estimate($date, $schedule['jampraktek'], $angka),
                        // Antrean dari Mobile JKN sudah tercatat di BPJS; onsite perlu dikirim.
                        'bpjs_sync_status' => $channel === 'mobile_jkn' ? 'skipped' : 'pending',
                    ]);
                });
            } catch (QueryException $e) {
                // Nomor bentrok karena request bersamaan: ulangi dengan nomor berikutnya.
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    protected function findPatient(array $data): ?Patient
    {
        return match (true) {
            ! empty($data['nomorkartu']) && ($p = Patient::where('bpjs_number', $data['nomorkartu'])->first()) !== null => $p,
            ! empty($data['nik']) && ($p = Patient::where('nik', $data['nik'])->first()) !== null => $p,
            ! empty($data['norm']) => Patient::where('medical_record_number', $data['norm'])->first(),
            default => null,
        };
    }

    protected function newBookingCode(string $date): string
    {
        do {
            $code = Carbon::parse($date)->format('Ymd').strtoupper(Str::random(6));
        } while (BpjsQueue::where('kodebooking', $code)->exists());

        return $code;
    }

    /**
     * Estimasi dilayani (timestamp ms) = jam mulai praktik + (urutan - 1) x menit per pasien.
     */
    protected function estimate(string $date, ?string $jamPraktek, int $angka): int
    {
        $start = $jamPraktek && preg_match('/^(\d{2}:\d{2})/', $jamPraktek, $m) ? $m[1] : '08:00';
        $at = Carbon::parse("{$date} {$start}", config('app.timezone'))
            ->addMinutes(($angka - 1) * $this->config['mobile_jkn']['minutes_per_patient']);

        return $at->getTimestampMs();
    }

    /**
     * Ringkasan antrean satu slot: total, sisa, nomor yang sedang dipanggil.
     */
    public function summary(string $tanggal, string $kodePoli, ?string $kodeDokter = null): array
    {
        $queues = BpjsQueue::forSlot($tanggal, $kodePoli, $kodeDokter)->notCancelled()->orderBy('angkaantrean')->get();
        $current = $queues->whereIn('status', ['called', 'served'])->sortByDesc('angkaantrean')->first();

        return [
            'total' => $queues->count(),
            'sisa' => $queues->whereIn('status', ['waiting', 'checked_in'])->count(),
            'antreanpanggil' => $current?->nomorantrean ?? '-',
            'angkapanggil' => $current?->angkaantrean ?? 0,
            'jkn' => $queues->where('jenispasien', 'JKN')->count(),
            'nonjkn' => $queues->where('jenispasien', 'NON JKN')->count(),
        ];
    }

    /**
     * Sisa antrean di depan pasien ini.
     */
    public function ahead(BpjsQueue $queue): int
    {
        return BpjsQueue::forSlot($queue->tanggalperiksa->toDateString(), $queue->kodepoli, $queue->kodedokter)
            ->whereIn('status', ['waiting', 'checked_in'])
            ->where('angkaantrean', '<', $queue->angkaantrean)
            ->count();
    }

    public function checkIn(BpjsQueue $queue, ?int $waktuMs = null): BpjsQueue
    {
        $this->ensureActive($queue);

        $queue->update([
            'status' => 'checked_in',
            'checked_in_at' => $waktuMs ? Carbon::createFromTimestampMs($waktuMs) : now(),
        ]);

        return $queue;
    }

    public function cancel(BpjsQueue $queue, string $reason, bool $notifyBpjs = true): BpjsQueue
    {
        if ($queue->status === 'served') {
            throw new QueueException('Pasien sudah dilayani, antrean tidak dapat dibatalkan.');
        }

        if ($queue->status === 'cancelled') {
            throw new QueueException('Antrean sudah dibatalkan sebelumnya.');
        }

        $queue->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason, 'last_taskid' => 99]);

        if ($notifyBpjs) {
            $this->sync($queue, fn () => $queue->faskes_type === 'fktp'
                ? $this->antreanFktp->batal($queue->tanggalperiksa, $queue->kodepoli, (string) $queue->nomorkartu, $reason)
                : $this->antreanRs->batal($queue->kodebooking, $reason));
        }

        return $queue;
    }

    /**
     * Ubah status layanan dan teruskan ke BPJS.
     * FKRTL memakai task ID (1-7); FKTP memakai "panggil" (status 1 hadir / 2 tidak hadir).
     */
    public function updateTask(BpjsQueue $queue, int $taskId, ?int $waktuMs = null): BpjsQueue
    {
        $this->ensureActive($queue);

        $waktuMs ??= (int) floor(microtime(true) * 1000);
        $at = Carbon::createFromTimestampMs($waktuMs);

        $status = match (true) {
            $taskId <= 3 => 'checked_in',
            $taskId === 4 => 'called',
            default => 'served',
        };

        $queue->update(array_filter([
            'status' => $status,
            'last_taskid' => $taskId,
            'checked_in_at' => $queue->checked_in_at ?? ($taskId <= 3 ? $at : null),
            'called_at' => $taskId === 4 ? $at : $queue->called_at,
            'served_at' => $taskId >= 5 ? $at : $queue->served_at,
        ], fn ($v) => $v !== null));

        if ($queue->faskes_type === 'fktp') {
            if ($taskId === 4) {
                $this->sync($queue, fn () => $this->antreanFktp->panggil($queue->tanggalperiksa, $queue->kodepoli, (string) $queue->nomorkartu, 1, $waktuMs));
            }
        } else {
            $this->sync($queue, fn () => $this->antreanRs->updateWaktu($queue->kodebooking, $taskId, $waktuMs));
        }

        return $queue;
    }

    /**
     * Kirim antrean onsite ke BPJS (antrean/add).
     */
    public function push(BpjsQueue $queue): BpjsQueue
    {
        if ($queue->channel !== 'onsite' || $queue->bpjs_sync_status === 'success') {
            return $queue;
        }

        $summary = $this->summary($queue->tanggalperiksa->toDateString(), $queue->kodepoli, $queue->kodedokter);
        $kuota = $this->schedule($queue->faskes_type, $queue->tanggalperiksa->toDateString(), $queue->kodepoli, $queue->kodedokter)['kuota'];

        $this->sync($queue, fn () => $queue->faskes_type === 'fktp'
            ? $this->antreanFktp->addAntrean([
                'nomorkartu' => (string) $queue->nomorkartu,
                'nik' => (string) $queue->nik,
                'nohp' => (string) $queue->nohp,
                'kodepoli' => $queue->kodepoli,
                'namapoli' => $queue->namapoli,
                'norm' => (string) $queue->norm,
                'tanggalperiksa' => $queue->tanggalperiksa->toDateString(),
                'kodedokter' => (int) $queue->kodedokter,
                'namadokter' => (string) $queue->namadokter,
                'jampraktek' => (string) $queue->jampraktek,
                'nomorantrean' => $queue->nomorantrean,
                'angkaantrean' => $queue->angkaantrean,
                'keterangan' => '',
            ])
            : $this->antreanRs->addAntrean([
                'kodebooking' => $queue->kodebooking,
                'jenispasien' => $queue->jenispasien,
                'nomorkartu' => (string) $queue->nomorkartu,
                'nik' => (string) $queue->nik,
                'nohp' => (string) $queue->nohp,
                'kodepoli' => $queue->kodepoli,
                'namapoli' => $queue->namapoli,
                'pasienbaru' => $queue->patient_id ? 0 : 1,
                'norm' => (string) $queue->norm,
                'tanggalperiksa' => $queue->tanggalperiksa->toDateString(),
                'kodedokter' => (int) $queue->kodedokter,
                'namadokter' => (string) $queue->namadokter,
                'jampraktek' => (string) $queue->jampraktek,
                'jeniskunjungan' => $queue->jeniskunjungan ?? 1,
                'nomorreferensi' => (string) $queue->nomorreferensi,
                'nomorantrean' => $queue->nomorantrean,
                'angkaantrean' => $queue->angkaantrean,
                'estimasidilayani' => $queue->estimasidilayani,
                'sisakuotajkn' => max(0, $kuota - $summary['total']),
                'kuotajkn' => $kuota,
                'sisakuotanonjkn' => max(0, $kuota - $summary['total']),
                'kuotanonjkn' => $kuota,
                'keterangan' => 'Peserta harap 30 menit lebih awal guna pencatatan administrasi.',
            ]));

        return $queue;
    }

    protected function sync(BpjsQueue $queue, callable $call): void
    {
        try {
            $response = $call();
            $queue->update([
                'bpjs_sync_status' => $response->ok() ? 'success' : 'failed',
                'bpjs_sync_error' => $response->ok() ? null : "[{$response->code}] {$response->message}",
            ]);
        } catch (BpjsException $e) {
            $queue->update(['bpjs_sync_status' => 'failed', 'bpjs_sync_error' => $e->getMessage()]);
        }
    }

    protected function ensureActive(BpjsQueue $queue): void
    {
        if (! $queue->isActive()) {
            throw new QueueException($queue->status === 'cancelled' ? 'Antrean sudah dibatalkan.' : 'Antrean sudah selesai dilayani.');
        }
    }
}

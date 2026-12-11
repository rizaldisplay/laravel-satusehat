<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BpjsQueue;
use App\Services\Bpjs\QueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Antrean poli dari sisi klinik: daftar, pendaftaran onsite, update task, batal.
 * Setiap perubahan diteruskan ke WS Antrean BPJS sesuai BPJS_FASKES_TYPE.
 */
class BpjsQueueController extends Controller
{
    public function __construct(protected QueueService $queues) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tanggal' => 'nullable|date_format:Y-m-d',
            'kodepoli' => 'nullable|string',
            'status' => 'nullable|in:waiting,checked_in,called,served,cancelled',
        ]);

        $queues = BpjsQueue::whereDate('tanggalperiksa', $data['tanggal'] ?? today())
            ->when($data['kodepoli'] ?? null, fn ($q, $v) => $q->where('kodepoli', $v))
            ->when($data['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->orderBy('kodepoli')->orderBy('angkaantrean')
            ->get();

        return response()->json(['data' => $queues]);
    }

    public function show(BpjsQueue $queue): JsonResponse
    {
        return response()->json(['data' => $queue]);
    }

    /**
     * Pendaftaran onsite (loket). Langsung dikirim ke BPJS (antrean/add).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'jenispasien' => 'nullable|in:JKN,NON JKN',
            'nomorkartu' => 'nullable|required_if:jenispasien,JKN|digits:13',
            'nik' => 'nullable|digits:16',
            'nohp' => 'nullable|string|max:20',
            'norm' => 'nullable|string',
            'kodepoli' => 'required|string',
            'kodedokter' => 'nullable',
            'jampraktek' => 'nullable|string',
            'tanggalperiksa' => 'nullable|date_format:Y-m-d',
            'jeniskunjungan' => 'nullable|integer|between:1,4',
            'nomorreferensi' => 'nullable|string',
            'keluhan' => 'nullable|string',
        ]);

        $faskesType = config('bpjs.faskes_type');
        $queue = $this->queues->register($data + ['tanggalperiksa' => today()->toDateString()], 'onsite', $faskesType);

        // Antrean NON JKN di FKTP tidak dilaporkan ke BPJS.
        if ($faskesType === 'fktp' && $queue->jenispasien !== 'JKN') {
            $queue->update(['bpjs_sync_status' => 'skipped']);
        } else {
            $this->queues->push($queue);
        }

        return response()->json(['data' => $queue->fresh()], 201);
    }

    /**
     * Update waktu layanan. FKRTL: taskid 1-7 (lihat docs/BPJS.md). FKTP: taskid 4 = dipanggil, 5 = selesai.
     */
    public function task(Request $request, BpjsQueue $queue): JsonResponse
    {
        $data = $request->validate([
            'taskid' => 'required|integer|between:1,7',
            'waktu' => 'nullable|integer',
        ]);

        return response()->json(['data' => $this->queues->updateTask($queue, $data['taskid'], $data['waktu'] ?? null)->fresh()]);
    }

    public function cancel(Request $request, BpjsQueue $queue): JsonResponse
    {
        $data = $request->validate(['alasan' => 'required|string|max:255']);

        return response()->json(['data' => $this->queues->cancel($queue, $data['alasan'])->fresh()]);
    }

    /**
     * Kirim ulang antrean onsite yang gagal terkirim ke BPJS.
     */
    public function push(BpjsQueue $queue): JsonResponse
    {
        return response()->json(['data' => $this->queues->push($queue)->fresh()]);
    }
}

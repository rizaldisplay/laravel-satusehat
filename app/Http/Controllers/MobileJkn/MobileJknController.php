<?php

namespace App\Http\Controllers\MobileJkn;

use App\Http\Controllers\Controller;
use App\Services\Bpjs\MobileJknAuth;
use App\Services\Bpjs\QueueException;
use App\Services\Bpjs\QueueService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Dasar web service untuk Mobile JKN. Format balasan mengikuti katalog BPJS:
 * {"response": ..., "metadata": {"message": "Ok", "code": 200}}; gagal memakai code 201.
 */
abstract class MobileJknController extends Controller
{
    public function __construct(protected QueueService $queues, protected MobileJknAuth $auth) {}

    protected function ok(mixed $response = null, string $message = 'Ok'): JsonResponse
    {
        $body = $response === null ? [] : ['response' => $response];

        return response()->json($body + ['metadata' => ['message' => $message, 'code' => 200]]);
    }

    protected function fail(string $message, int $code = 201): JsonResponse
    {
        return response()->json(['metadata' => ['message' => $message, 'code' => $code]], $code);
    }

    protected function token(Request $request): JsonResponse
    {
        $token = $this->auth->attempt($request->header('x-username'), $request->header('x-password'));

        return $token ? $this->ok(['token' => $token]) : $this->fail('Username atau Password Tidak Sesuai');
    }

    /**
     * Validasi input lalu jalankan aksi; kesalahan dikembalikan dalam format BPJS.
     */
    protected function handle(Request $request, array $rules, Closure $action, array $messages = []): JsonResponse
    {
        $validator = Validator::make($request->all(), $rules, $messages + [
            'date_format' => 'Format :attribute tidak sesuai, seharusnya yyyy-mm-dd.',
            'required' => ':attribute belum diisi.',
            'digits' => ':attribute harus :digits digit.',
        ]);

        if ($validator->fails()) {
            return $this->fail($validator->errors()->first());
        }

        try {
            return $action($validator->validated());
        } catch (QueueException $e) {
            return $this->fail($e->getMessage());
        }
    }
}

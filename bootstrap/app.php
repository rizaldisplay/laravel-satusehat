<?php

use App\Services\Bpjs\BpjsException;
use App\Services\Bpjs\QueueException;
use App\Services\SatuSehat\SatuSehatException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Error dari SatuSehat dikembalikan sebagai JSON yang jelas, bukan 500.
        $exceptions->render(fn (SatuSehatException $e) => response()->json([
            'message' => $e->getMessage(),
            'satusehat_status' => $e->status,
        ], $e->status && $e->status < 500 ? 422 : 502));

        $exceptions->render(fn (BpjsException $e) => response()->json([
            'message' => $e->getMessage(),
            'bpjs_service' => $e->service,
            'bpjs_code' => $e->bpjsCode,
        ], $e->service === null || $e->status === null ? 502 : 422));

        $exceptions->render(fn (QueueException $e) => response()->json(['message' => $e->getMessage()], 422));
    })->create();

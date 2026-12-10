<?php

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
    })->create();

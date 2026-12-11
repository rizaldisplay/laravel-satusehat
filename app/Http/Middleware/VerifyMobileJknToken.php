<?php

namespace App\Http\Middleware;

use App\Services\Bpjs\MobileJknAuth;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyMobileJknToken
{
    public function __construct(protected MobileJknAuth $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->auth->check($request->header('x-token'), $request->header('x-username'))) {
            return response()->json(['metadata' => ['message' => 'Token expired atau tidak valid.', 'code' => 201]], 201);
        }

        return $next($request);
    }
}

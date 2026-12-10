<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman uji coba SatuSehat:
 * - nonaktif bila SATUSEHAT_TESTER=false (default: nonaktif di SATUSEHAT_ENV=production),
 * - bebas dibuka di APP_ENV=local,
 * - di environment lain wajib HTTP Basic Auth dengan password = API_KEY (username bebas).
 */
class ProtectTester
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('satusehat.tester_enabled'), 404);

        if (app()->environment('local', 'testing')) {
            return $next($request);
        }

        $key = (string) config('satusehat.api_key');

        if ($key === '' || ! hash_equals($key, (string) $request->getPassword())) {
            return response('Login diperlukan.', 401, ['WWW-Authenticate' => 'Basic realm="SatuSehat Tester"']);
        }

        return $next($request);
    }
}

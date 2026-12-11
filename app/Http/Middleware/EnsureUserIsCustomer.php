<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi route customer hanya untuk akun bertipe customer.
 * Tamu ditangani middleware auth; akun admin yang mencoba masuk akan mendapat 403.
 */
class EnsureUserIsCustomer
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isCustomer()) {
            abort(403);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        // Check the account on every request, including requests with older tokens.
        abort_unless($request->user()?->status === 'active', 403, 'This account is suspended.');

        return $next($request);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMidtransEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(midtrans_enabled(), 404);

        return $next($request);
    }
}

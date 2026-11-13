<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class PaymentSimulationEnabled
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(config('payment-demo.enabled'), 404);

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureShopifyContext
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next)
    {
        $hasContext = $request->has('shop')
            || $request->has('host')
            || $request->has('id_token')
            || $request->bearerToken();

        if (! $hasContext) {
            return redirect()->route('login');
        }

        return $next($request);
    }
}

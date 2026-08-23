<?php

namespace App\Http\Middleware;

use App\Support\BreakGlass;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireBreakGlassReason
{
    private const EXEMPT_ROUTE_PATTERNS = ['break-glass.*', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->hasRole('super-admin') || BreakGlass::isActive()) {
            return $next($request);
        }

        if ($request->routeIs(self::EXEMPT_ROUTE_PATTERNS)) {
            return $next($request);
        }

        $request->session()->put('break_glass_intended_url', $request->fullUrl());

        return redirect()->route('break-glass.create');
    }
}

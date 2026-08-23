<?php

namespace App\Http\Middleware;

use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceSelected
{
    private const EXEMPT_ROUTE_PATTERNS = ['workspace.*', 'logout', 'two-factor.*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (!config('tenancy.resolve_via_memberships')) {
            return $next($request);
        }

        $user = $request->user();

        if (!$user || TenantContext::isSet()) {
            return $next($request);
        }

        if ($request->routeIs(self::EXEMPT_ROUTE_PATTERNS)) {
            return $next($request);
        }

        $person = $user->person;

        if ($person === null || $person->activeMemberships()->count() < 2) {
            return $next($request);
        }

        return redirect()->route('workspace.select');
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Drops lists such as ?q[]=x from the address. Every filter here is a single value,
 * so a hand-edited address shows the unfiltered page instead of an error.
 */
class IgnoreListsInAddress
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->query->replace(array_filter($request->query->all(), is_scalar(...)));

        return $next($request);
    }
}

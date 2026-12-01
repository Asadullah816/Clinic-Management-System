<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    /**
     * Usage: ->middleware('permission:patients.view')
     *        ->middleware('permission:billing.manage,billing.view_outstanding')
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        if (! $request->user() || ! $request->user()->hasAnyPermission(...$permissions)) {
            abort(403, 'Unauthorized action.');
        }

        return $next($request);
    }
}

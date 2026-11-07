<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Timesheet weeks and deadlines follow the employee's clock, so they pick a
 * time zone once before their first timesheet page.
 */
class EnsureTimezoneIsChosen
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()->timezone) {
            // guest() remembers the page, so saving the zone carries on to it.
            return redirect()->guest(route('timesheets.timezone'));
        }

        return $next($request);
    }
}

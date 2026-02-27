<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Session;

class Mfa
{
    /**
     * Check for Mfa session
     *
     * @param Request $request
     * @param Closure $next
     *
     * @return \Illuminate\Http\RedirectResponse|mixed
     */
    public function handle($request, Closure $next)
    {
        if (config('app.mfa') == 'off') {
            return $next($request);
        }

        if (!Session::has('mfa_operator')) {
            return redirect()->route('mfa.index');
        }

        return $next($request);
    }
}
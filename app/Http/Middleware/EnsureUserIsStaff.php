<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->user()->is_active) {
            auth()->logout();

            return redirect()->route('login')->with('error', 'Your account is not active. Please contact support.');
        }

        if (! $request->user()->canManage()) {
            abort(403, 'Administrator access required.');
        }

        return $next($request);
    }
}

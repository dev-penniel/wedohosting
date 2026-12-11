<?php

namespace App\Http\Middleware;

use App\Models\Client;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            auth()->logout();

            return redirect()->route('login')->with('error', 'Your account is not active. Please contact support.');
        }

        if ($user->canManage()) {
            return redirect()->route('admin.dashboard');
        }

        if (! $user->client) {
            $parts = preg_split('/\s+/', trim($user->name), 2);
            Client::create([
                'user_id' => $user->id,
                'first_name' => $parts[0] ?? 'Client',
                'last_name' => $parts[1] ?? '',
                'email' => $user->email,
                'phone' => $user->phone,
                'status' => 'active',
            ]);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionValidAfterServerRestart
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $markerFile = storage_path('framework/server_started_at');

        if (file_exists($markerFile)) {
            $serverStartedAt = (int) @file_get_contents($markerFile);
            $sessionStartedAt = (int) $request->session()->get('server_started_at', 0);

            if ($sessionStartedAt < $serverStartedAt) {
                // The server was restarted via artisan serve since this session was established.
                if (Auth::check()) {
                    Auth::logout();
                }

                $request->session()->invalidate();
                $request->session()->regenerateToken();
                $request->session()->put('server_started_at', $serverStartedAt);

                if (! $request->expectsJson() && ! $request->is('login')) {
                    return redirect()->route('login');
                }
            }
        }

        return $next($request);
    }
}


<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ExpireIdleWebSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->check()) {
            $idleLimit = (int) config('session.idle_timeout_minutes', 30);
            $lastActivity = $request->session()->get('last_activity_at');

            if (is_numeric($lastActivity) && now()->timestamp - (int) $lastActivity > ($idleLimit * 60)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Your session expired after 30 minutes of inactivity.',
                    ], 401);
                }

                return redirect()->route('login')->with('status', 'Your session expired after 30 minutes of inactivity.');
            }

            $request->session()->put('last_activity_at', now()->timestamp);
        }

        return $next($request);
    }
}

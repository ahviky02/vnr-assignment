<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;

class AnalyticsAccess
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Check if user is authenticated using Auth facade
        if (!Auth::guard('web')->check()) {
            return redirect()->route('login');
        }

        $user = Auth::guard('web')->user();
        
        // Check if user has analytics access (admin or manager)
        if (!in_array($user->role, ['admin', 'manager'])) {
            abort(403, 'Access denied. You need admin or manager role. Your current role: ' . $user->role);
        }

        return $next($request);
    }
}

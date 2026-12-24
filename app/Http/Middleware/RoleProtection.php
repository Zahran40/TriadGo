<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class RoleProtection
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, ...$allowedRoles): Response
    {
        // Jika belum login dan role guest tidak diizinkan
        if (!Auth::check() && !in_array('guest', $allowedRoles)) {
            if (($request->expectsJson() || $request->is('api/*'))) {
                return response()->json(['success' => false, 'message' => 'Please log in first.'], 401);
            }

            return redirect()->route('login')->with('error', 'Please log in first.');
        }

        // Jika sudah login, cek role
        if (Auth::check()) {
            $userRole = Auth::user()->role;
            
            // Jika role tidak sesuai yang diizinkan
            if (!in_array($userRole, $allowedRoles)) {
                // Log unauthorized access attempt
                Log::warning('Unauthorized access attempt', [
                    'user_id' => Auth::user()->user_id,
                    'user_role' => $userRole,
                    'allowed_roles' => $allowedRoles,
                    'requested_url' => $request->url()
                ]);
                
                if (($request->expectsJson() || $request->is('api/*'))) {
                    return response()->json(['success' => false, 'message' => 'Your account cannot do this.'], 403);
                }

                return response()->view('404', ['userRole' => $userRole], 404);
            }
        }

        return $next($request);
    }
}
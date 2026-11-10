<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Contactus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class PageController extends Controller
{
    public function home()
    {
        try {
            // Get the 6 latest testimonials
            // (debug queries + per-request debug logging removed: they ran on every homepage visit)
            $testimonials = Contactus::orderBy('created_at', 'desc')->take(6)->get();

            return view('homepage', [
                'testimonials' => $testimonials
            ]);

        } catch (\Exception $e) {
            Log::error('❌ Error in homepage controller: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());

            // Return with empty collection
            return view('homepage', [
                'testimonials' => collect([])
            ]);
        }
    }

    public function userprofile()
    {
        if (!Auth::check()) {
            return view('404');
        }
        
        return view('user-profile');
    }

    public function invoice()
    {
        return view('invoice');
    }
    
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('homepage')->with('success', 'You have been successfully logged out');
    }
}
<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class RegisterController extends Controller
{
    public function signup()
    {
        return view('sign-up');
    }

    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'required|string|email|max:255|unique:users|regex:/^[^@]+@[^@]+\.[a-zA-Z]{2,}$/',
                'country' => ['required', 'string', \Illuminate\Validation\Rule::in(\App\Services\SeaRoute::countries())],
                'phone' => 'required|string|min:10|max:20|unique:users',
                'password' => 'required|string|min:8|confirmed',
                'role' => 'required|string|in:ekspor,impor',
            ], [
                'name.required' => 'Name is required.',
                'email.required' => 'Email is required.',
                'email.email' => 'Invalid email format.',
                'email.unique' => 'This email is already registered.',
                'email.regex' => 'Invalid email format.',
                'country.required' => 'Please choose a country.',
                'phone.required' => 'Phone number is required.',
                'phone.min' => 'Phone number must have at least 10 digits.',
                'phone.max' => 'Phone number can have at most 20 digits.',
                'phone.unique' => 'This phone number is already registered.',
                'password.required' => 'Password is required.',
                'password.min' => 'Password must be at least 8 characters.',
                'password.confirmed' => 'Password confirmation does not match.',
                'role.required' => 'Please choose a role.',
                'role.in' => 'Invalid role.',
            ]);

            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'country' => $request->country,
                'phone' => $request->phone,
                'password' => $request->password,
                'role' => $request->role,
            ]);

            // Check if request expects JSON (AJAX request)
            if ($request->expectsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json([
                    'success' => true,
                    'message' => 'Registration successful! Please log in with your account.',
                    'redirect' => route('login')
                ]);
            }

            // Setelah registrasi berhasil, arahkan ke halaman login dengan pesan sukses
            return redirect()->route('login')->with('success', 'Registration successful! Please log in with your account.');
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Handle validation errors
            if ($request->expectsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json([
                    'success' => false,
                    'message' => 'Please check the form.',
                    'errors' => $e->errors()
                ], 422);
            }
            
            throw $e; // Re-throw for normal form submission
            
        } catch (\Exception $e) {
            Log::error('Registration error: ' . $e->getMessage());
            
            if ($request->expectsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json([
                    'success' => false,
                    'message' => 'Something went wrong. Please try again.'
                ], 500);
            }
            
            return back()->withInput()->with('error', 'Something went wrong. Please try again.');
        }
    }
}
<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    /**
     * Show executive login form.
     */
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('auth.login');
    }

    /**
     * Handle an authentication attempt.
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $remember = $request->boolean('remember');

        // Five wrong passwords for an email from one network, then a pause
        // (and 30 a minute from one network whatever the email).
        $key = 'admin-login:'.Str::lower($credentials['email']).'|'.$request->ip();
        $networkKey = 'admin-login-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5) || RateLimiter::tooManyAttempts($networkKey, 30)) {
            $seconds = max(RateLimiter::availableIn($key), RateLimiter::availableIn($networkKey));
            ActivityLog::log('login_locked', 'Auth', "Sign-in paused for {$credentials['email']} after too many wrong passwords.", ['ip' => $request->ip()]);

            return back()->withErrors([
                'email' => 'Too many sign-in attempts. Please wait '.max(1, (int) ceil($seconds / 60)).' minute(s) and try again.',
            ])->onlyInput('email');
        }

        if (Auth::attempt($credentials, $remember)) {
            RateLimiter::clear($key);
            $user = Auth::user();

            if (! $user->isActive()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Your account is deactivated. Please contact an administrator.',
                ])->onlyInput('email');
            }

            // Update last login timestamp
            $user->update(['last_login_at' => now()]);

            // Regenerate session
            $request->session()->regenerate();

            // Log activity
            ActivityLog::log('login', 'Auth', "User {$user->name} ({$user->email}) logged into the admin portal.");

            return redirect()->intended(route('admin.dashboard'))
                ->with('success', "Welcome back, {$user->name}!");
        }

        RateLimiter::hit($key, 15 * 60);
        RateLimiter::hit($networkKey, 60);

        return back()->withErrors([
            'email' => 'The provided credentials do not match our flight operations records.',
        ])->onlyInput('email');
    }

    /**
     * Log the user out of the application.
     */
    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user) {
            ActivityLog::log('logout', 'Auth', "User {$user->name} logged out of the admin portal.");
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('info', 'You have been safely logged out.');
    }
}

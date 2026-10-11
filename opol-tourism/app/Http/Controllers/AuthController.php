<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        // Login lock: 3 wrong passwords -> locked for 5 minutes (per email + device).
        // Same key format as the mobile API, so one "Clear login lock" works for both.
        $max     = 3;
        $lockSec = 300;
        $loginKey = 'login-lock:' . strtolower($request->email) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($loginKey, $max)) {
            return $this->lockedResponse(RateLimiter::availableIn($loginKey));
        }

        $user = User::whereRaw('LOWER(email) = ?', [strtolower($request->email)])->first();

        if ($user && !$user->is_active || $user && $user->is_archived) {
            return back()->withErrors(['email' => 'Your account has been deactivated.'])->withInput($request->only('email'));
        }

        if ($user && $user->password && Hash::check($request->password, $user->password)) {
            RateLimiter::clear($loginKey);
            $user->update(['last_login' => now()]);
            Auth::login($user, $request->filled('remember'));
            return $this->redirectToDashboard($user);
        }

        // Wrong email or password -> count it
        RateLimiter::hit($loginKey, $lockSec);
        $this->rememberLoginIp($request->email, $request->ip());

        if (RateLimiter::tooManyAttempts($loginKey, $max)) {
            // Restart the timer so the lock lasts a full 5 minutes from this attempt
            RateLimiter::clear($loginKey);
            for ($i = 0; $i < $max; $i++) {
                RateLimiter::hit($loginKey, $lockSec);
            }
            return $this->lockedResponse(RateLimiter::availableIn($loginKey));
        }

        $left = RateLimiter::remaining($loginKey, $max);
        return back()
            ->withErrors(['email' => 'Invalid email or password. ' . $left . ' attempt' . ($left === 1 ? '' : 's') . ' left before your login is locked.'])
            ->with('attempts_left', $left)
            ->withInput($request->only('email'));
    }

    private function lockedResponse(int $seconds)
    {
        $mmss = floor($seconds / 60) . ':' . str_pad($seconds % 60, 2, '0', STR_PAD_LEFT);
        return back()
            ->withErrors(['email' => "Too many failed attempts. Try again in {$mmss}."])
            ->with('lock_seconds', $seconds);
    }

    // Remember which devices failed for this email so the lock can be cleared later
    private function rememberLoginIp(string $email, ?string $ip): void
    {
        $k   = 'login-lock-ips:' . strtolower($email);
        $ips = \Cache::get($k, []);
        if (!in_array($ip, $ips, true)) {
            $ips[] = $ip;
        }
        \Cache::put($k, $ips, now()->addMinutes(10));
    }

    protected function redirectToDashboard(User $user)
    {
        return match($user->role) {
            'admin'          => redirect()->route('admin.dashboard'),
            'barangay_staff' => redirect()->route('barangay.dashboard'),
            'tourist',
            'tour_guide'     => back()->withErrors(['email' => 'Please use the Opol Tourism mobile app to login.']),
            default          => back()->withErrors(['email' => 'Access denied.']),
        };
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $request->validate([
            'full_name' => 'required|string|max:255',
            'email'     => 'required|email|unique:profiles,email',
            'password'  => 'required|min:8|confirmed',
            'phone'     => 'nullable|string|max:20',
        ]);

        try {
            User::create([
                'id'             => Str::uuid(),
                'email'          => $request->email,
                'full_name'      => $request->full_name,
                'phone'          => $request->phone,
                'password'       => Hash::make($request->password),
                'role'           => 'tourist',
                'is_active'      => true,
                'email_verified' => true,
            ]);

            return redirect()->route('login')
                ->with('success', 'Registration successful! You can now login.');

        } catch (\Exception $e) {
            \Log::error('Registration failed', ['error' => $e->getMessage()]);
            return back()->withErrors(['email' => 'Registration failed: ' . $e->getMessage()])
                ->withInput($request->except('password'));
        }
    }

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        // FIRST check if user exists - before applying rate limits
        $user = User::where('email', $request->email)->first();

        if (!$user) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['message' => 'User not found.'], 404);
            }
            return back()->withErrors(['email' => 'User not found.']);
        }

        // ONLY AFTER confirming user exists, apply rate limits
        $key = 'password-reset:' . $request->email;
        
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $seconds = RateLimiter::availableIn($key);
            $minutes = ceil($seconds / 60);
            
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['message' => "Too many reset attempts. Please try again after {$minutes} minutes."], 429);
            }
            return back()->withErrors(['email' => "Too many reset attempts. Please try again after {$minutes} minutes."]);
        }
        
        // Check for cooldown between attempts (1 minute minimum)
        $cooldownKey = 'password-reset-cooldown:' . $request->email;
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);
            
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['message' => "Please wait {$seconds} seconds before requesting another reset link."], 429);
            }
            return back()->withErrors(['email' => "Please wait {$seconds} seconds before requesting another reset link."]);
        }
        
        // Increment the cooldown counter (1 minute cooldown)
        RateLimiter::hit($cooldownKey, 60);
        
        // Increment the attempt counter (expires after 1 hour)
        RateLimiter::hit($key, 3600);

        $token = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $request->email],
            ['email' => $request->email, 'token' => Hash::make($token), 'created_at' => now()]
        );

        try {
            \Mail::send('emails.password-reset', [
                'token' => $token,
                'email' => $request->email,
                'name'  => $user->full_name,
            ], function ($message) use ($request) {
                $message->to($request->email);
                $message->subject('Reset Your Password - Opol Tourism');
            });

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['status' => 'Password reset link sent to your email!']);
            }
            return back()->with('status', 'Password reset link sent to your email!');

        } catch (\Exception $e) {
            if (config('app.debug')) {
                $resetUrl = route('password.reset', ['token' => $token, 'email' => $request->email]);
                
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['status' => 'Reset link generated', 'reset_link' => $resetUrl]);
                }
                return back()->with('status', 'Reset link: ' . $resetUrl);
            }
            
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['message' => 'Failed to send email. Please try again later.'], 500);
            }
            return back()->withErrors(['email' => 'Failed to send email. Please try again later.']);
        }
    }

    public function showResetPassword($token, Request $request)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->email,
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token'    => 'required',
            'email'    => 'required|email',
            'password' => 'required|min:8|confirmed',
        ]);

        $resetRecord = DB::table('password_reset_tokens')->where('email', $request->email)->first();

        if (!$resetRecord) {
            return redirect()->route('login')->withErrors(['email' => 'Invalid or expired reset link. Please request a new one.']);
        }

        if (!Hash::check($request->token, $resetRecord->token)) {
            return redirect()->route('login')->withErrors(['email' => 'Invalid or expired reset link. Please request a new one.']);
        }

        if (now()->diffInMinutes($resetRecord->created_at) > 60) {
            DB::table('password_reset_tokens')->where('email', $request->email)->delete();
            return redirect()->route('login')->withErrors(['email' => 'Reset link expired. Please request a new one.']);
        }

        $user = User::where('email', $request->email)->first();
        if (!$user) {
            return redirect()->route('login')->withErrors(['email' => 'User not found.']);
        }

        $user->update(['password' => Hash::make($request->password)]);
        DB::table('password_reset_tokens')->where('email', $request->email)->delete();
        \App\Http\Controllers\Api\AuthApiController::clearLoginLock($request->email);

        return redirect()->route('login')->with('success', 'Password reset successfully! Please login with your new password.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Logged out successfully.');
    }
}
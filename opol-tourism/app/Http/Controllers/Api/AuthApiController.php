<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\OtpMail;
use App\Models\PasswordResetOtp;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AuthApiController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        $user = User::whereRaw('LOWER(email) = ?', [strtolower($request->email)])->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        if (!$user->is_active || $user->is_archived) {
            return response()->json(['message' => 'Your account has been deactivated.'], 403);
        }

        if (!in_array($user->role, ['tourist', 'tour_guide', 'local_provider'])) {
            return response()->json(['message' => 'This app is for tourists, local providers, and Tourist Guides only.'], 403);
        }

        $user->update(['last_login' => now()]);
        $token = $user->createToken('mobile-app')->plainTextToken;

        return response()->json(['token' => $token, 'user' => $this->format($user)]);
    }

    public function register(Request $request)
    {
        $request->validate([
            'full_name'   => 'required|string|max:255',
            'email'       => 'required|email|unique:profiles,email',
            'password'    => 'required|min:8|confirmed',
            'phone'       => 'nullable|string|max:20',
            'role'        => 'nullable|in:tourist,local_provider',
            'barangay_id' => 'nullable|integer|exists:barangays,id',
            'sex'         => 'nullable|in:male,female',
            'origin'      => 'nullable|in:opol,misamis_oriental,other_province,foreign',
        ]);

        $role = $request->role === 'local_provider' ? 'local_provider' : 'tourist';

        $user = User::create([
            'id'             => Str::uuid(),
            'email'          => $request->email,
            'full_name'      => $request->full_name,
            'phone'          => $request->phone,
            'password'       => Hash::make($request->password),
            'role'           => $role,
            'barangay_id'    => $request->barangay_id,
            'sex'            => $request->sex,
            'origin'         => $request->origin,
            'is_active'      => true,
            'email_verified' => true,
        ]);

        $token = $user->createToken('mobile-app')->plainTextToken;

        return response()->json(['token' => $token, 'user' => $this->format($user)], 201);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request)
    {
        return response()->json(['user' => $this->format($request->user())]);
    }

    // ── Web password reset (unchanged) ────────────────────────

    public function forgotPassword(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $key      = 'password-reset:' . $request->email . ':' . today()->format('Y-m-d');
        $attempts = \Cache::store('file')->get($key, 0);

        if ($attempts >= 3) {
            return response()->json([
                'message' => 'You have reached the maximum of 3 password reset requests today. Please try again tomorrow.'
            ], 429);
        }

        \Cache::store('file')->put($key, $attempts + 1, now()->endOfDay());

        $user = User::where('email', $request->email)->first();
        if (!$user) {
            return response()->json(['message' => 'If that email exists, a reset link has been sent.']);
        }

        $token = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $request->email],
            ['token' => Hash::make($token), 'created_at' => now()]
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
        } catch (\Exception $e) {
            \Log::error('Failed to send reset email', ['error' => $e->getMessage()]);
            return response()->json(['message' => 'Failed to send email. Please try again.'], 500);
        }

        return response()->json(['message' => 'Password reset link sent.']);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token'    => 'required',
            'email'    => 'required|email',
            'password' => 'required|min:8|confirmed',
        ]);

        $record = DB::table('password_reset_tokens')->where('email', $request->email)->first();

        if (!$record || !Hash::check($request->token, $record->token)) {
            return response()->json(['message' => 'Invalid or expired token.'], 422);
        }

        if (now()->diffInMinutes($record->created_at) > 60) {
            DB::table('password_reset_tokens')->where('email', $request->email)->delete();
            return response()->json(['message' => 'Token expired.'], 422);
        }

        User::where('email', $request->email)->update(['password' => Hash::make($request->password)]);
        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        return response()->json(['message' => 'Password reset successful.']);
    }

    // ── Mobile OTP password reset ─────────────────────────────

    public function sendOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:profiles,email',
        ]);

        // ── Rate limit: max 3 OTP requests per day ────────────
        $key      = 'otp-reset:' . $request->email . ':' . today()->format('Y-m-d');
        $attempts = \Cache::store('file')->get($key, 0);

        if ($attempts >= 3) {
            return response()->json([
                'success' => false,
                'message' => 'You have reached the maximum of 3 OTP requests today. Please try again tomorrow.',
            ], 429);
        }

        \Cache::store('file')->put($key, $attempts + 1, now()->endOfDay());

        // Delete any existing OTPs for this email
        PasswordResetOtp::where('email', $request->email)->delete();

        // Generate 6-digit OTP
        $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // Store OTP
        PasswordResetOtp::create([
            'email'      => $request->email,
            'otp'        => $otp,
            'expires_at' => now()->addMinutes(10),
            'is_used'    => false,
        ]);

        // Get user name
        $user = User::where('email', $request->email)->first();

        // Send OTP email
        Mail::to($request->email)->send(new OtpMail($otp, $user->full_name ?? 'User'));

        return response()->json([
            'success'            => true,
            'message'            => 'OTP sent to your email address.',
            'attempts_remaining' => 3 - ($attempts + 1),
        ]);
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp'   => 'required|string|size:6',
        ]);

        $record = PasswordResetOtp::where('email', $request->email)
            ->where('otp', $request->otp)
            ->where('is_used', false)
            ->latest()
            ->first();

        if (!$record) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid OTP code.',
            ], 422);
        }

        if ($record->isExpired()) {
            return response()->json([
                'success' => false,
                'message' => 'OTP has expired. Please request a new one.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP verified successfully.',
        ]);
    }

    public function resetPasswordOtp(Request $request)
    {
        $request->validate([
            'email'                 => 'required|email|exists:profiles,email',
            'otp'                   => 'required|string|size:6',
            'password'              => 'required|min:8|confirmed',
            'password_confirmation' => 'required',
        ]);

        $record = PasswordResetOtp::where('email', $request->email)
            ->where('otp', $request->otp)
            ->where('is_used', false)
            ->latest()
            ->first();

        if (!$record || $record->isExpired()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired OTP.',
            ], 422);
        }

        // Update password
        User::where('email', $request->email)->update([
            'password' => Hash::make($request->password),
        ]);

        // Mark OTP as used
        $record->update(['is_used' => true]);

        return response()->json([
            'success' => true,
            'message' => 'Password reset successfully. You can now log in.',
        ]);
    }

    // ── Change Password (authenticated) ──────────────────────

    public function changePasswordWithCurrent(Request $request)
    {
        $request->validate([
            'current_password'      => 'required',
            'password'              => 'required|min:8|confirmed',
            'password_confirmation' => 'required',
        ]);

        $user = $request->user();

        // ── Rate limit: 1 change per day ──────────────────────
        $key = 'change-password:' . $user->id . ':' . today()->format('Y-m-d');
        if (\Cache::store('file')->has($key)) {
            return response()->json([
                'success' => false,
                'message' => 'You can only change your password once per day. Please try again tomorrow.',
            ], 429);
        }

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Current password is incorrect.',
            ], 422);
        }

        $user->update(['password' => Hash::make($request->password)]);
        \Cache::store('file')->put($key, true, now()->endOfDay());

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.',
        ]);
    }

    public function changePasswordWithOtp(Request $request)
    {
        $request->validate([
            'email'                 => 'required|email|exists:profiles,email',
            'otp'                   => 'required|string|size:6',
            'password'              => 'required|min:8|confirmed',
            'password_confirmation' => 'required',
        ]);

        // Must be the authenticated user's own email
        if (strtolower($request->user()->email) !== strtolower($request->email)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        $user = $request->user();

        // ── Rate limit: 1 change per day ──────────────────────
        $key = 'change-password:' . $user->id . ':' . today()->format('Y-m-d');
        if (\Cache::store('file')->has($key)) {
            return response()->json([
                'success' => false,
                'message' => 'You can only change your password once per day. Please try again tomorrow.',
            ], 429);
        }

        $record = PasswordResetOtp::where('email', $request->email)
            ->where('otp', $request->otp)
            ->where('is_used', false)
            ->latest()
            ->first();

        if (!$record || $record->isExpired()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired OTP.',
            ], 422);
        }

        $user->update(['password' => Hash::make($request->password)]);
        $record->update(['is_used' => true]);
        \Cache::store('file')->put($key, true, now()->endOfDay());

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.',
        ]);
    }

    private function format(User $user): array
    {
        return [
            'id'          => $user->id,
            'full_name'   => $user->full_name,
            'email'       => $user->email,
            'phone'       => $user->phone,
            'role'        => $user->role,
            'avatar_url'  => $user->avatar_url,
            'barangay_id' => $user->barangay_id,
            'barangay'    => $user->barangay?->name,
            'bio'         => $user->bio,
            'sex'         => $user->sex,
            'origin'      => $user->origin,
        ];
    }
}
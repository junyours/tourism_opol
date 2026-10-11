<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\OtpMail;
use App\Mail\ProviderStatusMail;
use App\Models\PasswordResetOtp;
use App\Models\ProviderDocument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AuthApiController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 3;
    private const LOGIN_LOCK_SECONDS = 300; // 5 minutes

    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        // ── Login lock: 3 wrong passwords -> locked for 5 minutes (per email + device) ──
        $lockKey = $this->loginLockKey($request->email, $request->ip());

        if (RateLimiter::tooManyAttempts($lockKey, self::MAX_LOGIN_ATTEMPTS)) {
            $wait = RateLimiter::availableIn($lockKey);
            return response()->json([
                'message'      => 'Too many failed attempts. Try again in ' . ceil($wait / 60) . ' minute(s).',
                'locked'       => true,
                'retry_after'  => $wait,
            ], 429);
        }

        $user = User::whereRaw('LOWER(email) = ?', [strtolower($request->email)])->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            RateLimiter::hit($lockKey, self::LOGIN_LOCK_SECONDS);
            $this->rememberLoginIp($request->email, $request->ip());

            if (RateLimiter::tooManyAttempts($lockKey, self::MAX_LOGIN_ATTEMPTS)) {
                // Restart the timer so the lock lasts a full 5 minutes from this attempt
                RateLimiter::clear($lockKey);
                for ($i = 0; $i < self::MAX_LOGIN_ATTEMPTS; $i++) {
                    RateLimiter::hit($lockKey, self::LOGIN_LOCK_SECONDS);
                }
                $wait = RateLimiter::availableIn($lockKey);
                return response()->json([
                    'message'     => 'Too many failed attempts. Try again in ' . ceil($wait / 60) . ' minute(s).',
                    'locked'      => true,
                    'retry_after' => $wait,
                ], 429);
            }

            return response()->json([
                'message'       => 'Invalid credentials.',
                'attempts_left' => RateLimiter::remaining($lockKey, self::MAX_LOGIN_ATTEMPTS),
            ], 401);
        }

        // Correct password -> reset the failed count
        RateLimiter::clear($lockKey);

        if (!in_array($user->role, ['tourist', 'tour_guide', 'local_provider'])) {
            return response()->json(['message' => 'This app is for tourists, local providers, and Tourist Guides only.'], 403);
        }

        // Check approval_status BEFORE is_active — pending providers have is_active = false by design
        if ($user->role === 'local_provider' && $user->approval_status === 'pending') {
            return response()->json([
                'message'         => 'Your account is still pending approval from the Barangay Staff.',
                'approval_status' => 'pending',
                'user'            => $this->format($user),
            ], 403);
        }

        if ($user->role === 'local_provider' && $user->approval_status === 'rejected') {
            return response()->json([
                'message'          => 'Your account registration was rejected.',
                'approval_status'  => 'rejected',
                'rejection_reason' => $user->rejection_reason,
                'user'             => $this->format($user),
            ], 403);
        }

        // Now safe — only approved providers reach this check
        if (!$user->is_active || $user->is_archived) {
            return response()->json(['message' => 'Your account has been deactivated.'], 403);
        }

        $user->update(['last_login' => now()]);
        $token = $user->createToken('mobile-app')->plainTextToken;

        return response()->json(['token' => $token, 'user' => $this->format($user)]);
    }

    public function register(Request $request)
    {
        $role = $request->role === 'local_provider' ? 'local_provider' : 'tourist';

        // Base validation rules
        $rules = [
            'full_name' => 'required|string|max:255',
            'email'     => 'required|email|unique:profiles,email',
            'password'  => $this->passwordRules(),
            'phone'     => 'required|string|max:20',
            'role'      => 'nullable|in:tourist,local_provider',
        ];

        // Tourist-only fields
        if ($role === 'tourist') {
            $rules['sex']    = 'nullable|in:male,female';
            $rules['origin'] = 'nullable|in:opol,misamis_oriental,other_province,foreign';
            $rules['country'] = 'nullable|string|max:100';
        }

        // Local Provider-only fields
        if ($role === 'local_provider') {
            $rules['barangay_id'] = 'required|integer|exists:barangays,id';
            $rules['documents']   = 'required|array|min:1';
            $rules['documents.*'] = 'required|file|mimes:jpg,jpeg,png|max:5120';
        }

        $request->validate($rules, $this->passwordMessages());

        $userData = [
            'id'              => Str::uuid(),
            'email'           => $request->email,
            'full_name'       => $request->full_name,
            'phone'           => $request->phone,
            'password'        => Hash::make($request->password),
            'role'            => $role,
            'barangay_id'     => $role === 'local_provider' ? $request->barangay_id : null,
            'sex'             => $role === 'tourist' ? $request->sex : null,
            'origin'          => $role === 'tourist' ? $request->origin : null,
            // local_provider starts inactive and pending, tourist is auto-approved and active
            'is_active'       => $role === 'local_provider' ? false : true,
            'email_verified'  => true,
            'approval_status' => $role === 'local_provider' ? 'pending' : 'approved',
        ];

        // Country of a foreign tourist (only saved once the country migration has run)
        if (Schema::hasColumn('profiles', 'country')) {
            $country = trim((string) $request->country);
            $userData['country'] = ($role === 'tourist' && $request->origin === 'foreign' && $country !== '') ? $country : null;
        }

        $user = User::create($userData);

        // Upload documents for local_provider
        if ($role === 'local_provider' && $request->hasFile('documents')) {
            foreach ($request->file('documents') as $file) {
                $path = $file->store('provider_documents', 'public');
                ProviderDocument::create([
                    'id'          => Str::uuid(),
                    'provider_id' => $user->id,
                    'file_url'    => $path,
                    'file_name'   => $file->getClientOriginalName(),
                    'file_type'   => $file->getClientMimeType(),
                ]);
            }
        }

        // Tourist account is created but NOT signed in — the app shows "You're all set"
        // and sends them to the login screen. local_provider must wait for approval.
        if ($role === 'tourist') {
            return response()->json([
                'message'         => 'Account created successfully. Please sign in.',
                'approval_status' => 'approved',
                'user'            => $this->format($user),
            ], 201);
        }

        return response()->json([
            'message'         => 'Registration submitted. Please wait for Barangay Staff approval.',
            'approval_status' => 'pending',
            'user'            => $this->format($user),
        ], 201);
    }

    // ── Resubmit after rejection ──────────────────────────────
    public function resubmit(Request $request)
    {
        $request->validate([
            'email'       => 'required|email|exists:profiles,email',
            'full_name'   => 'required|string|max:255',
            'phone'       => 'required|string|max:20',
            'barangay_id' => 'required|integer|exists:barangays,id',
            'documents'   => 'required|array|min:1',
            'documents.*' => 'required|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $user = User::where('email', $request->email)
                    ->where('role', 'local_provider')
                    ->where('approval_status', 'rejected')
                    ->first();

        if (!$user) {
            return response()->json(['message' => 'No rejected local provider found with that email.'], 404);
        }

        // Update profile info and reset to pending
        $user->update([
            'full_name'        => $request->full_name,
            'phone'            => $request->phone,
            'barangay_id'      => $request->barangay_id,
            'approval_status'  => 'pending',
            'rejection_reason' => null,
            'is_active'        => false,
        ]);

        // Delete old documents and upload new ones
        $oldDocs = ProviderDocument::where('provider_id', $user->id)->get();
        foreach ($oldDocs as $doc) {
            Storage::disk('public')->delete($doc->file_url);
        }
        ProviderDocument::where('provider_id', $user->id)->delete();

        foreach ($request->file('documents') as $file) {
            $path = $file->store('provider_documents', 'public');
            ProviderDocument::create([
                'id'          => Str::uuid(),
                'provider_id' => $user->id,
                'file_url'    => $path,
                'file_name'   => $file->getClientOriginalName(),
                'file_type'   => $file->getClientMimeType(),
            ]);
        }

        return response()->json([
            'message'         => 'Resubmission successful. Please wait for Barangay Staff approval.',
            'approval_status' => 'pending',
            'user'            => $this->format($user),
        ]);
    }

    // ── Check approval status (polling from mobile) ───────────
    public function approvalStatus(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:profiles,email',
        ]);

        $user = User::where('email', $request->email)->first();

        return response()->json([
            'approval_status'  => $user->approval_status,
            'rejection_reason' => $user->rejection_reason,
        ]);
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

    // ── Web password reset ─────────────────────────────────────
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
            'password' => $this->passwordRules(),
        ], $this->passwordMessages());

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
        self::clearLoginLock($request->email);

        return response()->json(['message' => 'Password reset successful.']);
    }

    // ── Mobile OTP password reset ─────────────────────────────
    public function sendOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:profiles,email',
        ]);

        $key      = 'otp-reset:' . $request->email . ':' . today()->format('Y-m-d');
        $attempts = \Cache::store('file')->get($key, 0);

        if ($attempts >= 3) {
            return response()->json([
                'success' => false,
                'message' => 'You have reached the maximum of 3 OTP requests today. Please try again tomorrow.',
            ], 429);
        }

        \Cache::store('file')->put($key, $attempts + 1, now()->endOfDay());

        PasswordResetOtp::where('email', $request->email)->delete();

        $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        PasswordResetOtp::create([
            'email'      => $request->email,
            'otp'        => $otp,
            'expires_at' => now()->addMinutes(10),
            'is_used'    => false,
        ]);

        $user = User::where('email', $request->email)->first();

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
            return response()->json(['success' => false, 'message' => 'Invalid OTP code.'], 422);
        }

        if ($record->isExpired()) {
            return response()->json(['success' => false, 'message' => 'OTP has expired. Please request a new one.'], 422);
        }

        return response()->json(['success' => true, 'message' => 'OTP verified successfully.']);
    }

    public function resetPasswordOtp(Request $request)
    {
        $request->validate([
            'email'                 => 'required|email|exists:profiles,email',
            'otp'                   => 'required|string|size:6',
            'password'              => $this->passwordRules(),
            'password_confirmation' => 'required',
        ], $this->passwordMessages());

        $record = PasswordResetOtp::where('email', $request->email)
            ->where('otp', $request->otp)
            ->where('is_used', false)
            ->latest()
            ->first();

        if (!$record || $record->isExpired()) {
            return response()->json(['success' => false, 'message' => 'Invalid or expired OTP.'], 422);
        }

        User::where('email', $request->email)->update([
            'password' => Hash::make($request->password),
        ]);

        $record->update(['is_used' => true]);
        self::clearLoginLock($request->email);

        return response()->json(['success' => true, 'message' => 'Password reset successfully. You can now log in.']);
    }

    // ── Change Password (authenticated) ──────────────────────
    public function changePasswordWithCurrent(Request $request)
    {
        $request->validate([
            'current_password'      => 'required',
            'password'              => $this->passwordRules(),
            'password_confirmation' => 'required',
        ], $this->passwordMessages());

        $user = $request->user();

        $key = 'change-password:' . $user->id . ':' . today()->format('Y-m-d');
        if (\Cache::store('file')->has($key)) {
            return response()->json([
                'success' => false,
                'message' => 'You can only change your password once per day. Please try again tomorrow.',
            ], 429);
        }

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json(['success' => false, 'message' => 'Current password is incorrect.'], 422);
        }

        $user->update(['password' => Hash::make($request->password)]);
        \Cache::store('file')->put($key, true, now()->endOfDay());

        return response()->json(['success' => true, 'message' => 'Password changed successfully.']);
    }

    public function changePasswordWithOtp(Request $request)
    {
        $request->validate([
            'email'                 => 'required|email|exists:profiles,email',
            'otp'                   => 'required|string|size:6',
            'password'              => $this->passwordRules(),
            'password_confirmation' => 'required',
        ], $this->passwordMessages());

        if (strtolower($request->user()->email) !== strtolower($request->email)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $user = $request->user();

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
            return response()->json(['success' => false, 'message' => 'Invalid or expired OTP.'], 422);
        }

        $user->update(['password' => Hash::make($request->password)]);
        $record->update(['is_used' => true]);
        \Cache::store('file')->put($key, true, now()->endOfDay());

        return response()->json(['success' => true, 'message' => 'Password changed successfully.']);
    }

    // ── Change Password (First Login) ─────────────────────────
    public function changePasswordFirstLogin(Request $request)
    {
        $request->validate([
            'password' => $this->passwordRules(),
        ], $this->passwordMessages());

        $user = $request->user();

        if (!$user->must_change_password) {
            return response()->json(['success' => false, 'message' => 'No password change required.'], 403);
        }

        $user->update([
            'password'             => Hash::make($request->password),
            'must_change_password' => false,
        ]);

        return response()->json(['success' => true, 'message' => 'Password updated successfully.']);
    }

    // ── Login lock helpers ────────────────────────────────────
    private function loginLockKey(string $email, ?string $ip): string
    {
        return 'login-lock:' . strtolower($email) . '|' . $ip;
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

    // Clears the lock for an email on every device (used by password reset and the admin button)
    public static function clearLoginLock(string $email): void
    {
        $email = strtolower($email);
        foreach (\Cache::get('login-lock-ips:' . $email, []) as $ip) {
            RateLimiter::clear('login-lock:' . $email . '|' . $ip);
        }
        \Cache::forget('login-lock-ips:' . $email);
    }

    // ── Password policy: 8+ chars, a capital letter, a number, a special character ──
    private function passwordRules(): array
    {
        return ['required', 'string', 'min:8', 'confirmed', 'regex:/[A-Z]/', 'regex:/[0-9]/', 'regex:/[^A-Za-z0-9]/'];
    }

    private function passwordMessages(): array
    {
        return ['password.regex' => 'Password must include a capital letter, a number and a special character.'];
    }

    // ── Format ────────────────────────────────────────────────
    private function format(User $user): array
    {
        return [
            'id'                   => $user->id,
            'full_name'            => $user->full_name,
            'email'                => $user->email,
            'phone'                => $user->phone,
            'role'                 => $user->role,
            'avatar_url'           => $user->avatar_url,
            'barangay_id'          => $user->barangay_id,
            'barangay'             => $user->barangay?->name,
            'bio'                  => $user->bio,
            'sex'                  => $user->sex,
            'origin'               => $user->origin,
            'country'              => $user->country ?? null,
            'must_change_password' => $user->must_change_password ?? false,
            'approval_status'      => $user->approval_status,
            'rejection_reason'     => $user->rejection_reason,
        ];
    }
}
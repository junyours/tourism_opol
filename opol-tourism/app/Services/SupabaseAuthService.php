<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SupabaseAuthService
{
    protected string $url;
    protected string $serviceRoleKey;

    public function __construct()
    {
        $this->url            = rtrim(config('services.supabase.url'), '/');
        $this->serviceRoleKey = config('services.supabase.service_role_key');
    }

    /**
     * Create a new user in Supabase Auth.
     */
    public function createUser(string $email, string $password, string $name): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->serviceRoleKey}",
                'apikey'        => $this->serviceRoleKey,
                'Content-Type'  => 'application/json',
            ])->post("{$this->url}/auth/v1/admin/users", [
                'email'          => $email,
                'password'       => $password,
                'email_confirm'  => true,
                'user_metadata'  => ['name' => $name],
            ]);

            if ($response->successful()) {
                return ['success' => true, 'user' => $response->json()];
            }

            Log::error('Supabase createUser failed', ['response' => $response->json()]);
            return ['success' => false, 'message' => $response->json('msg') ?? 'Unknown error'];

        } catch (\Exception $e) {
            Log::error('Supabase createUser exception', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Disable a user in Supabase Auth (ban indefinitely).
     */
    public function disableUser(string $userId): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->serviceRoleKey}",
                'apikey'        => $this->serviceRoleKey,
                'Content-Type'  => 'application/json',
            ])->put("{$this->url}/auth/v1/admin/users/{$userId}", [
                'ban_duration' => '876000h', // ~100 years
            ]);

            return ['success' => $response->successful()];

        } catch (\Exception $e) {
            Log::error('Supabase disableUser exception', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Re-enable a user in Supabase Auth (remove ban).
     */
    public function enableUser(string $userId): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->serviceRoleKey}",
                'apikey'        => $this->serviceRoleKey,
                'Content-Type'  => 'application/json',
            ])->put("{$this->url}/auth/v1/admin/users/{$userId}", [
                'ban_duration' => 'none',
            ]);

            return ['success' => $response->successful()];

        } catch (\Exception $e) {
            Log::error('Supabase enableUser exception', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Send a password reset email via Supabase.
     */
    public function sendPasswordReset(string $email): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->serviceRoleKey}",
                'apikey'        => $this->serviceRoleKey,
                'Content-Type'  => 'application/json',
            ])->post("{$this->url}/auth/v1/recover", [
                'email' => $email,
            ]);

            return ['success' => $response->successful()];

        } catch (\Exception $e) {
            Log::error('Supabase sendPasswordReset exception', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Permanently delete a user from Supabase Auth.
     */
    public function deleteUser(string $userId): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->serviceRoleKey}",
                'apikey'        => $this->serviceRoleKey,
            ])->delete("{$this->url}/auth/v1/admin/users/{$userId}");

            return ['success' => $response->successful()];

        } catch (\Exception $e) {
            Log::error('Supabase deleteUser exception', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

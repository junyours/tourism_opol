<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SupabaseStorageService
{
    protected $url;
    protected $key;
    protected $serviceKey;
    protected $bucket;

    public function __construct()
    {
        $this->url        = config('services.supabase.url');
        $this->key        = config('services.supabase.key');
        $this->serviceKey = config('services.supabase.service_role_key');
        $this->bucket     = config('services.supabase.bucket', 'tourist-spots');
    }

    /**
     * Upload file to main bucket (tourist-spots) — images only
     */
    public function upload($fileContent, $path, $contentType = 'image/jpeg')
    {
        try {
            $url = "{$this->url}/storage/v1/object/{$this->bucket}/{$path}";

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->serviceKey,
                'Content-Type'  => $contentType,
                'x-upsert'      => 'true',
                'Cache-Control' => 'max-age=3600',
            ])->withBody($fileContent, $contentType)->post($url);

            if ($response->successful()) {
                return $this->getPublicUrl($path);
            }

            Log::error('Supabase upload failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
                'path'   => $path,
            ]);

            return false;
        } catch (\Exception $e) {
            Log::error('Supabase upload exception', [
                'message' => $e->getMessage(),
                'path'    => $path,
            ]);
            return false;
        }
    }

    /**
     * Upload to reports bucket — PDF and Excel only
     */
    public function uploadToReports($fileContent, $fileName, $contentType)
    {
        $bucket = 'reports';

        try {
            $url = "{$this->url}/storage/v1/object/{$bucket}/{$fileName}";

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->serviceKey,
                'Content-Type'  => $contentType,
                'x-upsert'      => 'true',
            ])->withBody($fileContent, $contentType)->post($url);

            if ($response->successful()) {
                return "{$this->url}/storage/v1/object/public/{$bucket}/{$fileName}";
            }

            Log::error('Supabase reports upload failed', [
                'status'   => $response->status(),
                'body'     => $response->body(),
                'fileName' => $fileName,
            ]);

            return null;
        } catch (\Exception $e) {
            Log::error('Supabase reports upload exception', [
                'message'  => $e->getMessage(),
                'fileName' => $fileName,
            ]);
            return null;
        }
    }

    /**
     * Upload to any named bucket
     */
    public function uploadToBucket($fileContent, $fileName, $contentType, $bucket)
    {
        try {
            $url = "{$this->url}/storage/v1/object/{$bucket}/{$fileName}";

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->serviceKey,
                'Content-Type'  => $contentType,
                'x-upsert'      => 'true',
                'Cache-Control' => 'max-age=3600',
            ])->withBody($fileContent, $contentType)->post($url);

            if ($response->successful()) {
                return "{$this->url}/storage/v1/object/public/{$bucket}/{$fileName}";
            }

            Log::error('Supabase bucket upload failed', [
                'status'   => $response->status(),
                'body'     => $response->body(),
                'bucket'   => $bucket,
                'fileName' => $fileName,
            ]);

            return false;
        } catch (\Exception $e) {
            Log::error('Supabase bucket upload exception', [
                'message'  => $e->getMessage(),
                'bucket'   => $bucket,
                'fileName' => $fileName,
            ]);
            return false;
        }
    }

    /**
     * Delete file from main bucket by path
     */
    public function delete($path)
    {
        try {
            $url = "{$this->url}/storage/v1/object/{$this->bucket}/{$path}";

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->serviceKey,
            ])->delete($url);

            return $response->successful();
        } catch (\Exception $e) {
            Log::error('Supabase delete exception', [
                'message' => $e->getMessage(),
                'path'    => $path,
            ]);
            return false;
        }
    }

    /**
     * Delete file from reports bucket by URL
     */
    public function deleteReport($fileUrl)
    {
        try {
            $bucket  = 'reports';
            $pattern = "/\/object\/public\/{$bucket}\/(.*)/";

            if (!preg_match($pattern, $fileUrl, $matches)) {
                return false;
            }

            $fileName = $matches[1];
            $url      = "{$this->url}/storage/v1/object/{$bucket}/{$fileName}";

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->serviceKey,
            ])->delete($url);

            return $response->successful();
        } catch (\Exception $e) {
            Log::error('Supabase report delete exception', [
                'message' => $e->getMessage(),
                'url'     => $fileUrl,
            ]);
            return false;
        }
    }

    /**
     * Delete a file from any named bucket by its full public URL
     */
    public function deleteFromBucket(string $fileUrl, string $bucket): bool
    {
        try {
            $pattern = "/\/object\/public\/{$bucket}\/(.*)/";

            if (!preg_match($pattern, $fileUrl, $matches)) {
                return false;
            }

            $fileName = $matches[1];
            $url      = "{$this->url}/storage/v1/object/{$bucket}/{$fileName}";

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->serviceKey,
            ])->delete($url);

            return $response->successful();
        } catch (\Exception $e) {
            Log::error('Supabase deleteFromBucket exception', [
                'message' => $e->getMessage(),
                'bucket'  => $bucket,
                'url'     => $fileUrl,
            ]);
            return false;
        }
    }

    /**
     * Get public URL for main bucket file
     */
    public function getPublicUrl($path)
    {
        return "{$this->url}/storage/v1/object/public/{$this->bucket}/{$path}";
    }

    /**
     * Extract path from full Supabase URL
     */
    public function extractPath($url)
    {
        $pattern = "/\/object\/public\/{$this->bucket}\/(.*)/";
        if (preg_match($pattern, $url, $matches)) {
            return $matches[1];
        }
        return null;
    }

    /**
     * Delete file by full URL (main bucket)
     */
    public function deleteByUrl($url)
    {
        $path = $this->extractPath($url);
        if ($path) {
            return $this->delete($path);
        }
        return false;
    }
}
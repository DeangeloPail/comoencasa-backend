<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class HealthController extends Controller
{
    /**
     * Health check endpoint for monitoring
     *
     * Verifies connectivity to critical services:
     * - Database (PostgreSQL)
     * - Cache (Redis)
     * - Storage (S3/MinIO)
     */
    public function check(): JsonResponse
    {
        $services = [
            'database' => $this->checkDatabase(),
            'redis' => $this->checkRedis(),
            'storage' => $this->checkStorage(),
        ];

        $overallStatus = in_array('disconnected', $services, true) ? 'degraded' : 'ok';

        return response()->json([
            'status' => $overallStatus,
            'timestamp' => now()->toIso8601String(),
            'services' => $services,
        ]);
    }

    /**
     * Check database connectivity
     */
    private function checkDatabase(): string
    {
        try {
            DB::connection()->getPdo();
            return 'connected';
        } catch (\Exception $e) {
            return 'disconnected';
        }
    }

    /**
     * Check Redis cache connectivity
     */
    private function checkRedis(): string
    {
        try {
            Cache::store('redis')->put('health_check', 'ok', 10);
            $value = Cache::store('redis')->get('health_check');
            return $value === 'ok' ? 'connected' : 'disconnected';
        } catch (\Exception $e) {
            return 'disconnected';
        }
    }

    /**
     * Check S3/MinIO storage connectivity
     */
    private function checkStorage(): string
    {
        try {
            // Skip S3 check if driver is not configured (e.g., missing AWS SDK)
            if (config('filesystems.default') !== 's3') {
                return 'not-configured';
            }

            $disk = Storage::disk('s3');

            // Try to write and read a health check file
            $disk->put('health-check.txt', 'ok');
            $content = $disk->get('health-check.txt');

            return $content === 'ok' ? 'connected' : 'disconnected';
        } catch (\Exception $e) {
            // Return error message for debugging (truncate to avoid exposing sensitive info)
            return 'error: ' . substr($e->getMessage(), 0, 50);
        }
    }
}

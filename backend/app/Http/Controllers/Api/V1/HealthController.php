<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Uptime check for the storefront and monitoring. Reports only up/down,
 * never connection details.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::connection()->getPdo();
            $database = 'ok';
        } catch (Throwable $e) {
            Log::error('Health check: database unavailable', ['exception' => $e::class]);
            $database = 'unavailable';
        }

        $healthy = $database === 'ok';

        return new JsonResponse([
            'data' => [
                'status' => $healthy ? 'ok' : 'degraded',
                'checks' => ['database' => $database],
            ],
        ], $healthy ? 200 : 503);
    }
}

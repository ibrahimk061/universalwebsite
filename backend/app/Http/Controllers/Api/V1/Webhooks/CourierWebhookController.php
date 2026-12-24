<?php

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Shipping\Couriers\CourierBookingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Courier status webhooks (docs/API_CONTRACT.md §9). Steadfast sends
 * "Authorization: Bearer <token>", where the token is the one staff saved in
 * Integrations → Steadfast. No token saved = webhook switched off.
 */
class CourierWebhookController extends Controller
{
    public function steadfast(Request $request, CourierBookingService $couriers): JsonResponse
    {
        $integration = CourierBookingService::integration('steadfast');
        $expected = $integration?->credential('webhook_token');
        if ($integration === null || ! $expected) {
            return response()->json(['status' => 'error', 'message' => 'Webhook is not configured.'], 404);
        }
        $given = (string) $request->bearerToken();
        if ($given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 401);
        }

        $payload = $request->json()->all();
        if (! is_array($payload) || ! isset($payload['notification_type'])) {
            return response()->json(['status' => 'error', 'message' => 'notification_type is required.'], 422);
        }

        $couriers->handleSteadfastWebhook($payload);
        IntegrationService::log($integration, 'webhook', true, mb_substr('Steadfast '.(string) ($payload['notification_type'] ?? '').' '.(string) ($payload['consignment_id'] ?? ''), 0, 200));

        return response()->json(['status' => 'success', 'message' => 'Webhook received successfully.']);
    }
}

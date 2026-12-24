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
 * Pathao sends the saved webhook secret in X-PATHAO-Signature and expects
 * 202 with its integration secret echoed in a response header.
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

    /** Pathao's documented default for X-Pathao-Merchant-Webhook-Integration-Secret. */
    public const PATHAO_INTEGRATION_SECRET = 'f3992ecc-59da-4cbe-a049-a13da2018d51';

    public function pathao(Request $request, CourierBookingService $couriers): JsonResponse
    {
        $integration = CourierBookingService::integration('pathao');
        $expected = $integration?->credential('webhook_secret');
        if ($integration === null || ! $expected) {
            return response()->json(['status' => 'error', 'message' => 'Webhook is not configured.'], 404);
        }
        $given = (string) $request->header('X-PATHAO-Signature', '');
        if ($given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 401);
        }
        $headers = ['X-Pathao-Merchant-Webhook-Integration-Secret' => $integration->setting('webhook_integration_secret') ?? self::PATHAO_INTEGRATION_SECRET];

        $payload = $request->json()->all();
        $event = is_array($payload) ? ($payload['event'] ?? null) : null;
        if (! is_string($event) || $event === '') {
            return response()->json(['status' => 'error', 'message' => 'event is required.'], 422);
        }
        if ($event !== 'webhook_integration') { // Pathao's "add webhook" check carries no order
            $couriers->handlePathaoWebhook($payload);
        }
        IntegrationService::log($integration, 'webhook', true, mb_substr('Pathao '.$event.' '.(string) ($payload['consignment_id'] ?? ''), 0, 200));

        return response()->json(['status' => 'success'], 202, $headers);
    }
}

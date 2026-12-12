<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Services\Payments\Gateways\StripeGateway;
use App\Services\Payments\StripeEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeEvents $events)
    {
        $payload = $request->getContent();
        $secret = (string) config('payments.gateways.stripe.webhook_secret');
        if (! StripeGateway::verifySignature($payload, $request->header('Stripe-Signature'), $secret)) {
            return response()->json(['error' => 'invalid_signature'], 400);
        }
        $event = json_decode($payload, true);
        if (! is_array($event) || empty($event['id'])) {
            return response()->json(['error' => 'invalid_payload'], 400);
        }

        $key = 'stripe:'.$event['id'];
        DB::transaction(function () use ($key, $event, $events) {
            if (DB::table('webhook_events')->where('event_id', $key)->lockForUpdate()->exists()) {
                return;
            }
            $events->apply($event);
            DB::table('webhook_events')->insert([
                'event_id' => $key, 'event_type' => substr((string) ($event['type'] ?? ''), 0, 64),
                'occurred_at' => isset($event['created']) ? date('Y-m-d H:i:s', (int) $event['created']) : now(),
                'processed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return response()->json(['received' => true]);
    }
}

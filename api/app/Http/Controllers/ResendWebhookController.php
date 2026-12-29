<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Resend tells us when a follow-up email bounced for good or was marked as spam, so we stop writing to that
 * address. Requests are signed with Svix's scheme (https://docs.svix.com/receiving/verifying-payloads/how-manual);
 * there is no session and no CSRF.
 */
class ResendWebhookController extends Controller
{
    /** How far the signed time may be from ours, either way: a captured request cannot be replayed later. */
    private const TOLERANCE_SECONDS = 300;

    public function __invoke(Request $request): JsonResponse
    {
        $body = $request->getContent();
        if (! $this->signedByResend($request, $body)) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        $event = json_decode($body, true);
        $emails = array_values(array_filter(array_map(
            fn ($to) => is_string($to) ? strtolower(trim($to)) : null,
            (array) data_get($event, 'data.to', []),
        )));

        match (true) {
            ! $emails => null,
            data_get($event, 'type') === 'email.bounced' && $this->permanent($event) => User::whereIn('email', $emails)->whereNull('email_bounced_at')->update(['email_bounced_at' => now()]),
            data_get($event, 'type') === 'email.complained' => User::whereIn('email', $emails)->whereNull('unsubscribed_at')->update(['unsubscribed_at' => now()]),
            default => null,
        };

        return response()->json(['received' => true]);
    }

    /** Resend sends email.bounced for permanent rejections; a type that says otherwise is left alone. */
    private function permanent(array $event): bool
    {
        return ! in_array(strtolower((string) data_get($event, 'data.bounce.type', 'permanent')), ['temporary', 'transient'], true);
    }

    private function signedByResend(Request $request, string $body): bool
    {
        $secret = Settings::get('followups.resend_webhook_secret');
        $id = (string) $request->header('svix-id');
        $timestamp = (string) $request->header('svix-timestamp');
        $signatures = (string) $request->header('svix-signature');
        if ($secret === '' || $id === '' || $signatures === '' || ! ctype_digit($timestamp)) {
            return false;
        }
        if (abs(now()->timestamp - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);
        if ($key === false || $key === '') {
            return false;
        }
        $expected = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", $key, true));

        // The header lists one "version,signature" per signing key, separated by spaces.
        foreach (explode(' ', $signatures) as $entry) {
            [$version, $signature] = array_pad(explode(',', $entry, 2), 2, '');
            if ($version === 'v1' && hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}

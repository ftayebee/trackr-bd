<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\UnsubscribeToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The unsubscribe link in follow-up emails, used signed out. Opening it only shows the page: email scanners
 * open links, so nothing changes until the button is pressed. A POST unsubscribes at once, which is also what
 * Gmail's own unsubscribe button sends.
 */
class UnsubscribeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->state($this->user($request));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $user->unsubscribed_at ??= now();
        if ($request->has('sms') && ! $request->boolean('sms')) {
            $user->sms_opt_in_at = null;
        }
        $user->save();

        return $this->state($user);
    }

    private function user(Request $request): User
    {
        $token = $request->query('t');

        return UnsubscribeToken::user(is_string($token) ? $token : null) ?? abort(404, 'This link is not valid.');
    }

    private function state(User $user): JsonResponse
    {
        return response()->json(['data' => [
            'email' => self::mask($user->email),
            'unsubscribed' => $user->unsubscribed_at !== null,
            'sms' => $user->canReceiveSms(),
        ]]);
    }

    /** "rahim@example.com" as "r***@example.com": enough to recognise, not enough to learn from a forwarded link. */
    private static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).'***@'.$domain;
    }
}

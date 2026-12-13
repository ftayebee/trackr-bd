<?php

namespace App\Http\Responses;

use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;

/**
 * Fortify's failed reset, with a reason the web app can act on. A reset link stops working once it has been used,
 * after 60 minutes, or when a newer reset email replaces it (only the newest token is kept). Those come back as
 * reason "invalid_link", so the page can explain and offer a new link instead of a bare "token is invalid".
 */
class FailedPasswordResetResponse implements FailedPasswordResetResponseContract
{
    public function __construct(protected string $status) {}

    public function toResponse($request): JsonResponse
    {
        $deadLink = in_array($this->status, [PasswordBroker::INVALID_TOKEN, PasswordBroker::INVALID_USER], true);
        $message = $deadLink
            ? 'This reset link no longer works. Links work once, for 60 minutes, and only the newest email\'s link works.'
            : trans($this->status);

        return response()->json(array_filter([
            'message' => $message,
            'errors' => ['email' => [$message]],
            'reason' => $deadLink ? 'invalid_link' : null,
        ]), 422);
    }
}

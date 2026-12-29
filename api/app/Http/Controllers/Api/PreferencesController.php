<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What a user agreed to receive, and the language it is written in. */
class PreferencesController extends Controller
{
    /** Each consent is stored as the date it was given; switching it off empties the date. */
    private const CONSENTS = [
        'marketing_opt_in' => 'marketing_opt_in_at',
        'sms_opt_in' => 'sms_opt_in_at',
        'unsubscribed' => 'unsubscribed_at',
    ];

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['sometimes', Rule::in(['bn', 'en'])],
            'marketing_opt_in' => ['sometimes', 'boolean'],
            'sms_opt_in' => ['sometimes', 'boolean'],
            'unsubscribed' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $changes = array_key_exists('locale', $data) ? ['locale' => $data['locale']] : [];
        foreach (self::CONSENTS as $input => $column) {
            if (array_key_exists($input, $data)) {
                $changes[$column] = $data[$input] ? ($user->{$column} ?? now()) : null;
            }
        }
        $user->forceFill($changes)->save();

        return response()->json(['user' => new UserResource($user)]);
    }
}

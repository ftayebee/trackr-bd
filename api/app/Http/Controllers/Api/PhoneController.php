<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\PhoneVerifier;
use App\Services\Sms\SmsFailed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The user's mobile number for urgent SMS: add (code by SMS), confirm, remove. */
class PhoneController extends Controller
{
    public function store(Request $request, PhoneVerifier $verifier): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:32']]);

        try {
            $pending = $verifier->request($request->user(), $data['phone'], $request->ip());
        } catch (SmsFailed) {
            return response()->json(['message' => 'We could not send the code just now. Try again in a few minutes.'], 503);
        }

        return response()->json(['data' => ['phone_pending' => $pending]], 202);
    }

    public function confirm(Request $request, PhoneVerifier $verifier): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);

        if (! $verifier->confirm($request->user(), $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is wrong or has expired. Check it, or ask for a new one.']);
        }

        return response()->json(['user' => new UserResource($request->user())]);
    }

    public function destroy(Request $request, PhoneVerifier $verifier): JsonResponse
    {
        $verifier->remove($request->user());

        return response()->json(['user' => new UserResource($request->user())]);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlanRequest;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PlatformEvents;
use Illuminate\Http\Request;

/** The pricing page's "custom plan" form: anyone may send one; admins answer it from Admin → Plan requests. */
class PlanRequestController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:filter', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{6,32}$/'],
            'company' => ['nullable', 'string', 'max:160'],
            'website' => ['nullable', 'string', 'max:255'],
            'monthly_requests' => ['nullable', 'integer', 'min:1', 'max:100000000000'],
            'domains' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            // Honeypot: people never see this field, so anything in it is a bot. Answered as if accepted.
            'fax' => ['nullable', 'string', 'max:255'],
        ], ['phone.regex' => 'Use digits, spaces, + and - only.']);

        if (! empty($data['fax'])) {
            return response()->json(['ok' => true], 201);
        }
        unset($data['fax']);

        // Tie it to the account when we know it: the signed-in user, else an account with that email.
        $user = $request->user('sanctum') ?? User::where('email', $data['email'])->first();
        $workspace = $user ? ($user->currentWorkspace ?? Workspace::where('owner_id', $user->id)->first()) : null;

        $planRequest = PlanRequest::create([
            ...$data,
            'user_id' => $user?->id,
            'workspace_id' => $workspace?->id,
            'ip' => $request->ip(),
        ]);

        PlatformEvents::fire('plan.requested', [
            'summary' => trim("{$planRequest->name} <{$planRequest->email}>".($planRequest->monthly_requests ? ', '.number_format($planRequest->monthly_requests).' requests/mo' : '')),
            'email' => $planRequest->email,
            'plan_request_id' => $planRequest->id,
        ]);

        return response()->json(['ok' => true], 201);
    }
}

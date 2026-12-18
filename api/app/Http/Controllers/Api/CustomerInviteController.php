<?php

namespace App\Http\Controllers\Api;

use App\Actions\Fortify\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CustomerInvite;
use App\Support\BillingPeriods;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** The invited customer's side: see the invitation, then choose a password. The web app then signs them in. */
class CustomerInviteController extends Controller
{
    use PasswordValidationRules;

    public function show(string $token): JsonResponse
    {
        $invite = $this->pending($token)->load(['user', 'plan', 'invoice', 'workspace']);

        return response()->json(['data' => [
            'name' => $invite->user->name,
            'email' => $invite->user->email,
            'workspace' => $invite->workspace?->name,
            'plan' => $invite->plan?->name,
            'interval' => BillingPeriods::label($invite->interval),
            'invoice' => $invite->invoice ? [
                'id' => $invite->invoice->id, 'number' => $invite->invoice->number,
                'amount_minor' => (int) $invite->invoice->amount_minor, 'currency' => $invite->invoice->currency,
                'due_at' => $invite->invoice->due_at,
            ] : null,
        ]]);
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        $invite = $this->pending($token)->load('user');
        $request->validate(['password' => $this->passwordRules()]);
        $user = $invite->user;
        abort_if($user->disabled_at !== null, 403, 'This account has been disabled. Contact support.');

        $user->forceFill(['password' => Hash::make($request->string('password')->value())])->save();
        // The link went to this address, so using it proves the address.
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }
        $invite->forceFill(['accepted_at' => now()])->save();
        AuditLog::record('customer.invite_accepted', $invite, $invite->workspace, ['email' => $user->email]);

        return response()->json(['data' => ['email' => $user->email, 'invoice_id' => $invite->gateway_invoice_id]]);
    }

    private function pending(string $token): CustomerInvite
    {
        $invite = CustomerInvite::findByToken($token);
        abort_unless($invite && $invite->isPending() && $invite->user, 404, 'This link is invalid or has expired. Ask us for a new one.');

        return $invite;
    }
}

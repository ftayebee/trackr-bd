<?php

namespace App\Actions\Fortify;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\BillingPeriods;
use App\Support\PlatformEvents;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        $this->ensureSignupAllowed(strtolower($input['email']));

        $user = DB::transaction(function () use ($input) {
            $user = User::create([
                'name' => $input['name'],
                'email' => strtolower($input['email']),
                'password' => Hash::make($input['password']),
            ]);
            $intent = $this->planIntent($input);
            if ($intent) {
                $user->forceFill(['intended_plan' => $intent])->save();
            }
            // While verification isn't required, a new account starts verified, so turning it on
            // later never blocks anyone who signed up before.
            if (! Settings::get('signup.require_verification')) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            // Every account starts with a personal workspace.
            $workspace = Workspace::createFor($user, trim(strtok($input['name'], ' '))."'s workspace");
            AuditLog::create([
                'workspace_id' => $workspace->id,
                'actor_id' => $user->id,
                'action' => 'workspace.created',
                'subject_type' => $workspace->getMorphClass(),
                'subject_id' => $workspace->id,
                'created_at' => now(),
            ]);

            return $user;
        });

        // With verification required, the welcome email follows verification (SendWelcomeEmail).
        if ($user->hasVerifiedEmail()) {
            $user->sendWelcomeOnce();
        }

        PlatformEvents::fire('customer.signed_up', ['user_id' => $user->id, 'name' => $user->name, 'email' => $user->email]);

        return $user;
    }

    /**
     * The paid plan picked on the pricing table, if it is one a customer can buy. Anything else is
     * ignored: a stale or hand-edited link must never stop someone signing up.
     *
     * @return array{plan: string, interval: string, currency: string}|null
     */
    private function planIntent(array $input): ?array
    {
        $code = $input['plan'] ?? null;
        $interval = $input['interval'] ?? 'month';
        $currency = $input['currency'] ?? 'BDT';
        if (! is_string($code) || ! is_string($interval) || ! is_string($currency)
            || ! in_array($interval, BillingPeriods::ALL, true) || ! in_array($currency, ['BDT', 'USD'], true)) {
            return null;
        }
        // While USD is switched off the customer pays in taka; USD has no 3- or 6-month periods.
        if ($currency === 'USD' && ! BillingPeriods::usdEnabled()) {
            $currency = 'BDT';
        }
        $offered = $currency === 'BDT' ? BillingPeriods::enabled() : BillingPeriods::USD;
        if (! in_array($interval, $offered, true)) {
            $interval = 'month';
        }
        $buyable = Plan::where('code', $code)->where('code', '!=', 'free')->where('public', true)->whereNull('retired_at')->exists();

        return $buyable ? ['plan' => $code, 'interval' => $interval, 'currency' => $currency] : null;
    }

    /** Closed sign-up still admits people with a pending invitation; allowed domains apply to everyone else. */
    private function ensureSignupAllowed(string $email): void
    {
        $invited = WorkspaceInvitation::where('email', $email)->whereNull('accepted_at')->where('expires_at', '>', now())->exists();
        if ($invited) {
            return;
        }
        if (! Settings::get('signup.open')) {
            throw ValidationException::withMessages(['email' => 'Sign-up is closed.']);
        }
        $domains = Settings::get('signup.allowed_domains');
        if ($domains && ! in_array(substr(strrchr($email, '@'), 1), $domains, true)) {
            throw ValidationException::withMessages(['email' => 'Sign-up is limited to approved email domains.']);
        }
    }
}

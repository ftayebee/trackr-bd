<?php

namespace App\Services\Admin;

use App\Models\Container;
use App\Models\CustomerInvite;
use App\Models\Plan;
use App\Models\PlanRequest;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\CustomerInvitation;
use App\Services\Payments\LocalBilling;
use App\Support\AdminAudit;
use App\Support\BillingPeriods;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * An admin invites a new customer on a chosen plan. Trackr makes the account (no usable password yet), its
 * workspace and first container, issues the plan's taka invoice, and sends one email: a link to choose a
 * password, with the invoice attached as a PDF. Paying the invoice puts the container on the plan.
 */
class CustomerInvites
{
    public function __construct(private readonly LocalBilling $billing) {}

    /**
     * @param  array{name: string, email: string, company?: ?string, plan: string, interval: string, due_days: int, container_name?: ?string, message?: ?string, plan_request_id?: ?int}  $data
     */
    public function create(array $data, User $by): CustomerInvite
    {
        $plan = Plan::where('code', $data['plan'])->firstOrFail();
        $this->ensureInvoiceable($plan, $data['interval']);

        $token = Str::random(48);
        $invite = DB::transaction(function () use ($data, $plan, $by, $token) {
            $user = User::create([
                'name' => $data['name'],
                'email' => mb_strtolower(trim($data['email'])),
                'password' => Hash::make(Str::random(40)),
            ]);
            $workspace = Workspace::createFor($user, trim((string) ($data['company'] ?? '')) ?: trim(strtok($data['name'], ' '))."'s workspace");

            // A hidden plan stays theirs to renew or pick again later.
            if (! $plan->public) {
                $plan->workspaces()->syncWithoutDetaching([$workspace->id]);
            }

            $container = Container::openIn($workspace, trim((string) ($data['container_name'] ?? '')) ?: 'Main container');
            $invoice = $this->billing->issueManual($container, $plan, $data['interval'], (int) $data['due_days'], notify: false);

            $invite = CustomerInvite::create([
                'user_id' => $user->id,
                'workspace_id' => $workspace->id,
                'container_id' => $container->id,
                'plan_id' => $plan->id,
                'interval' => $data['interval'],
                'gateway_invoice_id' => $invoice->id,
                'plan_request_id' => $data['plan_request_id'] ?? null,
                'invited_by' => $by->id,
                'token_hash' => hash('sha256', $token),
                'message' => $data['message'] ?? null,
                'expires_at' => $this->expiry((int) $data['due_days']),
                'sent_at' => now(),
            ]);

            if ($invite->plan_request_id) {
                PlanRequest::whereKey($invite->plan_request_id)->update([
                    'status' => 'won', 'user_id' => $user->id, 'workspace_id' => $workspace->id,
                    'plan_id' => $plan->id, 'handled_at' => now(), 'updated_at' => now(),
                ]);
            }

            AdminAudit::record('customer.invited', $invite, $workspace, [
                'email' => $user->email, 'plan' => $plan->code, 'interval' => $data['interval'], 'invoice' => $invoice->number,
            ]);

            return $invite;
        });

        $invite->user->notify(new CustomerInvitation($invite, $token));

        return $invite;
    }

    /** A fresh link (the old one stops working) and the same invoice, emailed again. */
    public function resend(CustomerInvite $invite): CustomerInvite
    {
        if ($invite->accepted_at) {
            throw ValidationException::withMessages(['invite' => 'This customer has already set up their account.']);
        }
        $token = Str::random(48);
        $invite->forceFill([
            'token_hash' => hash('sha256', $token),
            'expires_at' => $this->expiry((int) config('platform.invitation_ttl_days')),
            'sent_at' => now(),
        ])->save();
        AdminAudit::record('customer.invite_resent', $invite, $invite->workspace, ['email' => $invite->user->email]);
        $invite->user->notify(new CustomerInvitation($invite, $token));

        return $invite;
    }

    private function ensureInvoiceable(Plan $plan, string $interval): void
    {
        if ($plan->code === 'free' || $plan->retired_at) {
            throw ValidationException::withMessages(['plan' => 'Choose a paid plan that is not retired.']);
        }
        if (! in_array($interval, BillingPeriods::enabled(), true)) {
            throw ValidationException::withMessages(['interval' => 'That billing period is switched off.']);
        }
        if (! $plan->bdtPrice($interval)) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} has no taka price, so there is nothing to invoice."]);
        }
    }

    /** The link lasts at least as long as the invoice's payment terms. */
    private function expiry(int $dueDays): \DateTimeInterface
    {
        return now()->addDays(max((int) config('platform.invitation_ttl_days'), $dueDays, 7));
    }
}

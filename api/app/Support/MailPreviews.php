<?php

namespace App\Support;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Mail\PlatformEventMail;
use App\Mail\TestEmail;
use App\Models\Container;
use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\Region;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\DomainLimitNotification;
use App\Notifications\DomainStatusChanged;
use App\Notifications\FollowUpMail;
use App\Notifications\InvoiceIssued;
use App\Notifications\InvoiceOverdue;
use App\Notifications\Messages\TrackrMailMessage;
use App\Notifications\MovedToFree;
use App\Notifications\PaymentFailed;
use App\Notifications\PaymentReceived;
use App\Notifications\PlanEndingSoon;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\SecurityAlert;
use App\Notifications\UsageLimitNotification;
use App\Notifications\VerifyEmailNotification;
use App\Notifications\WelcomeNotification;
use App\Notifications\WorkspaceInvitationNotification;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Messages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every customer email with sample data, for design review: `php artisan mail:preview`
 * writes them to files, and /dev/mail serves them in local development.
 * Sample records are made inside a transaction that is rolled back, so nothing is kept.
 */
class MailPreviews
{
    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::builders());
    }

    public static function render(string $name): ?string
    {
        $build = self::builders()[$name] ?? null;
        if (! $build) {
            return null;
        }

        DB::beginTransaction();
        try {
            $mail = $build();

            return (string) ($mail instanceof MailMessage || $mail instanceof Mailable ? $mail->render() : $mail);
        } finally {
            DB::rollBack();
        }
    }

    /** @return array<string, \Closure(): (MailMessage|Mailable)> */
    private static function builders(): array
    {
        $s = fn () => self::sample();
        $limit = fn (string $kind) => fn () => (new DomainLimitNotification($s()->container, $kind, 3, 2, now()->addDays(7)))->toMail($s()->user);
        $usage = fn (string $state) => fn () => (new UsageLimitNotification($s()->workspace, $state, $state === 'warn_80' ? 82 : 112, now()->addDays(12), now()->addDays(3)))->toMail($s()->user);

        return [
            'layout-sample' => fn () => (new TrackrMailMessage)
                ->subject('Layout sample')
                ->greeting('Hi Ada,')
                ->line('This is what every Trackr email looks like: a short opening line, one clear button, and the details after it.')
                ->action('Open Trackr', rtrim(config('platform.frontend_url'), '/').'/app')
                ->line('A closing line with anything the reader should know.')
                ->reason('You are seeing this because you opened an email preview.'),
            'verify-email' => fn () => (new VerifyEmailNotification)->toMail($s()->user),
            'welcome' => fn () => (new WelcomeNotification)->toMail($s()->user),
            'reset-password' => fn () => (new ResetPasswordNotification('preview-token'))->toMail($s()->user),
            'security-password-changed' => fn () => (new SecurityAlert('password_changed'))->toMail($s()->user),
            'security-email-changed' => fn () => (new SecurityAlert('email_changed', 'ada.new@example.test'))->toMail(new AnonymousNotifiable),
            'security-2fa-on' => fn () => (new SecurityAlert('two_factor_enabled'))->toMail($s()->user),
            'security-2fa-off' => fn () => (new SecurityAlert('two_factor_disabled'))->toMail($s()->user),
            'domain-active' => fn () => (new DomainStatusChanged($s()->domain))->toMail($s()->user),
            'domain-failed' => function () use ($s) {
                $domain = $s()->domain;
                // Quietly: a status change would tell the gateway about this sample domain.
                $domain->forceFill(['status' => DomainStatus::DnsMismatch, 'status_reason' => 'data.preview-shop.example has no CNAME record. Add one pointing to global.trk.trackr.bd.'])->saveQuietly();

                return (new DomainStatusChanged($domain))->toMail($s()->user);
            },
            'domain-limit-started' => $limit('started'),
            'domain-limit-reminder' => $limit('reminder'),
            'domain-limit-ended' => $limit('ended'),
            'usage-warn' => $usage('warn_80'),
            'usage-grace' => $usage('grace'),
            'usage-paused' => $usage('blocked'),
            'plan-ending-comp' => fn () => (new PlanEndingSoon($s()->workspace, $s()->container->plan, now()->addDays(3), 'comp'))->toMail($s()->user),
            'plan-ending-cancelled' => fn () => (new PlanEndingSoon($s()->workspace, $s()->container->plan, now()->addDays(3), 'cancelled'))->toMail($s()->user),
            'moved-to-free' => fn () => (new MovedToFree($s()->workspace, 'unpaid'))->toMail($s()->user),
            'invoice-issued' => fn () => (new InvoiceIssued($s()->invoice))->toMail($s()->user),
            'invoice-overdue' => fn () => (new InvoiceOverdue($s()->invoice, now()->addDays(3)))->toMail($s()->user),
            'payment-received' => function () use ($s) {
                $invoice = $s()->invoice;
                $invoice->forceFill(['status' => 'paid', 'paid_at' => now(), 'paid_gateway' => 'bkash', 'reference' => 'BK8F2K9Q1X'])->save();

                return (new PaymentReceived($invoice))->toMail($s()->user);
            },
            'payment-failed' => fn () => (new PaymentFailed($s()->workspace))->toMail($s()->user),
            'invitation' => function () use ($s) {
                $invitation = WorkspaceInvitation::create([
                    'workspace_id' => $s()->workspace->id, 'email' => 'grace@example.test', 'role' => 'developer',
                    'token_hash' => hash('sha256', 'preview'), 'invited_by' => $s()->user->id, 'expires_at' => now()->addDays(7),
                ]);

                return (new WorkspaceInvitationNotification($invitation, 'preview-token'))->toMail(new AnonymousNotifiable);
            },
            'alert-channel' => fn () => new PlatformEventMail('customer.signed_up', ['user_id' => 42, 'name' => 'Grace Hopper', 'email' => 'grace@example.test'], now()),
            'test-email' => fn () => new TestEmail,
        ] + self::followUps();
    }

    /**
     * Every follow-up email in both languages: followup-{message}-{en|bn}.
     *
     * @return array<string, \Closure(): MailMessage>
     */
    private static function followUps(): array
    {
        $builders = [];
        foreach (Messages::emailKeys() as $key) {
            foreach (['en', 'bn'] as $locale) {
                $builders["followup-{$key}-{$locale}"] = function () use ($key, $locale) {
                    $sample = self::sample();
                    $user = (clone $sample->user)->forceFill(['locale' => $locale]);

                    return (new FollowUpMail($user, $key, [
                        'container' => $sample->container->name, 'host' => $sample->domain->host,
                        'workspace' => $sample->workspace->name, 'url' => Links::app("/containers/{$sample->container->id}"),
                    ], urgent: in_array($key, Messages::URGENT, true)))->toMail($user);
                };
            }
        }

        return $builders;
    }

    /** One customer with a container, a custom domain and an open invoice, made once per render. */
    private static function sample(): object
    {
        static $sample = null;
        if ($sample && $sample->user->exists && User::whereKey($sample->user->id)->exists()) {
            return $sample;
        }

        $user = User::create(['name' => 'Ada Lovelace', 'email' => 'preview-'.Str::random(8).'@example.test', 'password' => Str::random(32)]);
        $workspace = Workspace::createFor($user, "Ada's workspace");
        $plan = Plan::where('code', 'pro')->first() ?? Plan::default();
        $region = Region::where('code', 'global')->first() ?? Region::firstOrFail();
        // Without model events: the observers would publish this sample container and domain to the
        // gateway, outside the transaction that rolls everything else back.
        [$container, $domain] = Model::withoutEvents(function () use ($workspace, $region, $plan) {
            $container = $workspace->containers()->make([
                'name' => 'Main site', 'region_id' => $region->id, 'plan_id' => $plan->id, 'status' => ContainerStatus::Running,
            ]);
            $container->forceFill(['public_id' => Container::newPublicId()])->save();
            $domain = $container->domains()->create([
                'host' => 'data.preview-shop.example', 'kind' => 'custom', 'expected_target' => $region->ingress_host,
                'status' => DomainStatus::Active, 'verified_at' => now(),
            ]);

            return [$container, $domain];
        });
        $sub = GatewaySubscription::create([
            'container_id' => $container->id, 'workspace_id' => $workspace->id, 'plan_id' => $plan->id, 'interval' => 'month',
            'gateway' => 'bkash', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'active',
        ]);
        $invoice = GatewayInvoice::create([
            'gateway_subscription_id' => $sub->id, 'workspace_id' => $workspace->id, 'container_id' => $container->id,
            'plan_id' => $plan->id, 'interval' => 'month', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'open',
            'period_start' => now()->addDays(5)->startOfDay(), 'period_end' => now()->addDays(5)->addMonth()->startOfDay(), 'due_at' => now()->addDays(5)->startOfDay(),
        ]);

        return $sample = (object) ['user' => $user->fresh(), 'workspace' => $workspace->fresh('plan'), 'container' => $container->fresh(['plan', 'region']), 'domain' => $domain->fresh(), 'invoice' => $invoice->fresh()];
    }
}

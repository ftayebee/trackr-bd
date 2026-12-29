<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Notifications\WelcomeNotification;
use App\Support\Settings;
use App\Support\UnsubscribeToken;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'current_workspace_id'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'welcomed_at' => 'datetime',
            'intended_plan' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'disabled_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'sms_opt_in_at' => 'datetime',
            'marketing_opt_in_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
            'email_bounced_at' => 'datetime',
        ];
    }

    /**
     * The paid plan picked on the pricing table before sign-up, while it still needs paying for:
     * once any container in the customer's workspaces is on a paid plan, it is cleared for good.
     *
     * @return array{plan: string, interval: string, currency: string}|null
     */
    public function pendingPlanIntent(): ?array
    {
        if (! $this->intended_plan) {
            return null;
        }
        $paid = Container::whereIn('workspace_id', $this->workspaces()->select('workspaces.id'))
            ->whereHas('plan', fn ($q) => $q->where('code', '!=', 'free'))
            ->exists();

        if ($paid) {
            // Paid: the choice is done with. Forget it, so a plan that ends later never brings the reminder back.
            $this->forgetPlanIntent();

            return null;
        }

        return $this->intended_plan;
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_user')->withPivot('role')->withTimestamps();
    }

    /** Workspaces this user owns (deleted ones excluded). Follow-ups are written to owners. */
    public function ownedWorkspaces(): HasMany
    {
        return $this->hasMany(Workspace::class, 'owner_id');
    }

    public function currentWorkspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'current_workspace_id');
    }

    public function roleIn(Workspace $workspace): ?WorkspaceRole
    {
        $role = $this->workspaces()->whereKey($workspace->getKey())->first()?->pivot->role;

        return $role ? WorkspaceRole::from($role) : null;
    }

    public function belongsToWorkspace(Workspace $workspace): bool
    {
        return $this->roleIn($workspace) !== null;
    }

    /** Done with the plan picked before sign-up (paid, or "Stay on Free"). */
    public function forgetPlanIntent(): void
    {
        $this->forceFill(['intended_plan' => null])->saveQuietly();
    }

    /** Unverified while verification is required (Admin → Settings → Sign-up): can't create containers yet. */
    public function needsVerification(): bool
    {
        return Settings::get('signup.require_verification') && ! $this->hasVerifiedEmail();
    }

    /** An unverified account goes live only once it is paid for. */
    public function mayPutLive(Container $container): bool
    {
        return ! $this->needsVerification() || $container->plan?->code !== 'free';
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /** Sends the welcome email the first time only; claims it atomically so a double click can't send two. */
    public function sendWelcomeOnce(): void
    {
        if (static::whereKey($this->getKey())->whereNull('welcomed_at')->update(['welcomed_at' => now()])) {
            $this->welcomed_at = now();
            $this->notify(new WelcomeNotification);
        }
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    /** The language follow-up emails and SMS are written in: Bangla unless the user chose English. */
    public function followUpLocale(): string
    {
        return $this->locale === 'en' ? 'en' : 'bn';
    }

    /** SMS goes only to a number the user confirmed, and only if they ticked the SMS box. */
    public function canReceiveSms(): bool
    {
        return $this->phone !== null && $this->sms_opt_in_at !== null;
    }

    /** The link every follow-up email carries: it opens the unsubscribe page without signing in. */
    public function unsubscribeUrl(): string
    {
        return rtrim(config('platform.frontend_url'), '/').'/unsubscribe?t='.UnsubscribeToken::for($this);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }
}

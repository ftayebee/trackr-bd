<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\User;
use App\Notifications\SecurityAlert;
use App\Notifications\VerifyEmailNotification;
use App\Support\AccountRemoval;
use App\Support\AdminAudit;
use App\Support\EmailChange;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserAdminController extends Controller
{
    /** The wait before an admin can send the same person another verification email. */
    private const RESEND_MINUTES = 5;

    public function index(Request $request)
    {
        $users = User::query()
            ->with('workspaces')
            ->when($request->string('q')->trim()->value(), function ($query, string $q) {
                $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
            })
            ->where(fn ($q) => $q->whereNull('disabled_reason')->orWhere('disabled_reason', '!=', AccountRemoval::REASON))
            ->when($request->boolean('admin'), fn ($q) => $q->where('is_admin', true))
            ->when($request->boolean('disabled'), fn ($q) => $q->whereNotNull('disabled_at'))
            ->latest('id')
            ->paginate(25);

        return AdminUserResource::collection($users);
    }

    public function show(User $user)
    {
        return new AdminUserResource($user->load('workspaces'));
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->fill(['name' => $data['name'] ?? $user->name]);
        $changed = array_keys($user->getDirty());
        $user->save();
        if (isset($data['email']) && strcasecmp($data['email'], $user->email) !== 0) {
            EmailChange::apply($user, $data['email']);
            $changed[] = 'email';
        }
        if ($changed) {
            $this->audit('user.updated', $user, ['fields' => $changed]);
        }

        return new AdminUserResource($user->load('workspaces'));
    }

    public function setAdmin(Request $request, User $user)
    {
        $data = $request->validate(['is_admin' => ['required', 'boolean']]);
        $grant = (bool) $data['is_admin'];

        if (! $grant && $user->is_admin && User::where('is_admin', true)->count() <= 1) {
            throw ValidationException::withMessages(['is_admin' => 'The platform needs at least one admin.']);
        }
        if ($grant !== (bool) $user->is_admin) {
            $user->forceFill(['is_admin' => $grant])->save();
            AdminAudit::record($grant ? 'user.admin_granted' : 'user.admin_revoked', $user);
        }

        return new AdminUserResource($user->load('workspaces'));
    }

    public function resetTwoFactor(User $user)
    {
        $hadTwoFactor = $user->two_factor_secret !== null;
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        $this->audit('user.2fa_reset', $user);
        if ($hadTwoFactor) {
            $user->notify(new SecurityAlert('two_factor_disabled'));
        }

        return new AdminUserResource($user->load('workspaces'));
    }

    public function disable(Request $request, User $user)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'You cannot disable your own account.']);
        }

        DB::transaction(function () use ($user, $data) {
            $user->forceFill([
                'disabled_at' => now(),
                'disabled_reason' => $data['reason'],
                'remember_token' => Str::random(60),
            ])->save();
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });
        $this->audit('user.disabled', $user, ['reason' => $data['reason']]);

        return new AdminUserResource($user->load('workspaces'));
    }

    public function enable(User $user)
    {
        $user->forceFill(['disabled_at' => null, 'disabled_reason' => null])->save();
        $this->audit('user.enabled', $user);

        return new AdminUserResource($user->load('workspaces'));
    }

    public function sendPasswordReset(User $user)
    {
        $status = Password::broker()->sendResetLink(['email' => $user->email]);
        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }
        $this->audit('user.password_reset_sent', $user);

        return response()->json(['message' => 'Password reset email sent.']);
    }

    /**
     * Sends the verification email now, even while a plan sign-up's email is held for payment. One person gets
     * at most one every five minutes: a burst of identical emails makes mail providers file them as spam.
     */
    public function resendVerification(User $user)
    {
        if ($user->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['email' => 'This email is already verified.']);
        }
        $limit = "admin-verification-email:{$user->id}";
        if (RateLimiter::tooManyAttempts($limit, 1)) {
            $wait = max(1, (int) ceil(RateLimiter::availableIn($limit) / 60));
            $ago = self::RESEND_MINUTES - $wait;
            throw ValidationException::withMessages(['email' => 'A verification email went to this address '
                .($ago < 1 ? 'less than a minute' : Str::plural('minute', $ago, prependCount: true)).' ago. You can send another in '
                .Str::plural('minute', $wait, prependCount: true).'.']);
        }
        RateLimiter::hit($limit, self::RESEND_MINUTES * 60);
        $user->notify(new VerifyEmailNotification);
        $this->audit('user.verification_sent', $user);

        return response()->json(['message' => 'Verification email sent.']);
    }

    public function verify(User $user)
    {
        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
            $this->audit('user.email_verified', $user);
        }

        return new AdminUserResource($user->load('workspaces'));
    }

    /**
     * Account actions stay off every workspace's log (members would see them, a disable reason included).
     * The admin customer page finds them by subject instead (CustomerAdminController::activity).
     */
    private function audit(string $action, User $user, array $props = []): void
    {
        AdminAudit::record($action, $user, null, $props);
    }
}

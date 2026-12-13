<?php

namespace App\Http\Controllers\Admin;

use App\Notifications\SecurityAlert;
use App\Support\EmailChange;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\User;
use App\Support\AdminAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserAdminController extends Controller
{
    public function index(Request $request)
    {
        $users = User::query()
            ->with('workspaces')
            ->when($request->string('q')->trim()->value(), function ($query, string $q) {
                $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
            })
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
            AdminAudit::record('user.updated', $user, null, ['fields' => $changed]);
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
        AdminAudit::record('user.2fa_reset', $user);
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
        AdminAudit::record('user.disabled', $user, null, ['reason' => $data['reason']]);

        return new AdminUserResource($user->load('workspaces'));
    }

    public function enable(User $user)
    {
        $user->forceFill(['disabled_at' => null, 'disabled_reason' => null])->save();
        AdminAudit::record('user.enabled', $user);

        return new AdminUserResource($user->load('workspaces'));
    }

    public function sendPasswordReset(User $user)
    {
        $status = Password::broker()->sendResetLink(['email' => $user->email]);
        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }
        AdminAudit::record('user.password_reset_sent', $user);

        return response()->json(['message' => 'Password reset email sent.']);
    }
}

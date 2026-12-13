<?php

namespace App\Http\Controllers\Api;

use Illuminate\Auth\Events\Verified;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\InvitationResource;
use App\Http\Resources\WorkspaceResource;
use App\Models\AuditLog;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InvitationController extends Controller
{
    public function index(Workspace $workspace)
    {
        $this->authorize('manageMembers', $workspace);

        return InvitationResource::collection(
            $workspace->invitations()->with(['workspace', 'inviter'])
                ->whereNull('accepted_at')->where('expires_at', '>', now())->latest()->get()
        );
    }

    public function store(Request $request, Workspace $workspace)
    {
        $this->authorize('manageMembers', $workspace);
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'role' => ['required', Rule::in(WorkspaceRole::assignable())],
        ]);
        $email = strtolower($data['email']);

        if ($workspace->members()->where('email', $email)->exists()) {
            return response()->json(['message' => 'That person is already a member.', 'errors' => ['email' => ['Already a member.']]], 422);
        }

        // Re-inviting replaces any pending invitation for the same address.
        $workspace->invitations()->where('email', $email)->whereNull('accepted_at')->delete();

        $token = Str::random(48);
        $invitation = $workspace->invitations()->create([
            'email' => $email,
            'role' => $data['role'],
            'token_hash' => hash('sha256', $token),
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(config('platform.invitation_ttl_days')),
        ]);

        Notification::route('mail', $email)->notify(new WorkspaceInvitationNotification($invitation, $token));
        AuditLog::record('member.invited', $invitation, $workspace, ['email' => $email, 'role' => $data['role']]);

        return (new InvitationResource($invitation->load(['workspace', 'inviter'])))->response()->setStatusCode(201);
    }

    public function destroy(WorkspaceInvitation $invitation)
    {
        $this->authorize('manageMembers', $invitation->workspace);
        AuditLog::record('member.invitation_revoked', $invitation, $invitation->workspace, ['email' => $invitation->email]);
        $invitation->delete();

        return response()->noContent();
    }

    /** Public preview so the invitee sees which workspace before signing up or in. */
    public function preview(string $token)
    {
        $invitation = WorkspaceInvitation::findByToken($token);
        abort_unless($invitation && $invitation->isPending(), 404, 'This invitation is invalid or has expired.');

        return new InvitationResource($invitation->load(['workspace', 'inviter']));
    }

    public function accept(Request $request, string $token)
    {
        $invitation = WorkspaceInvitation::findByToken($token);
        abort_unless($invitation && $invitation->isPending(), 404, 'This invitation is invalid or has expired.');

        $user = $request->user();
        abort_unless(strcasecmp($user->email, $invitation->email) === 0, 403,
            "This invitation was sent to {$invitation->email}. Sign in with that address to accept it.");

        // The invitation went to this address, so accepting it proves the address.
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        $workspace = $invitation->workspace;
        $workspace->addMember($user, WorkspaceRole::from($invitation->role));
        $invitation->forceFill(['accepted_at' => now()])->save();
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        AuditLog::record('member.joined', $user, $workspace, ['role' => $invitation->role]);

        return new WorkspaceResource($workspace);
    }
}

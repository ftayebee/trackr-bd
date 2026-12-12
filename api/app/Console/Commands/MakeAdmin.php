<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;

/**
 * Makes a platform admin from the command line: creates the account (with its own workspace)
 * if it does not exist, sets is_admin, and asks for the password with hidden input, so the
 * password never appears in the shell history or process list.
 */
#[Signature('admin:make {email : The admin\'s email address} {--name= : Display name for a new account}')]
#[Description('Create or promote a platform admin and set their password (asked for, hidden)')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (Validator::make(['email' => $email], ['email' => ['required', 'email:rfc', 'max:255']])->fails()) {
            $this->components->error('That is not a valid email address.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();
        $password = password(label: "Password for {$email}", required: true, hint: 'At least 8 characters. Nothing is shown while you type.');
        $again = password(label: 'Type it again', required: true);
        if ($password !== $again) {
            $this->components->error('The two passwords do not match. Nothing was changed.');

            return self::FAILURE;
        }
        $check = Validator::make(['password' => $password], ['password' => [Password::default()]]);
        if ($check->fails()) {
            $this->components->error($check->errors()->first('password'));

            return self::FAILURE;
        }

        DB::transaction(function () use (&$user, $email, $password) {
            $isNew = ! $user;
            $user ??= new User(['email' => $email, 'name' => $this->option('name') ?: strtok($email, '@')]);
            $user->forceFill([
                'password' => Hash::make($password),
                'is_admin' => true,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            if ($isNew) {
                $workspace = Workspace::createFor($user, trim(strtok($user->name, ' '))."'s workspace");
                AuditLog::create([
                    'workspace_id' => $workspace->id, 'actor_id' => $user->id, 'action' => 'workspace.created',
                    'subject_type' => $workspace->getMorphClass(), 'subject_id' => $workspace->id, 'created_at' => now(),
                ]);
            }
            AuditLog::create([
                'workspace_id' => null, 'actor_id' => null, 'action' => 'user.admin_granted',
                'subject_type' => $user->getMorphClass(), 'subject_id' => (string) $user->id,
                'properties' => ['via' => 'console'], 'created_at' => now(),
            ]);
        });

        $this->components->info("{$email} is a platform admin. Sign in at /login, then set up two-factor auth to open /admin.");

        return self::SUCCESS;
    }
}

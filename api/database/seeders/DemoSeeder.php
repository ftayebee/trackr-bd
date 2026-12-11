<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;

/** Local-only demo admin. Credentials are documented in api/README.md. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@trackr.test'],
            ['name' => 'Demo Admin', 'password' => 'password'],
        );
        $admin->forceFill(['is_admin' => true])->save();

        if (! $admin->workspaces()->exists()) {
            Workspace::createFor($admin, 'Demo workspace');
        }
    }
}

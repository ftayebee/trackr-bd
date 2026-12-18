<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Custom plans. plan_workspace: a hidden plan an admin offers to chosen customers, who then see and buy it in
     * their own plan picker (nobody else can). plan_requests: the pricing page's "custom plan" form, the admin's inbox.
     */
    public function up(): void
    {
        Schema::create('plan_workspace', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['plan_id', 'workspace_id']);
        });

        Schema::create('plan_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190);
            $table->string('phone', 32)->nullable();
            $table->string('company', 160)->nullable();
            $table->string('website', 255)->nullable();
            $table->unsignedBigInteger('monthly_requests')->nullable();
            $table->unsignedInteger('domains')->nullable();
            $table->text('message');
            // new → contacted → won (on a plan) or closed.
            $table->string('status', 16)->default('new')->index();
            $table->text('admin_note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });

        // Channels that already hear about sign-ups hear about plan requests too.
        $channels = DB::table('notification_routes')->where('event', 'customer.signed_up')->pluck('channel_id');
        foreach ($channels as $id) {
            DB::table('notification_routes')->insertOrIgnore(['channel_id' => $id, 'event' => 'plan.requested']);
        }
    }

    public function down(): void
    {
        DB::table('notification_routes')->where('event', 'plan.requested')->delete();
        Schema::dropIfExists('plan_requests');
        Schema::dropIfExists('plan_workspace');
    }
};

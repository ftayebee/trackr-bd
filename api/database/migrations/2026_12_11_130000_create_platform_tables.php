<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('password');
            $table->uuid('current_workspace_id')->nullable()->after('is_admin');
        });

        Schema::create('workspaces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->foreignId('owner_id')->constrained('users');
            $table->string('region_scope', 16)->default('global');
            $table->string('billing_country', 2)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('workspace_user', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
        });

        Schema::create('workspace_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 16);
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->constrained('users');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'email']);
        });

        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name');
            $table->string('location');
            $table->string('ingress_host');
            $table->string('ipv4', 45)->nullable();
            $table->string('ipv6', 45)->nullable();
            $table->string('provider')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->unsignedBigInteger('request_limit');
            $table->unsignedSmallInteger('domain_limit');
            $table->unsignedSmallInteger('log_retention_days')->default(0);
            $table->unsignedTinyInteger('replicas')->default(1);
            $table->unsignedInteger('price_monthly_cents')->nullable();
            $table->unsignedInteger('price_annual_cents')->nullable();
            $table->json('features')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('public')->default(true);
            $table->timestamps();
        });

        Schema::create('containers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('public_id', 8)->unique();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('region_id')->constrained();
            $table->foreignId('plan_id')->constrained();
            $table->string('name');
            $table->text('gtm_config')->nullable();          // encrypted
            $table->string('gtm_container_id', 32)->nullable(); // GTM-XXXXXXX, decoded from config
            $table->string('status', 24)->default('awaiting_config');
            $table->string('status_reason')->nullable();
            $table->string('limit_state', 16)->default('ok');
            $table->string('api_key_hash', 64)->nullable();
            $table->string('api_key_hint', 8)->nullable();
            $table->timestamp('provisioned_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['workspace_id', 'status']);
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('container_id')->constrained()->cascadeOnDelete();
            $table->string('host')->unique();
            $table->string('kind', 16)->default('custom');      // builtin | custom
            $table->string('record_type', 8)->default('cname');  // cname | a
            $table->string('expected_target');
            $table->string('cdn_mode', 16)->default('none');
            $table->string('status', 24)->default('pending_dns');
            $table->string('status_reason', 500)->nullable();
            $table->json('observed')->nullable();
            $table->unsignedInteger('check_attempts')->default(0);
            $table->timestamp('checks_started_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable()->index();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('cert_expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('domain_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('domain_id')->constrained()->cascadeOnDelete();
            $table->string('resolver', 32);
            $table->string('rrtype', 8);
            $table->json('answer')->nullable();
            $table->boolean('ok');
            $table->string('error', 500)->nullable();
            $table->timestamp('checked_at')->index();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 64);
            $table->string('subject_type')->nullable();
            $table->string('subject_id', 36)->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('domain_checks');
        Schema::dropIfExists('domains');
        Schema::dropIfExists('containers');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('regions');
        Schema::dropIfExists('workspace_invitations');
        Schema::dropIfExists('workspace_user');
        Schema::dropIfExists('workspaces');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_admin', 'current_workspace_id']));
    }
};

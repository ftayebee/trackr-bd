<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('billing_country');
            $table->string('suspended_reason')->nullable()->after('suspended_at');
        });
        Schema::table('containers', function (Blueprint $table) {
            $table->string('status_before_suspend', 24)->nullable()->after('status_reason');
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn(['suspended_at', 'suspended_reason']));
        Schema::table('containers', fn (Blueprint $table) => $table->dropColumn('status_before_suspend'));
    }
};

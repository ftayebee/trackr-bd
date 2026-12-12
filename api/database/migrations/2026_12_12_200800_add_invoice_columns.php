<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cashier's transactions are per billable (billing email). Invoices are shown per workspace, so each
 * transaction also records the workspace (and container) it was verified to belong to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('container_id')->nullable()->index();
            $table->string('kind', 16)->nullable(); // one_off | container_plan for admin-made invoices
            $table->string('checkout_url', 500)->nullable();
            $table->string('refund_status', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workspace_id');
            $table->dropIndex(['container_id']);
            $table->dropColumn(['container_id', 'kind', 'checkout_url', 'refund_status']);
        });
    }
};

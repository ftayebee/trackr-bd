<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            // The setup checklist's manual ticks (server_url, meta, test): {"step": bool}.
            $table->json('setup_progress')->nullable()->after('first_request_at');
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropColumn('setup_progress');
        });
    }
};

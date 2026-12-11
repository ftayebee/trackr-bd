<?php

use App\Services\DomainRebaser;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            // Where the runtime is reachable: {"port": 49153, "image": "…@sha256:…"}.
            $table->json('runtime')->nullable()->after('provisioned_at');
        });

        // Region ingress hosts and built-in hosts follow TRACKING_BASE_DOMAIN.
        app(DomainRebaser::class)->rebase();
    }

    public function down(): void
    {
        Schema::table('containers', fn (Blueprint $table) => $table->dropColumn('runtime'));
    }
};

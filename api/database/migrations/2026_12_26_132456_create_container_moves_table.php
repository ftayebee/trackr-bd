<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Region changes of a container. A container's open move is its latest one with closed_at null.
 * A domain points at the move whose DNS change it is waiting for, until it is active again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('container_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('container_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_region_id')->constrained('regions');
            $table->foreignId('to_region_id')->constrained('regions');
            $table->string('status', 24)->default('queued');
            $table->string('error', 500)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['container_id', 'closed_at']);
        });

        Schema::table('domains', function (Blueprint $table) {
            $table->foreignId('container_move_id')->nullable()->after('container_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropConstrainedForeignId('container_move_id');
        });
        Schema::dropIfExists('container_moves');
    }
};

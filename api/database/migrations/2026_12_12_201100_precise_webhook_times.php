<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Microseconds: Paddle often sends several events for one subscription within a second.
    public function up(): void
    {
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dateTime('last_event_at', 6)->nullable()->change());
        Schema::table('webhook_events', fn (Blueprint $table) => $table->dateTime('occurred_at', 6)->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $table) => $table->timestamp('last_event_at')->nullable()->change());
        Schema::table('webhook_events', fn (Blueprint $table) => $table->timestamp('occurred_at')->nullable()->change());
    }
};

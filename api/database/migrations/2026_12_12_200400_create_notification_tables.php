<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_channels', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16);
            $table->string('name', 80);
            $table->text('config');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
        Schema::create('notification_routes', function (Blueprint $table) {
            $table->foreignId('channel_id')->constrained('notification_channels')->cascadeOnDelete();
            $table->string('event', 64);
            $table->primary(['channel_id', 'event']);
        });
        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained('notification_channels')->cascadeOnDelete();
            $table->string('event', 64);
            $table->json('payload');
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('error', 500)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notification_routes');
        Schema::dropIfExists('notification_channels');
    }
};

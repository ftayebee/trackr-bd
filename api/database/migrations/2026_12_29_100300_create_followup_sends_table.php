<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The log of follow-up emails and SMS. A row is claimed before sending and the unique index refuses a second
 * one, so the same message about the same thing can never reach a user twice on one channel. Test-mode sends
 * are kept apart, so trying a message out does not use up the real one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('followup_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('scope', 80)->default('');
            $table->string('channel', 8);
            $table->boolean('test')->default(false);
            $table->timestamp('sent_at');
            $table->unique(['user_id', 'key', 'scope', 'channel', 'test']);
            $table->index('sent_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('followup_sends');
    }
};

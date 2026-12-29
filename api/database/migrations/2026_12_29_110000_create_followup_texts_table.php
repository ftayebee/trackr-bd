<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-up texts changed in the admin panel. A row holds one part (subject, lines, sms, ...) of one message
 * in one language; a part without a row uses the default from lang/{locale}/followups.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('followup_texts', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40);
            $table->string('locale', 5);
            $table->string('part', 20);
            $table->text('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['key', 'locale', 'part']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('followup_texts');
    }
};

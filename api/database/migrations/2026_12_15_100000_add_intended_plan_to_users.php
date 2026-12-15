<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The paid plan a customer picked on the pricing table before signing up: {plan, interval, currency}. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('intended_plan')->nullable()->after('welcomed_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('intended_plan');
        });
    }
};

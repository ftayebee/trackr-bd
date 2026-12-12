<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Records served by the `local` DNS driver: a stand-in for customers' DNS on dev machines. */
    public function up(): void
    {
        Schema::create('local_dns_records', function (Blueprint $table) {
            $table->id();
            $table->string('host');
            $table->string('type', 8); // A | AAAA | CNAME | CAA
            $table->string('value');
            $table->timestamps();
            $table->index(['host', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_dns_records');
    }
};

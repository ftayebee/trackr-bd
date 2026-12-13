<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regions get a display order (Global first), and a default region still at the old
 * default (Europe) moves to Global. An admin's deliberate choice of another region stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('regions', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort')->default(100)->after('code');
        });

        $this->moveDefaultRegion();
    }

    public function down(): void
    {
        Schema::table('regions', function (Blueprint $table) {
            $table->dropColumn('sort');
        });
    }

    public function moveDefaultRegion(): void
    {
        $changed = DB::table('settings')->where('key', 'defaults.region')->where('value', json_encode('eu'))
            ->update(['value' => json_encode('global'), 'updated_at' => now()]);
        if ($changed) {
            Cache::forget('settings:all');
        }
    }
};

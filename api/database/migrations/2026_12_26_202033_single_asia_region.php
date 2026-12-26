<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * One region for new containers: Global is renamed Asia, and the three old regions are retired. Their rows,
 * hosts and containers stay; their location becomes Asia, where every region's server is. A stored default region that is now retired moves to Asia, as nothing new may
 * open there. A region the catalog seeder has not added yet is skipped; the seeder adds it in this state.
 */
return new class extends Migration
{
    /** The retired regions and the locations they had. */
    private const RETIRED = ['eu' => 'Falkenstein, DE', 'usw' => 'Hillsboro, OR', 'use' => 'Ashburn, VA'];

    public function up(): void
    {
        DB::table('regions')->where('code', 'global')->update(['name' => 'Asia', 'location' => 'Asia', 'updated_at' => now()]);
        DB::table('regions')->whereIn('code', array_keys(self::RETIRED))->update(['location' => 'Asia', 'active' => false, 'updated_at' => now()]);

        $changed = DB::table('settings')->where('key', 'defaults.region')
            ->whereIn('value', array_map(json_encode(...), array_keys(self::RETIRED)))
            ->update(['value' => json_encode('global'), 'updated_at' => now()]);
        if ($changed) {
            Cache::forget('settings:all');
        }
    }

    /** The stored default region is not put back: which one it was is not recorded, and Global is valid too. */
    public function down(): void
    {
        DB::table('regions')->where('code', 'global')->update(['name' => 'Global', 'location' => 'Worldwide', 'updated_at' => now()]);
        foreach (self::RETIRED as $code => $location) {
            DB::table('regions')->where('code', $code)->update(['location' => $location, 'active' => true, 'updated_at' => now()]);
        }
    }
};

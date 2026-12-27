<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every container of a retired region becomes a container of the one region on offer, with nothing a customer
 * set up changing: it keeps the addresses of the region it was opened in (address_region_id), so its built-in
 * host, its preview host and its domains' DNS records stay as they are. All regions run on the same server.
 * Nothing moves while more than one region is on offer: which one would be a guess.
 */
return new class extends Migration
{
    public function up(): void
    {
        $active = DB::table('regions')->where('active', true)->pluck('id');
        if ($active->count() !== 1) {
            return;
        }

        DB::table('containers')->whereNull('address_region_id')
            ->whereIn('region_id', DB::table('regions')->where('active', false)->select('id'))
            ->update(['address_region_id' => DB::raw('region_id'), 'region_id' => $active->first(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('containers')->whereNotNull('address_region_id')
            ->update(['region_id' => DB::raw('address_region_id'), 'address_region_id' => null, 'updated_at' => now()]);
    }
};

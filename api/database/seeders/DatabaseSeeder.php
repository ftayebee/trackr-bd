<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Region;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([CatalogSeeder::class]);

        if (app()->isLocal()) {
            $this->call([DemoSeeder::class]);
        }
    }
}

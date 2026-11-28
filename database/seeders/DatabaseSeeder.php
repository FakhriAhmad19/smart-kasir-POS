<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(array_values(array_filter([
            RolePermissionSeeder::class,
            UserSeeder::class,
            // Sample menu & products are demo data; a live store enters its own.
            // Must run before ModifierSeeder, which attaches modifiers by SKU.
            app()->isProduction() ? null : ProductCategorySeeder::class,
            ModifierSeeder::class,
            CafeTableSeeder::class,
            SettingSeeder::class,
        ])));
    }
}

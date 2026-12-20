<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The 2026_07_07_121000 migration seeded a "Shop by Category" (cuisine_grid)
     * home_sections row for the grocery service. It renders alongside the
     * built-in "categories" section (same title, same underlying category
     * list), producing two identical "Shop by Category" blocks on the v1
     * storefront home page. Deactivating (not deleting) the seeded row keeps
     * it recoverable from the admin panel while removing the duplicate from
     * the live storefront.
     */
    public function up(): void
    {
        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->where('section_type', 'cuisine_grid')
            ->where('title', 'Shop by Category')
            ->update(['is_active' => false]);
    }

    public function down(): void
    {
        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->where('section_type', 'cuisine_grid')
            ->where('title', 'Shop by Category')
            ->update(['is_active' => true]);
    }
};

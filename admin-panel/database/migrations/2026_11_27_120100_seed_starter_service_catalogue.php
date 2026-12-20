<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Service Booking vertical launched with categories but an empty catalogue, so customers could browse
 * categories and book nothing. Seed a small starter catalogue (only when it is completely empty) so the flow
 * works out of the box. Prices are starting points - edit or replace them in Service Booking panel -> Services.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_categories') || ! Schema::hasTable('service_catalog_items')) {
            return;
        }
        if (DB::table('service_catalog_items')->count() > 0) {
            return;
        }

        // keyword in category name => [name, minutes, price, mrp, warranty days, inclusions, popular]
        $starter = [
            'ac' => [
                ['AC Service (Split / Window)', 60, 499, 699, 15, ['Filter & coil cleaning', 'Gas pressure check', 'Cooling test'], true],
                ['AC Gas Refill', 90, 1999, 2499, 30, ['Gas top-up', 'Leak check', 'Cooling test'], false],
            ],
            'clean' => [
                ['Full Home Deep Cleaning', 240, 2499, 3199, 7, ['Floors & walls', 'Kitchen & bathrooms', 'Dusting & sanitising'], true],
                ['Bathroom Cleaning', 60, 449, 599, 3, ['Tiles & fittings', 'Toilet & basin', 'Floor scrub'], false],
            ],
            'salon' => [
                ['Haircut & Styling', 45, 399, 549, 0, ['Consultation', 'Wash & cut', 'Styling'], true],
                ['Facial & Clean-up', 60, 699, 899, 0, ['Cleansing', 'Scrub & massage', 'Face pack'], false],
            ],
            'electric' => [
                ['Electrician Visit & Repair', 60, 249, 349, 7, ['Inspection', 'Minor repair labour', 'Safety check'], true],
                ['Fan / Light Installation', 45, 199, 299, 7, ['Installation', 'Wiring check', 'Testing'], false],
            ],
            'plumb' => [
                ['Plumber Visit & Repair', 60, 249, 349, 7, ['Inspection', 'Minor repair labour', 'Leak check'], true],
                ['Tap / Mixer Installation', 45, 199, 299, 7, ['Installation', 'Leak test'], false],
            ],
        ];

        $now = now();
        $sort = 0;
        foreach (DB::table('service_categories')->orderBy('sort_order')->orderBy('id')->get() as $cat) {
            $items = null;
            foreach ($starter as $keyword => $rows) {
                if (str_contains(strtolower((string) $cat->name), $keyword)) {
                    $items = $rows;
                    break;
                }
            }
            foreach ($items ?? [] as [$name, $mins, $price, $mrp, $warranty, $inclusions, $popular]) {
                $slug = \Illuminate\Support\Str::slug($name);
                DB::table('service_catalog_items')->insert([
                    'service_category_id' => $cat->id,
                    'name' => $name,
                    'slug' => $slug,
                    'description' => null,
                    'duration_mins' => $mins,
                    'price' => $price,
                    'mrp' => $mrp,
                    'warranty_days' => $warranty,
                    'inclusions' => json_encode($inclusions),
                    'is_popular' => $popular,
                    'is_active' => true,
                    'sort_order' => ++$sort,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Seeded rows are indistinguishable from admin-edited ones once live; leave them in place.
    }
};

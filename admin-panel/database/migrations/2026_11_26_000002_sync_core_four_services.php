<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('services')) {
            return;
        }

        $coreServices = [
            [
                'slug' => 'grocery',
                'name' => 'Quick Commerce',
                'header_label' => 'Quick',
                'tagline' => '10-15 mins',
                'header_color' => '#059669',
                'header_visible' => true,
                'sort_order' => 1,
            ],
            [
                'slug' => 'food',
                'name' => 'Food Delivery',
                'header_label' => 'Food',
                'tagline' => '20-25 mins',
                'header_color' => '#E54D32',
                'header_visible' => true,
                'sort_order' => 2,
            ],
            [
                'slug' => 'parcel',
                'name' => 'Ride & Parcel',
                'header_label' => 'Ride & Parcel',
                'tagline' => '2 min ETA',
                'header_color' => '#F59E0B',
                'header_visible' => true,
                'sort_order' => 3,
            ],
            [
                'slug' => 'services',
                'name' => 'Service Booking',
                'header_label' => 'Services',
                'tagline' => 'Verified Pros',
                'header_color' => '#6D28D9',
                'header_visible' => true,
                'sort_order' => 4,
            ],
        ];

        $coreSlugs = array_column($coreServices, 'slug');

        foreach ($coreServices as $def) {
            $existing = DB::table('services')->where('slug', $def['slug'])->first();
            $payload = [
                'name' => $def['name'],
                'header_label' => $def['header_label'],
                'tagline' => $def['tagline'],
                'header_color' => $def['header_color'],
                'header_visible' => $def['header_visible'],
                'sort_order' => $def['sort_order'],
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('services')->where('id', $existing->id)->update($payload);
            } else {
                $payload['slug'] = $def['slug'];
                $payload['is_active'] = true;
                $payload['created_at'] = now();
                DB::table('services')->insert($payload);
            }
        }

        // Disable any non-core legacy services so only the 4 core services appear
        DB::table('services')
            ->whereNotIn('slug', $coreSlugs)
            ->update([
                'is_active' => false,
                'header_visible' => false,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Keep core services intact on rollback.
    }
};

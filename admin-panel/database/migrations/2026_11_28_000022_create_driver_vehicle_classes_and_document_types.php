<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 2 of the driver vehicle plan: what each kind of vehicle may do (delivery, which ride tiers, which parcel types) and
 * which documents it needs, plus the parcel type settings that make Porter-style pricing work (weight range, extra-weight rate,
 * waiting and loading charges).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('parcel_vehicle_types', function (Blueprint $table) {
            foreach ([
                'min_weight_kg' => fn () => $table->decimal('min_weight_kg', 8, 2)->default(0),
                'max_length_cm' => fn () => $table->decimal('max_length_cm', 8, 2)->nullable(),
                'max_width_cm' => fn () => $table->decimal('max_width_cm', 8, 2)->nullable(),
                'max_height_cm' => fn () => $table->decimal('max_height_cm', 8, 2)->nullable(),
                'extra_weight_rate' => fn () => $table->decimal('extra_weight_rate', 8, 2)->nullable(),   // per kg above the declared weight; empty = the global rate
                'weight_tolerance_percent' => fn () => $table->decimal('weight_tolerance_percent', 5, 2)->default(0),
                'free_waiting_minutes' => fn () => $table->unsignedSmallInteger('free_waiting_minutes')->default(0),
                'waiting_charge_per_min' => fn () => $table->decimal('waiting_charge_per_min', 8, 2)->default(0),
                'loading_help_available' => fn () => $table->boolean('loading_help_available')->default(false),
                'loading_help_charge' => fn () => $table->decimal('loading_help_charge', 8, 2)->default(0),
            ] as $column => $add) {
                if (! Schema::hasColumn('parcel_vehicle_types', $column)) {
                    $add();
                }
            }
        });

        Schema::create('driver_document_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('help', 255)->nullable();       // what the driver is asked for, e.g. "Front and back of your licence"
            $table->boolean('has_number')->default(false);  // the driver also types the document number
            $table->boolean('needs_expiry')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('driver_vehicle_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('image', 255)->nullable();
            $table->boolean('allows_delivery')->default(false);   // food and grocery orders
            $table->json('ride_vehicle_type_ids')->nullable();     // ride tiers this vehicle may take
            $table->json('parcel_vehicle_type_ids')->nullable();   // parcel types this vehicle may carry
            $table->json('document_type_ids')->nullable();         // documents the driver must upload
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        $docs = [
            ['Driving licence', 'driving-licence', 'Front of your driving licence', true, true],
            ['Registration certificate (RC)', 'rc', 'Registration certificate of the vehicle', true, true],
            ['Insurance', 'insurance', 'Current insurance paper', true, true],
            ['Commercial permit', 'commercial-permit', 'Permit to carry passengers or goods for hire', true, true],
            ['Fitness certificate', 'fitness-certificate', 'Fitness certificate of the vehicle', false, true],
            ['ID proof', 'id-proof', 'Aadhaar, voter ID or passport', true, false],
            ['Vehicle photo', 'vehicle-photo', 'A clear photo of the vehicle with its number plate', false, false],
        ];
        foreach ($docs as $i => [$name, $slug, $help, $number, $expiry]) {
            DB::table('driver_document_types')->insertOrIgnore(['name' => $name, 'slug' => $slug, 'help' => $help, 'has_number' => $number, 'needs_expiry' => $expiry, 'sort_order' => $i, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        $doc = fn (array $slugs) => DB::table('driver_document_types')->whereIn('slug', $slugs)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ride = fn (array $names) => DB::table('ride_vehicle_types')->whereIn(DB::raw('lower(name)'), array_map('strtolower', $names))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $parcel = fn (array $names) => DB::table('parcel_vehicle_types')->whereIn(DB::raw('lower(name)'), array_map('strtolower', $names))->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Starting classes; admin edits them in the panel. Ride and parcel types are matched by name when they exist.
        $classes = [
            ['Bicycle', 'bicycle', true, [], [], ['id-proof', 'vehicle-photo']],
            ['Motorbike / Scooter', 'motorbike-scooter', true, $ride(['Bike', 'Moto', 'Bike Taxi']), $parcel(['2 Wheeler']), ['driving-licence', 'rc', 'insurance', 'vehicle-photo']],
            ['Auto', 'auto', false, $ride(['Auto', 'Auto Rickshaw']), $parcel(['3 Wheeler']), ['driving-licence', 'rc', 'insurance', 'commercial-permit', 'fitness-certificate']],
            ['Cab', 'cab', false, $ride(['Cab', 'Cab Economy', 'Cab Premium', 'Cab XL']), [], ['driving-licence', 'rc', 'insurance', 'commercial-permit', 'fitness-certificate']],
            ['Mini Truck', 'mini-truck', false, [], $parcel(['Mini Truck', 'Pickup Truck', 'Large Tempo']), ['driving-licence', 'rc', 'insurance', 'commercial-permit', 'fitness-certificate']],
        ];
        foreach ($classes as $i => [$name, $slug, $delivery, $rides, $parcels, $docSlugs]) {
            DB::table('driver_vehicle_classes')->insertOrIgnore([
                'name' => $name, 'slug' => $slug, 'allows_delivery' => $delivery, 'ride_vehicle_type_ids' => json_encode($rides), 'parcel_vehicle_type_ids' => json_encode($parcels),
                'document_type_ids' => json_encode($doc($docSlugs)), 'sort_order' => $i, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_vehicle_classes');
        Schema::dropIfExists('driver_document_types');
        Schema::table('parcel_vehicle_types', function (Blueprint $table) {
            foreach (['min_weight_kg', 'max_length_cm', 'max_width_cm', 'max_height_cm', 'extra_weight_rate', 'weight_tolerance_percent', 'free_waiting_minutes', 'waiting_charge_per_min', 'loading_help_available', 'loading_help_charge'] as $c) {
                if (Schema::hasColumn('parcel_vehicle_types', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};

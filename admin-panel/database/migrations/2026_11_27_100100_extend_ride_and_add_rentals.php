<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ride_rental_packages')) {
            Schema::create('ride_rental_packages', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->unsignedSmallInteger('hours');
                $table->unsignedSmallInteger('km_included');
                $table->decimal('price', 10, 2);
                $table->decimal('extra_km_fare', 10, 2)->default(12);
                $table->decimal('extra_hour_fare', 10, 2)->default(150);
                $table->unsignedBigInteger('ride_vehicle_type_id')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::table('ride_vehicle_types', function (Blueprint $table) {
            if (! Schema::hasColumn('ride_vehicle_types', 'icon')) {
                $table->string('icon')->nullable();
            }
            if (! Schema::hasColumn('ride_vehicle_types', 'eta_mins')) {
                $table->unsignedSmallInteger('eta_mins')->default(5);
            }
            if (! Schema::hasColumn('ride_vehicle_types', 'surge_multiplier')) {
                $table->decimal('surge_multiplier', 4, 2)->default(1);
            }
        });

        Schema::table('ride_bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('ride_bookings', 'ride_number')) {
                $table->string('ride_number', 30)->nullable()->unique();
            }
            if (! Schema::hasColumn('ride_bookings', 'start_pin')) {
                $table->string('start_pin', 6)->nullable();
            }
            if (! Schema::hasColumn('ride_bookings', 'booking_type')) {
                $table->string('booking_type', 12)->default('ride')->index();
            }
            if (! Schema::hasColumn('ride_bookings', 'ride_rental_package_id')) {
                $table->unsignedBigInteger('ride_rental_package_id')->nullable();
            }
            if (! Schema::hasColumn('ride_bookings', 'surge_multiplier')) {
                $table->decimal('surge_multiplier', 4, 2)->default(1);
            }
            if (! Schema::hasColumn('ride_bookings', 'cancel_reason')) {
                $table->string('cancel_reason')->nullable();
            }
        });

        // Back-fill ride numbers/pins for pre-existing rides.
        DB::table('ride_bookings')->whereNull('ride_number')->orderBy('id')->each(function ($r) {
            DB::table('ride_bookings')->where('id', $r->id)->update([
                'ride_number' => 'RD' . str_pad((string) $r->id, 8, '0', STR_PAD_LEFT),
                'start_pin' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            ]);
        });

        $now = now();
        if (DB::table('ride_vehicle_types')->count() === 0) {
            foreach ([
                ['Bike', 'bike', 20, 8, 1, 25, 1, 3, 'two_wheeler'],
                ['Auto', 'auto', 30, 12, 1.5, 35, 3, 5, 'electric_rickshaw'],
                ['Cab Mini', 'cab-mini', 50, 14, 1.5, 60, 4, 6, 'directions_car'],
                ['Cab Prime', 'cab-prime', 70, 18, 2, 90, 4, 8, 'local_taxi'],
            ] as $i => [$name, $slug, $base, $km, $min, $minFare, $cap, $eta, $icon]) {
                DB::table('ride_vehicle_types')->insert([
                    'name' => $name, 'slug' => $slug, 'base_fare' => $base, 'per_km_fare' => $km,
                    'per_minute_fare' => $min, 'minimum_fare' => $minFare, 'capacity' => $cap,
                    'eta_mins' => $eta, 'icon' => $icon, 'sort_order' => $i + 1, 'is_active' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        if (DB::table('ride_rental_packages')->count() === 0) {
            foreach ([[2, 20, 399], [4, 40, 699], [8, 80, 1199]] as $i => [$h, $km, $price]) {
                DB::table('ride_rental_packages')->insert([
                    'name' => "{$h} hr / {$km} km", 'hours' => $h, 'km_included' => $km, 'price' => $price,
                    'extra_km_fare' => 12, 'extra_hour_fare' => 150, 'sort_order' => $i + 1,
                    'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_rental_packages');
    }
};

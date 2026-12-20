<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        DB::table('services')->insertOrIgnore([
            ['name' => 'Food Delivery', 'slug' => 'food', 'is_active' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Grocery', 'slug' => 'grocery', 'is_active' => true, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Parcel Delivery', 'slug' => 'parcel', 'is_active' => true, 'sort_order' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::table('restaurants', function (Blueprint $table) {
            if (! Schema::hasColumn('restaurants', 'service_type')) {
                $table->string('service_type', 32)->default('food')->after('restaurant_type')->index();
            }
            if (! Schema::hasColumn('restaurants', 'store_type')) {
                $table->string('store_type', 64)->nullable()->after('service_type')->index();
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'service_type')) {
                $table->string('service_type', 32)->default('food')->after('order_number')->index();
            }
        });

        $this->makeOrderRestaurantNullable();

        Schema::create('parcel_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->string('package_type', 64)->default('Box');
            $table->decimal('weight_kg', 8, 2)->default(0);
            $table->decimal('length_cm', 8, 2)->nullable();
            $table->decimal('width_cm', 8, 2)->nullable();
            $table->decimal('height_cm', 8, 2)->nullable();
            $table->string('content', 255)->nullable();
            $table->boolean('is_fragile')->default(false);
            $table->boolean('insurance_requested')->default(false);
            $table->string('delivery_option', 64)->default('standard');
            $table->json('pickup_address');
            $table->json('drop_address');
            $table->string('sender_name')->nullable();
            $table->string('sender_phone')->nullable();
            $table->string('receiver_name')->nullable();
            $table->string('receiver_phone')->nullable();
            $table->string('pickup_otp', 8)->nullable();
            $table->string('delivery_otp', 8)->nullable();
            $table->timestamp('pickup_verified_at')->nullable();
            $table->timestamp('delivery_verified_at')->nullable();
            $table->json('pricing_breakdown')->nullable();
            $table->timestamps();

            $table->index(['delivery_option', 'is_fragile']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcel_orders');

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'service_type')) {
                $table->dropColumn('service_type');
            }
        });

        Schema::table('restaurants', function (Blueprint $table) {
            if (Schema::hasColumn('restaurants', 'store_type')) {
                $table->dropColumn('store_type');
            }
            if (Schema::hasColumn('restaurants', 'service_type')) {
                $table->dropColumn('service_type');
            }
        });

        Schema::dropIfExists('services');
    }

    private function makeOrderRestaurantNullable(): void
    {
        try {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropForeign(['restaurant_id']);
            });
        } catch (Throwable) {
        }

        try {
            DB::statement('ALTER TABLE orders MODIFY restaurant_id BIGINT UNSIGNED NULL');
        } catch (Throwable) {
            try {
                DB::statement('ALTER TABLE orders ALTER COLUMN restaurant_id DROP NOT NULL');
            } catch (Throwable) {
            }
        }

        try {
            Schema::table('orders', function (Blueprint $table) {
                $table->foreign('restaurant_id')->references('id')->on('restaurants')->nullOnDelete();
            });
        } catch (Throwable) {
        }
    }
};

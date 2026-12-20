<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('restaurant_delivery_settings')) {
            Schema::create('restaurant_delivery_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('restaurant_id')->unique()->constrained('restaurants')->cascadeOnDelete();
                $table->string('delivery_mode')->default('platform');
                $table->boolean('auto_driver_assignment')->default(true);
                $table->string('assignment_strategy')->default('nearest');
                $table->decimal('max_search_radius_km', 8, 2)->default(10);
                $table->unsignedSmallInteger('driver_response_timeout_seconds')->default(120);
                $table->unsignedSmallInteger('max_retry_count')->default(30);
                $table->boolean('fallback_to_platform_driver')->default(true);
                $table->boolean('allow_driver_reassignment')->default(true);
                $table->boolean('allow_manual_override')->default(true);
                $table->boolean('allow_own_driver_outside_branch')->default(false);
                $table->unsignedSmallInteger('max_concurrent_orders_per_driver')->default(1);
                $table->string('preferred_vehicle_type')->nullable();
                $table->json('business_rules')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'driver_type')) {
                $table->string('driver_type')->default('platform')->after('license_number')->index();
            }

            if (! Schema::hasColumn('users', 'driver_owner_type')) {
                $table->string('driver_owner_type')->default('platform')->after('driver_type')->index();
            }

            if (! Schema::hasColumn('users', 'owner_restaurant_id')) {
                $table->foreignId('owner_restaurant_id')->nullable()->after('driver_owner_type')->constrained('restaurants')->nullOnDelete();
            }

            if (! Schema::hasColumn('users', 'driver_status')) {
                $table->string('driver_status')->default('offline')->after('owner_restaurant_id')->index();
            }

            if (! Schema::hasColumn('users', 'driver_delivery_radius_km')) {
                $table->decimal('driver_delivery_radius_km', 8, 2)->nullable()->after('driver_status');
            }

            if (! Schema::hasColumn('users', 'working_hours')) {
                $table->json('working_hours')->nullable()->after('driver_delivery_radius_km');
            }

            if (! Schema::hasColumn('users', 'emergency_contact')) {
                $table->json('emergency_contact')->nullable()->after('working_hours');
            }

            if (! Schema::hasColumn('users', 'document_status')) {
                $table->string('document_status')->default('pending')->after('emergency_contact')->index();
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'driver_assignment_mode')) {
                $table->string('driver_assignment_mode')->nullable()->after('driver_assignment_attempts')->index();
            }

            if (! Schema::hasColumn('orders', 'assigned_driver_type')) {
                $table->string('assigned_driver_type')->nullable()->after('driver_assignment_mode')->index();
            }

            if (! Schema::hasColumn('orders', 'driver_assignment_strategy')) {
                $table->string('driver_assignment_strategy')->nullable()->after('assigned_driver_type');
            }

            if (! Schema::hasColumn('orders', 'driver_fallback_triggered_at')) {
                $table->timestamp('driver_fallback_triggered_at')->nullable()->after('driver_assignment_strategy');
            }

            if (! Schema::hasColumn('orders', 'driver_manually_assigned_by')) {
                $table->foreignId('driver_manually_assigned_by')->nullable()->after('driver_fallback_triggered_at')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'driver_manually_assigned_by')) {
                $table->dropConstrainedForeignId('driver_manually_assigned_by');
            }

            foreach ([
                'driver_assignment_mode',
                'assigned_driver_type',
                'driver_assignment_strategy',
                'driver_fallback_triggered_at',
            ] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'owner_restaurant_id')) {
                $table->dropConstrainedForeignId('owner_restaurant_id');
            }

            foreach ([
                'driver_type',
                'driver_owner_type',
                'driver_status',
                'driver_delivery_radius_km',
                'working_hours',
                'emergency_contact',
                'document_status',
            ] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::dropIfExists('restaurant_delivery_settings');
    }
};

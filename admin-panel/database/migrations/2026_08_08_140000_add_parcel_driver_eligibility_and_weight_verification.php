<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('driver_service_modes')) {
            Schema::create('driver_service_modes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
                $table->string('service_type', 40);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['driver_id', 'service_type']);
                $table->index(['service_type', 'is_active']);
            });
        }

        if (! Schema::hasTable('driver_parcel_vehicle_types')) {
            Schema::create('driver_parcel_vehicle_types', function (Blueprint $table) {
                $table->id();
                $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('parcel_vehicle_type_id')->constrained('parcel_vehicle_types')->cascadeOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['driver_id', 'parcel_vehicle_type_id'], 'driver_parcel_vehicle_unique');
                $table->index(['parcel_vehicle_type_id', 'is_active'], 'driver_parcel_vehicle_active_index');
            });
        }

        Schema::table('parcel_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('parcel_orders', 'declared_weight_kg')) {
                $table->decimal('declared_weight_kg', 8, 2)->nullable()->after('weight_kg');
            }
            if (! Schema::hasColumn('parcel_orders', 'actual_weight_kg')) {
                $table->decimal('actual_weight_kg', 8, 2)->nullable()->after('declared_weight_kg');
            }
            if (! Schema::hasColumn('parcel_orders', 'weight_verified_by')) {
                $table->foreignId('weight_verified_by')->nullable()->after('actual_weight_kg')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('parcel_orders', 'weight_verified_at')) {
                $table->timestamp('weight_verified_at')->nullable()->after('weight_verified_by');
            }
            if (! Schema::hasColumn('parcel_orders', 'weight_verification_status')) {
                $table->string('weight_verification_status', 40)->default('pending')->after('weight_verified_at');
            }
            if (! Schema::hasColumn('parcel_orders', 'weight_adjustment_amount')) {
                $table->decimal('weight_adjustment_amount', 10, 2)->default(0)->after('weight_verification_status');
            }
            if (! Schema::hasColumn('parcel_orders', 'weight_proof_image')) {
                $table->string('weight_proof_image')->nullable()->after('weight_adjustment_amount');
            }
        });

        DB::table('parcel_orders')
            ->whereNull('declared_weight_kg')
            ->update(['declared_weight_kg' => DB::raw('weight_kg')]);

        DB::table('parcel_orders')
            ->whereNull('weight_verification_status')
            ->update(['weight_verification_status' => 'pending']);

        $driverIds = DB::table('users')
            ->join('model_has_roles', 'users.id', '=', 'model_has_roles.model_id')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'delivery_partner')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->pluck('users.id');

        $now = now();
        foreach ($driverIds as $driverId) {
            foreach (['food', 'grocery'] as $serviceType) {
                DB::table('driver_service_modes')->updateOrInsert(
                    ['driver_id' => $driverId, 'service_type' => $serviceType],
                    ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }

    public function down(): void
    {
        Schema::table('parcel_orders', function (Blueprint $table) {
            foreach ([
                'weight_proof_image',
                'weight_adjustment_amount',
                'weight_verification_status',
                'weight_verified_at',
                'weight_verified_by',
                'actual_weight_kg',
                'declared_weight_kg',
            ] as $column) {
                if (Schema::hasColumn('parcel_orders', $column)) {
                    if ($column === 'weight_verified_by') {
                        $table->dropConstrainedForeignId($column);
                    } else {
                        $table->dropColumn($column);
                    }
                }
            }
        });

        Schema::dropIfExists('driver_parcel_vehicle_types');
        Schema::dropIfExists('driver_service_modes');
    }
};

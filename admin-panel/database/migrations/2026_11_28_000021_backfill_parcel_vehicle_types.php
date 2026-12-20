<?php

use App\Models\ParcelVehicleType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Parcel orders that lost their vehicle type (it was deleted) are put back on the smallest type that carries them. */
return new class extends Migration {
    public function up(): void
    {
        if (! ParcelVehicleType::query()->where('is_active', true)->exists()) {
            return;
        }

        DB::table('parcel_orders')->whereNull('parcel_vehicle_type_id')->orderBy('id')->each(function ($row) {
            $weight = (float) ($row->declared_weight_kg ?? $row->weight_kg ?? 0);
            $type = ParcelVehicleType::bestFor($weight);
            if ($type) {
                DB::table('parcel_orders')->where('id', $row->id)->update(['parcel_vehicle_type_id' => $type->id]);
            }
        });
    }

    public function down(): void
    {
        // nothing to undo: the previous value was empty
    }
};

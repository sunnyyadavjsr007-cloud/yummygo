<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('parcel_orders', function (Blueprint $table) {
            $table->string('gst_number', 20)->nullable()->after('receiver_phone');
            $table->string('coupon_code', 40)->nullable()->after('pricing_breakdown');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('parcel_orders', function (Blueprint $table) {
            $table->dropColumn(['gst_number', 'coupon_code']);
        });
    }
};

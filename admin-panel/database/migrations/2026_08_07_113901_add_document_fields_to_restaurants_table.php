<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            if (!Schema::hasColumn('restaurants', 'gst_certificate')) {
                $table->string('gst_certificate')->nullable()->after('fssai_license_number');
            }
            if (!Schema::hasColumn('restaurants', 'fssai_license_document')) {
                $table->string('fssai_license_document')->nullable()->after('gst_certificate');
            }
            if (!Schema::hasColumn('restaurants', 'business_registration_certificate')) {
                $table->string('business_registration_certificate')->nullable()->after('fssai_license_document');
            }
        });
    }

    public function down(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            foreach (['gst_certificate', 'fssai_license_document', 'business_registration_certificate'] as $column) {
                if (Schema::hasColumn('restaurants', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

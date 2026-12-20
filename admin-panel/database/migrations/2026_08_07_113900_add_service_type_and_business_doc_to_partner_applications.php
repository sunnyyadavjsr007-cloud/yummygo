<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_applications', function (Blueprint $table) {
            if (!Schema::hasColumn('partner_applications', 'service_type')) {
                $table->string('service_type', 32)->nullable()->after('partner_type');
            }
            if (!Schema::hasColumn('partner_applications', 'business_registration_certificate')) {
                $table->string('business_registration_certificate')->nullable()->after('fssai_license');
            }
        });
    }

    public function down(): void
    {
        Schema::table('partner_applications', function (Blueprint $table) {
            if (Schema::hasColumn('partner_applications', 'business_registration_certificate')) {
                $table->dropColumn('business_registration_certificate');
            }
            if (Schema::hasColumn('partner_applications', 'service_type')) {
                $table->dropColumn('service_type');
            }
        });
    }
};

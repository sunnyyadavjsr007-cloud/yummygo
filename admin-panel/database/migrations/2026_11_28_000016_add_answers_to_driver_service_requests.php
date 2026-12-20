<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The full form a driver fills in when asking for a service: the answers, and the photos they uploaded. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('driver_service_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('driver_service_requests', 'answers')) {
                $table->json('answers')->nullable()->after('vehicle_number');
            }
            if (! Schema::hasColumn('driver_service_requests', 'documents')) {
                $table->json('documents')->nullable()->after('answers');
            }
        });
    }

    public function down(): void
    {
        Schema::table('driver_service_requests', function (Blueprint $table) {
            foreach (['documents', 'answers'] as $c) {
                if (Schema::hasColumn('driver_service_requests', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};

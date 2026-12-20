<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The provider-services lookup index was first declared with a generated name longer than MariaDB's 64-character
 * limit, so on MariaDB the table was created without it. This makes sure the index exists, under a short name.
 * Safe to run anywhere: it only adds the index when it is missing.
 */
return new class extends Migration
{
    private const INDEX = 'sps_service_status_active_idx';

    public function up(): void
    {
        if (! Schema::hasTable('service_provider_services') || Schema::hasIndex('service_provider_services', self::INDEX)) {
            return;
        }
        Schema::table('service_provider_services', function (Blueprint $table) {
            $table->index(['service_id', 'approval_status', 'is_active'], self::INDEX);
        });
    }

    public function down(): void
    {
        // The index belongs to the table created by the previous migration; dropping that table removes it.
    }
};

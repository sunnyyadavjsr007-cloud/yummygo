<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            if (! Schema::hasColumn('banners', 'display_platform')) {
                $table->string('display_platform', 16)->default('both')->after('banner_type')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            if (Schema::hasColumn('banners', 'display_platform')) {
                $table->dropIndex(['display_platform']);
                $table->dropColumn('display_platform');
            }
        });
    }
};

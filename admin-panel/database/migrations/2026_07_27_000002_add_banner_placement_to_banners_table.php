<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            if (! Schema::hasColumn('banners', 'banner_placement')) {
                $table->string('banner_placement', 40)
                    ->default('home_top')
                    ->after('banner_type')
                    ->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            if (Schema::hasColumn('banners', 'banner_placement')) {
                $table->dropIndex(['banner_placement']);
                $table->dropColumn('banner_placement');
            }
        });
    }
};
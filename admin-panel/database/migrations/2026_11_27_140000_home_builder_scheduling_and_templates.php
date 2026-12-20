<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Home builder parity with HyperCom: schedule a draft to go live at a set time, and keep reusable section templates.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('home_builder_layouts') && ! Schema::hasColumn('home_builder_layouts', 'scheduled_publish_at')) {
            Schema::table('home_builder_layouts', function (Blueprint $table) {
                $table->timestamp('scheduled_publish_at')->nullable()->after('published_at');
            });
        }

        if (! Schema::hasTable('home_builder_templates')) {
            Schema::create('home_builder_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('service_slug', 60)->nullable()->index();
                $table->json('section');
                $table->foreignId('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('home_builder_templates');

        if (Schema::hasTable('home_builder_layouts') && Schema::hasColumn('home_builder_layouts', 'scheduled_publish_at')) {
            Schema::table('home_builder_layouts', function (Blueprint $table) {
                $table->dropColumn('scheduled_publish_at');
            });
        }
    }
};

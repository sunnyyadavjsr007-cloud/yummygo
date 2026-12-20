<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 5, slice 1: technician profiles, the services they can do, and their weekly hours.
 * A technician is a person who does the job. They belong to one provider and (usually) have a user account to log in with.
 * Index names are explicit and short (MariaDB allows 64 characters).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_technicians')) {
            Schema::create('service_technicians', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('provider_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();        // the login; unique per provider below
                $table->string('name', 120);
                $table->string('phone', 30)->nullable();
                $table->string('photo')->nullable();
                $table->unsignedSmallInteger('experience_years')->default(0);
                $table->string('status', 20)->default('active');          // active | inactive | suspended
                $table->decimal('rating', 3, 2)->nullable();               // filled by M7
                $table->unsignedInteger('jobs_completed')->default(0);
                $table->timestamps();
                $table->unique(['provider_id', 'user_id'], 'stech_provider_user_uq');
                $table->index('user_id', 'stech_user_idx');
            });
        }

        if (! Schema::hasTable('service_technician_skills')) {
            Schema::create('service_technician_skills', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('technician_id');
                $table->unsignedBigInteger('service_id');
                $table->timestamps();
                $table->unique(['technician_id', 'service_id'], 'stech_skill_uq');
                $table->index('service_id', 'stech_skill_service_idx');
            });
        }

        if (! Schema::hasTable('service_technician_availability')) {
            Schema::create('service_technician_availability', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('technician_id')->index();
                $table->unsignedTinyInteger('weekday');                    // 0 = Sunday … 6 = Saturday
                $table->time('start_time');
                $table->time('end_time');
                $table->boolean('is_available')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_technician_availability');
        Schema::dropIfExists('service_technician_skills');
        Schema::dropIfExists('service_technicians');
    }
};

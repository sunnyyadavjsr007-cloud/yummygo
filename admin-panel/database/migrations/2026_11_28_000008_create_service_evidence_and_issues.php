<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 5, slice 4: proof of work and the things that go wrong.
 *  - evidence: photos the technician takes (before / after / issue). Stored privately, never public.
 *  - issues: a customer's dispute, or a reported no-show (by the technician or by the customer). Each lands in the
 *    admin review queue until an admin resolves it with a note.
 * Index names are explicit and short (MariaDB allows 64 characters).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_booking_evidence')) {
            Schema::create('service_booking_evidence', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id');
                $table->unsignedBigInteger('technician_id')->nullable();
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->string('type', 20);                       // before | after | issue
                $table->string('file_path');
                $table->string('mime', 60)->nullable();
                $table->unsignedInteger('size_bytes')->default(0);
                $table->string('caption', 255)->nullable();
                $table->timestamps();
                $table->index(['booking_id', 'type'], 'sbev_booking_type_idx');
            });
        }

        if (! Schema::hasTable('service_booking_issues')) {
            Schema::create('service_booking_issues', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id');
                $table->string('type', 30);                       // dispute | customer_no_show | provider_no_show
                $table->string('raised_by_type', 20);             // customer | technician
                $table->unsignedBigInteger('raised_by')->nullable();
                $table->text('reason');
                $table->string('status', 20)->default('open');   // open | resolved
                $table->string('resolution', 30)->nullable();     // complete | cancel | close
                $table->text('resolution_note')->nullable();
                $table->unsignedBigInteger('resolved_by')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
                $table->index(['booking_id', 'status'], 'sbis_booking_status_idx');
                $table->index(['status', 'type'], 'sbis_status_type_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_booking_issues');
        Schema::dropIfExists('service_booking_evidence');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prescription_requests') && ! Schema::hasColumn('prescription_requests', 'escalated_at')) {
            Schema::table('prescription_requests', function (Blueprint $table) {
                $table->timestamp('escalated_at')->nullable();
            });
        }

        if (! Schema::hasTable('prescription_messages')) {
            Schema::create('prescription_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prescription_request_id')->constrained()->cascadeOnDelete();
                // One thread per (request, pharmacy) so competing pharmacies never see each other's chat.
                $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
                $table->string('sender_role', 20); // customer | pharmacist
                $table->text('body');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['prescription_request_id', 'restaurant_id', 'id'], 'rx_msg_thread');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_messages');

        if (Schema::hasColumn('prescription_requests', 'escalated_at')) {
            Schema::table('prescription_requests', fn (Blueprint $table) => $table->dropColumn('escalated_at'));
        }
    }
};

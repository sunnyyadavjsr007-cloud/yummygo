<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Change feed for incremental app sync: one row each time a product, category, brand or store is saved or deleted.
 * The app asks "what changed since change #N" and gets only that, including deletions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_changes', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 24);
            $table->unsignedBigInteger('entity_id');
            $table->string('action', 8); // upsert | delete
            $table->timestamp('created_at')->useCurrent();
            $table->index(['entity', 'entity_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_changes');
    }
};

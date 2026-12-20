<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Translations for text the admin writes (home section titles, banners, category and brand names, messages), so the
 * customer app can show it in the customer's language. One row per English phrase, a column per language.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('content_translations', function (Blueprint $table) {
            $table->id();
            $table->char('source_hash', 40)->unique();
            $table->text('source');
            $table->text('hi')->nullable();
            $table->text('es')->nullable();
            $table->text('ar')->nullable();
            $table->text('ur')->nullable();
            $table->unsignedInteger('hits')->default(0);
            $table->boolean('is_manual')->default(false); // added by hand rather than collected from the app
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_translations');
    }
};

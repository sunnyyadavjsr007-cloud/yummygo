<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_order_drafts', function (Blueprint $table) {
            $table->json('restaurant_candidates')->nullable()->after('cards');
            $table->json('menu_candidates')->nullable()->after('restaurant_candidates');
            $table->string('active_slot', 80)->nullable()->after('menu_candidates');
            $table->json('customization_slots')->nullable()->after('active_slot');
            $table->json('confidence_scores')->nullable()->after('customization_slots');
            $table->json('clarification_history')->nullable()->after('confidence_scores');
            $table->json('interrupted_topic_stack')->nullable()->after('clarification_history');
            $table->json('last_safe_action')->nullable()->after('interrupted_topic_stack');
            $table->string('confirmation_level', 24)->default('hard')->after('last_safe_action');
            $table->string('language', 32)->nullable()->after('confirmation_level');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_order_drafts', function (Blueprint $table) {
            $table->dropColumn([
                'restaurant_candidates',
                'menu_candidates',
                'active_slot',
                'customization_slots',
                'confidence_scores',
                'clarification_history',
                'interrupted_topic_stack',
                'last_safe_action',
                'confirmation_level',
                'language',
            ]);
        });
    }
};

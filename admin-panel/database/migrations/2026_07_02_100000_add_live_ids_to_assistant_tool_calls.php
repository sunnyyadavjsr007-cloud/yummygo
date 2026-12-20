<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('assistant_tool_calls')) {
            return;
        }

        Schema::table('assistant_tool_calls', function (Blueprint $table) {
            if (! Schema::hasColumn('assistant_tool_calls', 'call_id')) {
                $table->string('call_id', 160)->nullable()->after('user_id');
            }
            if (! Schema::hasColumn('assistant_tool_calls', 'idempotency_key')) {
                $table->string('idempotency_key', 160)->nullable()->after('call_id');
            }
        });

        try {
            Schema::table('assistant_tool_calls', function (Blueprint $table) {
                $table->unique(['assistant_session_id', 'call_id']);
            });
        } catch (\Throwable $e) {
            // Unique index already exists or column not present
        }
    }

    public function down(): void
    {
        Schema::table('assistant_tool_calls', function (Blueprint $table) {
            $table->dropUnique(['assistant_session_id', 'call_id']);
            $table->dropColumn(['call_id', 'idempotency_key']);
        });
    }
};

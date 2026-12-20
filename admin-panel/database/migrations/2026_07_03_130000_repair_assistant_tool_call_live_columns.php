<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $addCallId = ! Schema::hasColumn('assistant_tool_calls', 'call_id');
        $addIdempotencyKey = ! Schema::hasColumn('assistant_tool_calls', 'idempotency_key');

        if (! $addCallId && ! $addIdempotencyKey) {
            return;
        }

        Schema::table('assistant_tool_calls', function (Blueprint $table) use ($addCallId, $addIdempotencyKey) {
            if ($addCallId) {
                $table->string('call_id', 160)->nullable()->after('user_id');
            }
            if ($addIdempotencyKey) {
                $table->string('idempotency_key', 160)->nullable()->after('call_id');
            }
        });

        if ($addCallId) {
            Schema::table('assistant_tool_calls', function (Blueprint $table) {
                $table->unique(['assistant_session_id', 'call_id'], 'assistant_tool_calls_session_call_unique');
            });
        }
    }

    public function down(): void
    {
        // Repair migrations intentionally preserve production data and columns.
    }
};

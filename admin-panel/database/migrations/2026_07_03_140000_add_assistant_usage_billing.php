<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('assistant_usage_credits')) {
            Schema::create('assistant_usage_credits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
                $table->string('source', 32);
                $table->unsignedInteger('granted_seconds');
                $table->unsignedInteger('remaining_seconds');
                $table->timestamp('expires_at')->nullable();
                $table->string('reference')->unique();
                $table->timestamps();
                $table->index(['user_id', 'expires_at']);
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'is_ai_assisted')) {
                $table->boolean('is_ai_assisted')->default(false)->after('platform_fee');
            }
            if (! Schema::hasColumn('orders', 'ai_assistant_fee')) {
                $table->decimal('ai_assistant_fee', 10, 2)->default(0)->after('is_ai_assisted');
            }
            if (! Schema::hasColumn('orders', 'assistant_session_id')) {
                $table->foreignId('assistant_session_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_usage_credits');
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'assistant_session_id')) {
                $table->dropConstrainedForeignId('assistant_session_id');
            }
            $columns = array_values(array_filter([
                Schema::hasColumn('orders', 'ai_assistant_fee') ? 'ai_assistant_fee' : null,
                Schema::hasColumn('orders', 'is_ai_assisted') ? 'is_ai_assisted' : null,
            ]));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};

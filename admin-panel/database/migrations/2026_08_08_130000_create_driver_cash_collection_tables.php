<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'cod_reconciliation_status')) {
                $table->string('cod_reconciliation_status', 32)->nullable()->after('delivery_payment_mode')->index();
            }

            if (! Schema::hasColumn('orders', 'cod_deposited_amount')) {
                $table->decimal('cod_deposited_amount', 12, 2)->nullable()->after('cash_collected_amount');
            }

            if (! Schema::hasColumn('orders', 'cod_deposited_at')) {
                $table->timestamp('cod_deposited_at')->nullable()->after('cash_collected_at');
            }

            if (! Schema::hasColumn('orders', 'cod_deposited_by')) {
                $table->foreignId('cod_deposited_by')->nullable()->after('cod_deposited_at')->constrained('users')->nullOnDelete();
            }
        });

        if (! Schema::hasTable('driver_cash_collection_batches')) {
            Schema::create('driver_cash_collection_batches', function (Blueprint $table) {
                $table->id();
                $table->string('collection_number')->unique();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('collector_role', 32)->default('admin');
                $table->decimal('expected_amount', 12, 2);
                $table->decimal('received_amount', 12, 2);
                $table->decimal('difference_amount', 12, 2)->default(0);
                $table->string('status', 32)->default('settled')->index();
                $table->string('payment_mode', 32)->default('cash');
                $table->string('reference')->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('collected_at')->nullable()->index();
                $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('voided_at')->nullable();
                $table->text('void_reason')->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'status']);
                $table->index(['driver_id', 'status']);
            });
        }

        if (! Schema::hasTable('driver_cash_collection_items')) {
            Schema::create('driver_cash_collection_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('batch_id')->constrained('driver_cash_collection_batches')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->decimal('expected_amount', 12, 2);
                $table->decimal('received_amount', 12, 2)->default(0);
                $table->string('status', 32)->default('settled')->index();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['batch_id', 'order_id']);
                $table->index(['order_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_cash_collection_items');
        Schema::dropIfExists('driver_cash_collection_batches');

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'cod_deposited_by')) {
                $table->dropConstrainedForeignId('cod_deposited_by');
            }

            foreach (['cod_deposited_amount'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prescription_requests')) {
            Schema::create('prescription_requests', function (Blueprint $table) {
                $table->id();
                $table->string('reference')->unique();
                $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
                $table->string('patient_name');
                $table->text('note')->nullable();
                $table->json('typed_medicines')->nullable();
                $table->boolean('allow_substitutes')->default(true);
                $table->string('delivery_address');
                $table->decimal('delivery_lat', 10, 7);
                $table->decimal('delivery_lng', 10, 7);
                $table->string('customer_phone')->nullable();
                $table->string('routing')->default('broadcast'); // broadcast | single
                $table->decimal('radius_km', 6, 2)->nullable();
                $table->string('status')->default('requested')->index();
                $table->timestamp('expires_at')->nullable()->index();
                $table->unsignedBigInteger('accepted_quote_id')->nullable();
                $table->unsignedBigInteger('order_id')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('prescription_files')) {
            Schema::create('prescription_files', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prescription_request_id')->constrained()->cascadeOnDelete();
                $table->string('path');
                $table->string('mime', 100)->nullable();
                $table->unsignedInteger('size')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('prescription_request_targets')) {
            Schema::create('prescription_request_targets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prescription_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
                $table->string('status')->default('sent')->index(); // sent|viewed|quoted|declined
                $table->string('rx_status')->default('pending'); // pending|verified|rejected
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->string('rx_reject_reason')->nullable();
                $table->string('decline_reason')->nullable();
                $table->timestamp('viewed_at')->nullable();
                $table->timestamps();

                $table->unique(['prescription_request_id', 'restaurant_id'], 'rx_target_unique');
            });
        }

        if (! Schema::hasTable('prescription_quotes')) {
            Schema::create('prescription_quotes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prescription_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->decimal('subtotal', 10, 2)->default(0);
                $table->decimal('delivery_fee', 10, 2)->default(0);
                $table->decimal('discount', 10, 2)->default(0);
                $table->decimal('total', 10, 2)->default(0);
                $table->unsignedInteger('eta_minutes')->nullable();
                $table->text('note')->nullable();
                $table->timestamp('valid_until')->nullable()->index();
                $table->string('status')->default('sent')->index(); // sent|accepted|rejected|expired|superseded
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('prescription_quote_items')) {
            Schema::create('prescription_quote_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prescription_quote_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('menu_item_id')->nullable();
                $table->string('name');
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('unit_price', 10, 2)->default(0);
                $table->decimal('mrp', 10, 2)->nullable();
                $table->boolean('is_available')->default(true);
                $table->boolean('is_substitute')->default(false);
                $table->string('substitute_for')->nullable();
                $table->boolean('is_rx_required')->default(false);
                $table->boolean('accepted')->nullable(); // customer's per-line choice
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('prescription_events')) {
            Schema::create('prescription_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prescription_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('event')->index();
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('restaurants')) {
            $columns = [
                'drug_license_number' => 'string',
                'drug_license_document' => 'string',
                'pharmacist_name' => 'string',
                'pharmacist_registration_no' => 'string',
                'pharmacy_verified_at' => 'timestamp',
            ];
            Schema::table('restaurants', function (Blueprint $table) use ($columns) {
                foreach ($columns as $column => $type) {
                    if (! Schema::hasColumn('restaurants', $column)) {
                        $table->{$type}($column)->nullable();
                    }
                }
            });
        }

        if (Schema::hasTable('menu_items') && ! Schema::hasColumn('menu_items', 'is_rx_required')) {
            Schema::table('menu_items', function (Blueprint $table) {
                $table->boolean('is_rx_required')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'prescription_events', 'prescription_quote_items', 'prescription_quotes',
            'prescription_request_targets', 'prescription_files', 'prescription_requests',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        if (Schema::hasColumn('menu_items', 'is_rx_required')) {
            Schema::table('menu_items', fn (Blueprint $table) => $table->dropColumn('is_rx_required'));
        }

        Schema::table('restaurants', function (Blueprint $table) {
            foreach (['drug_license_number', 'drug_license_document', 'pharmacist_name', 'pharmacist_registration_no', 'pharmacy_verified_at'] as $column) {
                if (Schema::hasColumn('restaurants', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

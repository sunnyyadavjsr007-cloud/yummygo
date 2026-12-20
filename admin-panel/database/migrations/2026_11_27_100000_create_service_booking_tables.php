<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_categories')) {
            Schema::create('service_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('icon')->nullable();
                $table->string('image')->nullable();
                $table->string('card_color', 9)->nullable();
                $table->text('description')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_catalog_items')) {
            Schema::create('service_catalog_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_category_id')->constrained('service_categories')->cascadeOnDelete();
                $table->string('name');
                $table->string('slug')->unique();
                $table->text('description')->nullable();
                $table->string('image')->nullable();
                $table->unsignedInteger('duration_mins')->default(60);
                $table->decimal('price', 10, 2)->default(0);
                $table->decimal('mrp', 10, 2)->nullable();
                $table->decimal('rating', 3, 2)->default(4.5);
                $table->unsignedInteger('bookings_count')->default(0);
                $table->unsignedInteger('warranty_days')->default(0);
                $table->json('inclusions')->nullable();
                $table->boolean('is_popular')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_professionals')) {
            Schema::create('service_professionals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name');
                $table->string('phone', 32)->nullable();
                $table->string('photo')->nullable();
                $table->json('category_ids')->nullable();
                $table->decimal('rating', 3, 2)->default(4.5);
                $table->unsignedInteger('jobs_completed')->default(0);
                $table->unsignedBigInteger('delivery_area_id')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_slot_templates')) {
            Schema::create('service_slot_templates', function (Blueprint $table) {
                $table->id();
                $table->string('label')->nullable();
                $table->time('start_time');
                $table->time('end_time');
                $table->unsignedInteger('capacity')->default(5);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_bookings')) {
            Schema::create('service_bookings', function (Blueprint $table) {
                $table->id();
                $table->string('booking_number')->unique();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('service_catalog_item_id')->nullable()->constrained('service_catalog_items')->nullOnDelete();
                $table->foreignId('service_professional_id')->nullable()->constrained('service_professionals')->nullOnDelete();
                $table->unsignedBigInteger('address_id')->nullable();
                $table->string('address_text', 500)->nullable();
                $table->decimal('latitude', 11, 8)->nullable();
                $table->decimal('longitude', 11, 8)->nullable();
                $table->date('scheduled_date')->index();
                $table->time('slot_start');
                $table->time('slot_end');
                $table->text('notes')->nullable();
                $table->decimal('amount', 10, 2)->default(0);
                $table->string('payment_method', 40)->default('cash');
                $table->string('payment_status', 20)->default('pending');
                $table->string('status', 30)->default('confirmed')->index();
                $table->string('start_pin', 6)->nullable();
                $table->string('cancel_reason')->nullable();
                $table->timestamp('assigned_at')->nullable();
                $table->timestamp('arrived_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }

        $this->seedDefaults();
    }

    private function seedDefaults(): void
    {
        $now = now();

        if (DB::table('service_categories')->count() === 0) {
            $cats = [
                ['AC & Appliances', 'ac-appliances', 'ac_unit', '#E0F2FE'],
                ['Cleaning', 'cleaning', 'cleaning_services', '#DCFCE7'],
                ['Salon', 'salon', 'content_cut', '#FCE7F3'],
                ['Electrician', 'electrician', 'electrical_services', '#FEF9C3'],
                ['Plumber', 'plumber', 'plumbing', '#EDE9FE'],
            ];
            foreach ($cats as $i => [$name, $slug, $icon, $color]) {
                DB::table('service_categories')->insert([
                    'name' => $name, 'slug' => $slug, 'icon' => $icon, 'card_color' => $color,
                    'sort_order' => $i + 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        if (DB::table('service_slot_templates')->count() === 0) {
            foreach ([['08:00', '10:00'], ['10:00', '12:00'], ['12:00', '14:00'], ['14:00', '16:00'], ['16:00', '18:00'], ['18:00', '20:00']] as [$s, $e]) {
                DB::table('service_slot_templates')->insert([
                    'label' => date('g A', strtotime($s)) . ' - ' . date('g A', strtotime($e)),
                    'start_time' => $s . ':00', 'end_time' => $e . ':00', 'capacity' => 5,
                    'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (['service_bookings', 'service_slot_templates', 'service_professionals', 'service_catalog_items', 'service_categories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

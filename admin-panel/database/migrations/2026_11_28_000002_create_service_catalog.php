<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service marketplace, Milestone 2: the catalog.
 *
 * The existing `service_catalog_items` table stays (it is referenced by bookings, the home builder and the live app);
 * it IS the marketplace "service" and is wrapped by the module model ServiceOffering. It gains the booking type and
 * type-specific pricing fields. Existing rows keep working: they are fixed-price and already published.
 * Everything else is new. Additive and reversible.
 */
return new class extends Migration
{
    /**
     * Outside a transaction so foreign-key checks can really be switched off: on SQLite, dropping a column rebuilds the
     * table and the old table's ON DELETE CASCADE would otherwise wipe the services. (MariaDB alters in place.)
     */
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            $this->apply();
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function apply(): void
    {
        // ---- categories: tree + featured
        Schema::table('service_categories', function (Blueprint $table) {
            if (! Schema::hasColumn('service_categories', 'parent_id')) {
                // Plain indexed column, no foreign key: adding/dropping an FK on an existing table forces SQLite to rebuild
                // it, and the rebuild's cascades would delete services. The link is kept by the model (see ServiceCategory).
                $table->unsignedBigInteger('parent_id')->nullable()->index()->after('id');
            }
            if (! Schema::hasColumn('service_categories', 'is_featured')) {
                $table->boolean('is_featured')->default(false)->after('is_active');
            }
        });

        if (! Schema::hasTable('service_category_translations')) {
            Schema::create('service_category_translations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained('service_categories')->cascadeOnDelete();
                $table->string('locale', 12);
                $table->string('name');
                $table->text('description')->nullable();
                $table->timestamps();
                $table->unique(['category_id', 'locale']);
            });
        }

        // ---- tax rules (configured after tax classification; nothing is hard-coded)
        if (! Schema::hasTable('service_tax_rules')) {
            Schema::create('service_tax_rules', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->decimal('rate', 8, 4)->default(0);
                $table->boolean('tax_inclusive')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // ---- the service itself
        Schema::table('service_catalog_items', function (Blueprint $table) {
            $add = fn (string $col, callable $fn) => Schema::hasColumn('service_catalog_items', $col) ?: $fn();
            $add('booking_type', fn () => $table->string('booking_type', 20)->default('fixed')->after('slug'));
            $add('min_price', fn () => $table->decimal('min_price', 12, 2)->nullable());
            $add('max_price', fn () => $table->decimal('max_price', 12, 2)->nullable());
            $add('tax_rule_id', fn () => $table->unsignedBigInteger('tax_rule_id')->nullable()->index()); // link kept by ServiceTaxRule
            // hourly
            $add('min_hours', fn () => $table->decimal('min_hours', 6, 2)->nullable());
            $add('max_hours', fn () => $table->decimal('max_hours', 6, 2)->nullable());
            $add('hour_increment', fn () => $table->decimal('hour_increment', 6, 2)->nullable());
            $add('advance_percent', fn () => $table->decimal('advance_percent', 8, 4)->nullable());
            // inspection + quotation
            $add('inspection_fee', fn () => $table->decimal('inspection_fee', 12, 2)->nullable());
            $add('inspection_fee_credited', fn () => $table->boolean('inspection_fee_credited')->default(false));
            $add('required_skills', fn () => $table->json('required_skills')->nullable());
            $add('exclusions', fn () => $table->json('exclusions')->nullable());
            $add('publication_status', fn () => $table->string('publication_status', 20)->default('published')->index());
            $add('seo_title', fn () => $table->string('seo_title', 160)->nullable());
            $add('seo_description', fn () => $table->string('seo_description', 320)->nullable());
        });
        Schema::table('service_catalog_items', function (Blueprint $table) {
            $table->index('booking_type', 'service_items_booking_type_idx');
        });

        if (! Schema::hasTable('service_variants')) {
            Schema::create('service_variants', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_id')->constrained('service_catalog_items')->cascadeOnDelete();
                $table->string('name');
                $table->string('sku', 60)->nullable();
                $table->decimal('price', 12, 2);
                $table->unsignedInteger('duration_minutes')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->index(['service_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('service_packages')) {
            Schema::create('service_packages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_id')->constrained('service_catalog_items')->cascadeOnDelete();
                $table->string('name');
                $table->text('description')->nullable();
                $table->decimal('package_price', 12, 2);
                $table->unsignedInteger('duration_minutes')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->index(['service_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('service_package_items')) {
            Schema::create('service_package_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('package_id')->constrained('service_packages')->cascadeOnDelete();
                // a service that is part of a package cannot be deleted from under it
                $table->foreignId('included_service_id')->constrained('service_catalog_items')->restrictOnDelete();
                $table->unsignedInteger('quantity')->default(1);
                $table->timestamps();
                $table->unique(['package_id', 'included_service_id']);
            });
        }

        if (! Schema::hasTable('service_addons')) {
            Schema::create('service_addons', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_id')->constrained('service_catalog_items')->cascadeOnDelete();
                $table->string('name');
                $table->decimal('price', 12, 2);
                $table->string('pricing_type', 20)->default('flat'); // flat | per_unit | per_hour
                $table->unsignedInteger('duration_minutes')->default(0);
                $table->unsignedInteger('max_quantity')->default(1);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->index(['service_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('service_questions')) {
            Schema::create('service_questions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_id')->constrained('service_catalog_items')->cascadeOnDelete();
                $table->string('question', 255);
                $table->string('question_type', 20)->default('text'); // text | number | select | multiselect | boolean | photo
                $table->boolean('is_required')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->index('service_id');
            });
        }

        if (! Schema::hasTable('service_question_options')) {
            Schema::create('service_question_options', function (Blueprint $table) {
                $table->id();
                $table->foreignId('question_id')->constrained('service_questions')->cascadeOnDelete();
                $table->string('option_label');
                $table->string('option_value');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->index('question_id');
            });
        }

        if (! Schema::hasTable('service_policies')) {
            Schema::create('service_policies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_id')->unique()->constrained('service_catalog_items')->cascadeOnDelete();
                // Structured so cancellation fees can be computed; a snapshot is saved on each booking.
                $table->unsignedInteger('free_cancel_hours')->default(24);
                $table->decimal('late_cancel_fee_percent', 8, 4)->default(0);
                $table->boolean('reschedule_allowed')->default(true);
                $table->unsignedInteger('reschedule_cutoff_hours')->default(4);
                $table->text('cancellation_policy')->nullable();
                $table->text('reschedule_policy')->nullable();
                $table->text('terms')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_media')) {
            Schema::create('service_media', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_id')->constrained('service_catalog_items')->cascadeOnDelete();
                $table->string('file_path');
                $table->string('media_type', 12)->default('image'); // image | video
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->index('service_id');
            });
        }

        // where a service may be offered (empty = everywhere the marketplace serves)
        if (! Schema::hasTable('service_area_mappings')) {
            Schema::create('service_area_mappings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_id')->constrained('service_catalog_items')->cascadeOnDelete();
                $table->foreignId('area_id')->constrained('service_areas')->cascadeOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['service_id', 'area_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            $this->revert();
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function revert(): void
    {
        foreach ([
            'service_area_mappings', 'service_media', 'service_policies', 'service_question_options', 'service_questions',
            'service_addons', 'service_package_items', 'service_packages', 'service_variants',
        ] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::table('service_catalog_items', function (Blueprint $table) {
            try {
                $table->dropIndex(['tax_rule_id']);
            } catch (\Throwable) {
            }
            try {
                $table->dropIndex('service_items_booking_type_idx');
            } catch (\Throwable) {
            }
            try {
                $table->dropIndex(['publication_status']);
            } catch (\Throwable) {
            }
        });
        Schema::table('service_catalog_items', function (Blueprint $table) {
            $drop = array_values(array_filter([
                'booking_type', 'min_price', 'max_price', 'tax_rule_id', 'min_hours', 'max_hours', 'hour_increment',
                'advance_percent', 'inspection_fee', 'inspection_fee_credited', 'required_skills', 'exclusions',
                'publication_status', 'seo_title', 'seo_description',
            ], fn ($c) => Schema::hasColumn('service_catalog_items', $c)));
            if ($drop) {
                $table->dropColumn($drop);
            }
        });

        Schema::dropIfExists('service_tax_rules');
        Schema::dropIfExists('service_category_translations');

        Schema::table('service_categories', function (Blueprint $table) {
            try {
                $table->dropIndex(['parent_id']);
            } catch (\Throwable) {
            }
            $drop = array_values(array_filter(['parent_id', 'is_featured'], fn ($c) => Schema::hasColumn('service_categories', $c)));
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
};

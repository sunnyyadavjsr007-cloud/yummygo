<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('global_menu_categories', 'cuisine_id')) {
            Schema::table('global_menu_categories', function (Blueprint $table) {
                $table->unsignedBigInteger('cuisine_id')->nullable()->after('parent_id')->index();
            });
        }

        // Map existing food global categories to matching cuisines, and ensure active cuisines have mapped food categories.
        if (Schema::hasTable('cuisines')) {
            $cuisines = DB::table('cuisines')->where('is_active', true)->orderBy('display_order')->orderBy('name')->get();
            foreach ($cuisines as $idx => $cuisine) {
                $slug = $cuisine->slug ?: Str::slug($cuisine->name);
                $existing = DB::table('global_menu_categories')
                    ->where('service_type', 'food')
                    ->where(function ($q) use ($cuisine, $slug) {
                        $q->where('cuisine_id', $cuisine->id)
                            ->orWhere('slug', $slug)
                            ->orWhereRaw('LOWER(name) = ?', [strtolower($cuisine->name)]);
                    })
                    ->first();

                if ($existing) {
                    DB::table('global_menu_categories')
                        ->where('id', $existing->id)
                        ->update(['cuisine_id' => $cuisine->id, 'updated_at' => now()]);
                } else {
                    DB::table('global_menu_categories')->insert([
                        'parent_id' => null,
                        'cuisine_id' => $cuisine->id,
                        'service_type' => 'food',
                        'name' => $cuisine->name,
                        'slug' => $slug,
                        'description' => $cuisine->description,
                        'image' => $cuisine->image,
                        'display_order' => $cuisine->display_order ?? ($idx + 1),
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('global_menu_categories', 'cuisine_id')) {
            Schema::table('global_menu_categories', function (Blueprint $table) {
                $table->dropColumn('cuisine_id');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addIndexIfMissing('menu_items', 'menu_items_available_name_store_index', [
            'is_available',
            'approval_status',
            'name',
            'restaurant_id',
        ]);

        $this->addIndexIfMissing('menu_items', 'menu_items_available_popular_name_store_index', [
            'is_available',
            'approval_status',
            'is_bestseller',
            'is_recommended',
            'rating',
            'total_orders',
            'name',
            'restaurant_id',
        ]);
    }

    public function down(): void
    {
        $this->dropIndexIfExists('menu_items', 'menu_items_available_popular_name_store_index');
        $this->dropIndexIfExists('menu_items', 'menu_items_available_name_store_index');
    }

    private function addIndexIfMissing(string $tableName, string $indexName, array $columns): void
    {
        if (! Schema::hasTable($tableName) || $this->indexExists($tableName, $indexName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
            $table->index($columns, $indexName);
        });
    }

    private function dropIndexIfExists(string $tableName, string $indexName): void
    {
        if (! Schema::hasTable($tableName) || ! $this->indexExists($tableName, $indexName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($indexName) {
            $table->dropIndex($indexName);
        });
    }

    private function indexExists(string $tableName, string $indexName): bool
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $indexes = DB::select("SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = ?", [$tableName]);

            return collect($indexes)->contains(fn ($index) => ($index->name ?? null) === $indexName);
        }

        $database = DB::connection()->getDatabaseName();
        $indexes = DB::select(
            'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$database, $tableName, $indexName]
        );

        return $indexes !== [];
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX_NAME = 'orders_dashboard_driver_stats_index';

    public function up(): void
    {
        if (! Schema::hasTable('orders') || $this->indexExists('orders', self::INDEX_NAME)) {
            return;
        }

        foreach (['status', 'driver_id', 'driver_rating'] as $column) {
            if (! Schema::hasColumn('orders', $column)) {
                return;
            }
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->index(['status', 'driver_id', 'driver_rating'], self::INDEX_NAME);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('orders') || ! $this->indexExists('orders', self::INDEX_NAME)) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(self::INDEX_NAME);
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
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $columns = [
        'fcm_token',
        'customer_fcm_token',
        'restaurant_fcm_token',
        'driver_fcm_token',
    ];

    public function up(): void
    {
        $this->alterTokenColumns('TEXT NULL');
    }

    public function down(): void
    {
        $this->alterTokenColumns('VARCHAR(512) NULL');
    }

    private function alterTokenColumns(string $definition): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach ($this->columns as $column) {
            if (Schema::hasColumn('users', $column)) {
                DB::statement("ALTER TABLE users MODIFY {$column} {$definition}");
            }
        }
    }
};
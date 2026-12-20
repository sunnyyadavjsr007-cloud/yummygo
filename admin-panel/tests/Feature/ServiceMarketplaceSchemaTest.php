<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Guards against schema mistakes that SQLite tolerates but the production database (MariaDB) rejects. */
class ServiceMarketplaceSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_marketplace_index_or_table_name_exceeds_the_mariadb_limit(): void
    {
        $names = collect(DB::select("select name, tbl_name from sqlite_master where name like 'service\_%' escape '\'"));
        $this->assertNotEmpty($names);
        foreach ($names as $row) {
            $this->assertLessThanOrEqual(64, strlen($row->name), "'{$row->name}' is longer than MariaDB's 64-character identifier limit");
        }
    }

    public function test_provider_services_lookup_index_exists_under_its_short_name(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasIndex('service_provider_services', 'sps_service_status_active_idx'));
    }
}

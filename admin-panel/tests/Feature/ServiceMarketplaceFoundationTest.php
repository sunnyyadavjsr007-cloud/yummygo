<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\User;
use App\Modules\ServiceBooking\Support\ServiceRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplaceFoundationTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'service_cities', 'service_areas', 'service_idempotency_keys',
        'service_outbox_events', 'service_webhook_events', 'service_admin_activity_logs',
    ];

    private function migration(): string
    {
        return 'database/migrations/2026_11_28_000001_create_service_marketplace_foundation.php';
    }

    public function test_foundation_tables_and_roles_exist(): void
    {
        foreach (self::TABLES as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        foreach (ServiceRoles::all() as $r) {
            $this->assertTrue(DB::table('roles')->where('name', $r)->where('guard_name', 'web')->exists(), $r);
        }
    }

    public function test_migration_is_reversible_and_repeatable(): void
    {
        $user = User::factory()->create();
        $user->assignRole(ServiceRoles::PROVIDER);

        Artisan::call('migrate:rollback', ['--path' => $this->migration(), '--force' => true]);
        foreach (self::TABLES as $t) {
            $this->assertFalse(Schema::hasTable($t), "$t should be dropped on rollback");
        }
        $this->assertFalse(DB::table('roles')->whereIn('name', ServiceRoles::all())->exists());
        $this->assertSame(0, DB::table('model_has_roles')->count(), 'role assignments are cleaned up');
        $this->assertTrue(Schema::hasTable('users'), 'existing tables untouched');

        Artisan::call('migrate', ['--path' => $this->migration(), '--force' => true]);
        Artisan::call('migrate', ['--path' => $this->migration(), '--force' => true]); // second run: no error, no duplicates
        foreach (self::TABLES as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $this->assertSame(1, DB::table('roles')->where('name', ServiceRoles::TECHNICIAN)->count());
    }

    public function test_idempotency_and_webhook_uniqueness_are_enforced_by_the_database(): void
    {
        $row = ['scope' => 'booking.create', 'key' => 'abc', 'request_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()];
        DB::table('service_idempotency_keys')->insert($row);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('service_idempotency_keys')->insert($row);
    }

    public function test_repeated_webhook_event_is_recognised(): void
    {
        $row = ['gateway' => 'razorpay', 'event_id' => 'evt_1', 'created_at' => now(), 'updated_at' => now()];
        DB::table('service_webhook_events')->insert($row);
        $this->assertSame(1, DB::table('service_webhook_events')->where('gateway', 'razorpay')->where('event_id', 'evt_1')->count());
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('service_webhook_events')->insert($row);
    }

    public function test_tick_records_a_heartbeat(): void
    {
        $this->assertNull(AppSetting::getValue('service_marketplace_last_tick'));
        $this->artisan('service:tick')->assertSuccessful();
        Cache::forget('app_settings');
        AppSetting::forgetMemo();
        $this->assertNotNull(AppSetting::getValue('service_marketplace_last_tick'));
    }

    public function test_health_page_is_for_admins_only_and_reports_scheduler_state(): void
    {
        // guests are sent to login
        $this->get('/admin/service-panel/health')->assertRedirect();

        // a customer is refused
        Role::findOrCreate('customer', 'web');
        $customer = User::factory()->create();
        $customer->assignRole('customer');
        $this->actingAs($customer)->get('/admin/service-panel/health')->assertRedirect();

        // an admin sees "never ran" before the first tick, then OK after it
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->get('/admin/service-panel/health')->assertOk()->assertSee('Never ran');

        $this->artisan('service:tick')->assertSuccessful();
        Cache::forget('app_settings');
        AppSetting::forgetMemo();
        $this->actingAs($admin)->get('/admin/service-panel/health')->assertOk()->assertSee('Last tick');
    }
}

<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\User;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplaceSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/service-panel/market/settings';

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    /** What the form would send if nothing were touched. */
    private function form(array $over = []): array
    {
        $out = [];
        foreach (MarketplaceSettings::schema() as $key => [$default, , , $type]) {
            $out[$key] = $default;
            if ($type === 'bool' && ! $default) {
                unset($out[$key]);
            }
        }

        return $over + $out;
    }

    public function test_every_setting_is_on_the_page_with_its_usual_value(): void
    {
        $page = $this->actingAs($this->admin())->get(self::URL)->assertOk();
        foreach (MarketplaceSettings::schema() as $key => [, , $label]) {
            $page->assertSee('name="' . $key . '"', false)->assertSee($label);
        }
        $page->assertSee('usual: 15');
    }

    public function test_a_valid_change_is_saved_used_by_the_code_and_recorded(): void
    {
        $admin = $this->admin();
        $this->assertSame(120, MarketplaceSettings::int('service_offer_window_seconds'));

        $this->actingAs($admin)->post(self::URL, $this->form(['service_offer_window_seconds' => 90, 'service_default_commission_percent' => 12.5, 'service_cod_enabled' => 0]))
            ->assertSessionHas('success');

        $this->assertSame(90, MarketplaceSettings::int('service_offer_window_seconds'));
        $this->assertSame(12.5, MarketplaceSettings::float('service_default_commission_percent'));
        $this->assertFalse(MarketplaceSettings::bool('service_cod_enabled'), 'an unticked box means off');

        $log = DB::table('service_admin_activity_logs')->where('action', 'settings.changed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, (int) $log->admin_id);
        $this->assertSame(90, json_decode($log->after, true)['service_offer_window_seconds']);
        $this->assertSame('120', (string) json_decode($log->before, true)['service_offer_window_seconds']);
        $this->assertCount(3, json_decode($log->after, true), 'only what changed is recorded');
    }

    public function test_saving_without_changes_says_so_and_records_nothing(): void
    {
        $this->actingAs($this->admin())->post(self::URL, $this->form())->assertSessionHas('success', 'Nothing changed.');
        $this->assertSame(0, DB::table('service_admin_activity_logs')->where('action', 'settings.changed')->count());
        $this->assertSame(0, AppSetting::where('key', 'like', 'service_%')->count(), 'defaults are not copied into the database');
    }

    public function test_bad_values_are_refused_and_nothing_is_saved(): void
    {
        $admin = $this->admin();
        $bad = [
            'service_arrival_code_length' => 2,            // below 4
            'service_dispatch_batch_size' => 0,            // below 1
            'service_default_commission_percent' => 150,   // above 100
            'service_min_payout' => -5,
            'service_hold_minutes' => 'abc',
            'service_slot_step_minutes' => 7.5,            // must be a whole number
        ];
        $res = $this->actingAs($admin)->post(self::URL, $this->form($bad + ['service_offer_window_seconds' => 45]));
        $res->assertSessionHasErrors(array_keys($bad));

        $this->assertSame(120, MarketplaceSettings::int('service_offer_window_seconds'), 'one bad field saves nothing, not even the good ones');
        $this->assertSame(4, MarketplaceSettings::int('service_arrival_code_length'));
        $this->assertSame(0, DB::table('service_admin_activity_logs')->where('action', 'settings.changed')->count());
        $this->actingAs($admin)->get(self::URL)->assertOk();
    }

    public function test_only_an_admin_can_see_or_change_the_settings(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->get(self::URL)->assertRedirect();
        $this->actingAs($customer)->post(self::URL, $this->form(['service_min_payout' => 1]))->assertRedirect();
        $this->assertSame(500.0, MarketplaceSettings::float('service_min_payout'));
        auth()->logout();
        $this->get(self::URL)->assertRedirect();
    }
}

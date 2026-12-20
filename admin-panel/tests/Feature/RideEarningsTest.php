<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\RideBooking;
use App\Models\RideDriverSettlement;
use App\Models\RideDriverWithdrawal;
use App\Models\RideVehicleType;
use App\Models\User;
use App\Services\RideEarnings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Ride money: the fare split, cash dues, withdrawals and the admin pages that pay them. */
class RideEarningsTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\GivesDriversVehicles;

    private function driver(): User
    {
        Role::findOrCreate('delivery_partner', 'web');
        $u = User::factory()->create(['is_active' => true, 'ride_service_enabled' => true]);
        $u->assignRole('delivery_partner');
        $this->giveVehicle($u);

        return $u;
    }

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    private function ride(User $driver, float $fare, string $method = 'cash', ?float $commission = null, string $pay = 'pending'): RideBooking
    {
        $type = RideVehicleType::create(['name' => 'Test ' . uniqid(), 'base_fare' => 10, 'per_km_fare' => 5, 'minimum_fare' => 10, 'is_active' => true, 'admin_commission_percent' => $commission]);

        return RideBooking::create([
            'user_id' => User::factory()->create()->id, 'driver_id' => $driver->id, 'ride_vehicle_type_id' => $type->id,
            'pickup_address' => 'A', 'pickup_lat' => 18.5, 'pickup_lng' => 73.8, 'drop_address' => 'B', 'drop_lat' => 18.6, 'drop_lng' => 73.9,
            'fare' => $fare, 'payment_method' => $method, 'payment_status' => $pay, 'status' => 'completed', 'completed_at' => now(),
            'ride_number' => 'R' . uniqid(), 'booking_type' => 'ride',
        ]);
    }

    public function test_the_fare_is_split_with_the_default_or_the_vehicle_types_own_rate(): void
    {
        $d = $this->driver();
        $svc = app(RideEarnings::class);

        $a = $svc->settle($this->ride($d, 200));            // default 20%
        $this->assertEquals([200.0, 40.0, 160.0], [(float) $a->gross_fare, (float) $a->admin_commission, (float) $a->driver_earning]);

        $b = $svc->settle($this->ride($d, 200, 'cash', 10)); // vehicle type 10%
        $this->assertEquals(20.0, (float) $b->admin_commission);

        AppSetting::setValue('ride_admin_commission_percent', 25);
        $c = $svc->settle($this->ride($d, 100));
        $this->assertEquals(25.0, (float) $c->admin_commission);
    }

    public function test_cash_ride_becomes_a_due_and_online_ride_becomes_earning(): void
    {
        $d = $this->driver();
        $svc = app(RideEarnings::class);
        $svc->settle($this->ride($d, 100, 'cash'));                    // owes 20
        $svc->settle($this->ride($d, 300, 'razorpay', null, 'paid'));  // earns 240

        $s = $svc->summary($d->id);
        $this->assertEquals([240.0, 20.0, 220.0], [$s['earned'], $s['cash_due'], $s['withdrawable']]);
    }

    public function test_an_unpaid_online_ride_is_not_settled_until_paid_and_never_twice(): void
    {
        $d = $this->driver();
        $svc = app(RideEarnings::class);
        $ride = $this->ride($d, 100, 'razorpay', null, 'pending');
        $this->assertNull($svc->settle($ride));

        $ride->update(['payment_status' => 'paid']);
        $first = $svc->settle($ride->fresh());
        $second = $svc->settle($ride->fresh());
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, RideDriverSettlement::count());
    }

    public function test_completing_a_ride_through_the_driver_api_creates_the_settlement(): void
    {
        $d = $this->driver();
        $ride = $this->ride($d, 150, 'cash');
        $ride->update(['status' => 'ongoing', 'completed_at' => null]);
        RideDriverSettlement::query()->delete();

        Sanctum::actingAs($d);
        $this->postJson("/api/driver/rides/{$ride->id}/status", ['status' => 'completed'])->assertOk();
        $this->assertEquals(30.0, (float) RideDriverSettlement::firstOrFail()->admin_commission);
    }

    public function test_driver_sees_earnings_saves_an_account_and_withdraws(): void
    {
        $d = $this->driver();
        app(RideEarnings::class)->settle($this->ride($d, 500, 'razorpay', null, 'paid')); // 400

        Sanctum::actingAs($d);
        $this->getJson('/api/driver/rides/earnings')->assertOk()->assertJsonPath('data.summary.withdrawable', 400)->assertJsonCount(1, 'data.trips');

        // no payout account yet
        $this->postJson('/api/driver/rides/earnings/withdraw')->assertStatus(422);
        $this->postJson('/api/driver/rides/earnings/payout-account', ['account_number' => '12', 'ifsc_code' => 'X'])->assertStatus(422);
        $this->postJson('/api/driver/rides/earnings/payout-account', ['account_holder_name' => 'Asha', 'upi_id' => 'asha@okbank'])->assertOk();

        $this->postJson('/api/driver/rides/earnings/withdraw')->assertOk()->assertJsonPath('data.amount', 400);
        $this->postJson('/api/driver/rides/earnings/withdraw')->assertStatus(422); // one at a time
        $this->getJson('/api/driver/rides/earnings')->assertJsonPath('data.summary.requested', 400);
    }

    public function test_cash_commission_is_taken_off_a_withdrawal_and_nothing_to_withdraw_is_refused(): void
    {
        $d = $this->driver();
        $d->update(['upi_id' => 'asha@okbank']);
        $svc = app(RideEarnings::class);
        $svc->settle($this->ride($d, 1000, 'cash'));                    // owes 200
        $svc->settle($this->ride($d, 500, 'razorpay', null, 'paid'));   // earns 400
        $w = $svc->requestWithdrawal($d->fresh());
        $this->assertEquals(200.0, (float) $w->amount);

        $other = $this->driver();
        $other->update(['upi_id' => 'b@okbank']);
        $svc->settle($this->ride($other, 1000, 'cash'));                // only owes
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $svc->requestWithdrawal($other->fresh());
    }

    public function test_admin_pays_a_withdrawal_and_the_rides_settle_or_rejects_and_they_return(): void
    {
        $admin = $this->admin();
        $d = $this->driver();
        $d->update(['upi_id' => 'asha@okbank']);
        $svc = app(RideEarnings::class);
        $svc->settle($this->ride($d, 500, 'razorpay', null, 'paid'));
        $w = $svc->requestWithdrawal($d->fresh());

        // reject: the ride returns to the balance
        $this->actingAs($admin)->post("/admin/ride-panel/withdrawals/{$w->id}/reject", ['admin_note' => 'Bank mismatch'])->assertRedirect();
        $this->assertSame('rejected', $w->fresh()->status);
        $this->assertEquals(400.0, $svc->summary($d->id)['withdrawable']);

        // ask again and pay
        $w2 = $svc->requestWithdrawal($d->fresh());
        $this->actingAs($admin)->post("/admin/ride-panel/withdrawals/{$w2->id}/pay", [])->assertSessionHasErrors('reference');
        $this->actingAs($admin)->post("/admin/ride-panel/withdrawals/{$w2->id}/pay", ['reference' => 'UTR123'])->assertRedirect();
        $this->assertSame('paid', $w2->fresh()->status);
        $this->assertEquals([0.0, 400.0], [$svc->summary($d->id)['withdrawable'], $svc->summary($d->id)['paid_out']]);
        // handled once only
        $this->actingAs($admin)->post("/admin/ride-panel/withdrawals/{$w2->id}/reject", ['admin_note' => 'x'])->assertSessionHas('error');
    }

    public function test_a_driver_over_the_cash_limit_cannot_accept_new_rides(): void
    {
        $d = $this->driver();
        $svc = app(RideEarnings::class);
        $svc->settle($this->ride($d, 1000, 'cash')); // owes 200
        AppSetting::setValue('ride_cash_due_limit', 150);
        $this->assertTrue($svc->blockedByCashDue($d->id));

        $open = $this->ride($d, 100);
        $open->update(['driver_id' => null, 'status' => 'pending']);
        $this->refreshTestVehicles(); // the test class covers the tier the ride was just created with
        Sanctum::actingAs($d);
        $this->postJson("/api/driver/rides/{$open->id}/accept")->assertStatus(422)->assertJsonPath('code', 'cash_due_limit');

        $settlement = RideDriverSettlement::first();
        $this->actingAs($this->admin())->post("/admin/ride-panel/earnings/{$settlement->id}/collected")->assertRedirect();
        $this->assertFalse($svc->blockedByCashDue($d->id));
    }

    public function test_the_admin_money_pages_render_and_settings_save(): void
    {
        $admin = $this->admin();
        $d = $this->driver();
        $d->update(['upi_id' => 'asha@okbank']);
        $svc = app(RideEarnings::class);
        $svc->settle($this->ride($d, 500, 'razorpay', null, 'paid'));
        $svc->settle($this->ride($d, 300, 'cash'));
        $w = $svc->requestWithdrawal($d->fresh());

        foreach (['/earnings', '/withdrawals', "/withdrawals/{$w->id}", '/money-settings'] as $page) {
            $this->actingAs($admin)->get('/admin/ride-panel' . $page)->assertOk();
        }
        $this->actingAs($admin)->put('/admin/ride-panel/money-settings', ['ride_admin_commission_percent' => 15, 'ride_cash_due_limit' => 500, 'ride_min_withdrawal' => 100])->assertRedirect();
        $this->assertEquals([15.0, 500.0, 100.0], [RideEarnings::defaultCommission(), RideEarnings::cashDueLimit(), RideEarnings::minWithdrawal()]);
        $this->actingAs($admin)->put('/admin/ride-panel/money-settings', ['ride_admin_commission_percent' => 150])->assertSessionHasErrors('ride_admin_commission_percent');

        $this->actingAs($admin)->get('/admin/ride-panel/ride-types')->assertOk();
    }
}

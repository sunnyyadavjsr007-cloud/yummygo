<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Models\ServiceAddon;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServicePackage;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Models\ServiceTaxRule;
use App\Modules\ServiceBooking\Models\ServiceVariant;
use App\Modules\ServiceBooking\Services\PricingService;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ServiceMarketplacePricingTest extends TestCase
{
    use RefreshDatabase;

    private PricingService $pricing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pricing = app(PricingService::class);
    }

    private function offering(array $over = []): ServiceOffering
    {
        static $n = 0;
        $n++;
        $c = ServiceCategory::create(['name' => "PrC $n", 'slug' => "prc-$n", 'is_active' => true]);

        return ServiceOffering::create($over + ['service_category_id' => $c->id, 'name' => "PrSvc $n", 'slug' => "prsvc-$n", 'booking_type' => 'fixed', 'duration_mins' => 60, 'price' => 499, 'is_active' => true, 'publication_status' => 'published']);
    }

    private function setting(string $k, $v): void
    {
        AppSetting::updateOrCreate(['key' => $k], ['value' => $v, 'type' => 'string']);
        Cache::forget('app_settings');
        AppSetting::forgetMemo();
    }

    private function fails(callable $fn, string $needle): void
    {
        try {
            $fn();
            $this->fail("expected a rule violation containing: $needle");
        } catch (RuleViolation $e) {
            $this->assertStringContainsStringIgnoringCase($needle, $e->getMessage());
        }
    }

    // ───────────── the blueprint's worked example ─────────────

    public function test_blueprint_example_681_45(): void
    {
        $tax = ServiceTaxRule::create(['name' => 'Illustrative 5%', 'rate' => 5, 'tax_inclusive' => false, 'is_active' => true]);
        $o = $this->offering(['price' => 499, 'tax_rule_id' => $tax->id]);
        $addon = ServiceAddon::create(['service_id' => $o->id, 'name' => 'Foam wash', 'price' => 150, 'pricing_type' => 'flat']);
        $this->setting('service_visit_charge', '50');

        $q = $this->pricing->quote($o->fresh(), ['addons' => [['addon_id' => $addon->id]]], null, Money::toMinor(50));
        $this->assertSame(699.0, $q['subtotal']);
        $this->assertSame(50.0, $q['discount']);
        $this->assertSame(32.45, $q['tax']);
        $this->assertSame(681.45, $q['total']);
        $this->assertCount(3, $q['lines']);
    }

    public function test_the_total_always_equals_the_sum_of_its_parts(): void
    {
        $tax = ServiceTaxRule::create(['name' => 'T', 'rate' => 18, 'is_active' => true]);
        $o = $this->offering(['price' => 333.33, 'tax_rule_id' => $tax->id]);
        $a = ServiceAddon::create(['service_id' => $o->id, 'name' => 'A', 'price' => 12.34, 'pricing_type' => 'per_unit', 'max_quantity' => 5]);
        $q = $this->pricing->quote($o->fresh(), ['addons' => [['addon_id' => $a->id, 'quantity' => 3]]], null, Money::toMinor(10.01));
        $lines = array_sum(array_column($q['lines'], 'total'));
        $this->assertEqualsWithDelta($lines, $q['subtotal'], 0.0001);
        $this->assertEqualsWithDelta($q['subtotal'] - $q['discount'] + $q['tax'], $q['total'], 0.0001);
        // 333.33 + 3 x 12.34 = 370.35; minus 10.01 = 360.34; 18% = 64.8612 -> 64.86; total 425.20
        $this->assertSame(370.35, $q['subtotal']);
        $this->assertSame(64.86, $q['tax']);
        $this->assertSame(425.20, $q['total']);
    }

    // ───────────── fixed price, variants, provider price ─────────────

    public function test_fixed_price_uses_the_provider_price_when_there_are_no_variants(): void
    {
        $o = $this->offering(['price' => 500]);
        $p = $this->providerListing($o, 650);
        $this->assertSame(500.0, $this->pricing->quote($o, [])['total']);
        $q = $this->pricing->quote($o, [], $p);
        $this->assertSame(650.0, $q['total']);
        $this->assertSame($p->id, $q['provider_id']);
    }

    public function test_variants_must_be_chosen_and_priced_by_the_catalog(): void
    {
        $o = $this->offering();
        $v1 = ServiceVariant::create(['service_id' => $o->id, 'name' => '1 BHK', 'price' => 799, 'duration_minutes' => 90]);
        ServiceVariant::create(['service_id' => $o->id, 'name' => 'Off', 'price' => 1, 'is_active' => false]);
        $this->fails(fn () => $this->pricing->quote($o->fresh(), []), 'Choose one of the available options');
        $this->fails(fn () => $this->pricing->quote($o->fresh(), ['variant_id' => 999999]), 'available options');
        $q = $this->pricing->quote($o->fresh(), ['variant_id' => $v1->id]);
        $this->assertSame(799.0, $q['total']);
        $this->assertSame(90, $q['duration_minutes']);
        $this->assertSame($v1->id, $q['variant_id']);
    }

    public function test_a_variant_of_another_service_is_refused(): void
    {
        $a = $this->offering();
        $b = $this->offering();
        $foreign = ServiceVariant::create(['service_id' => $b->id, 'name' => 'Foreign', 'price' => 1]);
        ServiceVariant::create(['service_id' => $a->id, 'name' => 'Own', 'price' => 500]);
        $this->fails(fn () => $this->pricing->quote($a->fresh(), ['variant_id' => $foreign->id]), 'available options');
    }

    // ───────────── hourly ─────────────

    public function test_hourly_rules_and_advance(): void
    {
        $o = $this->offering(['booking_type' => 'hourly', 'price' => 300, 'min_hours' => 2, 'max_hours' => 6, 'hour_increment' => 0.5, 'advance_percent' => 25]);
        $this->fails(fn () => $this->pricing->quote($o, []), 'how many hours');
        $this->fails(fn () => $this->pricing->quote($o, ['hours' => 1]), 'minimum');
        $this->fails(fn () => $this->pricing->quote($o, ['hours' => 7]), 'maximum');
        $this->fails(fn () => $this->pricing->quote($o, ['hours' => 2.25]), 'steps of');
        $q = $this->pricing->quote($o, ['hours' => 3.5]);
        $this->assertSame(1050.0, $q['total']);
        $this->assertSame(210, $q['duration_minutes']);
        $this->assertSame(262.5, $q['advance_amount']);
        $this->assertSame(3.5, $q['hours']);
    }

    public function test_per_hour_addons_only_apply_to_hourly_services(): void
    {
        $fixed = $this->offering();
        $a = ServiceAddon::create(['service_id' => $fixed->id, 'name' => 'Extra', 'price' => 50, 'pricing_type' => 'per_hour']);
        $this->fails(fn () => $this->pricing->quote($fixed->fresh(), ['addons' => [['addon_id' => $a->id]]]), 'only applies to hourly');

        $h = $this->offering(['booking_type' => 'hourly', 'price' => 200, 'min_hours' => 1, 'hour_increment' => 1]);
        $ah = ServiceAddon::create(['service_id' => $h->id, 'name' => 'Tools', 'price' => 40, 'pricing_type' => 'per_hour']);
        $q = $this->pricing->quote($h->fresh(), ['hours' => 3, 'addons' => [['addon_id' => $ah->id]]]);
        $this->assertSame(720.0, $q['total']); // 3 x 200 + 3 x 40
    }

    // ───────────── quotation and package ─────────────

    public function test_quotation_service_charges_only_the_inspection_fee(): void
    {
        $o = $this->offering(['booking_type' => 'quotation', 'price' => 0, 'inspection_fee' => 149]);
        $q = $this->pricing->quote($o, []);
        $this->assertSame(149.0, $q['total']);
        $this->assertSame('quotation', $q['booking_type']);
        $a = ServiceAddon::create(['service_id' => $o->id, 'name' => 'X', 'price' => 10]);
        $this->fails(fn () => $this->pricing->quote($o->fresh(), ['addons' => [['addon_id' => $a->id]]]), 'after the inspection');
        // a free inspection is a valid, zero-price booking
        $free = $this->offering(['booking_type' => 'quotation', 'inspection_fee' => 0]);
        $this->assertSame(0.0, $this->pricing->quote($free, [])['total']);
    }

    public function test_package_is_priced_by_the_package_and_snapshots_its_contents(): void
    {
        $o = $this->offering(['booking_type' => 'package', 'price' => 0]);
        $included = $this->offering(['name' => 'Bathroom clean']);
        $pkg = ServicePackage::create(['service_id' => $o->id, 'name' => 'Whole home', 'package_price' => 2499, 'duration_minutes' => 240]);
        $pkg->items()->create(['included_service_id' => $included->id, 'quantity' => 2]);

        $this->fails(fn () => $this->pricing->quote($o->fresh(), []), 'available packages');
        $q = $this->pricing->quote($o->fresh(), ['package_id' => $pkg->id]);
        $this->assertSame(2499.0, $q['total']);
        $this->assertSame(240, $q['duration_minutes']);
        $this->assertSame([['service_id' => $included->id, 'name' => 'Bathroom clean', 'quantity' => 2]], $q['lines'][0]['snapshot']['items']);
    }

    // ───────────── add-ons ─────────────

    public function test_addon_rules(): void
    {
        $o = $this->offering();
        $flat = ServiceAddon::create(['service_id' => $o->id, 'name' => 'Flat', 'price' => 100, 'pricing_type' => 'flat', 'duration_minutes' => 15, 'max_quantity' => 3]);
        $unit = ServiceAddon::create(['service_id' => $o->id, 'name' => 'Unit', 'price' => 30, 'pricing_type' => 'per_unit', 'max_quantity' => 3, 'duration_minutes' => 10]);
        $off = ServiceAddon::create(['service_id' => $o->id, 'name' => 'Off', 'price' => 5, 'is_active' => false]);
        $other = ServiceAddon::create(['service_id' => $this->offering()->id, 'name' => 'Other', 'price' => 5]);
        $o = $o->fresh();

        $this->fails(fn () => $this->pricing->quote($o, ['addons' => [['addon_id' => $off->id]]]), 'not available');
        $this->fails(fn () => $this->pricing->quote($o, ['addons' => [['addon_id' => $other->id]]]), 'not available');
        $this->fails(fn () => $this->pricing->quote($o, ['addons' => [['addon_id' => $flat->id], ['addon_id' => $flat->id]]]), 'twice');
        $this->fails(fn () => $this->pricing->quote($o, ['addons' => [['addon_id' => $unit->id, 'quantity' => 4]]]), 'at most 3');
        $this->fails(fn () => $this->pricing->quote($o, ['addons' => [['addon_id' => $flat->id, 'quantity' => 2]]]), 'one-off');

        $q = $this->pricing->quote($o, ['addons' => [['addon_id' => $flat->id], ['addon_id' => $unit->id, 'quantity' => 2]]]);
        $this->assertSame(499 + 100 + 60.0, $q['total']);
        $this->assertSame(60 + 15 + 20, $q['duration_minutes'], 'add-ons add their time');
    }

    // ───────────── tax, discount ─────────────

    public function test_inclusive_tax_does_not_change_the_total(): void
    {
        $tax = ServiceTaxRule::create(['name' => 'Incl', 'rate' => 18, 'tax_inclusive' => true, 'is_active' => true]);
        $o = $this->offering(['price' => 1180, 'tax_rule_id' => $tax->id]);
        $q = $this->pricing->quote($o, []);
        $this->assertSame(1180.0, $q['total']);
        $this->assertSame(180.0, $q['tax'], '1180 contains 180 of 18% tax');
        $this->assertTrue($q['tax_inclusive']);
    }

    public function test_inactive_or_zero_tax_rules_add_nothing_and_discount_is_capped(): void
    {
        $inactive = ServiceTaxRule::create(['name' => 'Off', 'rate' => 18, 'is_active' => false]);
        $o = $this->offering(['price' => 500, 'tax_rule_id' => $inactive->id]);
        $this->assertSame(0.0, $this->pricing->quote($o, [])['tax']);
        // a discount can never push the bill below zero
        $q = $this->pricing->quote($o, [], null, Money::toMinor(99999));
        $this->assertSame(0.0, $q['total']);
        $this->assertSame(500.0, $q['discount']);
    }

    public function test_money_helpers_round_half_up_on_whole_paise(): void
    {
        $this->assertSame(3245, Money::percent(64900, 5));
        $this->assertSame(1, Money::percent(10, 5));      // 0.5 -> 1
        $this->assertSame(0, Money::percent(9, 5));       // 0.45 -> 0
        $this->assertSame(18000, Money::includedTax(118000, 18));
        $this->assertSame(10001, Money::toMinor(100.01));
        $this->assertSame(1999, Money::toMinor('19.99'));
    }

    private function providerListing(ServiceOffering $o, float $price): ServiceProvider
    {
        $user = User::factory()->create();
        $p = app(\App\Modules\ServiceBooking\Services\ProviderOnboardingService::class)->register($user, ['provider_type' => 'individual', 'display_name' => 'P']);
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => $o->id, 'provider_price' => $price, 'approval_status' => 'approved', 'is_active' => true]);

        return $p;
    }
}

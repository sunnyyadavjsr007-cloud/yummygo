<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Models\ServiceAddon;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServicePackage;
use App\Modules\ServiceBooking\Models\ServicePolicy;
use App\Modules\ServiceBooking\Models\ServiceQuestion;
use App\Modules\ServiceBooking\Models\ServiceTaxRule;
use App\Modules\ServiceBooking\Models\ServiceVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplaceCatalogTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_11_28_000002_create_service_catalog.php';

    private function category(array $over = []): ServiceCategory
    {
        static $n = 0;
        $n++;

        return ServiceCategory::create($over + ['name' => "Cat $n", 'slug' => "cat-$n", 'is_active' => true]);
    }

    private function offering(ServiceCategory $c, array $over = []): ServiceOffering
    {
        static $n = 0;
        $n++;

        return ServiceOffering::create($over + [
            'service_category_id' => $c->id, 'name' => "Svc $n", 'slug' => "svc-$n", 'booking_type' => 'fixed',
            'duration_mins' => 60, 'price' => 499, 'is_active' => true, 'publication_status' => 'published',
        ]);
    }

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    private function api(string $path, array $q = [])
    {
        return $this->getJson('/api/v1/service' . $path . ($q ? '?' . http_build_query($q) : ''));
    }

    // ───────────── schema ─────────────

    public function test_migration_adds_catalog_keeps_existing_services_and_is_reversible(): void
    {
        $before = DB::table('service_catalog_items')->count();
        $this->assertGreaterThan(0, $before, 'starter catalogue is seeded');
        foreach (['service_variants', 'service_packages', 'service_package_items', 'service_addons', 'service_questions',
            'service_question_options', 'service_policies', 'service_media', 'service_tax_rules', 'service_area_mappings',
            'service_category_translations'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        // existing rows became fixed-price and published, so the live app keeps working
        $this->assertSame($before, DB::table('service_catalog_items')->where('booking_type', 'fixed')->where('publication_status', 'published')->count());

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true]);
        $this->assertFalse(Schema::hasTable('service_variants'));
        $this->assertFalse(Schema::hasColumn('service_catalog_items', 'booking_type'));
        $this->assertFalse(Schema::hasColumn('service_categories', 'parent_id'));
        $this->assertSame($before, DB::table('service_catalog_items')->count(), 'no service lost on rollback');

        Artisan::call('migrate', ['--path' => self::MIGRATION, '--force' => true]);
        $this->assertTrue(Schema::hasColumn('service_catalog_items', 'booking_type'));
        $this->assertSame($before, DB::table('service_catalog_items')->count());
    }

    public function test_legacy_app_api_still_serves_the_existing_catalogue(): void
    {
        $this->getJson('/api/v2/services/catalog')->assertOk()->assertJsonPath('success', true);
        $this->getJson('/api/v2/services/categories')->assertOk();
    }

    // ───────────── publish rules by booking type ─────────────

    public function test_fixed_price_needs_a_price_or_a_priced_variant(): void
    {
        $c = $this->category();
        $s = $this->offering($c, ['price' => 0, 'publication_status' => 'draft']);
        $this->assertNotEmpty($s->publishErrors());
        ServiceVariant::create(['service_id' => $s->id, 'name' => '1 BHK', 'price' => 799]);
        $this->assertSame([], $s->fresh()->publishErrors());
    }

    public function test_hourly_needs_rate_hours_and_increment(): void
    {
        $s = $this->offering($this->category(), ['booking_type' => 'hourly', 'price' => 300, 'publication_status' => 'draft']);
        $errors = implode(' ', $s->publishErrors());
        $this->assertStringContainsString('minimum hours', $errors);
        $this->assertStringContainsString('increment', $errors);

        $s->update(['min_hours' => 2, 'max_hours' => 1, 'hour_increment' => 0.5]);
        $this->assertStringContainsString('Maximum hours', implode(' ', $s->fresh()->publishErrors()));

        $s->update(['max_hours' => 8]);
        $this->assertSame([], $s->fresh()->publishErrors());
    }

    public function test_quotation_needs_an_inspection_fee_but_free_inspection_is_allowed(): void
    {
        $s = $this->offering($this->category(), ['booking_type' => 'quotation', 'price' => 0, 'publication_status' => 'draft']);
        $this->assertNotEmpty($s->publishErrors());
        $s->update(['inspection_fee' => 0]);
        $this->assertSame([], $s->fresh()->publishErrors());
    }

    public function test_package_needs_a_priced_package_with_items(): void
    {
        $c = $this->category();
        $s = $this->offering($c, ['booking_type' => 'package', 'price' => 0, 'publication_status' => 'draft']);
        $this->assertNotEmpty($s->publishErrors());

        $pkg = ServicePackage::create(['service_id' => $s->id, 'name' => 'Deep clean', 'package_price' => 1999]);
        $this->assertNotEmpty($s->fresh()->publishErrors(), 'a package without included services is not enough');

        $included = $this->offering($c);
        $pkg->items()->create(['included_service_id' => $included->id, 'quantity' => 2]);
        $this->assertSame([], $s->fresh()->publishErrors());
    }

    public function test_starting_price_follows_the_booking_type(): void
    {
        $c = $this->category();
        $fixed = $this->offering($c, ['price' => 999]);
        ServiceVariant::create(['service_id' => $fixed->id, 'name' => 'S', 'price' => 599]);
        ServiceVariant::create(['service_id' => $fixed->id, 'name' => 'L', 'price' => 1299]);
        $this->assertSame(599.0, $fixed->fresh('variants')->startingPrice());

        $q = $this->offering($c, ['booking_type' => 'quotation', 'inspection_fee' => 149]);
        $this->assertSame(149.0, $q->startingPrice());

        $h = $this->offering($c, ['booking_type' => 'hourly', 'price' => 350]);
        $this->assertSame(350.0, $h->startingPrice());
    }

    // ───────────── customer API ─────────────

    public function test_only_published_active_services_in_active_categories_are_public(): void
    {
        $c = $this->category();
        $live = $this->offering($c, ['name' => 'Live one']);
        $draft = $this->offering($c, ['name' => 'Draft one', 'publication_status' => 'draft']);
        $archived = $this->offering($c, ['name' => 'Archived one', 'publication_status' => 'archived']);
        $off = $this->offering($c, ['name' => 'Switched off', 'is_active' => false]);
        $dead = $this->category(['is_active' => false]);
        $inDead = $this->offering($dead, ['name' => 'In inactive category']);

        $names = collect($this->api('/catalog', ['category_id' => $c->id])->assertOk()->json('data'))->pluck('name')->all();
        $this->assertSame(['Live one'], $names);
        $this->api("/catalog/{$live->id}")->assertOk()->assertJsonPath('data.name', 'Live one');
        foreach ([$draft, $archived, $off, $inDead] as $hidden) {
            $this->api("/catalog/{$hidden->id}")->assertNotFound()->assertJsonPath('code', 'SERVICE_NOT_FOUND');
        }
    }

    public function test_categories_form_a_tree_and_hide_inactive_children(): void
    {
        $parent = $this->category(['name' => 'Home care', 'is_featured' => true]);
        $kid = $this->category(['name' => 'Deep cleaning', 'parent_id' => $parent->id]);
        $this->category(['name' => 'Hidden kid', 'parent_id' => $parent->id, 'is_active' => false]);

        $row = collect($this->api('/categories')->assertOk()->json('data'))->firstWhere('id', $parent->id);
        $this->assertSame(['Deep cleaning'], collect($row['children'])->pluck('name')->all());
        $this->assertNull(collect($this->api('/categories')->json('data'))->firstWhere('id', $kid->id), 'sub-categories are nested, not top level');

        $featured = collect($this->api('/categories', ['featured' => 1])->json('data'))->pluck('id');
        $this->assertTrue($featured->contains($parent->id));
        $this->api("/categories/{$parent->id}")->assertOk()->assertJsonPath('data.name', 'Home care');
        $this->api('/categories/999999')->assertNotFound();
    }

    public function test_listing_includes_subcategories_filters_sorts_and_paginates(): void
    {
        $parent = $this->category();
        $kid = $this->category(['parent_id' => $parent->id]);
        $a = $this->offering($kid, ['name' => 'Alpha clean', 'price' => 900]);
        $b = $this->offering($parent, ['name' => 'Beta repair', 'price' => 300, 'booking_type' => 'quotation', 'inspection_fee' => 99]);
        $this->offering($parent, ['name' => 'Gamma sit', 'price' => 600, 'booking_type' => 'hourly', 'min_hours' => 1, 'hour_increment' => 1]);

        $all = $this->api('/catalog', ['category_id' => $parent->id])->json('data');
        $this->assertCount(3, $all, 'parent category includes its sub-categories');

        $this->assertSame(['Beta repair'], collect($this->api('/catalog', ['category_id' => $parent->id, 'booking_type' => 'quotation'])->json('data'))->pluck('name')->all());
        $this->assertSame(['Alpha clean'], collect($this->api('/catalog', ['category_id' => $parent->id, 'q' => 'alpha'])->json('data'))->pluck('name')->all());

        $asc = collect($this->api('/catalog', ['category_id' => $parent->id, 'sort' => 'price_asc'])->json('data'))->pluck('name')->all();
        $this->assertSame(['Beta repair', 'Gamma sit', 'Alpha clean'], $asc);

        $page = $this->api('/catalog', ['category_id' => $parent->id, 'per_page' => 2, 'page' => 2])->assertOk();
        $this->assertCount(1, $page->json('data'));
        $this->assertSame(3, $page->json('meta.total'));
        $this->api('/catalog', ['per_page' => 500])->assertStatus(422);
        $this->api('/catalog', ['booking_type' => 'bogus'])->assertStatus(422);
    }

    public function test_detail_returns_everything_a_customer_needs_to_book(): void
    {
        $c = $this->category();
        $tax = ServiceTaxRule::create(['name' => 'Test tax', 'rate' => 5, 'tax_inclusive' => false, 'is_active' => true]);
        $s = $this->offering($c, ['name' => 'AC service', 'inclusions' => ['Gas check'], 'exclusions' => ['Parts'], 'tax_rule_id' => $tax->id]);
        ServiceVariant::create(['service_id' => $s->id, 'name' => '1 AC', 'price' => 599, 'duration_minutes' => 45]);
        ServiceVariant::create(['service_id' => $s->id, 'name' => 'Hidden variant', 'price' => 1, 'is_active' => false]);
        ServiceAddon::create(['service_id' => $s->id, 'name' => 'Foam wash', 'price' => 150, 'pricing_type' => 'per_unit', 'max_quantity' => 3]);
        $q = ServiceQuestion::create(['service_id' => $s->id, 'question' => 'AC type?', 'question_type' => 'select', 'is_required' => true]);
        $q->options()->createMany([['option_label' => 'Split', 'option_value' => 'split'], ['option_label' => 'Window', 'option_value' => 'window']]);
        ServicePolicy::create(['service_id' => $s->id, 'free_cancel_hours' => 12, 'late_cancel_fee_percent' => 10]);
        $pkg = ServicePackage::create(['service_id' => $s->id, 'name' => '3 services', 'package_price' => 1499]);
        $pkg->items()->create(['included_service_id' => $this->offering($c)->id, 'quantity' => 3]);

        $d = $this->api("/catalog/{$s->id}")->assertOk()->json('data');
        $this->assertSame('fixed', $d['booking_type']);
        $this->assertSame(['Gas check'], $d['inclusions']);
        $this->assertSame(['Parts'], $d['exclusions']);
        $this->assertSame(['1 AC'], collect($d['variants'])->pluck('name')->all(), 'inactive variants are not offered');
        $this->assertEquals(599.0, $d['starting_price']);
        $this->assertSame('Foam wash', $d['addons'][0]['name']);
        $this->assertSame(['split', 'window'], collect($d['questions'][0]['options'])->pluck('value')->all());
        $this->assertTrue($d['questions'][0]['required']);
        $this->assertSame(12, $d['policy']['free_cancel_hours']);
        $this->assertSame(3, $d['packages'][0]['items'][0]['quantity']);
        $this->assertEquals(['name' => 'Test tax', 'rate' => 5.0, 'inclusive' => false], $d['pricing']['tax']);
        $this->assertNull($d['pricing']['hourly']);
    }

    public function test_catalog_cache_is_refreshed_on_any_change(): void
    {
        $c = $this->category();
        $s = $this->offering($c, ['name' => 'Before']);
        $this->assertSame('Before', $this->api("/catalog/{$s->id}")->json('data.name'));

        $s->update(['name' => 'After']);
        $this->assertSame('After', $this->api("/catalog/{$s->id}")->json('data.name'), 'detail refreshed');

        $this->api('/catalog', ['category_id' => $c->id]); // warm the list
        $this->offering($c, ['name' => 'Newcomer']);
        $this->assertCount(2, $this->api('/catalog', ['category_id' => $c->id])->json('data'), 'list refreshed');

        ServiceVariant::create(['service_id' => $s->id, 'name' => 'V', 'price' => 10]);
        $this->assertCount(1, $this->api("/catalog/{$s->id}")->json('data.variants'), 'child changes refresh the detail too');
    }

    // ───────────── admin ─────────────

    public function test_catalog_admin_is_for_admins_only(): void
    {
        $this->get('/admin/service-panel/market/services')->assertRedirect();
        Role::findOrCreate('customer', 'web');
        $cust = User::factory()->create();
        $cust->assignRole('customer');
        $this->actingAs($cust)->get('/admin/service-panel/market/services')->assertRedirect();
        $this->actingAs($cust)->post('/admin/service-panel/market/services', ['name' => 'x'])->assertRedirect();
        $this->assertSame(0, ServiceOffering::where('name', 'x')->count());
        $this->actingAs($this->admin())->get('/admin/service-panel/market/services')->assertOk();
        $this->actingAs($this->admin())->get('/admin/service-panel/market/services/create')->assertOk()->assertSee('Basics');
    }

    public function test_new_service_is_a_draft_and_cannot_be_published_until_complete(): void
    {
        $admin = $this->admin();
        $c = $this->category();
        $this->actingAs($admin)->post('/admin/service-panel/market/services', [
            'service_category_id' => $c->id, 'name' => 'Sofa cleaning', 'booking_type' => 'package', 'duration_mins' => 90, 'is_active' => 1,
        ])->assertRedirect();
        $s = ServiceOffering::where('name', 'Sofa cleaning')->firstOrFail();
        $this->assertSame('draft', $s->publication_status);
        $this->api("/catalog/{$s->id}")->assertNotFound();

        $this->actingAs($admin)->post("/admin/service-panel/market/services/{$s->id}/publish")
            ->assertSessionHas('error');
        $this->assertSame('draft', $s->fresh()->publication_status);

        $included = $this->offering($c);
        $this->actingAs($admin)->post("/admin/service-panel/market/services/{$s->id}/packages", [
            'name' => '2 sofas', 'package_price' => 1200, 'items' => [['service_id' => $included->id, 'quantity' => 2]],
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/admin/service-panel/market/services/{$s->id}/publish")->assertSessionHas('success');
        $this->assertSame('published', $s->fresh()->publication_status);
        $this->api("/catalog/{$s->id}")->assertOk();

        $this->assertTrue(DB::table('service_admin_activity_logs')->where('action', 'offering.published')->where('subject_id', $s->id)->exists(), 'publishing is audited');
    }

    public function test_hourly_and_quotation_fields_are_validated_and_cleared_for_other_types(): void
    {
        $admin = $this->admin();
        $c = $this->category();
        $base = ['service_category_id' => $c->id, 'duration_mins' => 60, 'is_active' => 1];

        $this->actingAs($admin)->post('/admin/service-panel/market/services', $base + ['name' => 'Sitter', 'booking_type' => 'hourly', 'price' => 300])
            ->assertSessionHasErrors(['min_hours', 'hour_increment']);
        $this->actingAs($admin)->post('/admin/service-panel/market/services', $base + ['name' => 'Fixer', 'booking_type' => 'quotation'])
            ->assertSessionHasErrors(['inspection_fee']);

        $this->actingAs($admin)->post('/admin/service-panel/market/services', $base + [
            'name' => 'Sitter', 'booking_type' => 'hourly', 'price' => 300, 'min_hours' => 2, 'max_hours' => 8, 'hour_increment' => 1, 'advance_percent' => 25,
        ])->assertSessionHasNoErrors();
        $s = ServiceOffering::where('name', 'Sitter')->firstOrFail();
        $this->assertSame('2.00', $s->min_hours);

        // switching it to fixed price clears the hourly rules
        $this->actingAs($admin)->put("/admin/service-panel/market/services/{$s->id}", $base + ['name' => 'Sitter', 'booking_type' => 'fixed', 'price' => 300])
            ->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertNull($s->min_hours);
        $this->assertNull($s->advance_percent);
    }

    public function test_editing_a_published_service_into_an_invalid_state_sends_it_back_to_draft(): void
    {
        $admin = $this->admin();
        $c = $this->category();
        $s = $this->offering($c, ['price' => 500]);
        $this->actingAs($admin)->put("/admin/service-panel/market/services/{$s->id}", [
            'service_category_id' => $c->id, 'name' => $s->name, 'booking_type' => 'fixed', 'duration_mins' => 60, 'price' => 0, 'is_active' => 1,
        ])->assertSessionHas('success');
        $this->assertSame('draft', $s->fresh()->publication_status);
        $this->api("/catalog/{$s->id}")->assertNotFound();
    }

    public function test_questions_and_packages_are_validated(): void
    {
        $admin = $this->admin();
        $c = $this->category();
        $s = $this->offering($c);
        $other = $this->offering($c);

        $this->actingAs($admin)->post("/admin/service-panel/market/services/{$s->id}/questions", ['question' => 'Type?', 'question_type' => 'select', 'options' => "Only one"])
            ->assertSessionHasErrors('options');
        $this->actingAs($admin)->post("/admin/service-panel/market/services/{$s->id}/questions", ['question' => 'Type?', 'question_type' => 'select', 'options' => "Split|split\nWindow"])
            ->assertSessionHasNoErrors();
        $this->assertSame(['split', 'window'], ServiceQuestion::first()->options->pluck('option_value')->all());

        // a package cannot include its own service, and needs at least one item
        $this->actingAs($admin)->post("/admin/service-panel/market/services/{$s->id}/packages", ['name' => 'Loop', 'package_price' => 10, 'items' => [['service_id' => $s->id, 'quantity' => 1]]])
            ->assertSessionHasErrors();
        $this->actingAs($admin)->post("/admin/service-panel/market/services/{$s->id}/packages", ['name' => 'Empty', 'package_price' => 10, 'items' => [['service_id' => '', 'quantity' => 1]]])
            ->assertSessionHasErrors('items');
        // the same service listed twice is merged into one line
        $this->actingAs($admin)->post("/admin/service-panel/market/services/{$s->id}/packages", ['name' => 'Twice', 'package_price' => 10, 'items' => [['service_id' => $other->id, 'quantity' => 1], ['service_id' => $other->id, 'quantity' => 2]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, (int) ServicePackage::where('name', 'Twice')->first()->items()->first()->quantity);
    }

    public function test_service_inside_a_package_cannot_be_deleted_and_one_with_bookings_is_archived(): void
    {
        $admin = $this->admin();
        $c = $this->category();
        $host = $this->offering($c);
        $part = $this->offering($c);
        ServicePackage::create(['service_id' => $host->id, 'name' => 'P', 'package_price' => 10])->items()->create(['included_service_id' => $part->id, 'quantity' => 1]);

        $this->actingAs($admin)->delete("/admin/service-panel/market/services/{$part->id}")->assertSessionHas('error');
        $this->assertNotNull(ServiceOffering::find($part->id));

        $user = User::factory()->create();
        DB::table('service_bookings')->insert([
            'booking_number' => 'T-1', 'user_id' => $user->id, 'service_catalog_item_id' => $host->id, 'scheduled_date' => now()->toDateString(),
            'slot_start' => '10:00:00', 'slot_end' => '12:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->delete("/admin/service-panel/market/services/{$host->id}")->assertSessionHas('success');
        $this->assertSame('archived', ServiceOffering::find($host->id)->publication_status);
        $this->assertFalse((bool) ServiceOffering::find($host->id)->is_active);
    }

    public function test_category_parent_rules(): void
    {
        $admin = $this->admin();
        $top = $this->category();
        $kid = $this->category(['parent_id' => $top->id]);

        // sub-category of a sub-category is refused (two levels only)
        $this->actingAs($admin)->post('/admin/service-panel/categories', ['name' => 'Too deep', 'parent_id' => $kid->id, 'is_active' => 1])->assertSessionHasErrors('parent_id');
        // a category cannot be its own parent
        $this->actingAs($admin)->put("/admin/service-panel/categories/{$top->id}", ['name' => $top->name, 'parent_id' => $top->id])->assertSessionHasErrors('parent_id');
        // a category that has children cannot become a child
        $other = $this->category();
        $this->actingAs($admin)->put("/admin/service-panel/categories/{$top->id}", ['name' => $top->name, 'parent_id' => $other->id])->assertSessionHasErrors('parent_id');
        // valid
        $this->actingAs($admin)->post('/admin/service-panel/categories', ['name' => 'Fine kid', 'parent_id' => $top->id, 'is_active' => 1, 'is_featured' => 1])->assertSessionHasNoErrors();
        $this->assertTrue((bool) ServiceCategory::where('name', 'Fine kid')->first()->is_featured);
    }

    public function test_tax_rules_are_configurable_and_removing_one_does_not_break_services(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/service-panel/market/tax-rules', ['name' => 'Test GST', 'rate' => 18, 'is_active' => 1])->assertSessionHasNoErrors();
        $rule = ServiceTaxRule::where('name', 'Test GST')->firstOrFail();
        $s = $this->offering($this->category(), ['tax_rule_id' => $rule->id]);
        $this->actingAs($admin)->get('/admin/service-panel/market/tax-rules')->assertOk()->assertSee('Test GST');
        $this->actingAs($admin)->get('/admin/service-panel/market/tax-rules/new')->assertOk();
        $this->actingAs($admin)->get("/admin/service-panel/market/tax-rules/{$rule->id}/edit")->assertOk()->assertSee('Test GST');
        $this->actingAs($admin)->put("/admin/service-panel/market/tax-rules/{$rule->id}", ['name' => 'Test GST 12', 'rate' => 12, 'is_active' => 1])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('Test GST 12', $rule->refresh()->name);
        $this->actingAs($admin)->delete("/admin/service-panel/market/tax-rules/{$rule->id}")->assertSessionHas('success');
        $this->assertNull($s->fresh()->tax_rule_id);
        $this->api("/catalog/{$s->id}")->assertOk()->assertJsonPath('data.pricing.tax', null);
    }

    public function test_editor_and_list_pages_render_every_section_with_real_data(): void
    {
        $admin = $this->admin();
        $c = $this->category(['name' => 'Render cat']);
        $s = $this->offering($c, ['name' => 'Render me', 'booking_type' => 'hourly', 'price' => 400, 'min_hours' => 1, 'hour_increment' => 0.5]);
        ServiceVariant::create(['service_id' => $s->id, 'name' => 'Variant A', 'price' => 10]);
        ServiceAddon::create(['service_id' => $s->id, 'name' => 'Addon A', 'price' => 5, 'pricing_type' => 'per_hour']);
        $q = ServiceQuestion::create(['service_id' => $s->id, 'question' => 'Question A', 'question_type' => 'select']);
        $q->options()->create(['option_label' => 'One', 'option_value' => 'one']);
        ServicePolicy::create(['service_id' => $s->id]);
        $pkg = ServicePackage::create(['service_id' => $s->id, 'name' => 'Package A', 'package_price' => 99]);
        $pkg->items()->create(['included_service_id' => $this->offering($c, ['name' => 'Included svc'])->id, 'quantity' => 1]);

        $page = $this->actingAs($admin)->get("/admin/service-panel/market/services/{$s->id}/edit")->assertOk();
        foreach (['Render me', 'Variant A', 'Addon A', 'Question A', 'Package A', 'Included svc', 'Cancellation', 'Gallery', 'Service areas', 'Hourly rules', 'Inspection'] as $needle) {
            $page->assertSee($needle);
        }
        $this->actingAs($admin)->get('/admin/service-panel/market/services?type=hourly&status=published')->assertOk()->assertSee('Render me');
        $this->actingAs($admin)->get('/admin/service-panel/market/services?q=zzz-none')->assertOk()->assertSee('No services yet');
        $this->actingAs($admin)->get('/admin/service-panel/market/tax-rules')->assertOk();
        $this->actingAs($admin)->get('/admin/service-panel/categories')->assertOk()->assertSee('Parent');
    }
}

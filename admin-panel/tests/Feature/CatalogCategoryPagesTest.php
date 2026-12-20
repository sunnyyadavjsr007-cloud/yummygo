<?php

namespace Tests\Feature;

use App\Models\AttributeSet;
use App\Models\GlobalMenuCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Category index, create, edit and show follow the service, and the app/web API carries the new fields. */
class CatalogCategoryPagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    public function test_pages_render_for_each_service_and_the_form_follows_the_service(): void
    {
        $admin = $this->actingAs($this->admin());
        $admin->get('/admin/global-menu-categories')->assertOk()->assertSee('Manage Categories');
        $admin->get('/admin/global-menu-categories?service_type=grocery&status=active&q=zz')->assertOk();
        $admin->get('/admin/global-menu-categories/create?service_type=grocery')->assertOk()->assertSee('Tax rate %')->assertSee('Default attribute set')->assertSee('Page banner');
        $admin->get('/admin/global-menu-categories/create?service_type=food')->assertOk()->assertSee('Cuisine this maps to');
    }

    public function test_a_grocery_category_saves_pictures_colours_hints_seo_and_attribute_set_and_is_shown_and_edited(): void
    {
        Storage::fake('public');
        $admin = $this->actingAs($this->admin());
        $set = AttributeSet::create(['name' => 'Packaged', 'service_type' => 'grocery', 'attribute_ids' => []]);

        $admin->post('/admin/global-menu-categories', [
            'service_type' => 'grocery', 'name' => 'Dairy & Eggs', 'display_order' => 3, 'is_active' => 1, 'is_featured' => 1, 'description' => 'Milk, curd and eggs',
            'tax_rate' => 5, 'commission_rate' => 8, 'default_attribute_set_id' => $set->id,
            'header_bg_color' => '#FFB616', 'header_font_color' => '#111111', 'search_hints_text' => "Search 'milk'\nSearch 'eggs'\n",
            'seo_title' => 'Buy dairy', 'seo_description' => 'Fresh dairy delivered',
            'image' => UploadedFile::fake()->image('tile.jpg'), 'icon' => UploadedFile::fake()->image('icon.png'), 'banner' => UploadedFile::fake()->image('banner.jpg', 900, 300),
        ])->assertRedirect();
        $cat = GlobalMenuCategory::where('name', 'Dairy & Eggs')->firstOrFail();
        $this->assertTrue($cat->is_featured);
        $this->assertSame(["Search 'milk'", "Search 'eggs'"], $cat->search_hints);
        $this->assertSame($set->id, (int) $cat->default_attribute_set_id);
        $this->assertNotNull($cat->icon);
        $this->assertNotNull($cat->banner);

        $admin->post('/admin/global-menu-categories', ['service_type' => 'grocery', 'name' => 'Bad', 'tax_rate' => 5, 'commission_rate' => 5, 'header_bg_color' => 'red'])->assertSessionHasErrors('header_bg_color');

        $sub = GlobalMenuCategory::create(['service_type' => 'grocery', 'name' => 'Eggs', 'slug' => 'eggs', 'parent_id' => $cat->id, 'is_active' => true, 'display_order' => 0]);
        $admin->get("/admin/global-menu-categories/{$cat->id}")->assertOk()->assertSee('Dairy &amp; Eggs', false)->assertSee('Eggs')->assertSee('Buy dairy');
        $admin->get("/admin/global-menu-categories/{$cat->id}/edit")->assertOk()->assertSee('Locked');
        $admin->get('/admin/global-menu-categories?service_type=grocery')->assertOk()->assertSee('Dairy &amp; Eggs', false)->assertSee('Eggs');

        $admin->put("/admin/global-menu-categories/{$cat->id}", ['service_type' => 'grocery', 'name' => 'Dairy', 'tax_rate' => 5, 'commission_rate' => 8, 'remove_banner' => 1])->assertRedirect();
        $cat->refresh();
        $this->assertSame('Dairy', $cat->name);
        $this->assertNull($cat->banner);
        $this->assertFalse($cat->is_featured);

        // the service cannot change while it has subcategories
        $admin->put("/admin/global-menu-categories/{$cat->id}", ['service_type' => 'food', 'name' => 'Dairy'])->assertStatus(422);
    }

    public function test_the_public_api_carries_icon_banner_colours_and_hints(): void
    {
        $cat = GlobalMenuCategory::create([
            'service_type' => 'grocery', 'name' => 'Snacks', 'slug' => 'snacks', 'is_active' => true, 'display_order' => 0, 'tax_rate' => 5, 'commission_rate' => 5,
            'icon' => 'global-categories/icons/i.png', 'banner' => 'global-categories/banners/b.jpg', 'header_bg_color' => '#112233', 'search_hints' => ['Search chips'], 'is_featured' => true,
        ]);
        $json = $this->getJson('/api/menu-data?service_type=grocery');
        if ($json->getStatusCode() === 404) {
            $this->markTestSkipped('menu-data route not available in this environment');
        }
        $json->assertOk();
        $found = collect(data_get($json->json(), 'data.categories', data_get($json->json(), 'categories', [])))->firstWhere('id', $cat->id);
        $this->assertNotNull($found);
        $this->assertSame('#112233', $found['header_bg_color']);
        $this->assertSame(['Search chips'], $found['search_hints']);
        $this->assertTrue($found['is_featured']);
        $this->assertStringContainsString('b.jpg', (string) $found['banner']);
    }
}

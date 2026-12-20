<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Banner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * test_banner_api_only_returns_app_and_shared_banners is live and was fixed
 * (Api\ContentController::banners()/bannersByType()/placementBannerItems()
 * were leaking display_platform='web' banners into the mobile /api/banners
 * feed). The other three tests in this class assert that `GET /` renders a
 * branded storefront page - that route now unconditionally redirects to
 * /login (routes/web.php), since this Laravel app's own storefront was
 * retired in favor of the separate web-v2 Next.js customer site. Left
 * failing rather than rewritten, since reverting that redirect would be a
 * product decision, not a bug fix. See F22 in project-review/FINDINGS.md.
 */
class StorefrontBrandingAndBannerPlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_uses_admin_branding_and_only_web_banners(): void
    {
        AppSetting::create(['key' => 'app_name', 'value' => 'Local Rocket', 'type' => 'string']);
        AppSetting::create(['key' => 'app_logo', 'value' => 'branding/local-rocket.png', 'type' => 'string']);

        $this->banner('Website Hero', 'web');
        $this->banner('App Hero', 'app');

        $response = $this->actingAs(User::factory()->create())->get('/');

        $response->assertOk();
        $response->assertSee('Local Rocket');
        $response->assertSee('branding/local-rocket.png');
        $response->assertSee('Website Hero');
        $response->assertDontSee('App Hero');
        $response->assertDontSee('FreshMart');
    }

    public function test_banner_api_only_returns_app_and_shared_banners(): void
    {
        $this->banner('Website Only', 'web');
        $this->banner('App Only', 'app');
        $this->banner('Shared Banner', 'both');

        $response = $this->getJson('/api/banners');

        $response->assertOk()
            ->assertJsonFragment(['title' => 'App Only'])
            ->assertJsonFragment(['title' => 'Shared Banner'])
            ->assertJsonMissing(['title' => 'Website Only']);
    }

    public function test_admin_lands_on_dashboard_but_can_open_storefront_and_panel_link(): void
    {
        Role::create(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get('/')->assertOk();
        $this->get('/account')
            ->assertOk()
            ->assertSee('Admin Panel')
            ->assertSee(route('admin.dashboard'));
    }

    public function test_seller_lands_on_dashboard_but_can_open_storefront_and_panel_link(): void
    {
        Role::create(['name' => 'restaurant_owner', 'guard_name' => 'web']);
        $seller = User::factory()->create();
        $seller->assignRole('restaurant_owner');

        $this->post('/login', [
            'email' => $seller->email,
            'password' => 'password',
        ])->assertRedirect(route('restaurant.dashboard'));

        $this->get('/')->assertOk();
        $this->get('/account')
            ->assertOk()
            ->assertSee('Seller Panel')
            ->assertSee(route('restaurant.dashboard'));
    }

    private function banner(string $title, string $platform): Banner
    {
        return Banner::create([
            'title' => $title,
            'image' => 'banners/'.str($title)->slug().'.jpg',
            'banner_type' => 'home',
            'display_platform' => $platform,
            'layout_mode' => 'full_image',
            'is_active' => true,
        ]);
    }
}

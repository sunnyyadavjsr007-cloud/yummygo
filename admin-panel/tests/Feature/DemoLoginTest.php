<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\User;
use Database\Seeders\DemoCredentialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The "try the live demo" buttons on the login page and the view-only demo accounts behind them. */
class DemoLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        File::ensureDirectoryExists(storage_path('app'));
        File::put(storage_path('app/installed.lock'), 'x');
    }

    public function test_login_page_shows_demo_buttons_only_when_demo_accounts_exist(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('Try the live demo');

        $this->seed(DemoCredentialSeeder::class);
        AppSetting::forgetMemo();

        $this->get('/login')->assertOk()
            ->assertSee('Try the live demo')
            ->assertSee('data-demo-email="demo.admin@example.com"', false)
            ->assertSee('data-demo-email="demo.restaurant@example.com"', false);

        AppSetting::updateOrCreate(['key' => 'demo_credentials_enabled'], ['value' => '0', 'type' => 'boolean']);
        \Illuminate\Support\Facades\Cache::forget('app_settings');
        AppSetting::forgetMemo();
        $this->get('/login')->assertDontSee('Try the live demo');
    }

    public function test_demo_admin_can_look_but_not_change_and_sees_the_banner(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->seed(DemoCredentialSeeder::class);
        $admin = User::where('email', 'demo.admin@example.com')->firstOrFail();

        $this->post('/login', ['email' => $admin->email, 'password' => 'Demo@12345'])->assertRedirect();
        $this->assertAuthenticatedAs($admin);

        $this->get('/admin/dashboard')->assertOk()->assertSee('Demo mode')->assertSee('view only');

        $this->from('/admin/dashboard')->post('/admin/restaurant-tags', ['name' => 'x'])
            ->assertSessionHas('error');
        $this->assertDatabaseMissing('restaurant_tags', ['name' => 'x']);

        $this->post('/admin/panel/switch', ['panel' => 'main'])->assertRedirect(route('admin.dashboard'));
        $this->assertSame('main', session('admin_panel'), 'a view-only account can still pick its panel');
    }
}

<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MapSettingsKeyTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'AIzaSyA0123456789abcdefghijklmnopqrs-T4';

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        return $admin;
    }

    private function savedKey(): ?string
    {
        AppSetting::forgetMemo();

        return AppSetting::where('key', 'google_maps_api_key')->value('value');
    }

    public function test_saving_the_map_page_with_the_masked_key_keeps_the_real_key(): void
    {
        AppSetting::setValue('google_maps_api_key', self::KEY);
        $admin = $this->admin();

        // The page renders the key masked; submitting it unchanged must not overwrite the real key.
        $page = $this->actingAs($admin)->get(route('admin.settings.map'))->assertOk();
        $this->assertStringNotContainsString(self::KEY, $page->getContent());

        $masked = substr(self::KEY, 0, 3) . str_repeat('*', 8) . substr(self::KEY, -3);
        $this->post(route('admin.settings.update'), [
            'redirect_to' => 'admin.settings.map',
            'google_maps_api_key' => $masked,
            'default_delivery_radius' => 10,
        ])->assertRedirect();

        $this->assertSame(self::KEY, $this->savedKey());
    }

    public function test_a_newly_typed_key_replaces_the_old_one(): void
    {
        AppSetting::setValue('google_maps_api_key', self::KEY);
        $new = 'AIzaSyB9876543210zyxwvutsrqponmlkjih-Q9';

        $this->actingAs($this->admin())->post(route('admin.settings.update'), [
            'redirect_to' => 'admin.settings.map',
            'google_maps_api_key' => $new,
        ])->assertRedirect();

        $this->assertSame($new, $this->savedKey());
    }
}

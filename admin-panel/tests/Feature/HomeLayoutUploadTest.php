<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The Home Layout editor's picture uploads accept ordinary banner files and refuse the rest with a clear message. */
class HomeLayoutUploadTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    public function test_banner_pictures_of_common_types_upload(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        foreach (['banner.jpg', 'banner.png', 'banner.webp', 'banner.avif', 'banner.svg', 'banner.gif'] as $name) {
            $r = $this->actingAs($admin)->postJson('/admin/home-layouts/upload-media', [
                'image' => UploadedFile::fake()->create($name, 90),
            ]);
            $r->assertOk()->assertJsonPath('success', true);
        }
    }

    public function test_other_file_types_are_refused_with_a_friendly_message(): void
    {
        $admin = $this->admin();

        foreach (['run.exe', 'shell.php'] as $name) {
            $r = $this->actingAs($admin)->postJson('/admin/home-layouts/upload-media', [
                'image' => UploadedFile::fake()->create($name, 5),
            ]);
            $r->assertStatus(422);
            $this->assertStringContainsString('not supported', $r->json('errors.image.0'));
        }
    }
}

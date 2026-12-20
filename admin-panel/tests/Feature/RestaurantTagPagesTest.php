<?php

namespace Tests\Feature;

use App\Models\RestaurantTag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The Restaurant Tags admin pages: list, create with a picture, edit, delete. */
class RestaurantTagPagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    public function test_the_pages_render_and_a_tag_is_created_edited_and_deleted(): void
    {
        Storage::fake('public');
        $admin = $this->actingAs($this->admin());

        $admin->get('/admin/restaurant-tags')->assertOk();
        $admin->get('/admin/restaurant-tags/create')->assertOk();

        $admin->post('/admin/restaurant-tags', ['name' => 'Pure Veg', 'image' => UploadedFile::fake()->image('veg.png'), 'sort_order' => 2, 'is_active' => 1])->assertRedirect(route('admin.restaurant-tags.index'));
        $tag = RestaurantTag::where('name', 'Pure Veg')->firstOrFail();
        $this->assertNotNull($tag->image);
        $this->assertNotNull($tag->image_url);

        $admin->get('/admin/restaurant-tags')->assertOk()->assertSee('Pure Veg');
        $admin->get("/admin/restaurant-tags/{$tag->id}/edit")->assertOk()->assertSee('Pure Veg');

        $admin->put("/admin/restaurant-tags/{$tag->id}", ['name' => 'Veg Only', 'image' => UploadedFile::fake()->image('new.png'), 'sort_order' => 1])->assertRedirect();
        $tag->refresh();
        $this->assertSame('Veg Only', $tag->name);
        $this->assertFalse($tag->is_active, 'an unticked switch turns the tag off');

        $admin->post('/admin/restaurant-tags', ['name' => 'No picture'])->assertSessionHasErrors('image');
        $admin->delete("/admin/restaurant-tags/{$tag->id}")->assertRedirect();
        $this->assertNull(RestaurantTag::find($tag->id));
    }
}

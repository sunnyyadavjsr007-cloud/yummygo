<?php

namespace Tests\Feature;

use App\Models\ContentTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Admin-written text in API responses follows the language the app asks for, and the admin manages the phrases. */
class ContentTranslationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('api')->get('/api/_tr_probe', fn () => response()->json([
            'data' => ['sections' => [['title' => 'Fresh Fruits', 'slug' => 'fresh-fruits', 'items' => [['name' => 'Mango', 'image' => 'a.png']]]], 'meta' => new \stdClass()],
        ]));
    }

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    public function test_english_is_untouched_and_other_languages_collect_the_phrases(): void
    {
        $this->getJson('/api/_tr_probe')->assertOk()->assertJsonPath('data.sections.0.title', 'Fresh Fruits');
        $this->assertSame(0, ContentTranslation::count());

        $this->getJson('/api/_tr_probe', ['Accept-Language' => 'hi'])->assertOk()->assertJsonPath('data.sections.0.title', 'Fresh Fruits');
        $this->assertEqualsCanonicalizing(['Fresh Fruits', 'Mango'], ContentTranslation::pluck('source')->all()); // slug and image are never collected
    }

    public function test_translated_phrases_replace_the_text_per_language_and_keep_the_response_shape(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/content-translations', ['source' => 'Fresh Fruits', 'hi' => 'ताज़े फल', 'ar' => 'فواكه طازجة'])->assertRedirect();

        $hi = $this->getJson('/api/_tr_probe', ['Accept-Language' => 'hi-IN,hi;q=0.9'])->assertOk();
        $hi->assertJsonPath('data.sections.0.title', 'ताज़े फल')->assertJsonPath('data.sections.0.slug', 'fresh-fruits');
        $this->assertStringContainsString('"meta":{}', $hi->getContent()); // an empty object stays an object

        $this->getJson('/api/_tr_probe', ['Accept-Language' => 'ar'])->assertJsonPath('data.sections.0.title', 'فواكه طازجة');
        $this->getJson('/api/_tr_probe', ['Accept-Language' => 'es'])->assertJsonPath('data.sections.0.title', 'Fresh Fruits'); // no Spanish yet
        $this->getJson('/api/_tr_probe', ['Accept-Language' => 'en'])->assertJsonPath('data.sections.0.title', 'Fresh Fruits');
    }

    public function test_admin_can_list_edit_and_remove_phrases(): void
    {
        $admin = $this->admin();
        $this->getJson('/api/_tr_probe', ['Accept-Language' => 'hi']);
        $this->actingAs($admin)->get('/admin/content-translations')->assertOk()->assertSee('Fresh Fruits');
        $this->actingAs($admin)->get('/admin/content-translations/new')->assertOk();

        $row = ContentTranslation::where('source', 'Mango')->firstOrFail();
        $this->actingAs($admin)->put('/admin/content-translations', ['tr' => [$row->id => ['hi' => 'आम', 'es' => 'Mango', 'ar' => '', 'ur' => 'آم']]])->assertRedirect();
        $this->assertSame('आम', $row->fresh()->hi);
        $this->assertNull($row->fresh()->ar);
        $this->getJson('/api/_tr_probe', ['Accept-Language' => 'ur'])->assertJsonPath('data.sections.0.items.0.name', 'آم');

        $this->actingAs($admin)->get('/admin/content-translations?show=all&lang=hi')->assertOk();
        $this->actingAs($admin)->delete("/admin/content-translations/{$row->id}")->assertRedirect();
        $this->assertSame(0, ContentTranslation::where('source', 'Mango')->count());
        $this->actingAs(User::factory()->create())->get('/admin/content-translations')->assertRedirect();
    }
}

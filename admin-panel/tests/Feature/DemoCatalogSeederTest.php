<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Category;
use App\Models\GlobalMenuCategory;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Runs scripts/catalog/seed_catalog.php (the demo-catalog seeder) against a throw-away database and a fake disk.
 */
class DemoCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/seedtest_' . bin2hex(random_bytes(4));
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        $spec = [
            'global_categories' => [
                'electronics' => [['Mobiles', 'Mobile phone']],
                'fashion' => [['Footwear', 'Running shoe']],
                'kids' => [['Toys & Games', 'Teddy bear']],
                'pharmacy' => [['Pain Relief', 'Pill']],
            ],
            'stores' => [
                $this->store('kids', 'Toy Kingdom', false, [
                    $this->product('Building Blocks', 'Toys & Games', 699, 1199, ['sub' => 'Learning & Building', 'sizes' => ['S', 'M'], 'colors' => [['name' => 'Red', 'hex' => '#C62828']]]),
                    $this->product('Teddy Bear', 'Toys & Games', 449, 449, ['sub' => 'Plush & Party']),
                    $this->product('Puzzle Set', 'Toys & Games', 299, 499, ['sub' => 'Learning & Building']),
                ]),
                $this->store('pharmacy', 'MediCare Pharmacy', true, [
                    $this->product('Paracetamol 500mg Tablets', 'Pain Relief', 25, 30, ['sub' => 'Tablets & Capsules', 'unit' => '15 tablets']),
                    $this->product('Amoxicillin 500mg Capsules', 'Pain Relief', 118, 145, ['sub' => 'Tablets & Capsules', 'rx' => true, 'unit' => '10 capsules']),
                ]),
            ],
            'subcategories' => [
                'kids' => ['Toys & Games' => [['Learning & Building', ['Blocks', 'Puzzle']], ['Plush & Party', ['Teddy']]]],
                'pharmacy' => ['Pain Relief' => [['Tablets & Capsules', ['Tablets', 'Capsules']]]],
            ],
            'banners' => [
                ['service' => 'pharmacy', 'title' => 'Medicines at your door', 'sub' => 'Genuine medicines', 'cta' => 'Order', 'icon' => 'Pill', 'c1' => '#000', 'c2' => '#111'],
            ],
            'benefits' => array_fill_keys(['electronics', 'fashion', 'kids', 'pharmacy'], [['verified_rounded', 'Genuine', 'Verified']]),
        ];

        @mkdir($this->dir . '/assets/stores', 0777, true);
        @mkdir($this->dir . '/assets/banners', 0777, true);
        file_put_contents($this->dir . '/catalog.json', json_encode($spec));
        foreach ($spec['stores'] as $st) {
            file_put_contents($this->dir . "/assets/stores/{$st['slug']}-logo.png", $png);
            file_put_contents($this->dir . "/assets/stores/{$st['slug']}-cover.jpg", $png);
            @mkdir($this->dir . "/assets/products/{$st['slug']}", 0777, true);
            foreach ($st['products'] as $p) {
                file_put_contents($this->dir . "/assets/products/{$st['slug']}/{$p['slug']}.jpg", $png);
            }
        }
        foreach ($spec['global_categories'] as $svc => $cats) {
            @mkdir($this->dir . "/assets/categories/{$svc}", 0777, true);
            foreach ($cats as [$name]) {
                file_put_contents($this->dir . "/assets/categories/{$svc}/" . \Illuminate\Support\Str::slug($name) . '.png', $png);
            }
        }
        file_put_contents($this->dir . '/assets/banners/pharmacy-1.jpg', $png);

        foreach (['electronics', 'fashion', 'kids', 'pharmacy'] as $i => $slug) {
            Service::query()->firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug), 'is_active' => true, 'sort_order' => $i + 1]);
        }

        putenv('SEED_BASE=' . $this->dir);
        putenv('SEED_MANIFEST=' . $this->dir . '/manifest.json');
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        putenv('SEED_BASE');
        putenv('SEED_MANIFEST');
        putenv('SEED_ROLLBACK');
        parent::tearDown();
    }

    private function store(string $service, string $name, bool $pharmacy, array $products): array
    {
        return ['service' => $service, 'name' => $name, 'tagline' => 'Tagline', 'icon' => 'Pill', 'color' => '#0EA5A4',
            'slug' => \Illuminate\Support\Str::slug($name), 'rating' => 4.5, 'ratings' => 100, 'delivery_time' => 30, 'min_order' => 99, 'fee' => 20,
            'products' => $products, 'pharmacy' => $pharmacy, 'license' => 'LIC-1', 'pharmacist' => 'Dr Test', 'registration' => 'REG-1'];
    }

    private function product(string $name, string $cat, float $price, float $mrp, array $extra = []): array
    {
        return array_merge(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'icon' => 'Pill', 'price' => $price, 'mrp' => $mrp,
            'cat' => $cat, 'desc' => 'Desc', 'unit' => null, 'tags' => [], 'rx' => false, 'best' => true, 'rec' => true, 'new' => false,
            'stock' => 40, 'rating' => 4.5, 'orders' => 200, 'sizes' => null, 'colors' => null, 'specs' => null, 'sub' => null, 'photo' => 'x'], $extra);
    }

    private function runSeeder(bool $rollback = false): string
    {
        putenv($rollback ? 'SEED_ROLLBACK=1' : 'SEED_ROLLBACK');
        ob_start();
        (function () {
            include dirname(base_path()) . '/scripts/catalog/seed_catalog.php';
        })();

        return (string) ob_get_clean();
    }

    public function test_seeds_stores_products_sections_and_serves_them_through_the_api(): void
    {
        $this->runSeeder();

        $this->assertSame(2, Restaurant::whereIn('slug', ['toy-kingdom', 'medicare-pharmacy'])->count());
        $this->assertSame(5, MenuItem::count());

        $pharmacy = Restaurant::where('slug', 'medicare-pharmacy')->firstOrFail();
        $this->assertSame('pharmacy', $pharmacy->service_type);
        $this->assertNotNull($pharmacy->pharmacy_verified_at);
        $this->assertSame('LIC-1', $pharmacy->drug_license_number);
        $this->assertTrue($pharmacy->owner->hasRole('pharmacist'));
        $this->assertTrue((bool) $pharmacy->owner->is_demo);

        $rx = MenuItem::where('name', 'Amoxicillin 500mg Capsules')->firstOrFail();
        $this->assertTrue((bool) $rx->is_rx_required);
        $this->assertSame(118.0, (float) $rx->discounted_price);
        $this->assertSame(145.0, (float) $rx->price);
        $this->assertFalse((bool) MenuItem::where('name', 'Paracetamol 500mg Tablets')->value('is_rx_required'));

        // MRP == price means no discount: discounted_price stays empty so no "0% OFF" badge appears.
        $this->assertNull(MenuItem::where('name', 'Teddy Bear')->value('discounted_price'));

        $block = MenuItem::where('name', 'Building Blocks')->firstOrFail();
        $this->assertCount(2, $block->variants);
        $this->assertSame('Red', $block->color_variants[0]['name']);

        // store categories are named after the sub-category and linked to both global ids (that is what the app's catalog groups by)
        $storeCat = Category::where('restaurant_id', $pharmacy->id)->where('name', 'Tablets & Capsules')->firstOrFail();
        $this->assertNotNull($storeCat->global_category_id);
        $this->assertSame(
            GlobalMenuCategory::where('service_type', 'pharmacy')->where('name', 'Tablets & Capsules')->value('id'),
            $storeCat->global_subcategory_id
        );
        $menu = $this->getJson("/api/restaurants/{$pharmacy->id}/menu")->assertOk()->json('data.menu_items');
        $row = collect($menu)->firstWhere('name', 'Paracetamol 500mg Tablets');
        $this->assertSame('Tablets & Capsules', $row['category_name']);
        $this->assertNotNull($row['global_subcategory_id']);
        $gc = GlobalMenuCategory::where('service_type', 'pharmacy')->where('name', 'Pain Relief')->firstOrFail();
        Storage::disk('public')->assertExists($gc->image);
        Storage::disk('public')->assertExists($block->images[0]);

        // home sections for all four services, pharmacy gets the prescription banner first
        foreach (['electronics', 'fashion', 'kids', 'pharmacy'] as $svc) {
            $this->assertGreaterThanOrEqual(6, HomeSection::where('service_type', $svc)->count(), $svc);
        }
        $this->assertSame('prescription_banner', HomeSection::where('service_type', 'pharmacy')->orderBy('display_order')->value('section_type'));
        $this->assertSame(1, Banner::where('service_type', 'pharmacy')->count());

        // the countdown sale holds the deepest discounts, runs for days and disappears once its end time passes
        $sale = HomeSection::where('service_type', 'kids')->where('section_type', 'flash_sale')->firstOrFail();
        $this->assertTrue($sale->ends_at->isFuture());
        $this->assertNotEmpty($sale->configuration['global_category_ids']);
        $kidsHome = $this->getJson('/api/home/sections?service_type=kids&lat=17.9902&lng=74.4345&radius=100')->assertOk()->json('data');
        $kidsHome = is_array($kidsHome) && isset($kidsHome['sections']) ? $kidsHome['sections'] : $kidsHome;
        $live = collect($kidsHome)->firstWhere('type', 'flash_sale');
        $this->assertNotNull($live, 'flash sale reaches the app');
        $this->assertCount(3, $live['items']);
        $this->assertNotNull($live['configuration']['ends_at']);
        $this->assertNotNull($live['configuration']['server_time']);
        $this->assertSame('FLASH SALE', $live['configuration']['badge_text']);
        $sale->update(['ends_at' => now()->subMinute()]);
        $over = $this->getJson('/api/home/sections?service_type=kids&lat=17.9902&lng=74.4345&radius=100')->assertOk()->json('data');
        $over = is_array($over) && isset($over['sections']) ? $over['sections'] : $over;
        $this->assertNull(collect($over)->firstWhere('type', 'flash_sale'), 'an ended sale is hidden');

        // and the customer app's API serves them
        $res = $this->getJson('/api/home/sections?service_type=pharmacy&lat=17.9902&lng=74.4345&radius=100')->assertOk();
        $sections = $res->json('data');
        $sections = is_array($sections) && isset($sections['sections']) ? $sections['sections'] : $sections;
        $types = collect($sections)->pluck('type')->all();
        $this->assertContains('prescription_banner', $types);
        $this->assertContains('benefits_strip', $types);

        // A category shelf only holds products from its own category (and a duplicate "Recommended" rail is not created).
        $kids = $this->getJson('/api/home/sections?service_type=kids&lat=17.9902&lng=74.4345&radius=100')->assertOk()->json('data');
        $kids = is_array($kids) && isset($kids['sections']) ? $kids['sections'] : $kids;
        $shelf = collect($kids)->firstWhere('title', 'Top picks in Toys & Games');
        $this->assertNotNull($shelf, 'category shelf exists');
        $this->assertCount(3, $shelf['items']);
        $this->assertNull(collect($kids)->firstWhere('title', 'Recommended for you'));
    }

    public function test_running_twice_changes_nothing_and_rollback_removes_everything(): void
    {
        $counts = fn () => [
            Restaurant::count(), MenuItem::count(), Category::count(), GlobalMenuCategory::count(),
            HomeSection::count(), Banner::count(), User::where('is_demo', 1)->count(),
        ];
        $baseline = $counts(); // migrations pre-seed some home sections, so compare against this, not zero

        $this->runSeeder();
        $first = $counts();
        $this->assertNotSame($baseline, $first);

        $this->runSeeder();
        $this->assertSame($first, $counts(), 'a second run must be idempotent');

        $this->runSeeder(rollback: true);
        $this->assertSame($baseline, $counts(), 'rollback removes exactly what the seeder created');
        $this->assertEmpty(Storage::disk('public')->allFiles(), 'uploaded files are removed too');
    }
}

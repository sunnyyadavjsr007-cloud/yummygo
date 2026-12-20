<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Services\HomeSectionService;
use App\Models\HomeSection;
use Illuminate\Support\Facades\DB;

$now = now();
// Seed master menu items from menu items for food
$foodMenuItems = DB::table('menu_items')
    ->join('restaurants', 'restaurants.id', '=', 'menu_items.restaurant_id')
    ->where('restaurants.service_type', 'food')
    ->select('menu_items.*')
    ->get();

foreach ($foodMenuItems as $m) {
    $existing = DB::table('master_menu_items')->where('name', $m->name)->first();
    if (!$existing) {
        $mId = DB::table('master_menu_items')->insertGetId([
            'name' => $m->name,
            'category_name' => 'Main Course',
            'description' => $m->description,
            'food_type' => $m->food_type,
            'images' => $m->images,
            'service_type' => 'food',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('menu_items')->where('id', $m->id)->update(['master_menu_item_id' => $mId]);
    } else {
        DB::table('menu_items')->where('id', $m->id)->update(['master_menu_item_id' => $existing->id]);
    }
}

// Seed promotions and coupons
$existingPromo = DB::table('promotions')->where('slug', 'food-fest-70')->first();
if (!$existingPromo) {
    $promoId = DB::table('promotions')->insertGetId([
        'title' => '70% OFF up to ₹140',
        'slug' => 'food-fest-70',
        'description' => 'Use code FOODFEST70 to get 70% off on orders above ₹199',
        'promotion_type' => 'order_discount',
        'application_mode' => 'coupon_only',
        'status' => 'active',
        'priority' => 1,
        'image_path' => 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=500&auto=format&fit=crop&q=80',
        'starts_at' => $now->copy()->subDays(1),
        'ends_at' => $now->copy()->addMonths(6),
        'conditions' => json_encode(['min_order_amount' => 199]),
        'rewards' => json_encode(['type' => 'percentage', 'value' => 70, 'max_discount' => 140]),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('promotion_coupon_codes')->insert([
        'promotion_id' => $promoId,
        'code' => 'FOODFEST70',
        'is_active' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
}







echo "\n=== SERVICES ===\n";
foreach (DB::table('services')->get() as $s) {
    echo "ID: {$s->id} | Slug: {$s->slug} | Name: {$s->name} | Active: {$s->is_active}\n";
}

echo "=== FOOD RESTAURANTS FULL ===\n";
foreach (DB::table('restaurants')->where('service_type', 'food')->get() as $r) {
    echo "ID: {$r->id} | Name: {$r->name} | Verified: {$r->is_verified} | Featured: {$r->is_featured} | Open: {$r->is_open} | Active: " . ($r->is_active ?? 'N/A') . "\n";
    $items = DB::table('menu_items')->where('restaurant_id', $r->id)->get();
    echo "  Items count: " . $items->count() . "\n";
    foreach ($items as $it) {
        echo "    Item: {$it->name} | Avail: {$it->is_available} | Price: {$it->price}\n";
    }
}




echo "\n=== FOOD MENU ITEMS COUNT ===\n";
echo "Menu items (food): " . DB::table('menu_items')->join('restaurants', 'restaurants.id', '=', 'menu_items.restaurant_id')->where('restaurants.service_type', 'food')->count() . "\n";
echo "Master menu items (food): " . DB::table('master_menu_items')->where('service_type', 'food')->count() . "\n";
echo "Master menu items (all): " . DB::table('master_menu_items')->count() . "\n";


echo "\n=== BANNERS COUNT ===\n";
echo "Banners: " . DB::table('banners')->count() . "\n";
foreach (DB::table('banners')->get() as $b) {
    echo "Banner ID: {$b->id} | Title: {$b->title} | Service: " . ($b->service_type ?? 'all') . " | Image: {$b->image}\n";
}

echo "\n=== CUISINES COUNT ===\n";
echo "Cuisines: " . DB::table('cuisines')->count() . "\n";
foreach (DB::table('cuisines')->limit(10)->get() as $c) {
    echo "Cuisine: {$c->id} | Name: {$c->name} | Image: {$c->image}\n";
}

echo "\n=== GLOBAL MENU CATEGORIES (FOOD) ===\n";
$foodCats = DB::table('global_menu_categories')->where('service_type', 'food')->get();
echo "Food global categories count: " . $foodCats->count() . "\n";
foreach ($foodCats->take(10) as $fc) {
    echo "ID: {$fc->id} | Name: {$fc->name} | Image: {$fc->image}\n";
}



echo "\n=== PUBLIC SECTIONS (FOOD) ===\n";
$service = app(HomeSectionService::class);
$foodSections = $service->publicSections(null, null, 25.0, false, 'food');
echo "Food sections count: " . count($foodSections) . "\n";
foreach ($foodSections as $idx => $s) {
    $token = $s['token'] ?? 'unknown';
    $type = $s['type'] ?? 'unknown';
    $title = $s['title'] ?? 'unknown';
    $itemsCount = isset($s['items']) ? count($s['items']) : 0;
    echo "[$idx] Token: $token | Type: $type | Title: $title | Items: $itemsCount\n";
}

echo "\n=== PUBLIC SECTIONS (GROCERY) ===\n";
$grocerySections = $service->publicSections(null, null, 25.0, false, 'grocery');
echo "Grocery sections count: " . count($grocerySections) . "\n";
foreach ($grocerySections as $idx => $s) {
    $token = $s['token'] ?? 'unknown';
    $type = $s['type'] ?? 'unknown';
    $title = $s['title'] ?? 'unknown';
    $itemsCount = isset($s['items']) ? count($s['items']) : 0;
    echo "[$idx] Token: $token | Type: $type | Title: $title | Items: $itemsCount\n";
}

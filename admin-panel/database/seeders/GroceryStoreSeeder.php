<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Brand;
use App\Models\GlobalMenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class GroceryStoreSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            Service::updateOrCreate(
                ['slug' => 'grocery'],
                ['name' => 'Hyperdash', 'is_active' => true, 'sort_order' => 2]
            );

            Role::findOrCreate('restaurant_owner', 'web');

            $owner = User::updateOrCreate(
                ['email' => 'grocery.owner@example.com'],
                [
                    'name' => 'Hyperdash Store Owner',
                    'phone' => '7000000101',
                    'password' => Hash::make(env('GROCERY_SEEDER_PASSWORD', 'ChangeMe123!')),
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]
            );
            $owner->syncRoles(['restaurant_owner']);
            $brandIds = $this->seedBrands();
            $hasCategorySubcategory = Schema::hasColumn('categories', 'global_subcategory_id');

            foreach ($this->stores() as $storeData) {
                $catalog = $storeData['catalog'];
                unset($storeData['catalog']);

                $store = Restaurant::updateOrCreate(
                    ['slug' => $storeData['slug']],
                    ['owner_id' => $owner->id, ...$storeData]
                );

                foreach ($catalog as $categoryOrder => $categoryData) {
                    $items = $categoryData['items'];
                    unset($categoryData['items']);

                    $parent = null;
                    if (! empty($categoryData['parent'])) {
                        $parent = GlobalMenuCategory::updateOrCreate(
                            ['parent_id' => null, 'slug' => Str::slug($categoryData['parent']), 'service_type' => 'grocery'],
                            ['name' => $categoryData['parent'], 'is_active' => true, 'tax_rate' => 5, 'commission_rate' => 12]
                        );
                    }
                    unset($categoryData['parent']);

                    $globalCategory = GlobalMenuCategory::where('service_type', 'grocery')
                        ->where('slug', Str::slug($categoryData['name']))
                        ->first() ?? new GlobalMenuCategory();
                    $globalCategory->fill([
                        'parent_id' => $parent?->id,
                        'service_type' => 'grocery',
                        'slug' => Str::slug($categoryData['name']),
                        'name' => $categoryData['name'],
                        'display_order' => $categoryOrder + 1,
                        'is_active' => true,
                        'tax_rate' => 5,
                        'commission_rate' => 12,
                    ])->save();

                    $categoryPayload = [
                        'display_order' => $categoryOrder + 1,
                        'global_category_id' => $parent?->id ?? $globalCategory->id,
                        'tax_rate' => $globalCategory->tax_rate,
                        'commission_rate' => $globalCategory->commission_rate,
                        'is_active' => true,
                        'image' => null,
                    ];

                    if ($hasCategorySubcategory) {
                        $categoryPayload['global_subcategory_id'] = $parent ? $globalCategory->id : null;
                    }

                    $category = Category::updateOrCreate(
                        [
                            'restaurant_id' => $store->id,
                            'name' => $categoryData['name'],
                        ],
                        $categoryPayload
                    );

                    $expandedItems = $this->expandItems($items, $categoryData['name']);
                    foreach ($expandedItems as $item) {
                        MenuItem::updateOrCreate(
                            [
                                'restaurant_id' => $store->id,
                                'name' => $item['name'],
                            ],
                            [
                                'category_id' => $category->id,
                                'brand_id' => $brandIds[$item['brand']] ?? null,
                                'sku' => $item['sku'],
                                'description' => $item['description'],
                                'price' => $item['price'],
                                'discounted_price' => $item['discounted_price'] ?? null,
                                'images' => [],
                                'is_veg' => true,
                                'food_type' => 'veg',
                                'is_available' => true,
                                'track_inventory' => true,
                                'stock_quantity' => $item['stock_quantity'],
                                'is_recommended' => $item['is_recommended'] ?? false,
                                'is_bestseller' => $item['is_bestseller'] ?? false,
                                'is_new' => $item['is_new'] ?? false,
                                'preparation_time' => 10,
                                'rating' => $item['rating'] ?? 4.4,
                                'total_orders' => $item['total_orders'] ?? 0,
                                'tags' => $item['tags'] ?? [],
                                'variants' => $item['variants'] ?? [],
                                'color_variants' => $item['color_variants'] ?? [],
                                'custom_fields' => $item['custom_fields'] ?? [],
                                'add_ons' => [],
                                'item_source' => 'custom',
                                'approval_status' => 'approved',
                            ]
                        );
                    }

                    MenuItem::where('restaurant_id', $store->id)
                        ->where('category_id', $category->id)
                        ->whereNotIn('name', array_column($expandedItems, 'name'))
                        ->delete();
                }
            }

            $owner->update([
                'current_restaurant_id' => Restaurant::where('owner_id', $owner->id)
                    ->where('service_type', 'grocery')
                    ->value('id'),
            ]);
        });

        $this->command?->info('Hyperdash stores and items seeded successfully.');
    }

    private function stores(): array
    {
        $common = [
            'service_type' => 'grocery',
            'restaurant_type' => 'delivery',
            'state' => 'Delhi',
            'delivery_radius' => 20,
            'is_open' => true,
            'is_pure_veg' => false,
            'min_order_amount' => 99,
            'delivery_fee' => 25,
            'commission_rate' => 12,
            'commission_calculation_type' => 'percentage',
            'delivery_time' => 25,
            'open_time' => '06:00:00',
            'close_time' => '23:00:00',
            'timezone' => 'Asia/Kolkata',
            'auto_accept_orders' => true,
            'same_day_delivery' => true,
            'rating' => 4.5,
            'total_ratings' => 250,
            'is_featured' => true,
            'is_verified' => true,
            'cuisine' => ['Hyperdash', 'Daily Essentials'],
        ];

        return [
            [
                ...$common,
                'name' => 'FreshBasket Market',
                'slug' => 'freshbasket-market-connaught-place',
                'description' => 'Fresh produce, dairy and daily household essentials.',
                'store_type' => 'supermarket',
                'address' => '12 Inner Circle, Connaught Place',
                'city' => 'New Delhi',
                'pincode' => '110001',
                'latitude' => 28.6315,
                'longitude' => 77.2167,
                'phone' => '7000000111',
                'email' => 'freshbasket@example.com',
                'catalog' => $this->freshBasketCatalog(),
            ],
            [
                ...$common,
                'name' => 'DailyMart Hyperdash',
                'slug' => 'dailymart-grocery-karol-bagh',
                'description' => 'Value essentials, packaged foods and home-care products.',
                'store_type' => 'hypermarket',
                'address' => '18 Ajmal Khan Road, Karol Bagh',
                'city' => 'New Delhi',
                'pincode' => '110005',
                'latitude' => 28.6519,
                'longitude' => 77.1909,
                'phone' => '7000000121',
                'email' => 'dailymart@example.com',
                'rating' => 4.3,
                'total_ratings' => 184,
                'catalog' => $this->dailyMartCatalog(),
            ],
            [
                ...$common,
                'name' => 'GreenCart Organics',
                'slug' => 'greencart-organics-saket',
                'description' => 'Organic fruits, vegetables, grains and mindful pantry goods.',
                'store_type' => 'organic',
                'address' => 'Saket District Centre, Saket',
                'city' => 'New Delhi',
                'pincode' => '110017',
                'latitude' => 28.5286,
                'longitude' => 77.2194,
                'phone' => '7000000131',
                'email' => 'greencart@example.com',
                'rating' => 4.7,
                'total_ratings' => 312,
                'catalog' => $this->greenCartCatalog(),
            ],
            [
                ...$common,
                'name' => 'Metro Value Store',
                'slug' => 'metro-value-store-lajpat-nagar',
                'description' => 'Daily essentials, personal care, home essentials and everyday value packs.',
                'store_type' => 'hypermarket',
                'address' => 'Central Market, Lajpat Nagar II',
                'city' => 'New Delhi',
                'pincode' => '110024',
                'latitude' => 28.5677,
                'longitude' => 77.2433,
                'phone' => '7000000141',
                'email' => 'metrovalue@example.com',
                'catalog' => $this->dailyMartCatalog(),
            ],
            [
                ...$common,
                'name' => 'StyleCart Fashion',
                'slug' => 'stylecart-fashion-vasant-kunj',
                'description' => 'Fashion essentials with size and colour choices for the whole family.',
                'store_type' => 'fashion',
                'address' => 'Nelson Mandela Marg, Vasant Kunj',
                'city' => 'New Delhi',
                'pincode' => '110070',
                'latitude' => 28.5413,
                'longitude' => 77.1558,
                'phone' => '7000000151',
                'email' => 'stylecart@example.com',
                'catalog' => $this->fashionCatalog(),
            ],
        ];
    }

    private function freshBasketCatalog(): array
    {
        return [
            ['parent' => 'Fruits & Vegetables', 'name' => 'Fresh Fruits', 'items' => [
                $this->item('Fresh Banana', 'Naturally ripened bananas, 1 kg', 65, 59, ['fruit', 'fresh'], true),
                $this->item('Red Apples', 'Crisp premium apples, 1 kg', 220, 199, ['fruit', 'fresh']),
                $this->item('Farm Tomatoes', 'Fresh red tomatoes, 1 kg', 55, null, ['vegetable', 'fresh']),
                $this->item('Potatoes', 'Everyday cooking potatoes, 1 kg', 45, null, ['vegetable']),
            ]],
            ['parent' => 'Dairy, Bread & Eggs', 'name' => 'Milk, Bread & Eggs', 'items' => [
                $this->item('Full Cream Milk', 'Fresh full cream milk, 1 litre', 68, null, ['dairy'], true),
                $this->item('Whole Wheat Bread', 'Soft whole wheat bread, 400 g', 55, 49, ['bakery']),
                $this->item('Fresh Paneer', 'Soft fresh paneer, 200 g', 95, null, ['dairy']),
                $this->item('Farm Eggs', 'Protein-rich white eggs, pack of 6', 72, null, ['eggs']),
            ]],
        ];
    }

    private function dailyMartCatalog(): array
    {
        return [
            ['parent' => 'Staples', 'name' => 'Atta, Rice & Dal', 'items' => [
                $this->item('Whole Wheat Atta', 'Stone-ground wheat flour, 5 kg', 295, 269, ['flour', 'staples'], true),
                $this->item('Basmati Rice', 'Long-grain everyday basmati rice, 5 kg', 650, 599, ['rice', 'staples']),
                $this->item('Toor Dal', 'Unpolished pigeon pea lentils, 1 kg', 185, 169, ['pulses']),
                $this->item('Sunflower Oil', 'Refined sunflower cooking oil, 1 litre', 145, 135, ['oil']),
            ]],
            ['parent' => 'Snacks & Beverages', 'name' => 'Chips, Tea & Juices', 'items' => [
                $this->item('Masala Potato Chips', 'Crunchy masala chips, 90 g', 40, null, ['snacks']),
                $this->item('Roasted Almonds', 'Lightly salted roasted almonds, 200 g', 320, 289, ['nuts']),
                $this->item('Orange Juice', 'No-added-sugar orange juice, 1 litre', 125, 110, ['beverage']),
                $this->item('Assam Tea', 'Strong Assam tea leaves, 500 g', 260, 239, ['tea']),
            ]],
            ['parent' => 'Home Care', 'name' => 'Cleaning Essentials', 'items' => [
                $this->item('Laundry Detergent', 'Machine-wash detergent powder, 1 kg', 210, 189, ['cleaning']),
                $this->item('Dishwash Liquid', 'Lemon dishwash liquid, 750 ml', 165, 149, ['cleaning']),
            ]],
        ];
    }

    private function greenCartCatalog(): array
    {
        return [
            ['parent' => 'Organic Produce', 'name' => 'Organic Fruits & Vegetables', 'items' => [
                $this->item('Organic Spinach', 'Pesticide-conscious spinach, 250 g', 65, 59, ['organic', 'greens'], true),
                $this->item('Organic Carrots', 'Sweet and crunchy carrots, 500 g', 90, 79, ['organic', 'vegetable']),
                $this->item('Avocado', 'Ready-to-ripen avocado, pack of 2', 240, 219, ['fruit', 'premium']),
                $this->item('Tender Coconut', 'Fresh tender coconut, one piece', 85, null, ['beverage', 'fresh']),
            ]],
            ['parent' => 'Healthy Pantry', 'name' => 'Breakfast & Spreads', 'items' => [
                $this->item('Organic Brown Rice', 'Whole-grain brown rice, 1 kg', 175, 159, ['organic', 'rice']),
                $this->item('Rolled Oats', 'Whole-grain rolled oats, 500 g', 155, 139, ['breakfast']),
                $this->item('Natural Peanut Butter', 'Unsweetened crunchy peanut butter, 340 g', 275, 249, ['spread', 'protein'], true),
                $this->item('Raw Forest Honey', 'Unprocessed forest honey, 500 g', 395, 359, ['honey', 'natural']),
            ]],
        ];
    }

    private function item(
        string $name,
        string $description,
        float $price,
        ?float $discountedPrice = null,
        array $tags = [],
        bool $bestseller = false
    ): array {
        return [
            'name' => $name,
            'description' => $description,
            'price' => $price,
            'discounted_price' => $discountedPrice,
            'tags' => $tags,
            'is_bestseller' => $bestseller,
            'is_recommended' => $bestseller,
            'rating' => $bestseller ? 4.7 : 4.4,
            'total_orders' => $bestseller ? 120 : 45,
        ];
    }

    private function fashionCatalog(): array
    {
        return [
            ['parent' => 'Fashion', 'name' => 'Women Clothing', 'items' => [
                $this->fashionItem('Cotton Kurta', 'Breathable everyday cotton kurta', 899, 749),
                $this->fashionItem('Classic T-Shirt', 'Soft round-neck casual t-shirt', 599, 449),
                $this->fashionItem('Straight Fit Jeans', 'Mid-rise straight fit denim', 1499, 1199),
                $this->fashionItem('Printed Dress', 'Comfortable printed day dress', 1299, 999),
                $this->fashionItem('Lightweight Jacket', 'Layer-ready lightweight jacket', 1899, 1499),
            ]],
            ['parent' => 'Fashion', 'name' => 'Men Clothing', 'items' => [
                $this->fashionItem('Oxford Shirt', 'Regular-fit cotton Oxford shirt', 1199, 899),
                $this->fashionItem('Polo T-Shirt', 'Pique cotton polo t-shirt', 899, 699),
                $this->fashionItem('Slim Fit Jeans', 'Stretch slim-fit denim jeans', 1599, 1299),
                $this->fashionItem('Chino Trousers', 'Tapered cotton chino trousers', 1399, 1099),
                $this->fashionItem('Casual Hoodie', 'Soft fleece casual hoodie', 1499, 1199),
            ]],
            ['parent' => 'Fashion', 'name' => 'Footwear', 'items' => [
                $this->fashionItem('Running Shoes', 'Cushioned everyday running shoes', 2299, 1899),
                $this->fashionItem('Casual Sneakers', 'Low-top lace-up sneakers', 1999, 1599),
                $this->fashionItem('Comfort Sandals', 'Lightweight comfort sandals', 999, 799),
                $this->fashionItem('Formal Shoes', 'Classic lace-up formal shoes', 2499, 2099),
                $this->fashionItem('Everyday Slippers', 'Soft sole everyday slippers', 499, 399),
            ]],
            ['parent' => 'Fashion', 'name' => 'Fashion Accessories', 'items' => [
                $this->fashionItem('Canvas Backpack', 'Multi-pocket canvas backpack', 1299, 999),
                $this->fashionItem('Classic Belt', 'Adjustable classic buckle belt', 699, 549),
                $this->fashionItem('Everyday Cap', 'Adjustable cotton everyday cap', 499, 349),
                $this->fashionItem('Printed Scarf', 'Lightweight printed scarf', 599, 449),
                $this->fashionItem('Travel Wallet', 'Compact travel wallet', 799, 599),
            ]],
        ];
    }

    private function fashionItem(string $name, string $description, float $price, float $discountedPrice): array
    {
        return [
            ...$this->item($name, $description, $price, $discountedPrice, ['fashion']),
            'variants' => [
                ['name' => 'S', 'price' => 0], ['name' => 'M', 'price' => 0],
                ['name' => 'L', 'price' => 0], ['name' => 'XL', 'price' => 100],
                ['name' => 'XXL', 'price' => 150], ['name' => 'XXXL', 'price' => 200],
            ],
            'color_variants' => [
                ['name' => 'Black', 'hex' => '#111111', 'price_mode' => 'same', 'price' => null, 'is_available' => true],
                ['name' => 'Navy', 'hex' => '#1E3A5F', 'price_mode' => 'same', 'price' => null, 'is_available' => true],
                ['name' => 'Olive', 'hex' => '#647044', 'price_mode' => 'custom', 'price' => $discountedPrice + 50, 'is_available' => true],
            ],
            'custom_fields' => [['name' => 'Material', 'value' => 'Cotton blend'], ['name' => 'Care', 'value' => 'Machine wash']],
        ];
    }

    private function expandItems(array $items, string $category): array
    {
        $brands = $this->brandsForCategory($category);
        $descriptors = str_contains($category, 'Clothing') || in_array($category, ['Footwear', 'Fashion Accessories'], true)
            ? ['Black', 'Navy', 'Olive', 'Maroon', 'Beige', 'Slim Fit', 'Regular Fit', 'Classic', 'Premium', 'Everyday']
            : ['500 g', '1 kg', '2 kg', '5 kg', 'Value Pack', 'Family Pack', 'Classic', 'Premium', 'Daily Choice', 'Select', 'Fresh Pack', 'Economy Pack', 'Organic Choice'];
        $expanded = [];
        for ($index = 0; $index < 10; $index++) {
            $base = $items[$index % count($items)];
            $brand = $brands[$index % count($brands)];
            $descriptor = $descriptors[intdiv($index, count($items)) % count($descriptors)];
            $base['brand'] = $brand;
            $base['name'] = "$brand {$base['name']} $descriptor";
            $base['sku'] = strtoupper(Str::slug($category, '-')).'-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
            $base['stock_quantity'] = 20 + (($index * 7) % 81);
            $base['price'] = round($base['price'] * (1 + (($index % 5) * 0.04)), 2);
            if ($base['discounted_price'] !== null) {
                $base['discounted_price'] = round(min($base['discounted_price'], $base['price'] * 0.9), 2);
            }
            $expanded[] = $base;
        }

        return $expanded;
    }

    private function seedBrands(): array
    {
        return collect($this->allBrandNames())->mapWithKeys(function (string $name) {
            $brand = Brand::updateOrCreate(
                ['service_type' => 'grocery', 'slug' => Str::slug($name)],
                ['name' => $name, 'is_active' => true]
            );

            return [$name => $brand->id];
        })->all();
    }

    private function allBrandNames(): array
    {
        return collect([
            'Fresho', 'Safal', 'Otipy', 'FreshBasket', 'Natureland',
            'Amul', 'Mother Dairy', 'Britannia', 'Harvest Gold', 'Eggoz',
            'Aashirvaad', 'Tata Sampann', 'India Gate', 'Fortune', 'Daawat',
            'Haldirams', 'Bikaji', 'Lays', 'Paper Boat', 'Tata Tea',
            'Surf Excel', 'Vim', 'Lizol', 'Harpic', 'Godrej',
            '24 Mantra', 'Organic Tattva', 'Conscious Food', 'Pro Nature', 'True Elements',
            'Saffola', 'Bagrrys', 'Pintola', 'Dabur', 'Patanjali',
            'Biba', 'W for Woman', 'Aurelia', 'Libas', 'Global Desi',
            'Peter England', 'Allen Solly', 'Van Heusen', 'Louis Philippe', 'Mufti',
            'Campus', 'Bata', 'Sparx', 'Red Tape', 'Paragon',
            'Wildcraft', 'Skybags', 'Fastrack', 'Lavie', 'American Tourister',
        ])->unique()->values()->all();
    }

    private function brandsForCategory(string $category): array
    {
        return match ($category) {
            'Fresh Fruits' => ['Fresho', 'Safal', 'Otipy', 'FreshBasket', 'Natureland'],
            'Milk, Bread & Eggs' => ['Amul', 'Mother Dairy', 'Britannia', 'Harvest Gold', 'Eggoz'],
            'Atta, Rice & Dal' => ['Aashirvaad', 'Tata Sampann', 'India Gate', 'Fortune', 'Daawat'],
            'Chips, Tea & Juices' => ['Haldirams', 'Bikaji', 'Lays', 'Paper Boat', 'Tata Tea'],
            'Cleaning Essentials' => ['Surf Excel', 'Vim', 'Lizol', 'Harpic', 'Godrej'],
            'Organic Fruits & Vegetables' => ['24 Mantra', 'Organic Tattva', 'Natureland', 'Pro Nature', 'FreshBasket'],
            'Breakfast & Spreads' => ['Saffola', 'Bagrrys', 'Pintola', 'Dabur', 'True Elements'],
            'Women Clothing' => ['Biba', 'W for Woman', 'Aurelia', 'Libas', 'Global Desi'],
            'Men Clothing' => ['Peter England', 'Allen Solly', 'Van Heusen', 'Louis Philippe', 'Mufti'],
            'Footwear' => ['Campus', 'Bata', 'Sparx', 'Red Tape', 'Paragon'],
            'Fashion Accessories' => ['Wildcraft', 'Skybags', 'Fastrack', 'Lavie', 'American Tourister'],
            default => ['Tata Sampann', 'Patanjali', 'FreshBasket', 'Natureland', 'Godrej'],
        };
    }
}

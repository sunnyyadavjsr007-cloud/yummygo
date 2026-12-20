<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class DemoCredentialSeeder extends Seeder
{
    private const PASSWORD = 'Demo@12345';

    public function run(): void
    {
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('restaurant_owner', 'web');

        $admin = $this->demoUser(
            'Demo Admin',
            'demo.admin@example.com',
            '+919900000001',
            'admin'
        );

        // Demo Customer account is kept active (used by seeded demo orders elsewhere)
        // but is intentionally not advertised in the login page's demo credentials list.
        $this->demoUser(
            'Demo Customer',
            'demo.customer@example.com',
            '+919900000004',
            'customer'
        );

        $restaurantSeller = $this->demoUser(
            'Demo Restaurant Seller',
            'demo.restaurant@example.com',
            '+919900000002',
            'restaurant_owner'
        );

        $grocerySeller = $this->demoUser(
            'Demo Grocery Seller',
            'demo.grocery@example.com',
            '+919900000003',
            'restaurant_owner'
        );

        $restaurantStore = $this->demoStore($restaurantSeller, [
            'name' => 'Demo Restaurant Bistro',
            'slug' => 'demo-restaurant-bistro',
            'description' => 'Read-only restaurant store for product demos.',
            'address' => 'Demo Street, Central Market',
            'city' => 'Demo City',
            'state' => 'Demo State',
            'pincode' => '110001',
            'phone' => '+919900000102',
            'email' => 'demo.restaurant.store@example.com',
            'cuisine' => ['Indian', 'Fast Food'],
            'restaurant_type' => 'delivery',
            'service_type' => 'food',
            'store_type' => null,
            'delivery_time' => 30,
            'commission_rate' => 15,
            'open_time' => '09:00:00',
            'close_time' => '23:00:00',
        ]);

        $groceryStore = $this->demoStore($grocerySeller, [
            'name' => 'Demo Grocery Market',
            'slug' => 'demo-grocery-market',
            'description' => 'Read-only grocery store for product demos.',
            'address' => 'Demo Avenue, Fresh Plaza',
            'city' => 'Demo City',
            'state' => 'Demo State',
            'pincode' => '110002',
            'phone' => '+919900000103',
            'email' => 'demo.grocery.store@example.com',
            'cuisine' => ['Grocery', 'Daily Essentials'],
            'restaurant_type' => 'delivery',
            'service_type' => 'grocery',
            'store_type' => 'grocery',
            'delivery_time' => 20,
            'commission_rate' => 12,
            'open_time' => '06:00:00',
            'close_time' => '23:00:00',
        ]);

        $restaurantSeller->forceFill(['current_restaurant_id' => $restaurantStore->id])->save();
        $grocerySeller->forceFill(['current_restaurant_id' => $groceryStore->id])->save();
        $this->seedRestaurantMenu($restaurantStore);
        $this->copyGroceryStoreCatalog($grocerySeller, $groceryStore);

        $credentials = [
            [
                'label' => 'Admin Demo',
                'panel' => 'Admin Panel',
                'email' => $admin->email,
                'phone' => $admin->phone,
                'password' => self::PASSWORD,
                'role' => 'admin',
                'login_path' => '/login',
                'panel_path' => '/admin/dashboard',
            ],
            [
                'label' => 'Restaurant Seller Demo',
                'panel' => 'Restaurant Seller Panel',
                'email' => $restaurantSeller->email,
                'phone' => $restaurantSeller->phone,
                'password' => self::PASSWORD,
                'role' => 'restaurant_owner',
                'login_path' => '/login',
                'panel_path' => '/restaurant/dashboard',
            ],
            [
                'label' => 'Grocery Seller Demo',
                'panel' => 'Grocery Seller Panel',
                'email' => $grocerySeller->email,
                'phone' => $grocerySeller->phone,
                'password' => self::PASSWORD,
                'role' => 'restaurant_owner',
                'login_path' => '/login',
                'panel_path' => '/restaurant/dashboard',
            ],
        ];

        AppSetting::updateOrCreate(
            ['key' => 'demo_credentials_enabled'],
            ['value' => '1', 'type' => 'boolean', 'description' => 'Show seeded demo credentials in settings.']
        );

        AppSetting::updateOrCreate(
            ['key' => 'demo_credentials'],
            [
                'value' => json_encode($credentials, JSON_UNESCAPED_SLASHES),
                'type' => 'json',
                'description' => 'Seeded read-only demo login credentials.',
            ]
        );

        Cache::forget('app_settings');

        $this->command?->info('Demo credentials seeded: demo.admin@example.com, demo.restaurant@example.com, demo.grocery@example.com / '.self::PASSWORD);
    }

    private function demoUser(string $name, string $email, string $phone, string $role): User
    {
        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'phone' => $phone,
                'password' => Hash::make(self::PASSWORD),
                'is_active' => true,
                'is_demo' => true,
                'email_verified_at' => now(),
            ]
        );

        $user->syncRoles([$role]);

        return $user;
    }

    private function demoStore(User $owner, array $attributes): Restaurant
    {
        return Restaurant::updateOrCreate(
            ['slug' => $attributes['slug']],
            array_merge([
                'owner_id' => $owner->id,
                'latitude' => 28.61390000,
                'longitude' => 77.20900000,
                'delivery_radius' => 15,
                'is_open' => true,
                'is_pure_veg' => false,
                'min_order_amount' => 0,
                'delivery_fee' => 0,
                'commission_calculation_type' => 'percentage',
                'rating' => 4.5,
                'total_ratings' => 128,
                'is_featured' => false,
                'is_verified' => true,
                'timezone' => config('app.timezone', 'Asia/Kolkata'),
                'auto_accept_orders' => false,
                'auto_print_new_orders' => false,
                'same_day_delivery' => true,
            ], $attributes)
        );
    }

    /**
     * The grocery demo store's catalog is copied from an existing seeded grocery store
     * (copyGroceryStoreCatalog below). There's no equivalent real food store to copy from,
     * so the restaurant demo store gets a small, hardcoded, self-contained menu instead —
     * this also means it doesn't depend on any other seeder having already run first.
     */
    private function seedRestaurantMenu(Restaurant $store): void
    {
        $menu = [
            'Starters' => [
                ['name' => 'Paneer Tikka', 'description' => 'Chargrilled cottage cheese cubes marinated in smoky spices.', 'price' => 220, 'discounted_price' => 199, 'is_veg' => true, 'is_recommended' => true],
                ['name' => 'Chicken 65', 'description' => 'Deep-fried spicy chicken bites tossed in curry leaves and chilli.', 'price' => 260, 'discounted_price' => null, 'is_veg' => false, 'is_spicy' => true],
                ['name' => 'Veg Spring Rolls', 'description' => 'Crispy rolls stuffed with julienned vegetables, served with chilli dip.', 'price' => 180, 'discounted_price' => null, 'is_veg' => true],
            ],
            'Main Course' => [
                ['name' => 'Butter Chicken', 'description' => 'Tandoori chicken simmered in a rich tomato and butter gravy.', 'price' => 340, 'discounted_price' => 309, 'is_veg' => false, 'is_bestseller' => true],
                ['name' => 'Paneer Butter Masala', 'description' => 'Cottage cheese in a velvety tomato-cashew gravy.', 'price' => 300, 'discounted_price' => null, 'is_veg' => true, 'is_recommended' => true],
                ['name' => 'Dal Makhani', 'description' => 'Slow-cooked black lentils finished with cream and butter.', 'price' => 240, 'discounted_price' => null, 'is_veg' => true],
            ],
            'Biryani & Rice' => [
                ['name' => 'Hyderabadi Chicken Biryani', 'description' => 'Fragrant basmati rice layered and dum-cooked with spiced chicken.', 'price' => 320, 'discounted_price' => 289, 'is_veg' => false, 'is_bestseller' => true, 'is_spicy' => true],
                ['name' => 'Veg Dum Biryani', 'description' => 'Basmati rice dum-cooked with mixed vegetables and saffron.', 'price' => 260, 'discounted_price' => null, 'is_veg' => true],
                ['name' => 'Jeera Rice', 'description' => 'Steamed basmati rice tempered with cumin and ghee.', 'price' => 150, 'discounted_price' => null, 'is_veg' => true],
            ],
            'Breads' => [
                ['name' => 'Butter Naan', 'description' => 'Tandoor-baked leavened bread brushed with butter.', 'price' => 60, 'discounted_price' => null, 'is_veg' => true],
                ['name' => 'Garlic Naan', 'description' => 'Tandoor-baked naan topped with fresh garlic and coriander.', 'price' => 70, 'discounted_price' => null, 'is_veg' => true],
            ],
            'Desserts' => [
                ['name' => 'Gulab Jamun', 'description' => 'Warm milk-solid dumplings soaked in cardamom sugar syrup.', 'price' => 110, 'discounted_price' => 99, 'is_veg' => true, 'is_new' => true],
                ['name' => 'Gajar Ka Halwa', 'description' => 'Slow-cooked carrot pudding with ghee, nuts, and cardamom.', 'price' => 130, 'discounted_price' => null, 'is_veg' => true],
            ],
            'Beverages' => [
                ['name' => 'Masala Chaas', 'description' => 'Spiced buttermilk with roasted cumin and fresh mint.', 'price' => 60, 'discounted_price' => null, 'is_veg' => true],
                ['name' => 'Mango Lassi', 'description' => 'Chilled yoghurt smoothie blended with ripe mango pulp.', 'price' => 90, 'discounted_price' => null, 'is_veg' => true, 'is_recommended' => true],
            ],
        ];

        $displayOrder = 0;
        $copiedNames = [];

        foreach ($menu as $categoryName => $items) {
            $category = Category::updateOrCreate(
                ['restaurant_id' => $store->id, 'name' => $categoryName],
                ['display_order' => $displayOrder++, 'is_active' => true]
            );

            foreach ($items as $item) {
                $copiedNames[] = $item['name'];

                MenuItem::updateOrCreate(
                    ['restaurant_id' => $store->id, 'name' => $item['name']],
                    [
                        'category_id' => $category->id,
                        'description' => $item['description'],
                        'price' => $item['price'],
                        'discounted_price' => $item['discounted_price'] ?? null,
                        'images' => [],
                        'is_veg' => $item['is_veg'],
                        'food_type' => $item['is_veg'] ? 'veg' : 'non-veg',
                        'is_available' => true,
                        'track_inventory' => false,
                        'is_recommended' => $item['is_recommended'] ?? false,
                        'is_bestseller' => $item['is_bestseller'] ?? false,
                        'is_new' => $item['is_new'] ?? false,
                        'is_spicy' => $item['is_spicy'] ?? false,
                        'is_combo' => false,
                        'approval_status' => 'approved',
                        'rating' => 4.3,
                        'total_orders' => random_int(15, 120),
                    ]
                );
            }
        }

        Category::query()
            ->where('restaurant_id', $store->id)
            ->whereNotIn('name', array_keys($menu))
            ->delete();

        MenuItem::query()
            ->where('restaurant_id', $store->id)
            ->whereNotIn('name', $copiedNames)
            ->delete();
    }

    private function copyGroceryStoreCatalog(User $demoOwner, Restaurant $demoStore): void
    {
        $sourceOwner = User::query()
            ->where('email', 'grocery.owner@example.com')
            ->first();

        if (! $sourceOwner) {
            return;
        }

        $sourceStore = Restaurant::query()
            ->where('owner_id', $sourceOwner->id)
            ->where('service_type', 'grocery')
            ->when($sourceOwner->current_restaurant_id, fn ($query) => $query->orderByRaw('id = ? desc', [$sourceOwner->current_restaurant_id]))
            ->with([
                'categories' => fn ($query) => $query->orderBy('display_order')->orderBy('name'),
                'menuItems',
            ])
            ->first();

        if (! $sourceStore) {
            return;
        }

        DB::transaction(function () use ($demoOwner, $demoStore, $sourceStore): void {
            $demoStore->forceFill([
                'owner_id' => $demoOwner->id,
                'description' => $sourceStore->description ?: $demoStore->description,
                'cuisine' => $sourceStore->cuisine ?: $demoStore->cuisine,
                'restaurant_type' => $sourceStore->restaurant_type ?: $demoStore->restaurant_type,
                'service_type' => 'grocery',
                'store_type' => $sourceStore->store_type ?: $demoStore->store_type,
                'delivery_radius' => $sourceStore->delivery_radius ?: $demoStore->delivery_radius,
                'min_order_amount' => $sourceStore->min_order_amount,
                'delivery_fee' => $sourceStore->delivery_fee,
                'commission_rate' => $sourceStore->commission_rate,
                'commission_calculation_type' => $sourceStore->commission_calculation_type,
                'delivery_time' => $sourceStore->delivery_time,
                'open_time' => $sourceStore->open_time,
                'close_time' => $sourceStore->close_time,
                'weekly_timings' => $sourceStore->weekly_timings,
                'timezone' => $sourceStore->timezone ?: $demoStore->timezone,
                'auto_accept_orders' => $sourceStore->auto_accept_orders,
                'same_day_delivery' => $sourceStore->same_day_delivery,
                'rating' => $sourceStore->rating,
                'total_ratings' => $sourceStore->total_ratings,
                'logo_image' => $sourceStore->logo_image,
                'banner_image' => $sourceStore->banner_image,
                'cover_image' => $sourceStore->cover_image,
                'is_open' => true,
                'is_verified' => true,
            ])->save();

            $categoryIdsBySourceId = [];
            $sourceCategoryIds = [];

            foreach ($sourceStore->categories as $sourceCategory) {
                $sourceCategoryIds[] = $sourceCategory->id;

                $category = Category::updateOrCreate(
                    [
                        'restaurant_id' => $demoStore->id,
                        'name' => $sourceCategory->name,
                    ],
                    [
                        'global_category_id' => $sourceCategory->global_category_id,
                        'global_subcategory_id' => $sourceCategory->global_subcategory_id,
                        'image' => $sourceCategory->image,
                        'tax_rate' => $sourceCategory->tax_rate,
                        'commission_rate' => $sourceCategory->commission_rate,
                        'display_order' => $sourceCategory->display_order,
                        'is_active' => $sourceCategory->is_active,
                    ]
                );

                $categoryIdsBySourceId[$sourceCategory->id] = $category->id;
            }

            Category::query()
                ->where('restaurant_id', $demoStore->id)
                ->whereNotIn('name', $sourceStore->categories->pluck('name')->all())
                ->delete();

            $copiedProductNames = [];
            $sourceStore->menuItems
                ->sortBy('name')
                ->each(function (MenuItem $sourceItem) use ($demoStore, $categoryIdsBySourceId, &$copiedProductNames): void {
                    $copiedProductNames[] = $sourceItem->name;

                    MenuItem::updateOrCreate(
                        [
                            'restaurant_id' => $demoStore->id,
                            'name' => $sourceItem->name,
                        ],
                        [
                            'master_menu_item_id' => $sourceItem->master_menu_item_id,
                            'item_source' => $sourceItem->item_source,
                            'category_id' => $categoryIdsBySourceId[$sourceItem->category_id] ?? null,
                            'cuisine_id' => $sourceItem->cuisine_id,
                            'brand_id' => $sourceItem->brand_id,
                            'sku' => $sourceItem->sku,
                            'description' => $sourceItem->description,
                            'price' => $sourceItem->price,
                            'discounted_price' => $sourceItem->discounted_price,
                            'images' => $sourceItem->images,
                            'is_veg' => $sourceItem->is_veg,
                            'food_type' => $sourceItem->food_type,
                            'is_available' => $sourceItem->is_available,
                            'track_inventory' => $sourceItem->track_inventory,
                            'stock_quantity' => $sourceItem->stock_quantity,
                            'replacement_available' => $sourceItem->replacement_available,
                            'replacement_policy' => $sourceItem->replacement_policy,
                            'custom_fields' => $sourceItem->custom_fields,
                            'color_variants' => $sourceItem->color_variants,
                            'is_recommended' => $sourceItem->is_recommended,
                            'is_bestseller' => $sourceItem->is_bestseller,
                            'is_new' => $sourceItem->is_new,
                            'is_spicy' => $sourceItem->is_spicy,
                            'is_combo' => $sourceItem->is_combo,
                            'availability_schedule' => $sourceItem->availability_schedule,
                            'approval_status' => $sourceItem->approval_status ?: 'approved',
                            'preparation_time' => $sourceItem->preparation_time,
                            'rating' => $sourceItem->rating,
                            'total_orders' => $sourceItem->total_orders,
                            'tags' => $sourceItem->tags,
                            'variants' => $sourceItem->variants,
                            'add_ons' => $sourceItem->add_ons,
                        ]
                    );
                });

            MenuItem::query()
                ->where('restaurant_id', $demoStore->id)
                ->whereNotIn('name', $copiedProductNames)
                ->delete();
        });
    }
}

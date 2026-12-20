<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MenuItemResource;
use App\Models\DeliveryChargeSetting;
use App\Models\Restaurant;
use App\Models\MenuItem;
use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MenuController extends Controller
{
    public function index(Request $request, $restaurantId)
    {
        try {
            $restaurant = Restaurant::find($restaurantId);
            if (! $restaurant) {
                return response()->json([
                    'success' => false,
                    'message' => 'This store is no longer available.',
                    'data' => [
                        'restaurant' => null,
                        'menu_items' => [],
                        'categories' => [],
                    ],
                ], 404);
            }
            
            // The store's own categories and subcategories (parent_id, cuisine_id), for its page and its menu filter only.
            $categories = $restaurant->categories()
                ->where('is_active', true)
                ->with(['cuisine:id,name', 'menuItems' => function($q) {
                    $q->with(['cuisine', 'brand', 'masterMenuItem'])
                        ->where('is_available', true)
                        ->where(function ($statusQuery) {
                            $statusQuery->whereNull('approval_status')
                                ->orWhere('approval_status', 'approved');
                        });
                }])
                ->orderBy('display_order')
                ->orderBy('name')
                ->get();

            // Each main category is followed by its subcategories, and a subcategory reads "Main › Sub" so the apps and the web
            // group and filter by it without any change of their own.
            $byId = $categories->keyBy('id');
            $ordered = collect();
            foreach ($categories->whereNull('parent_id') as $main) {
                $ordered->push($main);
                foreach ($categories->where('parent_id', $main->id) as $child) {
                    $ordered->push($child);
                }
            }
            foreach ($categories->whereNotNull('parent_id')->whereNotIn('parent_id', $byId->keys()) as $orphan) {
                $ordered->push($orphan);
            }
            $categories = $ordered->values();
            foreach ($categories as $category) {
                $parent = $category->parent_id ? $byId->get($category->parent_id) : null;
                $category->setAttribute('parent_name', $parent?->name);
                $category->setAttribute('display_name', $parent ? $parent->name . ' › ' . $category->name : $category->name);
                $category->setAttribute('cuisine_name', $category->cuisine?->name);
            }

            // Flatten menu items for Flutter app compatibility
            $menuItems = [];
            foreach ($categories as $category) {
                if ($category->menuItems) {
                    foreach ($category->menuItems as $item) {
                        $item->category_name = $category->display_name;
                        $item->category_id = $category->id;
                        $item->cuisine_name = $item->cuisine?->name;
                        $menuItems[] = $item;
                    }
                }
            }

            $uncategorizedItems = MenuItem::where('restaurant_id', $restaurantId)
                ->whereNull('category_id')
                ->where('is_available', true)
                ->where(function ($statusQuery) {
                    $statusQuery->whereNull('approval_status')
                        ->orWhere('approval_status', 'approved');
                })
                ->with(['cuisine', 'brand', 'masterMenuItem'])
                ->get();

            foreach ($uncategorizedItems as $item) {
                $item->category_name = 'Uncategorized';
                $item->category_id = null;
                $item->cuisine_name = $item->cuisine?->name;
                $menuItems[] = $item;
            }

            $serializedMenuItems = MenuItemResource::collection(collect($menuItems))->resolve();

            $freeDeliveryThreshold = DeliveryChargeSetting::getFreeDeliveryThreshold(
                $restaurant->id,
                $request->query('lat'),
                $request->query('lng')
            );
            $resolveImg = static function (?string $path): ?string {
                if (! $path) {
                    return null;
                }
                return Str::startsWith($path, ['http://', 'https://'])
                    ? $path
                    : MediaStorage::url($path);
            };
            $totalRatings = (int) ($restaurant->total_ratings ?? 0);

            return response()->json([
                'success' => true,
                'data' => [
                    'restaurant' => [
                        'id' => $restaurant->id,
                        'name' => $restaurant->name,
                        'is_open' => $restaurant->isOpenNow(),
                        'is_pure_veg' => (bool) ($restaurant->is_pure_veg ?? false),
                        'rating' => $totalRatings >= 3 ? (float) ($restaurant->rating ?? 0) : ($restaurant->rating !== null ? (float) $restaurant->rating : null),
                        'total_ratings' => $totalRatings,
                        'delivery_time' => $restaurant->delivery_time,
                        'delivery_fee' => $restaurant->delivery_fee !== null ? (float) $restaurant->delivery_fee : null,
                        'min_order_amount' => $restaurant->min_order_amount !== null ? (float) $restaurant->min_order_amount : null,
                        'free_delivery_threshold' => ($freeDeliveryThreshold !== null && (float) $freeDeliveryThreshold > 0)
                            ? round((float) $freeDeliveryThreshold, 2)
                            : null,
                        'city' => $restaurant->city,
                        'address' => $restaurant->address,
                        'banner_image' => $resolveImg($restaurant->banner_image),
                        'logo_image' => $resolveImg($restaurant->logo_image),
                    ],
                    'menu_items' => $serializedMenuItems,
                    'categories' => $categories,
                ]
            ]);
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'This store is no longer available.',
                'data' => [
                    'restaurant' => null,
                    'menu_items' => [],
                    'categories' => [],
                ],
            ], 404);
        } catch (\Exception $e) {
            \Log::error('Menu loading error', [
                'restaurant_id' => $restaurantId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to load menu: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function show($restaurantId, $itemId)
    {
        try {
            $item = MenuItem::where('restaurant_id', $restaurantId)
                ->where('id', $itemId)
                ->with(['category', 'cuisine', 'brand', 'masterMenuItem'])
                ->firstOrFail();

            return response()->json([
                'success' => true,
                'data' => (new MenuItemResource($item))->resolve()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Menu item not found: ' . $e->getMessage(),
            ], 404);
        }
    }

    public function search(Request $request, $restaurantId)
    {
        try {
            $request->validate([
                'query' => 'required|string|min:2',
            ]);

            $search = trim((string) $request->input('query', ''));
            if ($search === '') {
                return response()->json([
                    'success' => true,
                    'data' => [],
                ]);
            }

            $items = MenuItem::where('restaurant_id', $restaurantId)
                ->where(function ($itemQuery) use ($search) {
                    $itemQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('category', function ($categoryQuery) use ($search) {
                            $categoryQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('cuisine', function ($cuisineQuery) use ($search) {
                            $cuisineQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('slug', 'like', "%{$search}%");
                        });
                })
                ->where('is_available', true)
                ->where(function ($statusQuery) {
                    $statusQuery->whereNull('approval_status')
                        ->orWhere('approval_status', 'approved');
                })
                ->with(['category', 'cuisine', 'brand', 'masterMenuItem'])
                ->limit(50)
                ->get();

            return response()->json([
                'success' => true,
                'data' => MenuItemResource::collection($items)->resolve()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Search failed: ' . $e->getMessage(),
            ], 500);
        }
    }
}

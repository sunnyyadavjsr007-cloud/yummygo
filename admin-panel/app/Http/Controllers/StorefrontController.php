<?php
// app/Http/Controllers/StorefrontController.php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Banner;
use App\Models\DeliveryArea;
use App\Models\DeliveryChargeSetting;
use App\Models\GlobalMenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PartnerApplication;
use App\Models\Promotion;
use App\Models\PromotionCouponCode;
use App\Models\Restaurant;
use App\Models\Review;
use App\Models\Service;
use App\Models\TaxSetting;
use App\Models\Wallet;
use App\Services\HomeSectionService;
use App\Support\GatewayRegistry;
use App\Support\StorefrontPresenter;
use App\Support\StorefrontProductAdapter;
use App\Support\StorefrontStoreAdapter;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function home(Request $request): View
    {
        $service = $this->service($request);
        $categories = $this->categories($service);
        $storeQuery = $this->storeQuery($service);
        $stores = $this->adaptStores(
            $service === 'food'
                ? $storeQuery->get()
                : $storeQuery->limit(12)->get()
        );
        $products = $this->homeProducts($service, 18);
        $banners = $this->banners($service);
        $sectionBanners = $this->placementBanners($service, 'web');
        $frontendSections = $this->frontendSections($request, $service);

        $homePayload = $this->shared($request, compact(
            'service',
            'categories',
            'stores',
            'products',
            'banners',
            'sectionBanners',
            'frontendSections'
        ) + [
            'foodRestaurants' => $stores,
            'foodProducts' => $products,
            'foodCuisines' => $categories,
        ]);

        $selectedHomeLayout = $this->storefrontHomeLayout();
        $homePayload['selectedStorefrontHomeLayout'] = $selectedHomeLayout;
        $homePayload['storefrontHomeLayout'] = $selectedHomeLayout;

        $homeView = $selectedHomeLayout === 'v2' ? 'storefront.home-v2' : 'storefront.home';

        return view($homeView, $homePayload);
    }

    public function serviceSelector(Request $request): View
    {
        return view('storefront.service-selector', $this->shared($request, [
            'service' => $this->service($request),
            'categories' => collect(),
            'serviceCards' => $this->serviceCards($request),
        ]));
    }

    public function serviceRedirect(Request $request, string $service): RedirectResponse
    {
        return redirect()->route('storefront.home', array_filter([
            'service' => $this->normalizeService($service),
            'lat' => $request->input('lat'),
            'lng' => $request->input('lng'),
            'zone' => $request->input('zone'),
        ]));
    }

    public function manifest(Request $request): JsonResponse
    {
        $service = $this->service($request);
        $services = $this->storefrontServices();
        $themeColor = $this->storefrontHomeLayout() === 'v2'
            ? $this->serviceThemeColor($services, $service, '#138A36')
            : '#138A36';
        $appName = trim((string) AppSetting::getValue('app_name', config('app.name', 'Hyperlocal Delivery'))) ?: 'Hyperlocal Delivery';

        return response()->json([
            'name' => $appName,
            'short_name' => Str::limit($appName, 12, ''),
            'description' => 'Food and grocery delivery',
            'start_url' => '/?'.http_build_query(['service' => $service, 'pwa' => 1]),
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait-primary',
            'background_color' => '#f8fafc',
            'theme_color' => $themeColor,
            'icons' => [
                [
                    'src' => '/pwa-icon-512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any maskable',
                ],
            ],
            'shortcuts' => $services
                ->take(4)
                ->map(fn (array $serviceOption) => [
                    'name' => (string) data_get($serviceOption, 'name', data_get($serviceOption, 'label', 'Service')),
                    'short_name' => (string) data_get($serviceOption, 'label', data_get($serviceOption, 'name', 'Service')),
                    'url' => '/?'.http_build_query([
                        'service' => data_get($serviceOption, 'key', data_get($serviceOption, 'slug', 'grocery')),
                        'pwa' => 1,
                    ]),
                ])
                ->values()
                ->all(),
        ])->header('Content-Type', 'application/manifest+json')
            ->header('Cache-Control', 'no-cache, max-age=300');
    }

    public function updateLocation(Request $request): JsonResponse
    {
        $location = trim((string) $request->input('location'));
        $latitude = $request->input('latitude');
        $longitude = $request->input('longitude');
        
        if ($location) {
            session(['delivery_location' => $location]);
        }
        
        if ($latitude && $longitude) {
            session(['delivery_coordinates' => [
                'latitude' => $latitude,
                'longitude' => $longitude,
            ]]);
        }
        
        return response()->json([
            'success' => true,
            'location' => $location,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ]);
    }

    public function search(Request $request): View|JsonResponse
    {
        $service = $this->service($request);
        $search = trim((string) $request->input('q', $request->input('search', '')));
        $sort = (string) $request->input('sort', 'latest');

        $products = $this->productQuery($service)
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhereHas('brand', fn ($brand) => $brand->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('category', fn ($category) => $category->where('name', 'like', "%{$search}%"));
            }))
            ->when($request->boolean('offers'), fn ($query) => $query->whereNotNull('discounted_price')->whereColumn('discounted_price', '<', 'price'))
            ->when($sort === 'price_low', fn ($query) => $query->reorder()->orderByRaw('COALESCE(discounted_price, price) asc'))
            ->when($sort === 'popular', fn ($query) => $query->reorder()->orderByDesc('total_orders')->orderByDesc('is_bestseller'))
            ->when($sort === 'rating', fn ($query) => $query->where('rating', '>=', (float) $request->input('rating', 4))->reorder()->orderByDesc('rating'))
            ->paginate(24)->withQueryString();
        $this->adaptPaginator($products, 'product');

        $stores = $this->adaptStores($this->storeQuery($service)
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            }))
            ->limit(12)->get());

        if ($request->expectsJson()) {
            $query = array_filter([
                'service' => $service,
                'zone' => $request->input('zone'),
            ]);

            return response()->json([
                'products' => collect($products->items())->map(function ($product) use ($query) {
                    $price = (float) data_get($product, 'base_price', data_get($product, 'price', 0));
                    $compare = data_get($product, 'compare_price');
                    $compare = $compare !== null ? (float) $compare : null;
                    $discountPercent = $compare && $compare > $price
                        ? (int) round((($compare - $price) / $compare) * 100)
                        : null;

                    return [
                        'type' => 'product',
                        'id' => data_get($product, 'id'),
                        'name' => data_get($product, 'name'),
                        'subtitle' => data_get($product, 'store.name') ?: data_get($product, 'restaurant_name'),
                        'image' => StorefrontPresenter::productImage($product),
                        'price' => $price,
                        'compare_price' => $compare,
                        'offer_label' => $discountPercent ? $discountPercent.'% OFF' : null,
                        'url' => route('storefront.products.show', ['product' => data_get($product, 'id')] + $query),
                    ];
                })->values(),
                'stores' => $stores->map(function ($store) use ($query, $service) {
                    return [
                        'type' => $service === 'food' ? 'restaurant' : 'store',
                        'id' => data_get($store, 'id'),
                        'name' => data_get($store, 'name'),
                        'subtitle' => data_get($store, 'meta.eta_label') ?: data_get($store, 'address'),
                        'image' => StorefrontPresenter::storeLogo($store) ?: StorefrontPresenter::storeCover($store),
                        'rating' => (float) data_get($store, 'rating', 0),
                        'url' => route('storefront.stores.show', ['store' => data_get($store, 'slug') ?: data_get($store, 'id')] + $query),
                    ];
                })->values(),
            ]);
        }

        return view('storefront.catalog', $this->shared($request, [
            'pageTitle' => $search !== '' ? "Results for {$search}" : 'Browse products',
            'heading' => $search !== '' ? "Results for \"{$search}\"" : 'Browse all products',
            'subheading' => $service === 'grocery' ? 'Hyperdash products from verified stores.' : 'Fresh items from verified stores.',
            'service' => $service,
            'search' => $search,
            'searchTerm' => $search,
            'categories' => $this->categories($service),
            'products' => $products,
            'stores' => $stores,
            'activeFilters' => [
                'sort' => $sort,
                'category' => '',
                'min_rating' => (float) $request->input('rating', 0),
                'offers' => $request->boolean('offers'),
                'open' => $request->boolean('open'),
            ],
        ]));
    }

    public function category(Request $request, string $category): View
    {
        $service = $this->service($request);
        $globalCategory = GlobalMenuCategory::query()
            ->where('service_type', $service)
            ->where(fn ($query) => $query->where('slug', $category)->orWhere('id', (int) $category))
            ->first();
        $allCategories = $this->categories($service);
        $activeCategory = $globalCategory ?: $allCategories->first(function ($item) use ($category) {
            return (string) data_get($item, 'slug') === (string) $category
                || (string) data_get($item, 'id') === (string) $category;
        });

        abort_unless($activeCategory, 404);

        $categoryName = (string) data_get($activeCategory, 'name', 'Products');
        $subcategoryIds = $globalCategory
            ? ($globalCategory->parent_id ? collect([$globalCategory->id]) : $globalCategory->children()->pluck('id'))
            : collect([data_get($activeCategory, 'id')])->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id);
        $rootId = $globalCategory ? ($globalCategory->parent_id ?: $globalCategory->id) : null;
        $categoryIds = $globalCategory && ! $globalCategory->parent_id
            ? $subcategoryIds->concat([$globalCategory->id])
            : $subcategoryIds;
        $includeRootProducts = $globalCategory && ! $globalCategory->parent_id;

        $products = $this->productQuery($service)
            ->where(function ($query) use ($subcategoryIds, $rootId, $globalCategory, $categoryName, $includeRootProducts) {
                if ($globalCategory) {
                    $query->whereHas('category', function ($categoryQuery) use ($subcategoryIds, $rootId, $includeRootProducts) {
                        $categoryQuery->where('global_category_id', $rootId)
                            ->where(function ($inner) use ($subcategoryIds, $includeRootProducts) {
                                $inner->when($subcategoryIds->isNotEmpty(), fn ($mapped) => $mapped->whereIn('global_subcategory_id', $subcategoryIds));
                                if ($includeRootProducts) $inner->orWhereNull('global_subcategory_id');
                            });
                    })->orWhereHas('masterMenuItem', function ($masterQuery) use ($subcategoryIds, $rootId, $includeRootProducts) {
                        $masterQuery->where('global_category_id', $rootId)
                            ->where(function ($inner) use ($subcategoryIds, $includeRootProducts) {
                                $inner->when($subcategoryIds->isNotEmpty(), fn ($mapped) => $mapped->whereIn('global_subcategory_id', $subcategoryIds));
                                if ($includeRootProducts) $inner->orWhereNull('global_subcategory_id');
                            });
                    });
                } else {
                    $query->whereHas('category', fn ($categoryQuery) => $categoryQuery->where('name', $categoryName))
                        ->orWhereHas('masterMenuItem', fn ($masterQuery) => $masterQuery->where('category_name', $categoryName)->orWhere('subcategory_name', $categoryName));
                }
            })
            ->paginate(24)->withQueryString();
        $this->adaptPaginator($products, 'product');

        return view('storefront.catalog', $this->shared($request, [
            'pageTitle' => $categoryName,
            'heading' => $categoryName,
            'subheading' => data_get($activeCategory, 'description') ?: 'Explore available products and items.',
            'service' => $service,
            'search' => '',
            'categories' => $allCategories,
            'subcategories' => $globalCategory && $globalCategory->parent_id
                ? collect()
                : collect(data_get($activeCategory, 'children', data_get($activeCategory, 'subcategories', []))),
            'activeCategory' => $activeCategory,
            'activeRootCategory' => $globalCategory?->parent ?: $activeCategory,
            'catalogBanners' => $this->catalogBannersForCategory($service, $categoryIds),
            'products' => $products,
            'stores' => collect(),
        ]));
    }

    public function stores(Request $request): View
    {
        $service = $this->service($request);
        $sort = (string) $request->input('sort', 'rating');
        $stores = $this->storeQuery($service)
            ->when($request->boolean('open'), fn ($query) => $query->where('is_open', true))
            ->when($sort === 'latest', fn ($query) => $query->reorder()->latest())
            ->when($sort === 'featured', fn ($query) => $query->reorder()->orderByDesc('is_featured')->orderByDesc('rating'))
            ->paginate(18)->withQueryString();
        $this->adaptPaginator($stores, 'store');

        return view('storefront.stores', $this->shared($request, [
            'pageTitle' => $service === 'grocery' ? 'Hyperdash Stores' : 'Food Stores',
            'heading' => $service === 'grocery' ? 'Hyperdash Stores' : 'Food Stores',
            'subheading' => 'Verified stores available for your selected service.',
            'service' => $service,
            'categories' => $this->categories($service),
            'stores' => $stores,
            'activeFilters' => [
                'sort' => $sort,
                'open' => $request->boolean('open'),
                'offers' => $request->boolean('offers'),
            ],
        ]));
    }

    public function store(Request $request, string $store): View
    {
        $restaurant = Restaurant::query()
            ->where(fn ($query) => $query->where('slug', $store)->orWhere('id', (int) $store))
            ->where('is_verified', true)
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->firstOrFail();

        $restaurant->load(['categories' => fn ($query) => $query->where('is_active', true)->orderBy('display_order'), 'menuItems' => function ($query) {
            $query->where('is_available', true)
                ->where(fn ($status) => $status->whereNull('approval_status')->orWhere('approval_status', 'approved'))
                ->with(['category', 'brand', 'restaurant'])
                ->orderByDesc('is_bestseller')->orderBy('name');
        }]);

        $storeAdapter = $this->adaptStore($restaurant, $restaurant->menuItems);

        return view('storefront.store', $this->shared($request, [
            'pageTitle' => $restaurant->name,
            'service' => $restaurant->service_type ?: 'food',
            'categories' => $this->categories($restaurant->service_type ?: 'food'),
            'store' => $storeAdapter,
            'products' => $storeAdapter->products,
            'reviews' => $restaurant->reviews()->with('user')->latest()->limit(6)->get(),
            'reviewsCount' => (int) ($restaurant->reviews_count ?? $restaurant->total_ratings ?? 0),
            'averageRating' => number_format((float) ($restaurant->reviews_avg_rating ?? $restaurant->rating ?? 0), 1),
            'reviewSummary' => $this->reviewSummary($restaurant),
            'storeCoupons' => $this->coupons($restaurant->service_type ?: 'food', $restaurant->id)->limit(4)->get(),
        ]));
    }

    public function storeReviews(Request $request, string $store): View
    {
        $restaurant = Restaurant::query()
            ->where(fn ($query) => $query->where('slug', $store)->orWhere('id', (int) $store))
            ->where('is_verified', true)
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->firstOrFail();

        $storeAdapter = $this->adaptStore($restaurant);

        $reviews = $restaurant->reviews()
            ->with('user')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('storefront.reviews', $this->shared($request, [
            'pageTitle' => 'Reviews for '.$restaurant->name,
            'service' => $restaurant->service_type ?: 'food',
            'categories' => $this->categories($restaurant->service_type ?: 'food'),
            'store' => $storeAdapter,
            'reviews' => $reviews,
            'reviewSummary' => $this->reviewSummary($restaurant),
        ]));
    }

    public function product(Request $request, string $product): View
    {
        $item = MenuItem::query()->with(['restaurant', 'category', 'brand'])->findOrFail((int) $product);
        abort_unless($item->is_available && $item->restaurant?->is_verified, 404);
        $related = $this->adaptProducts($this->productQuery($item->restaurant->service_type ?: 'food')
            ->where('restaurant_id', $item->restaurant_id)
            ->where('id', '!=', $item->id)
            ->limit(8)->get());
        $productAdapter = $this->adaptProduct($item);

        return view('storefront.product', $this->shared($request, [
            'pageTitle' => $item->name,
            'service' => $item->restaurant->service_type ?: 'food',
            'categories' => $this->categories($item->restaurant->service_type ?: 'food'),
            'product' => $productAdapter,
            'relatedProducts' => $related,
            'productCoupons' => $this->coupons($item->restaurant->service_type ?: 'food', $item->restaurant_id)->limit(3)->get(),
            'productPromotions' => collect(),
            'wishlistIds' => [],
            'cartItemId' => null,
        ]));
    }

    public function offers(Request $request): View
    {
        $service = $this->service($request);
        $products = $this->productQuery($service)
            ->whereNotNull('discounted_price')
            ->whereColumn('discounted_price', '<', 'price')
            ->paginate(24)->withQueryString();
        $this->adaptPaginator($products, 'product');

        return view('storefront.offers', $this->shared($request, [
            'service' => $service,
            'products' => $products,
            'coupons' => $this->coupons($service)->paginate(12)->withQueryString(),
            'promotions' => collect(),
            'categories' => $this->categories($service),
        ]));
    }

    public function profile(Request $request): View
    {
        return view('storefront.profile', $this->shared($request, []));
    }

    public function wallet(Request $request): View
    {
        $service = $this->service($request);
        $currency = AppSetting::getValue('currency_code', 'INR');

        if (is_array($currency)) {
            $currency = 'INR';
        }

        $wallet = Wallet::firstOrCreate(
            ['user_id' => $request->user()->id],
            [
                'balance' => 0,
                'locked_balance' => 0,
                'currency' => strtoupper((string) ($currency ?: 'INR')),
                'is_active' => true,
            ]
        );

        $latestTransaction = $wallet->transactions()->latest()->first();
        $transactions = $wallet->transactions()
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('storefront.wallet', $this->shared($request, [
            'service' => $service,
            'categories' => $this->categories($service),
            'wallet' => $wallet,
            'transactions' => $transactions,
            'walletStats' => [
                'transaction_count' => $wallet->transactions()->count(),
                'last_activity' => $latestTransaction?->created_at,
            ],
        ]));
    }

    public function orders(Request $request): View
    {
        $orders = Order::query()
            ->with(['restaurant', 'parcelOrder'])
            ->where('customer_id', $request->user()->id)
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $orders->getCollection()->transform(fn (Order $order) => $this->hydrateStorefrontOrder($order));

        return view('storefront.orders', $this->shared($request, [
            'orders' => $orders,
        ]));
    }

    public function order(Request $request, Order $order): View
    {
        $this->authorizeStorefrontOrder($request, $order);

        $order = $this->hydrateStorefrontOrder($order->load([
            'restaurant',
            'driver',
            'orderItems.menuItem.restaurant',
            'chatMessages.user',
        ]));

        $displayItems = $order->orderItems->map(function ($item) {
            $product = $item->menuItem;

            return (object) [
                'product' => $product,
                'product_name' => $product?->name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->total_price,
                'meta' => [],
            ];
        });

        $review = Review::query()
            ->where('order_id', $order->id)
            ->where('user_id', $request->user()->id)
            ->first();

        return view('storefront.order', $this->shared($request, [
            'order' => $order,
            'displayItems' => $displayItems,
            'review' => $review,
            'orderChats' => collect([
                'customer_seller' => null,
                'customer_driver' => null,
            ]),
        ]));
    }

    public function tracking(Request $request, Order $order): View
    {
        $this->authorizeStorefrontOrder($request, $order);

        $order = $this->hydrateStorefrontOrder($order->load(['restaurant', 'driver']));
        $driverLocation = $order->driver_id ? Cache::get("driver_location_{$order->driver_id}") : null;

        return view('storefront.tracking', $this->shared($request, [
            'order' => $order,
            'tracking' => [
                'latest' => $driverLocation,
                'delivery_boy' => $order->driver ? (object) ['user' => $order->driver] : null,
                'current_eta' => $order->delivery_time_minutes ?? null,
                'preparation_eta_minutes' => $order->preparation_time_minutes,
                'delivery_travel_eta_minutes' => $driverLocation ? data_get($driverLocation, 'eta_minutes') : null,
                'eta_updated_at' => data_get($driverLocation, 'updated_at'),
                'points' => $driverLocation ? [$driverLocation] : [],
            ],
        ]));
    }

    public function sellerApplication(Request $request): View
    {
        $user = $request->user();
        $application = PartnerApplication::query()
            ->where('partner_type', 'restaurant')
            ->where(function ($query) use ($user) {
                $query->where('contact_email', $user->email)
                    ->orWhere('business_email', $user->email)
                    ->orWhere('contact_phone', $user->phone)
                    ->orWhere('business_phone', $user->phone);
            })
            ->latest()
            ->first();

        return view('storefront.seller-application', $this->shared($request, [
            'application' => $application,
            'zones' => DeliveryArea::query()->orderBy('name')->get(),
        ]));
    }

    public function storeSellerApplication(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'store_name' => ['required', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address_line_1' => ['required', 'string', 'max:500'],
            'address_line_2' => ['nullable', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:120'],
            'state' => ['required', 'string', 'max:120'],
            'postal_code' => ['required', 'string', 'max:20'],
            'account_holder_name' => ['nullable', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'ifsc_code' => ['nullable', 'string', 'max:100'],
            'upi_id' => ['nullable', 'string', 'max:255'],
            'business_type' => ['required', 'in:hyperlocal,food,pharmacy,service'],
            'delivery_zone_id' => ['nullable', 'exists:delivery_areas,id'],
            'pan_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'gst_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'identity_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'address_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'consent' => ['accepted'],
        ]);

        $documents = [];
        foreach ([
            'pan_document' => 'partner_documents/pan',
            'gst_document' => 'partner_documents/gst',
            'identity_document' => 'partner_documents/identity',
            'address_document' => 'partner_documents/address',
        ] as $field => $directory) {
            if ($request->hasFile($field)) {
                $documents[$field] = $request->file($field)->store($directory, 'public');
            }
        }

        $user = $request->user();
        $email = $validated['email'] ?: $user->email;
        $address = collect([
            $validated['address_line_1'],
            $validated['address_line_2'] ?? null,
            $validated['city'],
            $validated['state'],
            $validated['postal_code'],
        ])->filter()->join(', ');

        PartnerApplication::create([
            'application_number' => 'APP'.Str::upper(Str::random(10)),
            'partner_type' => 'restaurant',
            'business_name' => $validated['store_name'],
            'business_email' => $email,
            'business_phone' => $validated['phone'],
            'city' => $validated['city'],
            'address' => $address,
            'area_id' => $validated['delivery_zone_id'] ?? null,
            'pincode' => $validated['postal_code'],
            'cuisine' => json_encode([$validated['business_type']]),
            'is_pure_veg' => false,
            'contact_name' => $user->name ?: $validated['legal_name'] ?: $validated['business_name'],
            'contact_designation' => 'Owner',
            'contact_email' => $email,
            'contact_phone' => $validated['phone'],
            'password' => Hash::make(Str::random(12)),
            'bank_details' => json_encode(array_filter([
                'holder_name' => $validated['account_holder_name'] ?? null,
                'bank_name' => $validated['bank_name'] ?? null,
                'account_number' => $validated['account_number'] ?? null,
                'ifsc' => $validated['ifsc_code'] ?? null,
                'upi_id' => $validated['upi_id'] ?? null,
            ])),
            'onboarding_meta' => array_filter([
                'source' => 'storefront',
                'business_name' => $validated['business_name'],
                'legal_name' => $validated['legal_name'] ?? null,
                'tax_number' => $validated['tax_number'] ?? null,
                'business_type' => $validated['business_type'],
                'state' => $validated['state'],
                'pan_document' => $documents['pan_document'] ?? null,
                'identity_document' => $documents['identity_document'] ?? null,
                'address_document' => $documents['address_document'] ?? null,
            ]),
            'gst_certificate' => $documents['gst_document'] ?? null,
            'pan_card' => $documents['pan_document'] ?? null,
            'aadhar_card' => $documents['identity_document'] ?? null,
            'status' => 'pending',
        ]);

        return redirect()
            ->route('storefront.seller-application')
            ->with('status', 'Your seller application has been submitted for review.');
    }

    public function cart(Request $request): View
    {
        $service = $this->service($request);

        return view('storefront.cart', $this->shared($request, [
            'service' => $service,
            'categories' => $this->categories($service),
            'availableCoupons' => $this->checkoutCoupons($service, null, 8),
        ]));
    }

    public function checkout(Request $request): View
    {
        $service = $this->service($request);
        $cartRows = collect(session('checkout_cart', []));
        $checkoutRestaurantId = null;
        if ($cartRows->isNotEmpty()) {
            $firstItem = MenuItem::query()
                ->with('restaurant')
                ->find((int) data_get($cartRows->first(), 'id'));
            $service = $firstItem?->restaurant?->service_type ?: $service;
            $checkoutRestaurantId = $firstItem?->restaurant?->id;
        }

        $paymentMethods = $this->paymentMethods();
        $pendingCheckout = $request->boolean('resume_checkout')
            ? session()->pull('pending_storefront_order', null)
            : null;
        $savedAddresses = auth()->check() && method_exists(auth()->user(), 'addresses')
            ? auth()->user()->addresses()->get()
            : collect();
        $selectedAddress = $savedAddresses->firstWhere('is_default', true) ?: $savedAddresses->first();

        return view('storefront.checkout', $this->shared($request, [
            'service' => $service,
            'categories' => $this->categories($service),
            'availableCoupons' => $this->checkoutCoupons($service, $checkoutRestaurantId, 12),
            'paymentMethods' => $paymentMethods,
            'selectedPaymentMethod' => $request->input('payment_method', data_get($pendingCheckout, 'payment_method', data_get($paymentMethods->first(), 'key', 'cod'))),
            'appliedCouponCode' => $request->input('coupon', data_get($pendingCheckout, 'coupon_code')),
            'deliveryEstimateLabel' => $service === 'grocery' ? 'Delivery in 10-20 mins' : 'Delivery in 30-35 mins',
            'contactPhone' => (string) (data_get($pendingCheckout, 'contact_phone') ?: auth()->user()?->phone ?: auth()->user()?->mobile ?: ''),
            'savedAddresses' => $savedAddresses,
            'selectedAddress' => $selectedAddress,
            'pendingCheckout' => $pendingCheckout,
            'resumeCheckout' => is_array($pendingCheckout),
        ]));
    }
    public function checkoutPreview(Request $request): JsonResponse
    {
        $cart = $this->cartPayload(
            collect(session('checkout_cart', [])),
            (string) $request->input('coupon_code', $request->input('coupon', '')),
            (string) $request->input('order_type', 'delivery'),
            $request->integer('delivery_address_id') ?: null
        );

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => $cart->summary,
                'cart_count' => (int) collect($cart->items)->sum('quantity'),
            ],
        ]);
    }

    public function addToCart(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:menu_items,id'],
            'menu_item_id' => ['nullable', 'integer', 'exists:menu_items,id'],
            'product_variant_id' => ['nullable'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        $item = MenuItem::with('restaurant')->findOrFail($validated['menu_item_id'] ?? $validated['product_id']);
        abort_unless($item->is_available && $item->restaurant?->is_verified, 422);
        $variantId = (string) ($validated['product_variant_id'] ?? 0);
        $cart = collect(session('checkout_cart', []));
        if ($cart->isNotEmpty() && (int) data_get($cart->first(), 'restaurant_id') !== (int) $item->restaurant_id) {
            $cart = collect();
        }
        $cartKey = $item->id.':'.($variantId !== '' ? $variantId : 0);
        $existing = $cart->search(fn ($row) => (string) data_get($row, 'cart_key') === $cartKey);
        $quantity = (int) ($validated['quantity'] ?? 1);
        $row = [
            'cart_key' => $cartKey,
            'id' => $item->id,
            'product_id' => $item->id,
            'product_variant_id' => $variantId !== '' ? $variantId : null,
            'name' => $item->name,
            'price' => (float) $item->final_price,
            'quantity' => $quantity,
            'restaurant_id' => $item->restaurant_id,
            'restaurant_name' => $item->restaurant->name,
            'image' => $item->image,
        ];
        if ($existing === false) {
            $cart->push($row);
        } else {
            $cart->put($existing, $row);
        }
        session(['checkout_cart' => $cart->values()->all()]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "{$item->name} added to cart.",
                'cart_count' => (int) $cart->values()->sum('quantity'),
                'cart_item_id' => $item->id,
                'data' => $this->cartResponseData($cart->values()),
            ]);
        }

        return back()->with('success', "{$item->name} added to cart.");
    }

    public function updateCartItem(Request $request, int $cartItem): RedirectResponse|JsonResponse
    {
        $quantity = max(0, min(99, $request->integer('quantity', 1)));
        $cart = collect(session('checkout_cart', []));
        $index = $cart->search(fn ($row) => (int) data_get($row, 'id') === $cartItem);
        if ($index !== false) {
            if ($quantity === 0) {
                $cart->forget($index);
            } else {
                $cart[$index] = array_merge($cart[$index], ['quantity' => $quantity]);
            }
        }
        session(['checkout_cart' => $cart->values()->all()]);

        return $request->expectsJson()
            ? response()->json([
                'success' => true,
                'message' => 'Cart updated.',
                'cart_count' => (int) $cart->values()->sum('quantity'),
                'data' => $this->cartResponseData($cart->values()),
            ])
            : back();
    }

    public function removeCartItem(Request $request, int $cartItem): RedirectResponse|JsonResponse
    {
        $request->merge(['quantity' => 0]);

        return $this->updateCartItem($request, $cartItem);
    }

    public function clearCart(): RedirectResponse
    {
        session()->forget('checkout_cart');

        return back()->with('success', 'Cart cleared.');
    }

    private function authorizeStorefrontOrder(Request $request, Order $order): void
    {
        abort_unless((int) $order->customer_id === (int) $request->user()->id, 404);
    }

    private function hydrateStorefrontOrder(Order $order): Order
    {
        $order->setRelation('store', $order->restaurant);
        $order->setRelation('orderStores', collect());
        $order->setRelation('prescriptions', collect());

        $order->setAttribute('placed_at', $order->created_at);
        $order->setAttribute('grand_total', $order->total ?? 0);
        $order->setAttribute('discount_total', $order->discount ?? 0);
        $order->setAttribute('tax_total', $order->tax ?? 0);
        $order->setAttribute('wallet_amount', 0);
        $order->setAttribute('store_closes_at', null);
        $order->setAttribute('is_takeaway', ($order->order_type ?? '') === 'takeaway');

        return $order;
    }
    private function storefrontLocationState(Request $request): array
    {
        $defaultLocation = trim((string) AppSetting::getValue('default_delivery_location', 'Select delivery address'));
        $placeholderLabels = collect([
            '',
            'select delivery address',
            'select delivery location',
            'select location',
            'deliver to',
            Str::lower($defaultLocation),
        ])->filter()->unique()->values();

        $locationLabel = trim((string) (
            $request->input('delivery_location')
            ?: $request->input('location')
            ?: $request->input('address')
            ?: session('delivery_location')
            ?: data_get(session('selected_delivery_address', []), 'address')
            ?: data_get(session('selected_delivery_address', []), 'label')
            ?: ''
        ));

        $latitude = $request->filled('lat')
            ? $request->input('lat')
            : (session('delivery_coordinates.latitude') ?: session('delivery_lat'));
        $longitude = $request->filled('lng')
            ? $request->input('lng')
            : (session('delivery_coordinates.longitude') ?: session('delivery_lng'));
        $hasCoordinates = is_numeric($latitude) && is_numeric($longitude);
        $zoneInput = trim((string) $request->input('zone', ''));
        $normalizedLocation = Str::lower($locationLabel);
        $hasSelectedLabel = $locationLabel !== '' && ! $placeholderLabels->contains($normalizedLocation);
        $hasSelectedLocation = $zoneInput !== '' || $hasCoordinates || $hasSelectedLabel;

        $activeAreas = DeliveryArea::query()->where('is_active', true)->get();
        $selectedArea = $this->resolveDeliveryAreaFromZone($activeAreas, $zoneInput);

        if (! $hasSelectedLocation) {
            return [
                'serviceable' => false,
                'reason' => 'no_location',
                'title' => 'Select delivery location',
                'message' => 'Choose your delivery location to see stores and products available in your area.',
                'action_label' => 'Select location',
                'selected_zone' => null,
            ];
        }

        if ($activeAreas->isEmpty()) {
            return [
                'serviceable' => true,
                'reason' => null,
                'title' => null,
                'message' => null,
                'action_label' => 'Change location',
                'selected_zone' => $this->deliveryAreaViewObject($selectedArea, $zoneInput),
            ];
        }

        if (! $selectedArea && $hasCoordinates) {
            $selectedArea = $activeAreas->first(fn (DeliveryArea $area) => $area->containsPoint((float) $latitude, (float) $longitude));
        }

        if ($selectedArea) {
            return [
                'serviceable' => true,
                'reason' => null,
                'title' => null,
                'message' => null,
                'action_label' => 'Change location',
                'selected_zone' => $this->deliveryAreaViewObject($selectedArea, $zoneInput),
            ];
        }

        return [
            'serviceable' => false,
            'reason' => 'unserviceable',
            'title' => 'Location not serviceable',
            'message' => $locationLabel !== ''
                ? 'We are not delivering to '.$locationLabel.' yet. Choose another nearby location to continue.'
                : 'We are not delivering to this area yet. Choose another nearby location to continue.',
            'action_label' => 'Change location',
            'selected_zone' => $zoneInput !== '' ? (object) ['slug' => $zoneInput, 'name' => Str::headline(str_replace('-', ' ', $zoneInput))] : null,
        ];
    }

    private function resolveDeliveryAreaFromZone(Collection $areas, string $zoneInput): ?DeliveryArea
    {
        if ($zoneInput === '') {
            return null;
        }

        return $areas->first(function (DeliveryArea $area) use ($zoneInput) {
            return (string) $area->id === $zoneInput
                || Str::slug((string) $area->name) === $zoneInput
                || Str::lower((string) $area->name) === Str::lower(str_replace('-', ' ', $zoneInput));
        });
    }

    private function deliveryAreaViewObject(?DeliveryArea $area, string $fallbackSlug = ''): ?object
    {
        if (! $area) {
            return $fallbackSlug !== '' ? (object) ['slug' => $fallbackSlug, 'name' => Str::headline(str_replace('-', ' ', $fallbackSlug))] : null;
        }

        return (object) [
            'id' => $area->id,
            'slug' => Str::slug((string) $area->name),
            'name' => $area->name,
        ];
    }
    private function shared(Request $request, array $data): array
    {
        $service = $data['service'] ?? $this->service($request);
        $cartRows = collect(session('checkout_cart', []));
        $cart = $this->cartPayload(
            $cartRows,
            (string) $request->input('coupon', $request->input('coupon_code', '')),
            (string) $request->input('order_type', 'delivery'),
            $request->integer('delivery_address_id') ?: null
        );
        $cartItems = collect(data_get($cart, 'items', []));
        $cartSummary = data_get($cart, 'summary', []);
        $cartTotal = (float) data_get($cart, 'summary.payable_amount', data_get($cart, 'subtotal', 0));
        $brandLogo = AppSetting::getValue('app_logo')
            ?: AppSetting::getValue('brand_logo')
            ?: AppSetting::getValue('logo');
        $branding = collect([
            'app_name' => AppSetting::getValue('app_name', config('app.name', 'FreshMart')),
            'logo' => $brandLogo,
            'brand_logo' => $brandLogo,
            'dark_logo' => AppSetting::getValue('dark_logo'),
            'header_branding_type' => AppSetting::getValue('header_branding_type', 'logo_text'),
        ]);
        
        $locationState = $this->storefrontLocationState($request);
        $selectedZone = $locationState['selected_zone'];

        $storefrontQuery = array_filter([
            'zone' => $selectedZone?->slug,
            'service' => $service,
        ]);
    
        $sharedSavedAddresses = $data['savedAddresses']
            ?? (auth()->check() && method_exists(auth()->user(), 'addresses')
                ? auth()->user()->addresses()->get()
                : collect());
    
        $storefrontServices = $this->storefrontServices();
        $selectedHomeLayout = $this->storefrontHomeLayout();
        $serviceThemeColor = $this->serviceThemeColor($storefrontServices, $service);
        $storefrontThemeTokens = $this->storefrontColorTokens(
            $selectedHomeLayout === 'v2' ? $serviceThemeColor : '#2daa37'
        );
    
        return $data + [
            'selectedService' => $service,
            'selectedZone' => $selectedZone,
            'storefrontQuery' => $storefrontQuery,
            'storefrontLocationState' => collect($locationState)->except('selected_zone')->all(),
            'settings' => collect(['branding' => $branding]),
            'frontendBranding' => collect([
                'brand_logo' => $branding->get('brand_logo'),
                'brand_tagline' => AppSetting::getValue('tagline', 'Everything local, delivered fast.'),
                'brand_text_segments' => [],
            ]),
            'frontendFooter' => collect([
                'columns' => [],
                'social_links' => [],
                'copyright_text' => null,
            ]),
            'frontendExperience' => collect([
                'empty_home_title' => 'No items available here yet',
                'empty_home_subtitle' => 'Try another delivery location or browse all available products.',
            ]),
            'storefrontHomeLayout' => $selectedHomeLayout,
            'frontendSections' => $data['frontendSections'] ?? collect(),
            'cart' => $cart,
            'headerCart' => $cart,
            'items' => $cartItems,
            'summary' => $cartSummary,
            'cartCount' => (int) $cartItems->sum('quantity'),
            'cartTotal' => $cartTotal,
            'cartTotalLabel' => StorefrontPresenter::money($cartTotal),
            'cartLookup' => data_get($cart, 'lookup', []),
            'savedAddresses' => $sharedSavedAddresses,
            'mobileHeaderPromoBanner' => null,
            'freeDeliveryDockEnabled' => true,
            'freeDeliveryThreshold' => 499,
            'appName' => $branding->get('app_name'),
            'primaryColor' => AppSetting::getValue('primary_color', '#2daa37'),
            'storefrontServiceColor' => $serviceThemeColor,
            'storefrontThemeColor' => $storefrontThemeTokens['color'],
            'storefrontThemeColorDark' => $storefrontThemeTokens['dark'],
            'storefrontThemeColorLight' => $storefrontThemeTokens['light'],
            'storefrontThemeColorRgb' => $storefrontThemeTokens['rgb'],
            'storefrontServices' => $storefrontServices,
            'categories' => $data['categories'] ?? $this->categories($service),
            'headerCoupons' => collect(),
        ];
    }

    private function shouldUsePwaV2Home(Request $request): bool
    {
        if ($this->storefrontHomeLayout() !== 'v2') {
            return false;
        }

        $explicitMode = Str::lower((string) ($request->query('mode') ?: $request->query('display') ?: $request->headers->get('X-Storefront-Mode')));
        if (in_array($explicitMode, ['pwa', 'mobile', 'standalone'], true) || $request->boolean('pwa')) {
            return true;
        }
        if (in_array($explicitMode, ['desktop', 'web'], true) || $request->boolean('desktop')) {
            return false;
        }

        $clientMobileHint = $request->headers->get('Sec-CH-UA-Mobile');
        if ($clientMobileHint === '?1') {
            return true;
        }
        if ($clientMobileHint === '?0') {
            return false;
        }

        $userAgent = Str::lower((string) $request->userAgent());
        if ($userAgent === '') {
            return false;
        }

        return Str::contains($userAgent, [
            'mobile',
            'android',
            'iphone',
            'ipod',
            'ipad',
            'windows phone',
            'blackberry',
            'opera mini',
        ]);
    }
    private function storefrontHomeLayout(): string
    {
        $layout = (string) AppSetting::getValue('customer_grocery_home_version', 'v1');

        return in_array($layout, ['v1', 'v2'], true) ? $layout : 'v1';
    }

    private function storefrontServices(): Collection
    {
        $services = Service::query()
            ->where('is_active', true)
            ->where('header_visible', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service) => [
                'key' => $service->slug,
                'slug' => $service->slug,
                'name' => $service->display_label,
                'label' => $service->display_label,
                'tagline' => $service->tagline,
                'image' => $service->header_icon_url,
                'header_icon_url' => $service->header_icon_url,
                'header_color' => $service->header_color ?: '#0D7FDB',
            ])
            ->filter(fn (array $service) => filled($service['key']) && filled($service['name']))
            ->values();

        return $services->isNotEmpty()
            ? $services
            : collect([
                ['key' => 'food', 'slug' => 'food', 'name' => 'Food', 'label' => 'Food', 'image' => null, 'header_icon_url' => null, 'header_color' => '#FF7A1A'],
                ['key' => 'grocery', 'slug' => 'grocery', 'name' => 'Hyperdash', 'label' => 'Hyperdash', 'image' => null, 'header_icon_url' => null, 'header_color' => '#138A36'],
            ]);
    }
    private function serviceThemeColor(Collection $services, string $service, string $fallback = '#2daa37'): string
    {
        $service = $this->normalizeService($service);
        $match = $services->first(function (array $serviceOption) use ($service) {
            return in_array($service, [
                data_get($serviceOption, 'key'),
                data_get($serviceOption, 'slug'),
            ], true);
        });

        $color = data_get($match, 'header_color')
            ?: data_get($match, 'color')
            ?: Service::query()->where('slug', $service)->value('header_color')
            ?: ($service === 'food' ? '#FF7A1A' : $fallback);

        return $this->normalizeHexColor((string) $color, $fallback);
    }

    private function storefrontColorTokens(string $color): array
    {
        $color = $this->normalizeHexColor($color, '#2daa37');
        $red = hexdec(substr($color, 1, 2));
        $green = hexdec(substr($color, 3, 2));
        $blue = hexdec(substr($color, 5, 2));

        return [
            'color' => $color,
            'dark' => sprintf('#%02X%02X%02X', max(0, (int) round($red * 0.78)), max(0, (int) round($green * 0.78)), max(0, (int) round($blue * 0.78))),
            'light' => sprintf('#%02X%02X%02X', min(255, (int) round($red + ((255 - $red) * 0.88))), min(255, (int) round($green + ((255 - $green) * 0.88))), min(255, (int) round($blue + ((255 - $blue) * 0.88)))),
            'rgb' => "{$red}, {$green}, {$blue}",
        ];
    }

    private function normalizeHexColor(string $color, string $fallback = '#2daa37'): string
    {
        $color = trim($color);
        if (preg_match('/^#([0-9A-Fa-f]{3})$/', $color, $matches)) {
            $hex = $matches[1];
            $color = '#'.$hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            return strtoupper($color);
        }

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $fallback)
            ? strtoupper($fallback)
            : '#2DAA37';
    }

    private function service(Request $request): string
    {
        return $this->normalizeService((string) $request->input('service', 'grocery'));
    }

    private function normalizeService(string $service): string
    {
        $service = Str::of($service)->trim()->lower()->toString();
        if (in_array($service, ['', 'null', 'hyperlocal'], true)) {
            return Service::query()->where('slug', 'grocery')->exists() ? 'grocery' : $this->defaultServiceSlug();
        }

        return Service::query()->where('slug', $service)->exists()
            ? $service
            : $this->defaultServiceSlug();
    }

    private function defaultServiceSlug(): string
    {
        return Service::query()
            ->where('is_active', true)
            ->where('header_visible', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->value('slug') ?: 'grocery';
    }

    private function serviceCards(Request $request): Collection
    {
        $zone = $request->input('zone');

        return collect([
            [
                'key' => 'grocery',
                'name' => 'Hyperdash',
                'short_name' => 'Grocery',
                'description' => 'Daily essentials delivered to your doorstep in minutes',
                'image' => asset('assets/customer/services/hyperlocal.svg'),
                'href' => route('storefront.services.show', ['service' => 'grocery'] + array_filter(['zone' => $zone])),
                'color' => '#2daa37',
                'background' => '#e8f5e9',
                'badge' => 'Popular',
                'eta' => '10-15 mins',
            ],
            [
                'key' => 'food',
                'name' => 'Food Delivery',
                'short_name' => 'Foods',
                'description' => 'Delicious meals from your favourite restaurants',
                'image' => asset('assets/customer/services/restaurant.svg'),
                'href' => route('storefront.services.show', ['service' => 'food'] + array_filter(['zone' => $zone])),
                'color' => '#6D28D9',
                'background' => '#E9D5FF',
                'badge' => 'New',
                'eta' => '25-35 mins',
            ],
            [
                'key' => 'pharmacy',
                'name' => 'Pharmacy',
                'short_name' => 'Pharmacy',
                'description' => 'Medicines and wellness products delivered safely',
                'image' => asset('assets/customer/services/pharmacy.svg'),
                'href' => route('storefront.services.show', ['service' => 'pharmacy'] + array_filter(['zone' => $zone])),
                'color' => '#2563EB',
                'background' => '#DBEAFE',
                'badge' => 'Trusted',
                'eta' => '15-20 mins',
            ],
        ]);
    }

    private function categories(string $service): Collection
    {
        $categories = GlobalMenuCategory::query()->where('service_type', $service)->active()->parents()
            ->with('children')->orderBy('display_order')->orderBy('name')->limit(16)->get();

        return $categories->isNotEmpty()
            ? $categories
            : $this->fallbackCategoriesFromMappedProducts($service, 16);
    }

    private function fallbackCategoriesFromMappedProducts(string $service, int $limit): Collection
    {
        try {
            $items = MenuItem::query()
                ->whereIn('restaurant_id', $this->verifiedStoreIdsQuery($service))
                ->where('is_available', true)
                ->where(fn ($query) => $query->whereNull('approval_status')->orWhere('approval_status', 'approved'))
                ->with(['category', 'masterMenuItem'])
                ->orderBy('name')
                ->limit(500)
                ->get();
        } catch (QueryException $exception) {
            Log::warning('Storefront fallback categories skipped after database temp-file error', [
                'service' => $service,
                'message' => $exception->getMessage(),
            ]);

            return collect();
        }

        return $items
            ->groupBy(function (MenuItem $item) {
                $name = trim((string) ($item->masterMenuItem?->category_name ?: $item->category?->name ?: 'Products'));
                if (str_contains($name, '/')) {
                    [$name] = array_map('trim', explode('/', $name, 2));
                }

                return $name !== '' ? $name : 'Products';
            })
            ->map(function (Collection $items, string $name) use ($service) {
                /** @var MenuItem $first */
                $first = $items->first();
                $image = StorefrontPresenter::mediaUrl($first->category?->image ?: $first->image);

                return (object) [
                    'id' => $first->category?->global_category_id ?? $first->masterMenuItem?->global_category_id ?? 'mapped-category-'.md5($service.'|'.$name),
                    'name' => $name,
                    'slug' => Str::slug($name),
                    'description' => null,
                    'image' => $first->category?->image ?: $first->image,
                    'image_url' => $image,
                    'service_type' => $service,
                    'children' => collect(),
                ];
            })
            ->sortBy('name')
            ->take($limit)
            ->values();
    }

    private function storeQuery(string $service)
    {
        return Restaurant::query()->where('service_type', $service)->where('is_verified', true)
            ->withCount(['menuItems as available_items_count' => fn ($query) => $query->where('is_available', true), 'reviews'])
            ->withAvg('reviews', 'rating')
            ->orderByDesc('is_open')->orderByDesc('rating')->orderBy('name');
    }

    private function homeProducts(string $service, int $limit): Collection
    {
        try {
            return $this->adaptProducts($this->productQuery($service)->limit($limit)->get());
        } catch (QueryException $exception) {
            Log::warning('Storefront home products skipped after database temp-file error', [
                'service' => $service,
                'message' => $exception->getMessage(),
            ]);

            return collect();
        }
    }

    private function verifiedStoreIdsQuery(string $service, bool $openOnly = false)
    {
        return Restaurant::query()
            ->select('id')
            ->where('service_type', $service)
            ->where('is_verified', true)
            ->when($openOnly, fn ($query) => $query->where('is_open', true));
    }
    private function productQuery(string $service)
    {
        return MenuItem::query()->with(['restaurant', 'category', 'brand'])
            ->where('is_available', true)
            ->where(fn ($query) => $query->whereNull('approval_status')->orWhere('approval_status', 'approved'))
            ->whereIn('restaurant_id', $this->verifiedStoreIdsQuery($service))
            ->orderByDesc('is_bestseller')->orderByDesc('is_recommended')->latest('updated_at');
    }


    private function checkoutCoupons(string $service, ?int $restaurantId = null, int $limit = 12): Collection
    {
        $userId = auth()->id();
        $couponIsUnused = fn ($query) => $query->where(function ($builder) {
            $builder->whereNull('usage_limit')
                ->orWhereColumn('used_count', '<', 'usage_limit');
        });

        $publicCoupons = $this->coupons($service, $restaurantId)
            ->with(['couponCodes' => fn ($query) => $couponIsUnused($query->active())])
            ->limit(max($limit, 12))
            ->get()
            ->flatMap(function (Promotion $promotion) use ($userId) {
                return $promotion->couponCodes
                    ->filter(fn (PromotionCouponCode $code) => $code->isUsableBy($userId))
                    ->map(fn (PromotionCouponCode $code) => $this->couponDisplayPayload($promotion, $code, false));
            });

        $earnedCoupons = collect();
        if ($userId) {
            $earnedCoupons = PromotionCouponCode::query()
                ->with('promotion')
                ->active()
                ->where('user_id', $userId)
                ->where(function ($builder) {
                    $builder->whereNull('usage_limit')
                        ->orWhereColumn('used_count', '<', 'usage_limit');
                })
                ->whereHas('promotion', function ($query) use ($service, $restaurantId) {
                    $query->active()
                        ->where('application_mode', 'coupon')
                        ->when($restaurantId, fn ($nested) => $nested->where(fn ($scope) => $scope
                            ->whereNull('restaurant_id')
                            ->orWhere('restaurant_id', $restaurantId)))
                        ->when(! $restaurantId, fn ($nested) => $nested->where(fn ($scope) => $scope
                            ->whereNull('restaurant_id')
                            ->orWhereHas('restaurant', fn ($restaurant) => $restaurant->where('service_type', $service))));
                })
                ->latest()
                ->limit($limit)
                ->get()
                ->filter(fn (PromotionCouponCode $code) => $code->promotion && $code->isUsableBy($userId))
                ->map(fn (PromotionCouponCode $code) => $this->couponDisplayPayload($code->promotion, $code, true));
        }

        return $earnedCoupons
            ->merge($publicCoupons)
            ->filter(fn ($coupon) => filled($coupon->code))
            ->unique(fn ($coupon) => strtoupper((string) $coupon->code))
            ->take($limit)
            ->values();
    }

    private function couponDisplayPayload(Promotion $promotion, PromotionCouponCode $code, bool $isPersonal): object
    {
        return (object) [
            'id' => $promotion->id,
            'coupon_code_id' => $code->id,
            'code' => $code->code,
            'title' => $promotion->title,
            'description' => $promotion->description,
            'discount_type' => $promotion->discount_type,
            'discount_value' => $promotion->discount_value,
            'max_discount' => data_get($promotion->rewards, 'max_discount'),
            'max_discount_amount' => data_get($promotion->rewards, 'max_discount'),
            'min_order_value' => $promotion->minimum_order_amount,
            'min_order_amount' => $promotion->minimum_order_amount,
            'valid_to' => $code->ends_at ?: $promotion->ends_at,
            'source_label' => $isPersonal ? 'Earned reward' : 'Available offer',
            'is_personal' => $isPersonal,
            'metadata' => $code->metadata,
        ];
    }
    private function coupons(string $service, ?int $restaurantId = null)
    {
        return Promotion::query()
            ->with(['couponCodes' => fn ($query) => $query->active()])
            ->active()
            ->where('application_mode', 'coupon')
            ->whereHas('couponCodes', fn ($query) => $query->active())
            ->when($restaurantId, fn ($query) => $query->where(fn ($nested) => $nested
                ->whereNull('restaurant_id')
                ->orWhere('restaurant_id', $restaurantId)))
            ->when(! $restaurantId, fn ($query) => $query->where(fn ($nested) => $nested
                ->whereNull('restaurant_id')
                ->orWhereHas('restaurant', fn ($restaurant) => $restaurant->where('service_type', $service))))
            ->orderByDesc('priority')
            ->latest();
    }

    private function paymentMethods(): Collection    {
        $methods = collect();
        $gatewayEnabled = filter_var(AppSetting::getValue('payment_gateway_enabled', '1'), FILTER_VALIDATE_BOOLEAN);
        $enabledGateways = json_decode((string) AppSetting::getValue('enabled_payment_gateways', '[]'), true);
        $enabledGateways = is_array($enabledGateways) ? $enabledGateways : [];
        $customerGateways = GatewayRegistry::customerSelectablePaymentProviders();

        if ($gatewayEnabled) {
            $enabledGateways = collect($enabledGateways)
                ->map(fn ($gateway) => strtolower((string) $gateway))
                ->filter(fn ($gateway) => array_key_exists($gateway, $customerGateways))
                ->values();

            if ($enabledGateways->isEmpty()) {
                $fallbackGateway = strtolower((string) AppSetting::getValue('payment_gateway_provider', 'razorpay'));
                if (array_key_exists($fallbackGateway, $customerGateways)) {
                    $enabledGateways->push($fallbackGateway);
                }
            }

            $enabledGateways->unique()->each(function (string $gateway) use ($customerGateways, $methods) {
                $logo = StorefrontPresenter::mediaUrl(
                    AppSetting::getValue('payment_gateway_logo_'.$gateway)
                    ?: AppSetting::getValue('payment_gateway_logo')
                );

                $methods->push([
                    'key' => $gateway,
                    'name' => $customerGateways[$gateway],
                    'subtitle' => 'Pay securely with '.$customerGateways[$gateway],
                    'icon' => 'card',
                    'logo' => $logo,
                    'enabled' => true,
                ]);
            });
        }

        if (filter_var(AppSetting::getValue('cod_enabled', '1'), FILTER_VALIDATE_BOOLEAN)) {
            $methods->push([
                'key' => 'cod',
                'name' => 'Cash on Delivery',
                'subtitle' => 'Pay when your order arrives',
                'icon' => 'cash',
                'logo' => null,
                'enabled' => true,
            ]);
        }

        return $methods->values();
    }

    private function banners(string $service): Collection
    {
        return Banner::query()
            ->with(['redirectCategory', 'redirectRestaurant', 'redirectMenuItem'])
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('banner_type')->orWhere('banner_type', 'home'))
            ->where(fn ($query) => $query->whereNull('banner_placement')->orWhereIn('banner_placement', $this->fixedHomeBannerPlacements()))
            ->where(fn ($query) => $query->whereNull('display_platform')->orWhereIn('display_platform', ['web', 'both']))
            ->where(fn ($query) => $query->whereNull('service_type')->orWhere('service_type', $service))
            ->where(fn ($query) => $query->whereNull('start_date')->orWhere('start_date', '<=', now()))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', now()))
            ->orderBy('display_order')
            ->get()
            ->map(fn (Banner $banner) => (object) [
                'id' => $banner->id,
                'title' => $banner->title,
                'subtitle' => $banner->description,
                'badge_text' => 'Shop now',
                'image' => $banner->image,
                'banner_type' => $banner->banner_type ?: 'home',
                'banner_placement' => $banner->banner_placement ?: 'home_top',
                'layout_mode' => $banner->layout_mode ?: 'text_image',
                'image_ratio' => (int) ($banner->image_ratio ?: 46),
                'banner_opacity' => (int) ($banner->banner_opacity ?? 100),
                'media_type' => $this->bannerMediaType($banner->image),
                'meta' => [],
                'redirect_type' => $banner->redirect_type ?: ($banner->link ? 'url' : null),
                'redirect_id' => $banner->redirect_menu_item_id ?: $banner->redirect_restaurant_id ?: $banner->redirect_category_id,
                'redirect_slug' => $banner->redirectMenuItem?->id ?: $banner->redirectRestaurant?->slug ?: $banner->redirectCategory?->slug,
                'redirect_url' => $banner->link,
            ]);
    }

    private function fixedHomeBannerPlacements(): array
    {
        return ['home_top', 'promo_area', 'banner_carousel'];
    }

    private function placementBanners(string $service, string $platform = 'web'): Collection
    {
        $placements = [
            'before_sections',
            'before_subcategories',
            'before_sections_and_subcategories',
        ];

        return Banner::query()
            ->with(['redirectCategory', 'redirectRestaurant', 'redirectMenuItem'])
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('banner_type')->orWhere('banner_type', 'home'))
            ->whereIn('banner_placement', $placements)
            ->where(fn ($query) => $query->whereNull('display_platform')->orWhereIn('display_platform', [$platform, 'both']))
            ->where(fn ($query) => $query->whereNull('service_type')->orWhere('service_type', $service))
            ->where(fn ($query) => $query->whereNull('start_date')->orWhere('start_date', '<=', now()))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', now()))
            ->orderBy('display_order')
            ->get()
            ->map(fn (Banner $banner) => $this->storefrontBannerSectionItem($banner) + [
                'banner_placement' => $banner->banner_placement ?: 'home_top',
                'target_subcategory_ids' => array_values(array_map('intval', (array) ($banner->target_subcategory_ids ?? []))),
                'target_section_keys' => array_values(array_map('strval', (array) ($banner->target_section_keys ?? []))),
            ])
            ->values();
    }

    private function catalogBannersForCategory(string $service, Collection $categoryIds): Collection
    {
        $categoryIds = $categoryIds
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($categoryIds->isEmpty()) {
            return collect();
        }

        return collect(['web', 'mobile'])
            ->flatMap(fn (string $platform) => $this->placementBanners($service, $platform))
            ->unique(fn (array $banner) => data_get($banner, 'id'))
            ->filter(fn (array $banner) => in_array((string) data_get($banner, 'banner_placement'), ['before_subcategories', 'before_sections_and_subcategories'], true))
            ->filter(function (array $banner) use ($categoryIds) {
                $targetIds = collect($banner['target_subcategory_ids'] ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->filter()
                    ->values();

                return $targetIds->intersect($categoryIds)->isNotEmpty();
            })
            ->values();
    }
    /**
     * Get frontend sections for the home page
     */
    private function frontendSections(Request $request, string $service): Collection
    {
        $defaultLatitude = (float) AppSetting::getValue('default_delivery_latitude', 17.9912);
        $defaultLongitude = (float) AppSetting::getValue('default_delivery_longitude', 74.4318);
        $latitude = $request->filled('lat')
            ? (float) $request->input('lat')
            : (session('delivery_coordinates.latitude') ?: session('delivery_lat') ?: $defaultLatitude);
        $longitude = $request->filled('lng')
            ? (float) $request->input('lng')
            : (session('delivery_coordinates.longitude') ?: session('delivery_lng') ?: $defaultLongitude);

        $serviceType = $service;

        try {
            $radius = $request->filled('radius') ? (float) $request->input('radius') : 15.0;
            $hasLocation = is_numeric($latitude) && is_numeric($longitude);
            $sections = app(HomeSectionService::class)
                ->publicSections(
                    $hasLocation ? (float) $latitude : null,
                    $hasLocation ? (float) $longitude : null,
                    $radius,
                    $hasLocation,
                    $serviceType,
                    'web'
                )
                ->map(fn (array $section) => $this->storefrontHomeSectionPayload($section, $serviceType))
                ->values();

            $sections = $this->injectStorefrontPlacementBannerSections(
                $sections,
                $this->placementBanners($serviceType, 'web')
            );

            $hasRenderableSections = $sections->contains(function (array $section) {
                return (bool) ($section['client_feed'] ?? false)
                    || collect($section['items'] ?? [])->isNotEmpty();
            });

            return $hasRenderableSections ? $sections : $this->getFallbackSections($serviceType);

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Frontend Sections Error: ' . $e->getMessage(), [
                'service' => $serviceType,
                'trace' => $e->getTraceAsString()
            ]);

            // Return fallback sections if something goes wrong
            return $this->getFallbackSections($serviceType);
        }
    }

    private function injectStorefrontPlacementBannerSections(Collection $sections, Collection $banners): Collection
    {
        $beforeSectionBanners = $banners
            ->filter(fn (array $banner) => in_array((string) ($banner['banner_placement'] ?? ''), ['before_sections', 'before_sections_and_subcategories'], true))
            ->values();
        $beforeSubcategoryBanners = $banners
            ->filter(fn (array $banner) => in_array((string) ($banner['banner_placement'] ?? ''), ['before_subcategories', 'before_sections_and_subcategories'], true))
            ->values();

        if ($beforeSectionBanners->isEmpty() && $beforeSubcategoryBanners->isEmpty()) {
            return $sections;
        }

        return $sections
            ->flatMap(function (array $section, int $index) use ($beforeSectionBanners, $beforeSubcategoryBanners): array {
                $section = $this->attachStorefrontSubcategoryPlacementBanners($section, $beforeSubcategoryBanners);
                $output = [];
                $targetedBanners = $beforeSectionBanners
                    ->filter(fn (array $banner) => $this->storefrontBannerTargetsSection($banner, $section))
                    ->values();

                if ($targetedBanners->isNotEmpty() && $this->shouldInjectStorefrontBannerBeforeSection($section)) {
                    $output[] = [
                        'token' => 'banner:auto:before-section:'.($section['token'] ?? $index),
                        'service_type' => $section['service_type'] ?? null,
                        'type' => 'banner_carousel',
                        'title' => '',
                        'subtitle' => '',
                        'enabled' => true,
                        'client_feed' => false,
                        'strict_items' => true,
                        'banner_placement' => 'before_sections',
                        'hide_header' => true,
                        'target_section_token' => $section['token'] ?? null,
                        'items' => $targetedBanners->values()->all(),
                    ];
                }

                $output[] = $section;

                return $output;
            })
            ->values();
    }

    private function attachStorefrontSubcategoryPlacementBanners(array $section, Collection $banners): array
    {
        if ($banners->isEmpty()) {
            return $section;
        }

        if (! in_array((string) ($section['type'] ?? ''), ['subcategory_product_sections', 'subcategory_products', 'sub_category_products', 'subcategory_shelves'], true)) {
            return $section;
        }

        $section['items'] = collect($section['items'] ?? [])
            ->map(function ($item) use ($banners) {
                $item = is_array($item) ? $item : (array) $item;
                $matchingBanners = $banners
                    ->filter(fn (array $banner) => $this->storefrontBannerTargetsSubcategory($banner, $item))
                    ->values();

                if ($matchingBanners->isNotEmpty()) {
                    $item['banners'] = $matchingBanners->all();
                }

                return $item;
            })
            ->values()
            ->all();

        return $section;
    }

    private function storefrontBannerTargetsSection(array $banner, array $section): bool
    {
        $targetKeys = collect($banner['target_section_keys'] ?? [])
            ->map(fn ($key) => trim((string) $key))
            ->filter()
            ->values();

        if ($targetKeys->isEmpty()) {
            return false;
        }

        $candidateKeys = collect([
            data_get($section, 'token'),
            data_get($section, 'home_section_id') ? 'home_section:'.data_get($section, 'home_section_id') : null,
        ])->map(fn ($key) => trim((string) $key))->filter();

        return $candidateKeys->intersect($targetKeys)->isNotEmpty();
    }

    private function storefrontBannerTargetsSubcategory(array $banner, array $subcategory): bool
    {
        $targetIds = collect($banner['target_subcategory_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        if ($targetIds->isEmpty()) {
            return false;
        }

        $candidateIds = collect([
            data_get($subcategory, 'subcategory_id'),
            data_get($subcategory, 'global_subcategory_id'),
            data_get($subcategory, 'id'),
        ])->map(fn ($id) => (int) $id)->filter();

        return $candidateIds->intersect($targetIds)->isNotEmpty();
    }

    private function shouldInjectStorefrontBannerBeforeSection(array $section): bool
    {
        return ! in_array((string) ($section['type'] ?? ''), [
            'banner_carousel',
            'hero_banner',
            'banners',
            'banner_strip',
            'promotional_banners',
            'promo_banner',
            'offer_banner',
        ], true);
    }
    private function storefrontHomeSectionPayload(array $section, string $serviceType): array
    {
        $type = (string) ($section['type'] ?? 'custom_section');

        return [
            'token' => $section['token'] ?? null,
            'service_type' => $serviceType,
            'type' => $type,
            'title' => $section['title'] ?? null,
            'subtitle' => $section['subtitle'] ?? null,
            'style' => $section['style'] ?? null,
            'client_feed' => (bool) ($section['client_feed'] ?? false),
            'strict_items' => (bool) ($section['strict_items'] ?? false),
            'enabled' => (bool) ($section['enabled'] ?? true),
            'items' => collect($section['items'] ?? [])
                ->map(fn ($item) => $this->storefrontHomeSectionItemPayload($item, $type, $serviceType))
                ->values()
                ->all(),
        ];
    }

    private function storefrontHomeSectionItemPayload(mixed $item, string $sectionType, string $serviceType): mixed
    {
        return match ($sectionType) {
            'banner_carousel', 'hero_banner' => $this->storefrontBannerSectionItem($item),
            'categories', 'cuisine_grid' => $this->storefrontCategorySectionItem($item, $serviceType),
            default => $this->normalizeSectionItem($item),
        };
    }

    private function storefrontBannerSectionItem(mixed $item): array
    {
        $image = StorefrontPresenter::mediaUrl(data_get($item, 'image'));
        $mediaType = $this->bannerMediaType(data_get($item, 'image'));

        return [
            'id' => data_get($item, 'id'),
            'title' => data_get($item, 'title'),
            'description' => data_get($item, 'description', data_get($item, 'subtitle')),
            'image' => $image,
            'image_url' => $image,
            'lottie_url' => $mediaType === 'lottie' ? $image : null,
            'media_type' => $mediaType,
            'link' => data_get($item, 'link', data_get($item, 'redirect_url')),
            'layout_mode' => data_get($item, 'layout_mode', 'text_image'),
            'image_ratio' => (int) data_get($item, 'image_ratio', 46),
            'banner_opacity' => (int) data_get($item, 'banner_opacity', 100),
            'target_subcategory_ids' => array_values(array_map('intval', (array) data_get($item, 'target_subcategory_ids', []))),
            'target_section_keys' => array_values(array_map('strval', (array) data_get($item, 'target_section_keys', []))),
            'redirect_type' => data_get($item, 'redirect_type'),
            'redirect_category_id' => data_get($item, 'redirect_category_id'),
            'redirect_restaurant_id' => data_get($item, 'redirect_restaurant_id'),
            'redirect_menu_item_id' => data_get($item, 'redirect_menu_item_id'),
            'redirect' => $item instanceof Banner ? $this->bannerRedirectPayload($item) : data_get($item, 'redirect'),
        ];
    }

    private function storefrontCategorySectionItem(mixed $item, string $serviceType): array
    {
        $image = StorefrontPresenter::mediaUrl(data_get($item, 'image'));
        $cardBackgroundImage = StorefrontPresenter::mediaUrl(data_get($item, 'card_background_image'));

        return [
            'id' => data_get($item, 'id'),
            'name' => data_get($item, 'name'),
            'service_type' => data_get($item, 'service_type', $serviceType),
            'slug' => data_get($item, 'slug'),
            'description' => data_get($item, 'description'),
            'icon' => data_get($item, 'icon'),
            'image' => $image,
            'image_url' => $image,
            'card_background_color' => data_get($item, 'card_background_color'),
            'card_text_color' => data_get($item, 'card_text_color'),
            'card_background_image' => $cardBackgroundImage,
            'card_background_image_url' => $cardBackgroundImage,
        ];
    }

    private function normalizeSectionItem(mixed $item): mixed
    {
        if ($item instanceof \Illuminate\Contracts\Support\Arrayable) {
            return $item->toArray();
        }

        if ($item instanceof \stdClass) {
            return json_decode(json_encode($item), true) ?: [];
        }

        return $item;
    }

    private function bannerRedirectPayload(Banner $banner): ?array
    {
        if (! $banner->redirect_type) {
            return null;
        }

        if ($banner->redirect_type === 'category' && $banner->redirect_category_id) {
            $banner->loadMissing('redirectCategory');

            return [
                'type' => 'category',
                'id' => (int) $banner->redirect_category_id,
                'name' => $banner->redirectCategory?->name,
                'restaurant_id' => $banner->redirectCategory?->restaurant_id,
            ];
        }

        if (in_array($banner->redirect_type, ['restaurant', 'store'], true) && $banner->redirect_restaurant_id) {
            $banner->loadMissing('redirectRestaurant');

            return [
                'type' => 'restaurant',
                'id' => (int) $banner->redirect_restaurant_id,
                'name' => $banner->redirectRestaurant?->name,
            ];
        }

        if (in_array($banner->redirect_type, ['menu_item', 'product'], true) && $banner->redirect_menu_item_id) {
            $banner->loadMissing('redirectMenuItem');

            return [
                'type' => 'menu_item',
                'id' => (int) $banner->redirect_menu_item_id,
                'name' => $banner->redirectMenuItem?->name,
                'restaurant_id' => $banner->redirectMenuItem?->restaurant_id,
            ];
        }

        return null;
    }

    private function bannerMediaType(?string $path): string
    {
        return str_ends_with(strtolower((string) $path), '.json') ? 'lottie' : 'image';
    }

    /**
     * Get fallback sections when no sections are configured
     */
    private function getFallbackSections(string $serviceType): Collection
    {
        $sections = collect();

        // 1. Categories section
        $categories = GlobalMenuCategory::query()
            ->where('service_type', $serviceType)
            ->active()
            ->parents()
            ->orderBy('display_order')
            ->orderBy('name')
            ->limit(8)
            ->get();

        if ($categories->isNotEmpty()) {
            $sections->push([
                'type' => 'categories',
                'title' => $serviceType === 'grocery' ? 'Shop by Category' : 'Explore Categories',
                'subtitle' => 'Discover popular categories',
                'items' => $categories->map(function ($category) {
                    $image = StorefrontPresenter::mediaUrl($category->image);
                    $cardBackgroundImage = StorefrontPresenter::mediaUrl($category->card_background_image);

                    return [
                        'id' => $category->id,
                        'name' => $category->name,
                        'slug' => $category->slug,
                        'image' => $image,
                        'image_url' => $image,
                        'description' => $category->description,
                        'card_background_color' => $category->card_background_color,
                        'card_text_color' => $category->card_text_color,
                        'card_background_image' => $cardBackgroundImage,
                        'card_background_image_url' => $cardBackgroundImage,
                    ];
                })->toArray(),
                'enabled' => true,
                'client_feed' => false,
            ]);
        }

        // 2. Products section
        $products = MenuItem::query()
            ->whereIn('restaurant_id', $this->verifiedStoreIdsQuery($serviceType, true))
            ->where('is_available', true)
            ->where(function ($q) {
                $q->whereNull('approval_status')
                    ->orWhere('approval_status', 'approved');
            })
            ->with(['restaurant', 'brand'])
            ->orderByDesc('total_orders')
            ->orderByDesc('is_bestseller')
            ->orderByDesc('rating')
            ->limit(6)
            ->get();

        if ($products->isNotEmpty()) {
            $sections->push([
                'type' => 'popular_dishes',
                'title' => $serviceType === 'grocery' ? 'Popular Products' : 'Popular Dishes',
                'subtitle' => 'Top items from nearby stores',
                'items' => $products->map(function ($item) {
                    $image = StorefrontPresenter::mediaUrl($item->image);

                    return [
                        'id' => $item->id,
                        'menu_item_id' => $item->id,
                        'name' => $item->name,
                        'image' => $image,
                        'image_url' => $image,
                        'price' => (float) ($item->price ?? 0),
                        'discounted_price' => $item->discounted_price,
                        'restaurant_id' => $item->restaurant_id,
                        'restaurant_name' => $item->restaurant?->name ?? 'Store',
                        'brand_id' => $item->brand_id,
                        'brand_name' => $item->brand?->name,
                        'is_veg' => (bool) $item->is_veg,
                        'sku' => $item->sku,
                        'rating' => $item->rating,
                        'total_orders' => $item->total_orders ?? 0,
                    ];
                })->toArray(),
                'enabled' => true,
                'client_feed' => false,
            ]);
        }

        // 3. Restaurants section
        $restaurants = Restaurant::query()
            ->where('service_type', $serviceType)
            ->where('is_verified', true)
            ->where('is_open', true)
            ->withCount(['orders'])
            ->orderByDesc('rating')
            ->orderByDesc('total_ratings')
            ->limit(6)
            ->get();

        if ($restaurants->isNotEmpty()) {
            $sections->push([
                'type' => 'restaurant_discovery',
                'title' => $serviceType === 'grocery' ? 'Stores Near You' : 'Stores Near You',
                'subtitle' => 'Discover the best stores in your area',
                'items' => $restaurants->map(function ($restaurant) {
                    $bannerImage = StorefrontPresenter::mediaUrl($restaurant->banner_image);
                    $logoImage = StorefrontPresenter::mediaUrl($restaurant->logo_image);

                    return [
                        'id' => $restaurant->id,
                        'name' => $restaurant->name,
                        'slug' => $restaurant->slug,
                        'banner_image' => $bannerImage,
                        'logo_image' => $logoImage,
                        'cuisine_text' => $restaurant->cuisine_names ? implode(', ', $restaurant->cuisine_names) : 'Various cuisines',
                        'rating' => $restaurant->rating ?? 0,
                        'total_ratings' => $restaurant->total_ratings ?? 0,
                        'delivery_time' => $restaurant->delivery_time ?? 30,
                        'is_pure_veg' => (bool) $restaurant->is_pure_veg,
                        'is_open_now' => $restaurant->isOpenNow(),
                    ];
                })->toArray(),
                'enabled' => true,
                'client_feed' => false,
            ]);
        }

        return $sections;
    }

    private function adaptProducts(Collection $items): Collection
    {
        return $items->map(fn (MenuItem $item) => $this->adaptProduct($item))->values();
    }

    private function adaptProduct(MenuItem $item, ?StorefrontStoreAdapter $store = null): StorefrontProductAdapter
    {
        return new StorefrontProductAdapter($item, $store);
    }

    private function adaptStores(Collection $restaurants): Collection
    {
        return $restaurants->map(fn (Restaurant $restaurant) => $this->adaptStore($restaurant))->values();
    }

    private function reviewSummary(Restaurant $restaurant): array
    {
        $distribution = $restaurant->reviews()
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $ratingCounts = collect(range(5, 1))
            ->mapWithKeys(fn (int $rating) => [$rating => (int) ($distribution->get($rating) ?? 0)])
            ->all();

        $totalRatings = array_sum($ratingCounts);
        $averageRating = $totalRatings > 0
            ? collect($ratingCounts)->reduce(fn (float $carry, int $count, int $rating) => $carry + ($rating * $count), 0.0) / $totalRatings
            : 0.0;

        return [
            'average' => round($averageRating, 1),
            'total_ratings' => $totalRatings,
            'total_reviews' => (int) $restaurant->reviews()
                ->whereNotNull('comment')
                ->where('comment', '!=', '')
                ->count(),
            'distribution' => $ratingCounts,
            'max_count' => max($ratingCounts ?: [0]),
        ];
    }

    private function adaptStore(Restaurant $restaurant, ?Collection $products = null): StorefrontStoreAdapter
    {
        $store = new StorefrontStoreAdapter($restaurant);
        $items = $products ?? ($restaurant->relationLoaded('menuItems') ? $restaurant->menuItems : collect());
        $store->products = $items->map(fn (MenuItem $item) => $this->adaptProduct($item, $store))->values();

        return $store;
    }

    private function adaptPaginator(LengthAwarePaginator $paginator, string $type): void
    {
        $paginator->setCollection($type === 'store'
            ? $this->adaptStores($paginator->getCollection())
            : $this->adaptProducts($paginator->getCollection()));
    }

    private function cartPayload(Collection $cartRows, ?string $couponCode = null, string $orderType = 'delivery', ?int $addressId = null): object
    {
        $cartRows = $cartRows->filter(fn ($row) => (int) data_get($row, 'id') > 0 && (int) data_get($row, 'quantity', 0) > 0)->values();
        $ids = $cartRows->pluck('id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $products = $ids->isEmpty()
            ? collect()
            : MenuItem::query()->with(['restaurant', 'category', 'brand'])->whereIn('id', $ids)->get()->keyBy('id');
        $items = $cartRows->map(function (array $row) use ($products) {
            $product = $products->get((int) data_get($row, 'id'));
            $adapter = $product ? $this->adaptProduct($product) : null;
            $quantity = (int) data_get($row, 'quantity', 1);
            $unitPrice = (float) data_get($row, 'price', $product?->final_price ?? 0);

            return new class($row, $adapter, $quantity, $unitPrice) implements \Illuminate\Contracts\Routing\UrlRoutable {
                public function __construct(public array $row, public ?StorefrontProductAdapter $product, public int $quantity, public float $unit_price)
                {
                    $this->line_total = $this->unit_price * $this->quantity;
                    $this->productVariant = null;
                }

                public float $line_total;
                public mixed $productVariant;

                public function getRouteKey(): mixed { return $this->row['id'] ?? 0; }
                public function getRouteKeyName(): string { return 'id'; }
                public function resolveRouteBinding($value, $field = null): mixed { return null; }
                public function resolveChildRouteBinding($childType, $value, $field): mixed { return null; }
            };
        })->filter(fn ($item) => $item->product && $item->quantity > 0)->values();

        $subtotal = (float) $items->sum('line_total');
        $store = $items->first()?->product?->store;
        $restaurant = $products->first()?->restaurant;
        $summary = $this->cartPricingSummary($subtotal, $restaurant, $couponCode, $orderType, $addressId);

        return (object) [
            'items' => $items,
            'store' => $store,
            'subtotal' => $subtotal,
            'summary' => $summary,
            'lookup' => $cartRows->mapWithKeys(fn ($row) => [
                (data_get($row, 'cart_key') ?: data_get($row, 'id').':'.(data_get($row, 'product_variant_id') ?: 0)) => [
                    'quantity' => (int) data_get($row, 'quantity', 1),
                    'cart_item_id' => (int) data_get($row, 'id'),
                ],
            ])->all(),
        ];
    }

    private function cartPricingSummary(float $subtotal, ?Restaurant $restaurant, ?string $couponCode = null, string $orderType = 'delivery', ?int $addressId = null): array
    {
        $orderType = $orderType === 'takeaway' ? 'takeaway' : 'delivery';
        if ($subtotal <= 0) {
            $couponCode = trim((string) $couponCode);

            return [
                'subtotal' => 0.0,
                'discount_total' => 0.0,
                'coupon_discount_total' => 0.0,
                'combo_discount_total' => 0.0,
                'delivery_fee' => 0.0,
                'platform_fee' => 0.0,
                'tax_total' => 0.0,
                'tax' => 0.0,
                'tax_label' => 'Taxes & charges',
                'tax_breakdown' => [],
                'grand_total' => 0.0,
                'payable_amount' => 0.0,
                'order_type' => $orderType,
                'coupon_code' => $couponCode,
                'coupon_message' => null,
            ];
        }

        $address = $addressId && auth()->check() && method_exists(auth()->user(), 'addresses')
            ? auth()->user()->addresses()->whereKey($addressId)->first()
            : null;
        $deliveryLat = $address?->latitude;
        $deliveryLng = $address?->longitude;
        $deliveryFee = 0.0;

        if ($orderType !== 'takeaway') {
            $distance = null;
            if ($restaurant?->latitude && $restaurant?->longitude && $deliveryLat && $deliveryLng) {
                $theta = (float) $restaurant->longitude - (float) $deliveryLng;
                $dist = sin(deg2rad((float) $restaurant->latitude)) * sin(deg2rad((float) $deliveryLat))
                    + cos(deg2rad((float) $restaurant->latitude)) * cos(deg2rad((float) $deliveryLat)) * cos(deg2rad($theta));
                $dist = acos(min(1, max(-1, $dist)));
                $distance = round(rad2deg($dist) * 60 * 1.1515 * 1.609344, 2);
            }

            $freeThreshold = DeliveryChargeSetting::getFreeDeliveryThreshold($restaurant?->id, $deliveryLat, $deliveryLng);
            $deliveryFee = $freeThreshold !== null && $subtotal >= (float) $freeThreshold
                ? 0.0
                : round((float) DeliveryChargeSetting::getDeliveryCharge($distance), 2);
        }

        $platformFee = round((float) DeliveryChargeSetting::getPlatformFee(), 2);
        $taxBreakdown = TaxSetting::calculateBreakdown($subtotal, $deliveryFee);
        $taxTotal = round((float) collect($taxBreakdown)->sum('amount'), 2);
        $couponCode = trim((string) $couponCode);
        $couponDiscount = 0.0;
        $couponMessage = null;

        $promotionResult = [];
        if ($restaurant) {
            $promotionContext = [
                'user_id' => auth()->id(),
                'restaurant_id' => $restaurant->id,
                'zone_id' => null,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'platform_fee' => $platformFee,
                'packaging_fee' => 0,
                'tax' => $taxTotal,
                'distance_km' => null,
                'coupon_code' => $couponCode,
                'order_type' => $orderType,
                'items' => [],
            ];
            $promotionResult = app(\App\Services\PromotionEngineService::class)->calculate($promotionContext);

            $hasCouponLine = collect($promotionResult['discount_lines'] ?? [])
                ->contains(fn (array $line) => ! empty($line['coupon_code']));
            if ($couponCode !== '' && ! $hasCouponLine) {
                $reason = collect($promotionResult['invalid_reasons'] ?? [])
                    ->first(fn (array $reason) => strtoupper((string) ($reason['coupon_code'] ?? '')) === strtoupper($couponCode));
                $couponMessage = $reason['reason'] ?? 'Coupon is not eligible for this order';
            } else {
                $couponDiscount = round((float) ($promotionResult['discount'] ?? 0), AppSetting::currencyDecimals());
                $couponMessage = $couponCode !== '' ? 'Coupon applied' : null;
            }
        }
        $grandTotal = max(0, round($subtotal + $deliveryFee + $platformFee + $taxTotal - $couponDiscount, 2));

        return [
            'subtotal' => round($subtotal, 2),
            'discount_total' => $couponDiscount,
            'coupon_discount_total' => $couponDiscount,
            'combo_discount_total' => 0,
            'delivery_fee' => $deliveryFee,
            'platform_fee' => $platformFee,
            'tax_total' => $taxTotal,
            'tax' => $taxTotal,
            'tax_label' => 'Taxes & charges',
            'tax_breakdown' => $taxBreakdown,
            'grand_total' => $grandTotal,
            'payable_amount' => $grandTotal,
            'order_type' => $orderType,
            'coupon_code' => $couponCode,
            'coupon_message' => $couponMessage,
        ];
    }

    private function cartResponseData(Collection $cartRows): array
    {
        $cart = $this->cartPayload($cartRows);
        $items = collect($cart->items)->map(function ($item) {
            return [
                'id' => $item->getRouteKey(),
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
                'product' => $item->product ? [
                    'id' => $item->product->id,
                    'name' => $item->product->name,
                    'image' => StorefrontPresenter::productImage($item->product),
                    'store' => $item->product->store ? [
                        'id' => $item->product->store->id,
                        'name' => $item->product->store->name,
                    ] : null,
                ] : null,
            ];
        })->values()->all();
        $total = (float) data_get($cart->summary, 'payable_amount', $cart->subtotal);

        return [
            'cart' => [
                'items' => $items,
                'store' => $cart->store ? [
                    'id' => $cart->store->id,
                    'name' => $cart->store->name,
                    'is_open' => $cart->store->is_open,
                ] : null,
            ],
            'cart_count' => (int) collect($cart->items)->sum('quantity'),
            'cart_total' => $total,
            'cart_total_label' => StorefrontPresenter::money($total),
            'cart_lookup' => $cart->lookup,
            'summary' => $cart->summary,
        ];
    }
}

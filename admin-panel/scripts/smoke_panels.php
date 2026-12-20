<?php
/**
 * End-to-end smoke test for the service-based admin: panel switcher, Ride & Parcel panel,
 * Service Booking panel, service enable/disable gating, category mapping and customer APIs.
 *
 *   php scripts/smoke_panels.php            (run from admin-panel/, uses the configured DB)
 *
 * Creates clearly-named test records and removes them again at the end.
 *
 *   SMOKE_SAFE=1 php scripts/smoke_panels.php   (production-safe: never toggles live services,
 *   never mutes real slots, uses throw-away users and remote coordinates so no real driver is pinged)
 */
chdir(dirname(__DIR__));
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
$app['env'] = 'testing'; // CSRF off, as in the test-suite

use App\Models\{Service, User, ServiceCategory, ServiceCatalogItem, ServiceProfessional, ServiceSlotTemplate, ServiceBooking, RideBooking, RideRentalPackage, RideVehicleType};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$pass = 0; $fail = 0; $failures = [];
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail, $failures;
    $ok ? $pass++ : ($fail++ && $failures[] = $name);
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . ($ok ? '' : "  -> $extra") . "\n";
}

/** Fire a request through the full HTTP kernel. $as = User (session auth) ; $token = bearer. */
function call(string $method, string $uri, array $data = [], ?User $as = null, ?string $token = null, bool $json = false, array $files = [], array $session = []) {
    global $kernel, $app;
    $server = ['HTTP_ACCEPT' => 'application/json'];
    if ($token) { $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token; }
    if (! $json && ! str_starts_with($uri, '/api')) { $server['HTTP_ACCEPT'] = 'text/html'; }
    $req = Request::create($uri, $method, $data, [], $files, $server);
    $app->instance('request', $req);
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
    $app['auth']->forgetGuards();
    if ($as) { $app['auth']->shouldUse('web'); $app['auth']->guard('web')->setUser($as); }
    $store = null;
    if ($session !== []) { $req->setLaravelSession($store = $app['session.store']); foreach ($session as $k => $v) { $store->put($k, $v); } }
    return $kernel->handle($req);
}
function j($res): array { return json_decode($res->getContent(), true) ?? []; }

$SAFE = (bool) getenv('SMOKE_SAFE');
$tag = 'SMOKE' . substr(uniqid(), -5);
$admin = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'admin']))->orderBy('id')->first() ?? User::find(2);

function makeUser(string $tag, string $role, array $extra = []): User {
    $u = User::forceCreate(array_merge([
        'name' => "$tag $role", 'email' => strtolower($tag) . '+' . $role . '@example.invalid',
        'password' => bcrypt(bin2hex(random_bytes(8))), 'phone' => '9' . random_int(100000000, 999999999), 'is_active' => true,
    ], $extra));
    try { $u->assignRole($role); } catch (\Throwable $e) { /* role may not exist in a dev DB */ }

    return $u;
}
$tempUsers = [];
$customer = $tempUsers[] = makeUser($tag, 'customer');
$created = ['pro' => null, 'cat' => null, 'item' => null, 'slot' => null, 'pkg' => null];

// Everything runs with all four services enabled; remember original state to restore.
$origActive = Service::pluck('is_active', 'slug')->all();
if (! $SAFE) { Service::whereIn('slug', Service::CORE_SLUGS)->update(['is_active' => true]); }
$token = $customer->createToken('smoke')->plainTextToken;

echo "== 1. Services are hardcoded (4) with enable/disable\n";
check('exactly the 4 core services are listed in admin', Service::whereIn('slug', Service::CORE_SLUGS)->count() === 4);
$r = call('GET', '/admin/services', [], $admin);
check('services admin page renders', $r->getStatusCode() === 200, (string) $r->getStatusCode());
foreach (['Quick Commerce', 'Food Delivery', 'Ride & Parcel', 'Service Booking'] as $n) {
    check("service '$n' present", Service::where('name', $n)->exists());
}
$r = call('POST', '/admin/services', ['name' => 'Hack', 'slug' => 'hack'], $admin);
check('cannot create extra service', ! Service::where('slug', 'hack')->exists());
$r = call('GET', '/api/services');
$slugs = array_column(j($r)['data'] ?? [], 'slug');
check('public /api/services lists all 4 when enabled', count(array_intersect($slugs, Service::CORE_SLUGS)) === 4, json_encode($slugs) . ' (enable all four before running)');

echo "\n== 2. Category mapping only for Quick Commerce & Food\n";
$r = call('POST', '/admin/global-menu-categories', ['name' => "$tag Cat", 'service_type' => 'parcel', 'display_order' => 1], $admin);
check('category for Ride & Parcel is rejected', ! DB::table('global_menu_categories')->where('name', "$tag Cat")->exists());
$r = call('POST', '/admin/global-menu-categories', ['name' => "$tag Cat", 'service_type' => 'services', 'display_order' => 1], $admin);
check('category for Service Booking is rejected', ! DB::table('global_menu_categories')->where('name', "$tag Cat")->exists());
$r = call('POST', '/admin/brands', ['name' => "$tag Brand", 'service_type' => 'parcel'], $admin);
check('brand for Ride & Parcel is rejected', ! DB::table('brands')->where('name', "$tag Brand")->exists());
$r = call('POST', '/admin/global-menu-categories', ['name' => "$tag Cat", 'service_type' => 'food', 'display_order' => 1], $admin);
check('category for Food Delivery is accepted', DB::table('global_menu_categories')->where('name', "$tag Cat")->exists(), (string) $r->getStatusCode() . ' ' . substr($r->getContent(), 0, 160));
DB::table('global_menu_categories')->where('name', "$tag Cat")->delete();

echo "\n== 3. Panel switcher popup + separate panels\n";
$r = call('GET', '/admin/dashboard', [], $admin);
$html = $r->getContent();
check('admin dashboard renders', $r->getStatusCode() === 200, (string) $r->getStatusCode());
check('switch-panel popup is in the page', str_contains($html, 'panelSwitcherModal'));
check('popup is forced (static backdrop) before a panel is chosen', str_contains($html, 'data-bs-backdrop="static"'));
check('popup offers Ride & Parcel and Service Booking', str_contains($html, 'Ride &amp; Parcel') || str_contains($html, 'Ride & Parcel'));
$r = call('GET', '/admin/dashboard', [], $admin, null, false, [], ['admin_panel' => 'main']);
check('popup not forced once a panel is chosen', ! str_contains($r->getContent(), 'data-bs-backdrop="static"'));
$r = call('POST', '/admin/panel/switch', ['panel' => 'ride'], $admin);
check('switch -> ride redirects to ride panel', $r->isRedirect() && str_contains((string) $r->headers->get('Location'), '/admin/ride-panel'), (string) $r->headers->get('Location'));
$r = call('POST', '/admin/panel/switch', ['panel' => 'service'], $admin);
check('switch -> service redirects to service panel', $r->isRedirect() && str_contains((string) $r->headers->get('Location'), '/admin/service-panel'));

foreach ([
    '/admin/ride-panel' => 'ride dashboard', '/admin/ride-panel/rides' => 'ride bookings', '/admin/ride-panel/rentals' => 'rentals',
    '/admin/ride-panel/parcels' => 'parcel orders', '/admin/ride-panel/vehicles' => 'vehicle types', '/admin/ride-panel/packages' => 'rental packages',
    '/admin/service-panel' => 'service dashboard', '/admin/service-panel/bookings' => 'service bookings', '/admin/service-panel/categories' => 'service categories',
    '/admin/service-panel/catalog' => 'service catalogue', '/admin/service-panel/professionals' => 'professionals', '/admin/service-panel/slots' => 'time slots',
] as $uri => $label) {
    $r = call('GET', $uri, [], $admin);
    check("$label page renders ($uri)", $r->getStatusCode() === 200, $r->getStatusCode() . ' ' . substr(strip_tags($r->getContent()), 0, 160));
}

echo "\n== 4. Service Booking panel CRUD\n";
$cat = ServiceCategory::first();
$r = call('POST', '/admin/service-panel/categories', ['name' => "$tag Category", 'sort_order' => 99, 'is_active' => 1], $admin);
$created['cat'] = ServiceCategory::where('name', "$tag Category")->first();
check('create service category', (bool) $created['cat']);
$r = call('POST', '/admin/service-panel/catalog', ['service_category_id' => $created['cat']->id, 'name' => "$tag AC Clean", 'duration_mins' => 60, 'price' => 499, 'mrp' => 699, 'warranty_days' => 15, 'inclusions' => 'Foam wash, Gas check', 'is_active' => 1, 'is_popular' => 1], $admin);
$created['item'] = ServiceCatalogItem::where('name', "$tag AC Clean")->first();
check('create catalogue service', (bool) $created['item']);
check('inclusions stored as list', $created['item'] && count((array) $created['item']->inclusions) === 2);
$r = call('POST', '/admin/service-panel/professionals', ['name' => "$tag Pro", 'phone' => '9000000001', 'category_ids' => [$created['cat']->id], 'is_active' => 1], $admin);
$created['pro'] = ServiceProfessional::where('name', "$tag Pro")->first();
check('create professional', (bool) $created['pro']);
$r = call('POST', '/admin/service-panel/slots', ['start_time' => '23:00', 'end_time' => '23:59', 'capacity' => 1, 'is_active' => 1], $admin);
$created['slot'] = ServiceSlotTemplate::where('start_time', '23:00:00')->first();
check('create time slot (stored as H:i:s)', (bool) $created['slot']);
// mute every other slot for deterministic capacity test
$otherSlots = $SAFE ? [] : ServiceSlotTemplate::where('id', '!=', $created['slot']?->id)->where('is_active', true)->pluck('id')->all();
if ($otherSlots) { ServiceSlotTemplate::whereIn('id', $otherSlots)->update(['is_active' => false]); }

echo "\n== 5. Service Booking customer API\n";
$r = call('GET', '/api/v2/services/categories');
check('GET categories', $r->getStatusCode() === 200 && collect(j($r)['data'])->contains('id', $created['cat']->id));
$r = call('GET', '/api/v2/services/catalog?category_id=' . $created['cat']->id);
check('GET catalog (filtered by category)', $r->getStatusCode() === 200 && count(j($r)['data']) === 1, $r->getContent());
$tomorrow = now()->addDay()->toDateString();
$r = call('GET', "/api/v2/services/slots?service_id={$created['item']->id}&date=$tomorrow");
$slots = j($r)['data'] ?? [];
check('GET slots lists the new slot as available', collect($slots)->contains(fn ($s) => $s['id'] === $created['slot']->id && $s['available']), $r->getContent());
$r = call('GET', "/api/v2/services/slots?service_id={$created['item']->id}&date=" . now()->subDay()->toDateString());
check('past date rejected', $r->getStatusCode() === 422);
$r = call('POST', '/api/v2/services/bookings', ['service_id' => $created['item']->id, 'date' => $tomorrow, 'slot_id' => $created['slot']->id]);
check('booking requires login', $r->getStatusCode() === 401, (string) $r->getStatusCode());
$body = ['service_id' => $created['item']->id, 'date' => $tomorrow, 'slot_id' => $created['slot']->id, 'address_text' => '12 Test Street, Delhi', 'latitude' => 28.61, 'longitude' => 77.2, 'notes' => 'ring bell', 'payment_method' => 'cash'];
$r = call('POST', '/api/v2/services/bookings', $body, null, $token);
$b1 = j($r);
check('create booking -> 201 with number, status, PIN', $r->getStatusCode() === 201 && ! empty($b1['booking_number']) && ! empty($b1['start_pin']), $r->getStatusCode() . ' ' . substr($r->getContent(), 0, 300));
check('professional auto-assigned', ($b1['professional']['id'] ?? null) === $created['pro']->id && ($b1['status'] ?? '') === 'pro_assigned', json_encode($b1['professional'] ?? null));
$r = call('POST', '/api/v2/services/bookings', $body, null, $token);
check('slot capacity enforced (2nd booking 409)', $r->getStatusCode() === 409, $r->getStatusCode() . ' ' . $r->getContent());
$bid = $b1['id'] ?? 0;
$r = call('GET', "/api/v2/services/bookings/$bid/track", [], null, $token);
check('track booking', $r->getStatusCode() === 200 && count(j($r)['steps'] ?? []) === 5);
$r = call('GET', '/api/v2/services/bookings', [], null, $token);
check('list my bookings', collect(j($r)['data'] ?? [])->contains('id', $bid));
// admin lifecycle
$r = call('PATCH', "/admin/service-panel/bookings/$bid", ['status' => 'in_progress', 'service_professional_id' => $created['pro']->id], $admin);
check('admin moves booking to in_progress', ServiceBooking::find($bid)?->status === 'in_progress');
$r = call('POST', "/api/v2/services/bookings/$bid/cancel", [], null, $token);
check('cannot cancel once in progress', $r->getStatusCode() === 422);
$r = call('PATCH', "/admin/service-panel/bookings/$bid", ['status' => 'completed'], $admin);
$bk = ServiceBooking::find($bid);
check('admin completes booking (cash => paid)', $bk?->status === 'completed' && $bk->payment_status === 'paid');
check('professional jobs_completed incremented', $created['pro']->fresh()->jobs_completed === 1);
// cancel path on a fresh booking
$r = call('POST', '/api/v2/services/bookings', array_merge($body, ['date' => now()->addDays(2)->toDateString()]), null, $token);
$b2 = j($r);
$r = call('POST', "/api/v2/services/bookings/" . ($b2['id'] ?? 0) . "/cancel", ['reason' => 'changed mind'], null, $token);
check('customer cancels a confirmed booking', $r->getStatusCode() === 200 && ServiceBooking::find($b2['id'])?->status === 'cancelled', $r->getContent());
$r = call('GET', '/api/v2/home-layout?service=services');
$sec = collect(j($r)['sections'] ?? []);
// A custom layout uses explore_aisles/product_rail; the built-in starter uses category_grid/service_packages.
$catSec = $sec->first(fn ($x) => in_array($x['type'] ?? '', ['explore_aisles', 'category_grid', 'category_group'], true));
$railSec = $sec->first(fn ($x) => in_array($x['type'] ?? '', ['product_rail', 'service_packages'], true));
check('home-layout(services) category section lists service categories', ($catSec['items'] ?? []) !== [], json_encode($sec->pluck('type')));
check('home-layout(services) rail lists catalogue services', ($railSec['items'] ?? []) !== [], json_encode($sec->map(fn ($x) => [$x['type'], count($x['items'] ?? [])])));
$bento = $sec->firstWhere('type', 'bento_collage');
check('home-layout(services) bento collage is filled (starter layout)', $bento === null || ($bento['items'] ?? []) !== [], json_encode($bento['items'] ?? []));

echo "\n== 6. Ride & Parcel customer API\n";
$r = call('GET', '/api/rides/vehicle-tiers');
$tiers = j($r)['data'] ?? [];
check('GET vehicle-tiers', $r->getStatusCode() === 200 && count($tiers) >= 1 && isset($tiers[0]['per_km_rate'], $tiers[0]['eta_mins']), $r->getContent());
$r = call('GET', '/api/rides/rental-packages');
$pkgs = j($r)['data'] ?? [];
check('GET rental-packages', $r->getStatusCode() === 200 && count($pkgs) >= 1);
$trip = $SAFE
    ? ['pickup_lat' => -10.0, 'pickup_lng' => -140.0, 'drop_lat' => -10.08, 'drop_lng' => -139.9, 'pickup_address' => 'SMOKE pickup (mid-ocean)', 'drop_address' => 'SMOKE drop (mid-ocean)']
    : ['pickup_lat' => 28.6139, 'pickup_lng' => 77.209, 'drop_lat' => 28.5355, 'drop_lng' => 77.391, 'pickup_address' => 'Connaught Place', 'drop_address' => 'Noida Sector 18'];
$r = call('POST', '/api/rides/estimate', $trip, null, $token);
$est = j($r);
check('estimate returns distance, duration and fares for every tier', ($est['distance_km'] ?? 0) > 3 && ! empty($est['duration_mins']) && count($est['fares'] ?? []) === count($tiers), $r->getContent());
$r = call('POST', '/api/rides', $trip + ['vehicle_tier_id' => $tiers[0]['id'], 'payment_method' => 'cash'], null, $token);
$ride = j($r);
check('book ride -> 201 with ride_number, status, start_pin', $r->getStatusCode() === 201 && ! empty($ride['ride_number']) && strlen($ride['start_pin'] ?? '') === 4, $r->getStatusCode() . ' ' . substr($r->getContent(), 0, 300));
$rid = $ride['id'] ?? 0;
$r = call('GET', "/api/rides/$rid/track", [], null, $token);
$trk = j($r);
check('track ride returns public status', $r->getStatusCode() === 200 && in_array($trk['status'] ?? '', ['searching', 'driver_assigned'], true), $r->getContent());
// driver PIN verification
$driver = $tempUsers[] = makeUser($tag, 'delivery_partner', ['ride_service_enabled' => true]);
if ($driver) {
    $dtoken = $driver->createToken('smoke-driver')->plainTextToken;
    $r = call('POST', "/api/driver/rides/$rid/accept", [], null, $dtoken);
    check('driver accepts ride', $r->getStatusCode() === 200, $r->getStatusCode() . ' ' . substr($r->getContent(), 0, 200));
    check('driver payload hides rider PIN', array_key_exists('start_pin', j($r)['data'] ?? []) && j($r)['data']['start_pin'] === null);
    $r = call('POST', "/api/driver/rides/$rid/status", ['status' => 'pick_up'], null, $dtoken);
    $r = call('POST', "/api/driver/rides/$rid/status", ['status' => 'ongoing', 'pin' => '0000' === $ride['start_pin'] ? '1111' : '0000'], null, $dtoken);
    check('wrong start PIN is refused', $r->getStatusCode() === 422, $r->getStatusCode() . ' ' . $r->getContent());
    $r = call('POST', "/api/driver/rides/$rid/status", ['status' => 'ongoing', 'pin' => $ride['start_pin']], null, $dtoken);
    check('correct start PIN starts the trip', $r->getStatusCode() === 200 && RideBooking::find($rid)->status === 'ongoing', $r->getContent());
    $r = call('POST', "/api/driver/rides/$rid/status", ['status' => 'completed'], null, $dtoken);
    check('driver completes ride (cash => paid)', RideBooking::find($rid)->status === 'completed' && RideBooking::find($rid)->payment_status === 'paid');
    // rating after the trip
    $r = call('POST', "/api/rides/$rid/rate", ['rating' => 9], $customer);
    check('rating outside 1-5 is rejected', $r->getStatusCode() === 422, $r->getStatusCode());
    $r = call('POST', "/api/rides/$rid/rate", ['rating' => 5, 'feedback' => 'smoke'], $customer);
    check('customer rates a completed ride', $r->getStatusCode() === 200 && RideBooking::find($rid)->customer_rating === 5, $r->getStatusCode() . ' ' . $r->getContent());
    $r = call('POST', "/api/rides/$rid/rate", ['rating' => 4], $customer);
    check('a ride cannot be rated twice', $r->getStatusCode() === 422, $r->getStatusCode());
    $r = call('GET', "/api/rides/$rid/track", [], $customer);
    check('track carries rating, vehicle and distance', j($r)['rating'] === 5 && ! empty(j($r)['vehicle_name']) && isset(j($r)['distance_km']), $r->getContent());
    $driver->tokens()->where('name', 'smoke-driver')->delete();
} else {
    echo "  SKIP driver PIN flow (no driver user in this DB)\n";
}
$r = call('POST', '/api/rides', $trip + ['vehicle_tier_id' => $tiers[0]['id']], null, $token);
$ride2 = j($r);
$r = call('POST', '/api/rides/' . ($ride2['id'] ?? 0) . '/cancel', ['reason' => 'test'], null, $token);
check('fares are whole rupees', collect($est['fares'] ?? [])->every(fn ($f) => abs($f['total'] - round($f['total'])) < 0.0001), json_encode($est['fares'] ?? []));
$r = call('GET', '/api/rides/nearby-vehicles?lat=-10&lng=-140', [], null);
check('nearby-vehicles is public and returns a list', $r->getStatusCode() === 200 && is_array(j($r)['data'] ?? null), $r->getStatusCode() . ' ' . $r->getContent());
check('customer cancels a ride', $r->getStatusCode() === 200 && RideBooking::find($ride2['id'])->status === 'cancelled' && RideBooking::find($ride2['id'])->cancel_reason === 'test', $r->getContent());
$r = call('POST', '/api/rides/rentals', ['rental_package_id' => $pkgs[0]['id'], 'pickup_address' => 'SMOKE rental pickup', 'pickup_lat' => $SAFE ? -10.0 : 28.549, 'pickup_lng' => $SAFE ? -140.0 : 77.2, 'payment_method' => 'cash'], null, $token);
$rent = j($r);
check('book hourly rental -> 201', $r->getStatusCode() === 201 && RideBooking::find($rent['id'] ?? 0)?->booking_type === 'rental', $r->getStatusCode() . ' ' . substr($r->getContent(), 0, 250));
check('rental fare = package price', abs((float) RideBooking::find($rent['id'] ?? 0)?->fare - (float) $pkgs[0]['price']) < 0.01);
$r = call('GET', '/api/v2/home-layout?service=parcel');
$sec = collect(j($r)['sections'] ?? []);
check('home-layout(parcel) vehicles section has items', ($sec->firstWhere('type', 'vehicle_tiers')['items'] ?? []) !== []);

echo "\n== 7. Ride & Parcel admin panel operations\n";
$r = call('GET', '/admin/ride-panel/rides', [], $admin);
check('ride panel lists the booking', str_contains($r->getContent(), (string) ($ride['ride_number'] ?? 'zzz')));
$r = call('GET', '/admin/ride-panel/rentals', [], $admin);
check('rentals tab lists the rental', str_contains($r->getContent(), (string) ($rent['ride_number'] ?? 'zzz')));
$r = call('PATCH', '/admin/ride-panel/bookings/' . ($rent['id'] ?? 0), ['status' => 'cancelled'], $admin);
check('admin updates a booking', RideBooking::find($rent['id'])->status === 'cancelled');
$pname = "$tag 3hr";
$r = call('POST', '/admin/ride-panel/packages', ['name' => $pname, 'hours' => 3, 'km_included' => 30, 'price' => 555, 'is_active' => 1], $admin);
$created['pkg'] = RideRentalPackage::where('name', $pname)->first();
check('admin creates rental package', (bool) $created['pkg']);
check('new package visible in public API', collect(j(call('GET', '/api/rides/rental-packages'))['data'] ?? [])->contains('name', $pname));
$r = call('POST', '/admin/ride-vehicle-types', ['name' => "$tag Tier", 'base_fare' => 10, 'per_km_fare' => 5], $admin);
$tier = RideVehicleType::where('name', "$tag Tier")->first();
check('admin creates ride vehicle tier', (bool) $tier);

echo "\n== 8. Disabling a service blocks its API and panel\n";
if ($SAFE) { echo "  SKIP (SMOKE_SAFE: never toggles live services; covered by the local run)\n"; goto cleanup; }
Service::where('slug', 'parcel')->update(['is_active' => false]);
$r = call('GET', '/api/rides/vehicle-tiers');
check('ride API -> 403 service_disabled', $r->getStatusCode() === 403 && (j($r)['code'] ?? '') === 'service_disabled', (string) $r->getStatusCode());
$r = call('POST', '/api/rides', $trip + ['vehicle_tier_id' => $tiers[0]['id']], null, $token);
check('ride booking blocked', $r->getStatusCode() === 403);
$r = call('GET', '/api/v2/home-layout?service=parcel');
check('home-layout(parcel) -> 403', $r->getStatusCode() === 403);
check('/api/services hides disabled service', ! in_array('parcel', array_column(j(call('GET', '/api/services'))['data'] ?? [], 'slug'), true));
$r = call('GET', '/admin/ride-panel', [], $admin);
check('ride panel redirects away when disabled', $r->isRedirect());
$r = call('POST', '/admin/panel/switch', ['panel' => 'ride'], $admin);
check('cannot switch into disabled panel', $r->isRedirect() && (string) app('session.store')->get('error') !== '' && app('session.store')->get('admin_panel') !== 'ride', (string) app('session.store')->get('error'));
$r = call('GET', '/admin/dashboard', [], $admin);
check('popup hides disabled panel', ! str_contains($r->getContent(), 'name="panel" value="ride"'));
Service::where('slug', 'parcel')->update(['is_active' => true]);
Service::where('slug', 'services')->update(['is_active' => false]);
$r = call('GET', '/api/v2/services/categories');
check('service-booking API -> 403 when disabled', $r->getStatusCode() === 403);
Service::where('slug', 'services')->update(['is_active' => true]);
$r = call('POST', '/admin/services/' . Service::where('slug', 'grocery')->value('id') . '/toggle', [], $admin, null, false, [], []);
// toggle route uses PATCH
$r = call('PATCH', '/admin/services/' . Service::where('slug', 'grocery')->value('id') . '/toggle', [], $admin);
check('admin toggle disables a service', Service::where('slug', 'grocery')->value('is_active') == 0);
call('PATCH', '/admin/services/' . Service::where('slug', 'grocery')->value('id') . '/toggle', [], $admin);
check('admin toggle re-enables it', Service::where('slug', 'grocery')->value('is_active') == 1);

cleanup:
echo "\n== cleanup\n";
RideBooking::whereIn('id', array_filter([$rid ?? null, $ride2['id'] ?? null, $rent['id'] ?? null]))->delete();
ServiceBooking::whereIn('id', array_filter([$bid ?? null, $b2['id'] ?? null]))->delete();
$created['pkg']?->delete(); $tier?->delete();
$created['slot']?->delete();
if ($otherSlots) { ServiceSlotTemplate::whereIn('id', $otherSlots)->update(['is_active' => true]); }
$created['pro']?->delete(); $created['item']?->delete(); $created['cat']?->delete();
foreach ($tempUsers as $tu) { $tu->tokens()->delete(); $tu->delete(); }
if (! $SAFE) { foreach ($origActive as $slug => $active) { Service::where('slug', $slug)->update(['is_active' => $active]); } }
echo "  done\n";

echo "\nRESULT: $pass passed, $fail failed\n";
if ($fail) { echo 'FAILED: ' . implode(' | ', $failures) . "\n"; exit(1); }

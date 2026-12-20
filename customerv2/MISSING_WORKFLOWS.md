# YummyGo `customerv2` — Workflow & API Status

All four services are now fully wired end-to-end (admin panel → API → app). This document is the reference for how each is built.

## Services are hardcoded and switchable

| Service | Slug | Admin panel | Category tree |
|---|---|---|---|
| Quick Commerce | `grocery` | Main Admin | Category → Subcategory (global catalogue) |
| Food Delivery | `food` | Main Admin | Cuisine / Category → Subcategory |
| Ride & Parcel | `parcel` | **Ride & Parcel panel** (`/admin/ride-panel`) | none — vehicle tiers, fares, rental packages |
| Service Booking | `services` | **Service Booking panel** (`/admin/service-panel`) | none — own service categories → services |

* The four rows are fixed (no create/delete). Admin → Services only toggles **Enabled / Disabled** and edits presentation (label, tagline, colour, icon, order).
* A disabled service disappears from `GET /api/services`, its APIs answer `403 {"code":"service_disabled"}`, its admin panel redirects away and it is hidden from the panel switcher.
* Global categories, subcategories, brands, master items and vendors can only be mapped to **Quick Commerce** and **Food Delivery** (`Service::CATEGORY_ENABLED_SLUGS`); the server rejects any other service type.
* On opening the admin, a forced popup asks which panel to open (Main Admin / Ride & Parcel / Service Booking). The top bar has a *Switch panel* button at any time.

## Ride & Parcel API (`service.enabled:parcel`)

| Endpoint | Auth | Purpose |
|---|---|---|
| `GET /api/rides/vehicle-tiers` | public | tiers with `base_fare`, `per_km_rate`, `per_min_rate`, `eta_mins`, `surge_multiplier`, `icon` |
| `POST /api/rides/estimate` | user | `{distance_km, duration_mins, fares:[{vehicle_tier_id,total,surge_multiplier}]}` |
| `POST /api/rides` | user | book (`vehicle_tier_id`, pickup/drop) → `{id, ride_number, status, start_pin, driver}` |
| `GET /api/rides`, `GET /api/rides/{id}` | user | history / detail |
| `GET /api/rides/{id}/track` | user | live status (`searching → driver_assigned → arriving → in_progress → completed`), driver location, ETA, PIN |
| `POST /api/rides/{id}/cancel` | user | cancel with reason |
| `GET /api/rides/rental-packages` | public | hourly packages (2hr/20km …), managed in the panel |
| `GET /api/rides/nearby-vehicles?lat=&lng=` | public | real online drivers near a point (type + rounded position only) for the map |
| `POST /api/rides/{id}/rate` | user | 1-5 stars + optional feedback, once, after a completed trip (`rating` is then returned by `/track`) |
| `POST /api/rides/rentals` | user | book a rental package |
| `GET /api/driver/rides`, `POST /api/driver/rides/{id}/accept`, `POST /api/driver/rides/{id}/status` | driver | driver side; moving to `ongoing` requires the rider's start PIN |

Parcel delivery (`/api/parcel/*`) is unchanged and now also gated by the service toggle.

## Service Booking API (`service.enabled:services`)

| Endpoint | Auth | Purpose |
|---|---|---|
| `GET /api/v2/services/categories` | public | service categories |
| `GET /api/v2/services/catalog?category_id=&q=` | public | bookable services |
| `GET /api/v2/services/slots?service_id=&date=YYYY-MM-DD` | public | slot availability (capacity-aware, next 30 days) |
| `POST /api/v2/services/bookings` | user | book → `{id, booking_number, status, start_pin, professional}`; capacity re-checked in a transaction (409 when full); a free matching professional is auto-assigned |
| `GET /api/v2/services/bookings`, `GET …/{id}`, `GET …/{id}/track` | user | list / detail / lifecycle (`confirmed → pro_assigned → arrived → in_progress → completed`) |
| `POST /api/v2/services/bookings/{id}/cancel` | user | cancel before work starts |

## Ride flow in the app (Rapido-style)

1. **Search** (`RideSearchScreen`): pickup + drop fields, *Map* picker, saved places (hearts, stored on the device), recent drops from the rider's own trips, live suggestions sorted by distance.
2. **Choose ride** (`RideBookingScreen`): map with the real road route (OSRM), labelled pickup/drop chips, a draggable sheet with every tier (ETA, drop time, seats, whole-rupee fare), Cash row and a *Book <vehicle>* button.
3. **Trip** (`RideTrackScreen`): searching pulse -> driver card with call button + start PIN -> arriving -> in progress -> arrived with fare summary and star rating. The sheet is draggable and resizes per stage.
4. **Go Places** tiles resolve the nearest airport / railway station / bus stand to the rider's location.

## Food home
Restaurant cards come from `restaurant_grid` in `/api/v2/home-layout?service=food`. Only stores with at least one available menu item are listed (section config `require_menu: false` lists everything). Each card carries cuisine names, a rating only when it has one, a delivery-time label, distance, lowest price and up to six top dishes.

## App screens

* `lib/screens/mobility/ride_screens.dart` — `RideBookingScreen`, `RideTrackScreen`, `RideRentalsScreen`, `RideTripsScreen`
* `lib/screens/services/service_booking_screens.dart` — `ServicesHomeScreen`, `ServiceCatalogScreen`, `ServiceBookingScreen`, `ServiceBookingDetailScreen`, `ServiceBookingsScreen`

## Still optional / future

* Online payment SDK handshake for rides and bookings (currently pay-after-service / cash). `POST /api/payments/checkout/*` exists for orders.
* Realtime (Pusher) driver position instead of 6-second polling in `RideTrackScreen`.
* Professional-side mobile app (admin assigns/updates status from the Service Booking panel today).

## Verification

`php scripts/smoke_panels.php` (from `admin-panel/`) exercises all of the above end-to-end through the HTTP kernel (83 checks).

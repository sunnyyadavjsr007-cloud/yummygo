# Ride & Parcel and Service Panels

The Admin Panel is split into **three panels**, one for each kind of work. Switch between them with the panel name next to the page title in the top bar ("Main Admin", "Ride & Parcel", "Service Booking"). The first time you sign in you are asked which panel to open. A panel only appears when its service is turned on in **Admin Panel → Services**.

| Panel | What it runs |
| --- | --- |
| **Main Admin** | Food, quick commerce, stores, orders, customers, finance, marketing, settings |
| **Ride & Parcel** | Cab and bike rides, hourly rentals, parcel delivery, driver vehicles and driver earnings |
| **Service Booking** | Home and professional services: bookings, professionals, providers, finance |

All three share the same look, search, language and dark theme, and use the colour from Settings → Branding.

## Ride & Parcel

![Ride and Parcel dashboard](../images/new/ride-dashboard.png)

The dashboard shows rides and rentals today, trips under way, trips waiting for a driver, today's ride revenue, parcels and drivers enabled for rides, with the latest bookings below.

| Menu | Use it to |
| --- | --- |
| Ride Bookings, Hourly Rentals, Parcel Orders | Watch and manage bookings; open one to see its route, fare and status |
| Driver Vehicles, Vehicle Classes, Driver Documents | Set up and approve driver vehicles (see below) |
| Driver Earnings, Withdrawals, Commission Settings | Pay drivers: per-ride earnings and commission, driver withdrawals, cash commission owed |
| Ride Vehicle Types, Parcel Vehicle Types, Rental Packages | Configure fares, tiers, parcel weights and hourly packages |

### Driver vehicles

Each driver has **one vehicle**, and the vehicle decides what the driver may do.

![Vehicle classes](../images/new/ride-vehicle-classes.png)

1. **Vehicle Classes** — create the classes you accept (for example Bicycle, Motorbike / Scooter, Auto, Cab, Mini Truck). For each class tick what it may do: **food and quick delivery**, which **ride tiers** (Bike, Auto, Sedan, SUV…), and which **parcel types**. A bike class that takes rides and 2-wheeler parcels cannot take cab rides, and a cab class cannot deliver food.
2. **Driver Documents** — define the documents each class needs (driving licence, registration certificate, insurance…), whether each has a number and an **expiry date**.
3. **Parcel Vehicle Types** — set the minimum and maximum weight each parcel vehicle carries and its rate; drivers only see parcels within their vehicle's limits.
4. **Driver Vehicles** — review what drivers upload. Approve or reject each document with a reason; the vehicle becomes **approved** only when all required documents are approved.

![Driver vehicles](../images/new/ride-driver-vehicles.png)

A driver whose vehicle is not approved, or has an **expired document**, is not offered jobs. Expiry is checked every day by the scheduled command `drivers:check-vehicle-documents`, so make sure the Laravel scheduler is running (see **Settings → Cron Jobs**). The driver app shows a "My vehicle" screen where drivers register, renew documents and see why they are blocked.

### Driver earnings and withdrawals

![Driver earnings](../images/new/ride-earnings.png)

Each completed ride or parcel records the fare, your commission and the driver's earning. Cash rides add the commission the driver owes you; online rides credit the driver's balance. Drivers request withdrawals in the app; you approve them under **Withdrawals**.

## Service Booking

![Service dashboard](../images/new/service-dashboard.png)

The dashboard shows today's and upcoming bookings, bookings that still need a professional, jobs in progress, completed jobs, revenue, active professionals and the size of the catalogue.

| Menu | Use it to |
| --- | --- |
| Bookings, Professionals | Assign professionals to bookings and manage who can take work |
| All bookings, Dispatch center, Reports | See every marketplace booking, dispatch unassigned ones, and read reports |
| Finance & payouts, Reviews, Promotions | Money, reviews and offers for the marketplace |
| Providers & verification, Cities, Service areas (map) | Onboard and verify providers, set the cities and map areas you cover |
| Services | The service catalogue (categories, services, price rules, slots) |

![Service bookings](../images/new/service-bookings.png)

## Customer app and web

Rides, parcels and services appear in the customer app and web only while their service is on. Turning a service off hides it everywhere and removes its panel from the switcher.

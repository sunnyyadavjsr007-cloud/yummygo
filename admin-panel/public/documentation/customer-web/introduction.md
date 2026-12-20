# Introduction — Customer Web (React)

The Customer Web is the storefront your shoppers open in a browser: food, quick commerce, rides, parcels and home services in one fast, installable web app. It is a **React 19 + TypeScript + Vite** single-page app that talks to your Admin Panel through its public API. It has **no server of its own** — `npm run build` produces a folder of static files (`dist/`) that you upload to any web host.

## What it includes

- **Service-aware home screens** that render the sections you arrange in **Admin Panel → Home Sections**, per service (food, grocery / quick commerce, parcel, services).
- **Store pages** that show a store's own categories and sub-categories (with its cuisine filter for restaurants) and its products.
- **Search, categories and category pages** with filters, price range and sorting.
- **Cart, checkout, coupons, order tracking and order history**, with your decimal and currency settings.
- **Ride, parcel and service booking previews**, prescription upload for pharmacy, wallet and account pages.
- **Installable (PWA)**: web manifest, icons and an offline-ready service worker. New releases ask the shopper to refresh instead of swapping the app under them.
- **Brand-driven**: name, logo and colours come from **Admin Panel → Settings → Branding**; translations come from the Admin Panel's language settings.

## How it fits together

```
Shopper's browser  ->  Customer Web (static files)  ->  Admin Panel API  (https://your-admin-domain/api)
```

The web app only needs to know **one thing**: the URL of your Admin Panel API, set once in `.env` before you build (see [Installation](installation.md)). Everything else — catalogue, prices, stock, orders, payments — lives in the Admin Panel.

![Customer Web home](../images/new/customer-web-home.png)

> **Note:** Earlier releases shipped a Laravel (Blade) customer web. Version 1.3.0 replaces it with this static React storefront, so the Customer Web no longer needs PHP or a database. See [Deploying Customer Web](deployment.md) for how to replace an older install.

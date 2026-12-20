# Prerequisites — Customer Web (Admin Panel, Maps & Node.js)

Before you build the Customer Web, make sure the pieces it depends on are ready.

## 1. A working Admin Panel

The storefront reads everything from your Admin Panel, so install and open it first (see [Installation — Admin Panel](../admin-panel/installation.md)). In the Admin Panel, check that you have:

- at least one **delivery area** (Admin Panel → Delivery Areas) that covers the place you will test from;
- at least one **verified store with products** for the service you want to show;
- your **branding** saved (Settings → Branding) — name, logo and colours are read from it.

Open `https://your-admin-domain/api/app/branding` in a browser: you should see JSON with your app name and colours, not an error page.

## 2. Maps and sign-in

- **Maps:** the storefront draws its maps with **OpenStreetMap (Leaflet)** and searches addresses with OpenStreetMap's Nominatim service, so it needs **no Google Maps key** and no billing account. Nominatim has a fair-use limit; if you expect heavy traffic, point address search at your own geocoder or a paid provider. (The Admin Panel and the mobile apps still use Google Maps — see [Google Cloud Setup](../admin-panel/google-cloud-setup.md).)
- **Google sign-in (optional):** the "Continue with Google" button appears when you have saved a Google **Web Client ID** in the Admin Panel. Nothing is stored in the web project.

## 3. On your computer (to build)

| Tool | Version | Check |
| --- | --- | --- |
| Node.js | 20 or newer (22 LTS recommended) | `node --version` |
| npm | 10 or newer (comes with Node.js) | `npm --version` |

You only need Node.js **on the computer where you build**. The server that hosts the result needs nothing but the ability to serve static files over HTTPS.

## 4. Where it will live

Choose the domain for the storefront (for example `https://shop.your-domain.com`). It should be **different from, or a sub-path of,** your Admin Panel domain. Both must use HTTPS: the PWA, geolocation and the service worker only work on secure origins.

> **Tip:** The storefront and the Admin Panel can be on different domains: the Admin Panel API accepts cross-domain requests by default. See [Deploying Customer Web](deployment.md) for the details.

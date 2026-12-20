# Installation — Customer Web (React)

These steps build the storefront on your own computer. Deployment to your server is in [Deploying Customer Web](deployment.md).

## 1. Get the project files

Unzip the package and open the **Customer Web (React)** folder; the project is the `web/` folder inside it.

```bash
cd web
```

## 2. Install the dependencies

```bash
npm ci
```

(`npm install` also works if `npm ci` complains about a missing lock file.) This downloads React, Vite, Tailwind and the PWA plugin into `node_modules/`.

## 3. Point it at your Admin Panel

Copy the example environment file and edit it:

```bash
cp .env.example .env        # Windows: copy .env.example .env
```

Open `.env` and set your Admin Panel API address — the domain of your Admin Panel followed by `/api`, with no trailing slash:

```env
VITE_ADMIN_API_URL=https://your-admin-domain.com/api
```

> **Important:** The value is read **at build time** and compiled into the files. If you change it later you must run `npm run build` again and upload the new `dist/` folder.

If the storefront and the Admin Panel share one domain and the API is at `/api`, you can use the path instead: `VITE_ADMIN_API_URL=/api`.

## 4. Try it locally

```bash
npm run dev
```

Open `http://localhost:5173`. The home screen should show your stores and sections. While you develop, the dev server forwards `/api` and `/storage` requests to your Admin Panel, so you will not see cross-domain errors.

## 5. Build for production

```bash
npm run build
```

This type-checks the code and writes the finished site to `dist/` (about 4 MB). Preview it exactly as shoppers will get it:

```bash
npm run preview
```


## Checking it works

- The home page loads sections and stores for the selected location.
- Open a store: its categories and products appear, and **Add** puts an item in the cart.
- `/categories`, `/search` and `/cart` open directly (refreshing the page keeps you there).
- In the browser's address bar you can **Install** the app (Chrome / Edge) or **Add to Home Screen** (phones).

## Troubleshooting

| Problem | What to check |
| --- | --- |
| Blank page, red errors in the console about `/api` | `VITE_ADMIN_API_URL` is wrong or missing. Fix `.env`, run `npm run build` again. |
| Stores load but images are missing | Make sure the Admin Panel's `storage` link exists (`php artisan storage:link`) and that **Settings → Storage** is saved. |
| "CORS" or "blocked by policy" errors | Add the storefront domain to the Admin Panel's allowed domains (see Prerequisites). |
| `npm ci` fails on the Node version | Install Node.js 20 or newer. |
| Old design still shows after an update | The service worker cached the old files. Hard-refresh, or use the in-app **Refresh** prompt. |

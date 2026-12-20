# Deploying Customer Web (React)

The Customer Web is a **static site**. Deploying it means putting the contents of the `dist/` folder (made by `npm run build`, see [Installation](installation.md)) where your web server can serve them, and telling the server to send every page to `index.html`. There is no PHP, no database and no Node.js process on the server.

> **Before you deploy:** `VITE_ADMIN_API_URL` in `.env` must be your live Admin Panel API (`https://your-admin-domain.com/api`), and you must have run `npm run build` **after** setting it. The address is compiled into the files.

## What to upload

Upload the **contents** of `dist/` (not the folder itself) to the domain's document root:

```
dist/
  index.html          <- always served fresh, never cached
  sw.js, workbox-*.js <- the service worker
  manifest.webmanifest
  assets/             <- hashed JS and CSS, safe to cache for a year
  icons/, fonts/, images/, animations/
  .htaccess           <- only on Apache / OpenLiteSpeed (see below)
```

If you build on a Mac or Linux, make sure the hidden file `.htaccess` is included in what you upload (it is inside `public/` and is copied into `dist/` by the build).

## Apache, cPanel and shared hosting

1. In cPanel, create the domain or sub-domain (for example `shop.your-domain.com`) and note its document root.
2. Upload the contents of `dist/` there with the File Manager or FTP.
3. Confirm `.htaccess` is present. It contains the rule that sends every unknown URL to `index.html`:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteBase /
    RewriteCond %{REQUEST_FILENAME} -f [OR]
    RewriteCond %{REQUEST_FILENAME} -d
    RewriteRule ^ - [L]
    RewriteRule ^ /index.html [L]
</IfModule>

<IfModule mod_headers.c>
    <FilesMatch "^(index\.html|sw\.js)$">
        Header set Cache-Control "no-cache, no-store, must-revalidate"
    </FilesMatch>
</IfModule>
```

4. Turn on **HTTPS** (AutoSSL / Let's Encrypt) and force it, then open the site.

## OpenLiteSpeed, CyberPanel and CloudPanel

OpenLiteSpeed reads the same `.htaccess`. Upload `dist/` to the site's document root (for CyberPanel this is `public_html`), make sure **Auto Load from .htaccess** is on for the virtual host, then restart the web server once: `sudo systemctl restart lsws`. If your document root is a `public/` folder inside the site, upload to that folder.

## Nginx

```nginx
server {
    listen 443 ssl http2;
    server_name shop.your-domain.com;
    root /var/www/shop/dist;
    index index.html;

    location / {
        try_files $uri $uri/ /index.html;
    }
    location = /index.html { add_header Cache-Control "no-cache, no-store, must-revalidate"; }
    location = /sw.js      { add_header Cache-Control "no-cache, no-store, must-revalidate"; }
    location /assets/      { add_header Cache-Control "public, max-age=31536000, immutable"; }
}
```

Reload with `sudo nginx -t && sudo systemctl reload nginx`.

## Static hosts (Netlify, Cloudflare Pages, Vercel, S3 + CDN)

Set the **build command** to `npm run build`, the **output directory** to `dist`, and add the environment variable `VITE_ADMIN_API_URL`. Add a "single page app" rewrite: every path → `/index.html` with status 200 (Netlify: a `_redirects` file containing `/* /index.html 200`; Vercel: a rewrite to `/index.html`).

## On the same domain as the Admin Panel

If you want the storefront at `https://your-domain.com/` and the Admin Panel in a sub-folder, keep the Admin Panel's folder out of the rewrite. In the storefront's `.htaccess`, add this line right after `RewriteEngine On`:

```apache
RewriteRule ^(admin|api|storage|install)(/|$) - [L]
```

and use `VITE_ADMIN_API_URL=/api` when you build.

## Different domains and CORS

The storefront and the Admin Panel can live on different domains (`shop.your-domain.com` and `admin.your-domain.com`). The Admin Panel's `/api` accepts requests from other domains out of the box (Laravel's default CORS rules), so nothing needs configuring. If you or your host added a stricter CORS policy, allow the storefront's origin for `/api/*`. If you use Cloudflare, do not cache `/api` responses for signed-in users.

## Check the deployment

1. Open the site in a private window: the home screen loads with your stores.
2. Open `https://your-storefront/categories` directly and refresh — it must not show a 404.
3. Open `https://your-storefront/sw.js` — it should download or show code, not the home page.
4. In Chrome's developer tools → Network, confirm the requests go to **your** Admin Panel API, not an example address.
5. On a phone, choose **Add to Home Screen**.

## Updating to a new version

1. Build the new version with the same `.env`.
2. Upload the new `dist/` over the old one. Upload `index.html` **last**, so visitors never get a page that points at files that are not there yet.
3. If you use Cloudflare or another CDN, purge the cache for `/index.html`, `/sw.js` and `/manifest.webmanifest`.
4. Shoppers who already have the app open are asked to refresh when the new version is ready; everyone else gets it on the next visit.

Keep the previous `dist/` as a zip so you can roll back by uploading it again.

## Replacing an older web (Laravel or Next.js)

1. Back up the old web folder, its `.env` and the domain's `.htaccess`.
2. If the old web was Node.js (Next.js), stop and remove that app (cPanel → **Setup Node.js App**, or the `Passenger` lines in `.htaccess`).
3. Empty the document root, upload the new `dist/` contents (with `.htaccess`).
4. Clear the browser cache or open the site in a private window — old service workers can keep an old design on a visitor's phone until they refresh once.
5. The old Laravel web's `database/database.sqlite` is no longer used and can be deleted after you have checked the new site.

## Troubleshooting

| Symptom | Fix |
| --- | --- |
| 404 when refreshing `/cart` or `/categories` | The rewrite to `index.html` is missing. Check `.htaccess` (Apache / OpenLiteSpeed) or `try_files` (Nginx). |
| White page after an update | The browser holds an old `index.html` that points at deleted files. Hard-refresh; make sure `index.html` is served with `no-cache`. |
| Everything loads but there are no stores | The API address is wrong or unreachable. Check `VITE_ADMIN_API_URL`, rebuild and re-upload. |
| Images or logos missing | Run `php artisan storage:link` on the Admin Panel and confirm the Admin Panel `APP_URL` is its public HTTPS address. |
| Install prompt never appears | The site must be on HTTPS with a valid certificate; reload once after the first visit. |

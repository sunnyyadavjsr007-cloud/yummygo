# Introduction — Store (Next.js)

The **Store** (project folder `frontend-web/`) is a self-contained storefront for selling apps and source-code products directly — a separate system from the main Admin Panel, with its own database, accounts, and admin area. It's what powers `hyperdash.example.com/store` (adjust to your real domain): a public product catalog, direct card/UPI checkout, CodeCanyon purchase-code verification for people who already bought elsewhere, and protected file downloads.

> [!NOTE]
> This is intentionally independent from the Laravel `admin-panel` — its own database, its own login, its own admin area at `/admin/login`. It shares no accounts or tables with the Admin Panel, Customer Web, or mobile apps.

## Why a separate system

The Admin Panel runs the *delivery platform* (orders, drivers, stores). The Store runs *commerce for the platform itself* — selling the Hyperdash source code (and any other products you add) to buyers, independent of delivery operations. Keeping it separate means:

- No coupling between customers who buy your *product* and customers who use your *delivery app*.
- A lightweight, self-hosted database (SQLite) with no dependency on the Admin Panel being installed or reachable.
- A simple deploy: it's one more set of routes inside the existing `frontend-web` Next.js app.

## Key Features

- **Public product catalog** (`/store`) — each product has a name, price, an optional image/banner, and a description that can be plain text or HTML (sanitized before rendering).
- **Two payment gateways** — Stripe (cards) and Cashfree (cards/UPI/netbanking), both as hosted-checkout redirects; no card data ever touches this app's server.
- **Purchases require an account** — a visitor must register or log in before buying; this keeps every purchase tied to a real account from the start instead of bolting one on after payment.
- **CodeCanyon purchase-code verification** (`/verify-purchase`) — for buyers who already purchased elsewhere: submit a purchase code, it's verified against an external license-check API, and on success an account is created automatically with credentials emailed to the buyer.
- **Protected downloads** — uploaded files live outside the public web root and are only ever streamed to the session that owns the matching purchase; there is no public or guessable URL to the file itself.
- **Admin area** (`/admin/login`, separate from the Laravel Admin Panel) — add products, upload/replace their protected file and public image, and activate/deactivate/delete them.

## Technical Architecture

- **Next.js 16** App Router — the store's pages and API routes live alongside the rest of the `frontend-web` marketing site.
- **SQLite via Prisma** (driver-adapter based, Prisma 7) — `User`, `Product`, `Purchase` models. See [prisma/schema.prisma](../../frontend-web/prisma/schema.prisma).
- **Custom auth** — `bcryptjs` password hashing, a signed JWT (via `jose`) in an httpOnly cookie; no third-party auth provider.
- **`sanitize-html`** for product descriptions, so an admin can paste HTML formatting without opening an XSS hole.
- **`stripe`** and a small hand-rolled Cashfree Payment Links client (`src/lib/cashfree.ts`) for the two checkout paths.
- **Nodemailer** for the credential email sent after purchase-code verification.

## Next Steps

1. Follow the [Installation Guide](./installation.md) to set up the database and environment variables.
2. Read the [Admin Guide](./admin-guide.md) to add your first product.
3. Read the [Storefront Guide](./storefront-guide.md) to see the buyer-facing flow end to end.

## Related Documentation

- [Admin Panel Overview](../admin-panel/overview.md) — the separate Laravel system this does *not* share data with.
- [Customer Web Introduction](../customer-web/introduction.md) — the other Next.js app in this project (`web/`), which is unrelated to the Store.

# Installation — Store (Next.js)

## Prerequisites

- Node.js 20 LTS or newer
- npm
- (Optional, for live payments) a Stripe account and/or a Cashfree account
- (Optional, for the credential email) an SMTP mailbox

## 1. Install dependencies

```bash
cd frontend-web
npm install
```

## 2. Configure environment variables

Copy the example file and fill in real values:

```bash
cp .env.example .env
```

| Variable | Required | Purpose |
|---|---|---|
| `DATABASE_URL` | Yes | SQLite file path, e.g. `file:./prisma/dev.db` |
| `SESSION_SECRET` | Yes | Long random string used to sign login session cookies |
| `SMTP_HOST` / `SMTP_PORT` / `SMTP_USER` / `SMTP_PASS` / `SMTP_FROM` | No | Sends the "your login credentials" email after purchase-code verification. Without these, the app logs the generated password to the server console instead of emailing it — fine for local testing, not for production |
| `STRIPE_SECRET_KEY` / `STRIPE_WEBHOOK_SECRET` | No | Enables the "Buy with card (Stripe)" option. Leave blank to disable it — the button shows a clear "not configured" error instead of failing silently |
| `CASHFREE_APP_ID` / `CASHFREE_SECRET_KEY` / `CASHFREE_ENV` | No | Enables the "Pay with Cashfree" option, same graceful-disable behavior when blank. `CASHFREE_ENV` is `sandbox` or `production` |
| `NEXT_PUBLIC_SITE_URL` | Yes | Your public site URL, used to build Stripe/Cashfree return URLs |
| `PURCHASE_VERIFY_URL` | Yes | The external purchase-code verification endpoint (see [Storefront Guide → Purchase-code verification](./storefront-guide.md#purchase-code-verification)) |
| `SEED_ADMIN_EMAIL` / `SEED_ADMIN_PASSWORD` | Yes (for seeding) | The Store admin account created by the seed script below |

> [!IMPORTANT]
> Change `SEED_ADMIN_PASSWORD` before running the seed script anywhere other than local development.

## 3. Set up the database

```bash
npx prisma generate
npx prisma migrate dev --name init
npx tsx prisma/seed.ts
```

The seed script creates:

- One admin account (`SEED_ADMIN_EMAIL` / `SEED_ADMIN_PASSWORD`) that can sign in at `/admin/login`.
- One demo product so `/store` isn't empty on first run.

> [!NOTE]
> `prisma migrate dev` is interactive by design (it's meant for evolving the schema during development) and will prompt if it detects a conflict. For a first-time setup on an empty database, it runs cleanly with no prompts.

## 4. Run it

```bash
npm run dev
```

Visit `/store` for the public storefront and `/admin/login` for the Store's admin area.

## Deploying alongside the rest of `frontend-web`

The Store's routes (`/store`, `/register`, `/login`, `/account/downloads`, `/admin/*`, and their `/api/*` counterparts) are dynamic — they read the database and the session cookie on every request — so `frontend-web` as a whole needs to run as a **Node server** (`npm run build && npm run start`), not as a static export. If you were previously deploying `frontend-web` as static HTML, switching it to add the Store means switching your hosting to a Node-capable target as well.

The SQLite database file and the `storage/products/` directory (protected downloads) must live on **persistent disk** — they will not survive a redeploy on platforms with an ephemeral filesystem (e.g. most serverless/edge hosts). A traditional VPS, or a host with a persistent volume, is the simplest fit.

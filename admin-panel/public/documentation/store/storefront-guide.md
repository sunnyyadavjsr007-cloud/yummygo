# Storefront Guide — Store

The buyer-facing side of the Store: browsing, buying, verifying an existing CodeCanyon purchase, and downloading.

## Browsing

**`/store`** lists every active product — name, a short plain-text excerpt of the description, price, and an image if the admin uploaded one (otherwise a lettered placeholder).

![Store listing](../images/store/store-listing.png)

Each product links to its own page at `/store/<slug>`, which shows the full description (rendered as sanitized HTML) and the purchase options.

## Buying requires an account

A visitor who isn't logged in sees **Create account** / **Log in** instead of the buy buttons:

![Product page, logged out](../images/store/product-detail-logged-out.png)

Once logged in, the same page shows both payment options:

![Product page, logged in](../images/store/product-detail-logged-in.png)

> [!NOTE]
> This is deliberate: every purchase is tied to a real account from the moment checkout starts, rather than collecting an email mid-checkout and creating an account after the fact. Both **Register** and **Log in** preserve where the visitor was headed (`?next=/store/<slug>`), so completing either one lands them straight back on the product they were buying.

![Register](../images/store/register.png)
![Log in](../images/store/login.png)

## Buying

Two independent checkout paths, either of which can be enabled without the other:

- **Buy with card (Stripe)** — redirects to a Stripe-hosted checkout page. On success, Stripe redirects back to a success route that verifies the payment server-side and records the purchase against the logged-in account.
- **Pay with Cashfree (Cards / UPI / Netbanking)** — asks for a phone number (required by Cashfree; the email is taken from the logged-in account) and redirects to a Cashfree-hosted payment link. Same server-side verification on return.

If a gateway isn't configured (no API keys in `.env`), its button shows a plain-language error instead of a broken checkout attempt — useful for confirming which payment options are live before going public.

Both paths are wired for **webhooks** as a defensive backup (`/api/checkout/stripe/webhook`, `/api/checkout/cashfree/webhook`) in case a buyer's browser never makes it back to the success redirect — same idempotent purchase-recording logic either way, so a purchase is never double-recorded.

## Purchase-code verification

For someone who already bought the product on CodeCanyon (or wherever it's listed) and just needs Store access — **`/verify-purchase`**:

![Verify purchase](../images/store/verify-purchase.png)

Submitting a code:

1. Calls the external verification endpoint (`PURCHASE_VERIFY_URL` in `.env`).
2. On success, finds or creates an account for the buyer's email, records the purchase, and — if the account is brand new — emails login credentials.
3. Logs the buyer in immediately and sends them to **My Downloads**.

> [!IMPORTANT]
> This talks to a **license server you control separately**, not anything inside this repo. Point `PURCHASE_VERIFY_URL` at your real verification API; the expected contract is documented directly in [`src/lib/verifyPurchaseCode.ts`](../../frontend-web/src/lib/verifyPurchaseCode.ts) — a POST with `{ purchase_code, item_slug }`, expecting back `{ valid: true, buyer_email, item_name }` on success. If that endpoint isn't reachable or returns something unexpected, the form fails with a specific, readable error rather than a generic crash.

## Downloads

**`/account/downloads`** — every purchase on the logged-in account, each with a **Download** button:

![My downloads](../images/store/account-downloads.png)

Downloading hits `GET /api/downloads/[purchaseId]`, which:

- Rejects the request outright (401) if nobody's logged in.
- Rejects it (404 — not "403", so it doesn't confirm the purchase even exists) if the logged-in account doesn't own that specific purchase.
- Otherwise streams the file straight from `storage/products/` with a `Content-Disposition: attachment` header, so it downloads as the product's real filename regardless of what it's stored as on disk.

There is no public URL to any product file — this endpoint is the only way to reach one.

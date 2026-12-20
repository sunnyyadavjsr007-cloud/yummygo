# Admin Guide — Store

The Store has its own admin area, entirely separate from the Laravel Admin Panel — different login, different database. Sign in at **`/admin/login`** with the account created by the [seed script](./installation.md#3-set-up-the-database) (or any account you've since promoted to the `ADMIN` role directly in the database).

![Store admin sign in](../images/store/admin-login.png)

> [!NOTE]
> This form accepts any registered email/password — it isn't itself role-restricted. If a `CUSTOMER` account signs in here, they're logged out immediately and shown "This account doesn't have admin access," rather than being let into the products screen.

## Products

After signing in you land on **`/admin/products`** — the only screen in the Store admin area, and everything you need for a single product lives here.

![Product management](../images/store/admin-products.png)

### Add a product

Fill in the **Add a product** form:

- **Name** and **Slug** — the slug becomes the product's public URL, `/store/<slug>`. Must be unique.
- **Description** — plain text or HTML. Basic formatting tags (`p`, `strong`, `em`, `ul`/`ol`/`li`, `a`, headings, `blockquote`, `code`) are kept; anything else — including `<script>` — is stripped before it's ever rendered, so pasting HTML from elsewhere is safe.
- **Price (USD)** — entered in dollars; stored internally as cents.
- **File** — the protected deliverable a buyer downloads after purchase (e.g. a `.zip`). Required.
- **Image / banner** *(optional)* — shown on the store listing and product page. PNG, JPEG, WebP, or GIF only.

Click **Add product**. The list below refreshes immediately.

### Manage an existing product

Each row in the table lets you:

- **Add image / Replace** — upload or swap the product's public banner without touching anything else.
- **Replace file** — swap the protected deliverable. The old file is deleted from disk once the new one is stored.
- **Deactivate / Activate** — an inactive product disappears from `/store` and returns a 404 on its own product page, without deleting any purchase history.
- **Delete** — permanently removes the product **and its file**. Blocked with a clear error if the product has any purchases, to avoid orphaning a buyer's purchase record — deactivate instead in that case.

> [!TIP]
> There's no separate "edit" screen — renaming, re-pricing, or rewriting the description all happen through the same replace-in-place actions on this one page.

## Where uploaded files actually go

- The **protected deliverable** (the "File" field) is written to `storage/products/` on the server — **outside** the public web root. It's never reachable by a direct URL; the only way to it is `GET /api/downloads/[purchaseId]`, which checks that the logged-in session owns that exact purchase before streaming the bytes. See [Storefront Guide → Downloads](./storefront-guide.md#downloads) for the buyer side of this.
- The **image/banner** is written to `public/products/` — this one *is* public, by design, since it's marketing content meant to be visible on the store page.

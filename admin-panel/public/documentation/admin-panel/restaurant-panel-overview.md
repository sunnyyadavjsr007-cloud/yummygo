# Restaurant Panel Overview

Every store/restaurant owner gets their own login to a dedicated **Restaurant Panel** (labeled "**{Your App Name}** — Store Panel" in the sidebar — it reads the same **App Name** set in **Admin Panel → Settings → Branding**, not a fixed brand) at `/restaurant/dashboard`, separate from the Admin Panel. This is where a store owner runs their day-to-day business: orders, menu, POS, staff, and settings — scoped only to their own store(s).

Log in at the same Admin Panel login page with a `restaurant_owner` or `restaurant_staff` account; the app redirects you into `/restaurant/...` automatically based on your role.

> [!NOTE]
> There's also a dedicated **[Store App (Flutter)](../mobile-apps/store-app/introduction.md)** — the mobile version of this same panel, for owners who'd rather manage their store from a phone.

## Main Menu

### Dashboard

Today's snapshot for the active store: delivered revenue, total orders (active vs. delivered), unique customers, average rating, average delivery time, and pending payouts — plus a 14-day revenue/orders chart and a live orders feed. Use **Orders** and **Menu** shortcuts at the top-right to jump straight into either.

![Restaurant Dashboard](../images/restaurant/dashboard.png)

### Orders

The store's own order queue. Accept or reject incoming orders, update status as they're prepared, assign a driver, and export order data. A badge on the sidebar shows how many orders are pending.

![Restaurant Orders](../images/restaurant/orders.png)

### POS

Take walk-in/in-store orders directly from the panel (Point of Sale), recorded the same way as app orders so they show up in the same revenue and order history.

![Restaurant POS](../images/restaurant/pos.png)

### Menu Items

Manage the store's own dishes/products: pricing, availability, and ordering options. Add items one at a time, **Bulk Upload** via spreadsheet, or import from the **Global Menu Items** library the Admin Panel maintains (see [Admin Panel Overview → Food Catalog](./overview.md#food-catalog)) instead of typing everything from scratch. Filter by category, availability, or source.

![Restaurant Menu Items](../images/restaurant/menu.png)

### Categories

Organize menu items into categories specific to this store. Drag to reorder how categories appear in the customer-facing menu.

![Restaurant Categories](../images/restaurant/categories.png)

## Management

### My Stores

If an owner runs more than one store, this lists all of them and lets you switch which store you're currently managing — everything else in the panel (orders, menu, dashboard) scopes to whichever store is active.

![My Stores](../images/restaurant/my-stores.png)

### Printers

Pair a Bluetooth receipt/kitchen printer, discover nearby printers, and send a test print. Once configured, the panel can print KOTs (kitchen order tickets) and invoices directly.

![Printers](../images/restaurant/printers.png)

## Insights

### Analytics & Reports

Deeper performance data than the dashboard: revenue trends, best-selling items, and — like the Admin Panel's Branch Reports — a peak-order-hour breakdown computed live from the store's own order history.

![Analytics and Reports](../images/restaurant/analytics-reports.png)

## Settings

### Wallet

The store's running wallet balance and transaction history — earnings from delivered orders land here before payout.

![Restaurant Wallet](../images/restaurant/wallet.png)

### General Settings

Store profile details: name, address, contact information, and delivery configuration. This is also where you can take the store **Online**/**Offline** for orders (the same toggle available from the top bar).

![General Settings](../images/restaurant/general-settings.png)

### Timing Settings

Set opening/closing hours per day of the week. **Copy Timings** duplicates one day's hours to others, **Apply Weekday Timings** sets Mon–Fri in one action, and **Reset** clears the schedule.

![Timing Settings](../images/restaurant/timing-settings.png)

## Team

### Staff Management

Add staff accounts (`restaurant_staff` role) who can help run the store without owner-level access — staff can be granted specific permissions (view/manage orders, manage menu, view reports) rather than full control.

![Staff Management](../images/restaurant/staff-management.png)

## Support

### Help & Support

Raise a support ticket to the platform admin and track replies, the same ticketing system that feeds into the Admin Panel's [Support Tickets](./overview.md#support-tickets).

![Help and Support](../images/restaurant/help-support.png)

### FAQs

A built-in list of common "how do I…" questions for running the store panel (updating the menu, processing orders, creating promo codes, reading analytics, going offline, handling complaints, updating the store profile).

![FAQs](../images/restaurant/faqs.png)

## Products and categories

Stores keep their own categories (with sub-categories, filed under an admin category and, for restaurants, a cuisine) and add products with the same step-by-step wizard the Admin Panel uses. See [Store Catalog](./store-catalog.md).

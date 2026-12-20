# Admin Panel Overview

A complete walkthrough of every section in the Admin Panel sidebar, in the same order they appear on screen: **Main**, **Operations**, **Partners & Stores**, **Delivery & Fleet**, **Catalog**, **Marketing & Content**, **Finance**, **AI & Automation**, and **System**.

## Main

### Dashboard

The Dashboard is the landing page after login. It shows business insights (sales, earnings, and order graphs) and top-performer lists (Top Rated Sellers, Top Selling Products, Top Categories).

![Dashboard Overview](../images/admin/dashboard.png)

## Operations

### Orders

View every order placed across all services (food, grocery, parcel, etc.), open an order for full details, and generate its invoice. A red badge on the sidebar shows how many orders are currently **pending** or **confirmed**.

![Orders List](../images/admin/orders.png)

**Order queue.** Orders are shown as a queue: each row has a four-step progress line (placed, accepted, on the way, delivered), its age (red with "late" when it has waited too long) and a dot showing whether the store is open. Tick several orders and use **Bulk Update** to move them to their next step together; orders that cannot make the move are left unchanged and listed afterwards. Open an order for its steps, items, customer, store, driver, payments and finance breakdown. See [What's new](../whats-new.md).

![Order queue](../images/new/admin-orders-queue.png)

### POS Dashboard

Tracks in-store Point-of-Sale orders taken directly at a store (as opposed to orders placed through the customer app). Filter by **Service** or **Store** to see today's POS revenue, cash vs. online split, recent POS orders, and the top-performing POS stores.

![POS Dashboard](../images/admin/pos-dashboard.png)

### Dining Bookings

Manages table/dining reservation requests for restaurants that accept bookings. Pending bookings show a badge count in the sidebar.

![Dining Bookings](../images/admin/dining-bookings.png)

### Support Tickets

All customer, driver, and restaurant support tickets land here. Open tickets are counted with a red badge. Open a ticket to reply and change its status.

![Support Tickets](../images/admin/support-tickets.png)

### Ratings & Reviews

Browse ratings and reviews left by customers for stores, products, and deliveries.

![Ratings and Reviews](../images/admin/ratings-reviews.png)

## Partners & Stores

### Stores

Every store/restaurant on the platform, regardless of service type. Open a store to view its details, menu, and status.

![Stores List](../images/admin/stores.png)

### Store Approvals

New store registrations and store-location change requests wait here for admin review before they go live. Pending approvals show a badge count.

![Store Approvals](../images/admin/store-approvals.png)

### Partner Applications

Inbound applications from people who want to become a store partner or driver partner through the public partner-signup flow. Review and approve/reject from this list.

![Partner Applications](../images/admin/partner-applications.png)

### User Management

A grouped submenu for every user type on the platform:

- **Customers** — all registered customers.
- **Vendors** — store/restaurant owner accounts.
- **Drivers** — delivery partner accounts.
- **All Users** — a combined view across every role, including internal admin/staff accounts.

![Customers](../images/admin/user-mgmt-customers.png)
![Vendors](../images/admin/user-mgmt-vendors.png)
![Drivers](../images/admin/user-mgmt-drivers.png)
![All Users](../images/admin/user-mgmt-all-users.png)

### Branch Management

Hyperdash supports **franchise branches** — regional operators who run their own slice of the platform (their own stores, drivers, and territory) through a separate Branch Panel (`/branch-panel/dashboard`), while the Super Admin retains oversight here:

- **All Branches** — list every branch, its owner, commission split, and status; **Create Branch** to onboard a new one.
- **Branch Users** — the owner/manager/staff accounts attached to each branch.
- **Branch Wallets** — each branch's running wallet balance.
- **Branch Settlements** — generate and approve periodic settlements between the platform and a branch.
- **Branch Payouts** — mark branch payouts as paid once transferred.
- **Territory Management** — assign delivery zones to a specific branch so its orders/drivers stay scoped to that territory.
- **Audit Logs** — a history of branch-related administrative actions.

![All Branches](../images/admin/branch-mgmt-all-branches.png)
![Branch Users](../images/admin/branch-mgmt-users.png)
![Branch Wallets](../images/admin/branch-mgmt-wallets.png)
![Branch Settlements](../images/admin/branch-mgmt-settlements.png)
![Branch Payouts](../images/admin/branch-mgmt-payouts.png)
![Branch Reports](../images/admin/branch-mgmt-reports.png)
![Branch Territory Management](../images/admin/branch-mgmt-territories.png)
![Branch Audit Logs](../images/admin/branch-mgmt-audit-logs.png)

> [!NOTE]
> Selecting a branch on **Branch Reports** computes analytics (peak order hour, average delivery time) live from the orders table — on a fresh install with no orders yet, these simply read as zero/empty.

### Delivery Areas

Define the geographic delivery zones your platform (or a specific branch) operates in — draw or select the coverage area on the map and save it.

![Delivery Areas](../images/admin/delivery-areas.png)

### Offline Reasons

The list of reasons a driver can select when they go offline in the Delivery App (e.g. "On a break", "Vehicle issue"). Add, edit, or remove reasons here.

![Offline Reasons](../images/admin/offline-reasons.png)

### Cancellation Limits

Set how many orders a customer or store can cancel before the platform flags or restricts them, helping control cancellation abuse.

![Cancellation Limits](../images/admin/cancellation-limits.png)

## Delivery & Fleet

### Fleet Dashboard

A live operational view of your delivery fleet — online/offline drivers, active deliveries, and fleet-wide performance at a glance.

![Fleet Dashboard](../images/admin/fleet-dashboard.png)

### Driver Gigs

Manage scheduled driver "gigs" or shifts — fixed time slots drivers can commit to for guaranteed availability during peak hours.

![Driver Gigs](../images/admin/driver-gigs.png)

### Cash Collections

COD (cash on delivery) cash collected by drivers, waiting to be reconciled and deposited. See [Prerequisites & driver cash management](../mobile-apps/delivery-app/prerequisites.md) for how this flows from the Delivery App.

![Cash Collections](../images/admin/cash-collections.png)

### Driver Assignment

Configure how orders are auto-assigned to available drivers (assignment radius, timeout before reassigning, etc.).

![Driver Assignment Settings](../images/admin/driver-assignment.png)

## Catalog

### Services

**Services** are the top-level business lines your platform offers — Food Delivery, Grocery, Fashion, Parcel Delivery, Electronics, Beauty, Kids, and so on. Each service has a **slug** (used in APIs and URLs), a **header label**, a **sort order** controlling where it appears in the app's service switcher, a **Visible/Hidden** toggle for the header, and an **Active/Inactive** status. Add a new service, or edit/delete an existing one, from this screen.

![Services](../images/admin/services.png)

> [!TIP]
> Everything else in this **Catalog** section, and the whole **Home Section Management** system below, operates *per service* — categories, brands, and homepage sections are all scoped to a `service_type` (e.g. `food`, `grocery`, `parcel`).

### Food Catalog

A submenu for the shared "food-style" catalog (used by Food Delivery and similar menu-based services):

- **Cuisines** — the cuisine tags stores can pick from (e.g. Italian, Chinese).
- **Global Categories** — shared menu categories available to every store on that service.
- **Global Menu Items** — a master library of menu items stores can import from instead of creating everything from scratch.

![Cuisines](../images/admin/food-catalog-cuisines.png)
![Global Menu Categories](../images/admin/food-catalog-global-categories.png)
![Global Menu Items](../images/admin/food-catalog-global-menu-items.png)

### Grocery Catalog

A submenu for the shared "grocery-style" catalog (used by Grocery and similar product-based services):

- **Products** — every product from every seller; if a category has **Product Verification** enabled, new products appear here as "Pending Verification" until approved.
- **Hyperdash Brands** — brand records products can be tagged with, either globally or scoped to specific categories.
- **Hyperdash Approvals** — the queue of pending product approvals waiting on admin review.

![Products List](../images/admin/grocery-catalog-products.png)
![Brands](../images/admin/grocery-catalog-brands.png)
![Grocery Approvals](../images/admin/grocery-catalog-approvals.png)

## Marketing & Content

### Banners

Promotional banner images shown on the storefront home screen or specific sections. Add a banner with an image, an optional link/action, and a position.

![Banners](../images/admin/banners.png)

### Promotion Engine

A full discount/coupon rules engine, separate from the simpler flat Promos of earlier versions:

- **All Promotions** — every promotion campaign, filterable by All / Active / Draft / Paused.
- **Create Promotion** — build a new campaign (percentage/flat discount, usage limits, validity window, ownership by platform or a specific store).
- **Promotion Analytics** — orders generated and discount value given per campaign.
- **Coupon Library** — user-facing coupon codes generated from promotions.
- **Promotion Logs** — an audit trail of promotion activity.
- **Home Promos** — promo tiles used specifically inside the **Promo Picks** home section (see Home Section Management below).

![Promotion Engine](../images/admin/promotion-engine-all.png)
![Promotion Analytics](../images/admin/promotion-engine-analytics.png)
![Coupon Library](../images/admin/promotion-engine-coupons.png)
![Promotion Logs](../images/admin/promotion-engine-logs.png)
![Home Promos](../images/admin/home-promos.png)

### Home Section Management

This is where you build the actual **home screen layout** that customers see in the storefront and apps — a completely different, more powerful system than the old flat "Featured Sections" list, and it works **independently for every service**.

1. Navigate to **Home Sections** in the sidebar.
2. Across the top, pick which service's homepage you're editing: **Food Delivery Home**, **Grocery Home**, **Fashion Home**, **Parcel Delivery Home**, **Electronics Home**, **Beauty Home**, **Kids Home** — plus a separate **Promo Index** tab. Each tab is a completely independent homepage layout.
3. The **Homepage Order** list shows every section currently on that service's home screen, top to bottom exactly as customers see it. Each row shows:
   - Its position number and **drag handle** (⠿) to reorder.
   - **Built-in** (a section type the platform ships, like *Explore Categories* or *Stores Near You*) vs. a **Curated/dynamic** section you created yourself.
   - **Live** / hidden status.
   - **Edit** and **Hide** actions.
4. Click **Save Section Order** after dragging to persist the new order.

![Home Sections — Food Delivery](../images/admin/home-sections-food.png)
![Home Sections — Parcel Delivery](../images/admin/home-sections-parcel.png)

**Editing a built-in section** — click **Edit** on a built-in row (e.g. *Explore Categories*, *Promo Picks*, *Stores Near You*, *Shop By Subcategory*) to configure its content: which categories/subcategories to feature, background color and opacity, an optional background image, and a hero media banner.

**Adding a custom section** — click **+ Add Home Section** to create a brand-new curated section for the current service. You can configure:

- **Section type** (e.g. a restaurant/store grid) and **data source** — `auto` (platform picks content automatically) or manually curated.
- **Content target & scope** — e.g. `featured` stores only, or a manual list of specific **Restaurant IDs**.
- Manual content pools: **Banner IDs**, **Cuisine IDs**, **Global Category IDs**, **Menu Item IDs**, **Brand IDs**, **Promotion IDs**, and **Home Promo IDs** — pick exactly which records should populate the section.
- A **Popular only** filter, a result **limit**, and the same background color/opacity/image/hero-media styling options as built-in sections.
- **Display order** and **Active** status.

> [!TIP]
> Because every field above is scoped to one `service_type` at a time, remember to switch to the correct service tab **before** clicking Add Home Section — a section created while on the Grocery Home tab will only ever appear on the grocery homepage.

### Homepage Content

Separate from Home Sections, this controls broader storefront homepage content blocks (hero text, top-level promotional copy) shared across the web storefront.

![Homepage Content](../images/admin/homepage-content.png)

### Campaigns

Create and track marketing campaigns (e.g. seasonal pushes) that can tie together banners, promotions, and notifications under one named initiative.

![Campaigns](../images/admin/campaigns.png)

### Push Notifications

Compose and send push notifications to customers, drivers, or restaurants via Firebase Cloud Messaging, and see a log of what's been sent.

![Push Notifications](../images/admin/push-notifications.png)

### Celebration Types

Manage special-occasion types (e.g. Birthday, Anniversary) that customers can attach to an order for celebration-themed delivery experiences.

![Celebration Types](../images/admin/celebration-types.png)

### FAQ

Manage the FAQs shown on the customer web FAQ page and the Help & Support screen of the customer, driver, and restaurant apps. FAQs are served live through the `/api/faqs` endpoint, so anything you publish here appears immediately without an app update.

1. Navigate to **FAQ** in the sidebar.
2. Click **Add FAQ**, fill in the **Question** and **Answer**.
3. Optionally set a **Category** (Ordering, Payments, Delivery, Account, Refunds & Cancellations) and a **Display Order**.
4. Set **Status** to Active to publish it, or Inactive to hide it while keeping it in the admin list.

From the FAQ list you can search existing questions, toggle Active/Inactive with one click, edit, or delete an entry.

![FAQ Management](../images/admin/faq.png)

## Finance

### Payouts

Process outstanding payouts owed to stores/sellers for delivered orders. **Payout History** keeps a record of everything already paid.

![Payouts](../images/admin/finance-payouts.png)
![Payout History](../images/admin/finance-payout-history.png)

### Commissions

View the platform's commission earnings across all orders and services.

![Commissions](../images/admin/finance-commissions.png)

### Wallets

Look up any user's (customer, driver, or store) wallet balance and transaction history.

![Wallets](../images/admin/finance-wallets.png)

### Gift Cards

Issue and manage gift cards that customers can redeem as wallet credit or at checkout.

![Gift Cards](../images/admin/finance-gift-cards.png)

### Refunds

Review and process refund requests raised against orders.

![Refunds](../images/admin/finance-refunds.png)

### Refund Policies

Define the rules that determine when an order is eligible for a refund and how much is refunded.

![Refund Policies](../images/admin/finance-refund-policies.png)

### Delivery Charges

Configure how delivery fees are calculated (flat rate, distance-based, per service, etc.).

![Delivery Charges](../images/admin/finance-delivery-charges.png)

### Taxes & Charges

- **Normal Tax** — click **Create Tax**, enter a title and percentage.
- **Group Tax** — click **Create Group Tax**, enter a title, and select multiple sub-taxes to combine into one group tax.

![Tax Rates](../images/admin/finance-taxes.png)

### Payments (Settings)

Configure which payment gateways are enabled (Stripe, Razorpay, COD, wallet, etc.) and their API credentials.

![Payment Settings](../images/admin/finance-payment-settings.png)

### Payout Gateway

Configure the gateway used to actually transfer payout funds to sellers/drivers (e.g. bank transfer provider credentials).

![Payout Gateway](../images/admin/finance-payout-gateway.png)

### Reports

Generate financial and operational reports across orders, revenue, and commissions.

![Reports](../images/admin/finance-reports.png)

## AI & Automation

### AI Assistant

- **Assistant Settings** — configure the AI assistant used across the customer/driver apps (model, voice, behavior).
- **Error Logs** — a log of assistant errors/failures for debugging.

![AI Assistant Settings](../images/admin/ai-assistant-settings.png)
![AI Assistant Error Logs](../images/admin/ai-assistant-error-logs.png)

## System

### Settings

A grouped submenu of platform-wide configuration:

- **General Settings** — app name, timezone, currency, and core platform behavior.
- **Branding** — app name, logo/icon/favicon, header branding type, primary/secondary colors, and per-app (Store/Driver) color overrides. See [App Color](../mobile-apps/customer-app/custom-changes/app-color.md).
- **Homepage Content**, **Payments**, **Payout Gateway**, **Driver Assignment** — covered above.
- **Parcel Delivery** — parcel-service-specific settings (vehicle types, pricing rules).
- **Communication** — email/SMTP, OTP provider, and Social Login configuration (including the Google Web Client ID — see [Google Web Client ID](../mobile-apps/customer-app/custom-changes/firebase-client-id.md)).
- **Notification Settings** — push notification and Firebase diagnostics.
- **Map Settings** — Google Maps API key and default storefront location. See [Android Maps API Key](../mobile-apps/customer-app/custom-changes/android-maps-key.md).
- **Storage Settings** — where uploaded media is stored (local disk, S3, etc.).
- **Privacy & Legal** — manage the platform's Terms of Service, Privacy Policy, Refund Policy, Data Policy, and Account Deletion Policy as separate documents, each independently publishable.
- **Cron Jobs** — scheduled task configuration/status.
- **Language Setting** — manage translations for the admin UI and storefront.

![General Settings](../images/admin/system-general-settings.png)
![Branding](../images/admin/system-branding.png)
![Parcel Delivery Settings](../images/admin/system-parcel-delivery.png)
![Communication Settings](../images/admin/system-communication.png)
![Notification Settings](../images/admin/system-notifications.png)
![Map Settings](../images/admin/system-map-settings.png)
![Storage Settings](../images/admin/system-storage.png)
![Privacy & Legal](../images/admin/system-privacy-legal.png)
![Cron Jobs](../images/admin/system-cron-jobs.png)
![Language Setting](../images/admin/system-language.png)

### System Updates

Keep your Admin Panel up to date and track what's been installed.

1. Navigate to **System Updates** in the sidebar.
2. The **Current Version** card shows the version currently installed.
3. Under **Upload Update Package**, enter the **New Version** number and optional **Release Notes**, then choose the **.zip** update package provided by Hyperdash.
4. Click **Upload & Apply Update**. If the package contains database migrations (under `database/migrations/`), they're installed and run automatically — no manual `artisan migrate` needed.
5. The **Update History** table logs every update you've applied: version, notes, package filename, how many migrations ran, and whether it succeeded.

Only upload update packages from a source you trust — like any software update, they can change your database and application behavior.

![System Updates](../images/admin/system-updates.png)

## Related Panels

The Admin Panel is the platform-wide control tower. Two other, more focused panels exist for day-to-day operators, sharing the same login page but redirecting by role:

- **Branch Panel** (`/branch-panel/dashboard`, role: `branch_owner`/`branch_manager`/`branch_staff`) — used by franchise branch owners/managers to run their own territory (orders, drivers, restaurants, wallet, settlements).
- **[Ride & Parcel and Service panels](./ride-and-service-panels.md)** — switch to them from the panel name in the top bar; rides, rentals, parcels, driver vehicles and driver earnings, and home and professional services.
- **[Restaurant Panel Overview](./restaurant-panel-overview.md)** — used by store/restaurant owners to run their own store (orders, menu, POS, staff).

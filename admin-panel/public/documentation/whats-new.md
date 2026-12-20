# What's new in version 1.3.0

Released **30 November 2026**. This release redesigns the Admin Panel and Store Panel, adds the Ride & Parcel and Service panels, a complete driver-vehicle system, a new partner registration form, and replaces the Customer Web with a fast static React storefront.

## A calmer, brand-driven Admin and Store Panel

Every page now uses one quiet design: neutral surfaces, hairline borders, small shadows and **one accent colour — the one you set in Settings → Branding**. Buttons, the active menu item, charts and badges all follow it. A full **dark theme** is built in (the moon button in the top bar).

![Admin dashboard](images/new/admin-dashboard-dark.png)

- Prices everywhere follow the **currency symbol and decimal places** you set in Settings → Payment, in the panels, reports, notifications and the mobile apps.
- Every page works on a phone: tables scroll inside their card, toolbars wrap, order details stack.

## Order queue and bulk update

The **Orders** page is now a queue. Each order shows a four-step progress line (placed, accepted, on the way, delivered), how long it has been waiting, and turns red with "late" when it waits too long. A dot shows whether the store is open.

![Order queue](images/new/admin-orders-queue.png)

Tick several orders and choose **Bulk Update** to move them to their next step together. The dialog offers every move at least one selected order can make and tells you how many it applies to; orders that cannot make the move are left alone and listed afterwards.

![Bulk update](images/new/admin-order-bulk-update.png)

The **order details** page lists every step of the order, the items, the customer and the finance breakdown, and reads well on a phone.

![Order details](images/new/admin-order-details.png)

## Ride & Parcel and Service panels

Choose a panel in the top bar: **Main Admin**, **Ride & Parcel** or **Service Booking**. Each has its own menu and dashboard, built from the same blocks as the main admin. See [Ride & Parcel and Service Panels](admin-panel/ride-and-service-panels.md).

![Ride and Parcel dashboard](images/new/ride-dashboard.png)

## Driver vehicles with documents and eligibility

Drivers register one vehicle. You decide, per vehicle class, which documents are needed, whether deliveries, ride tiers or parcel types are allowed, and parcel weight limits. Expired documents suspend the vehicle automatically. See [Ride & Parcel and Service Panels](admin-panel/ride-and-service-panels.md#driver-vehicles).

## Store categories and the product wizard

Stores now create their **own categories and sub-categories**, filed under an admin category and (for restaurants) a cuisine. Products are added with the same step-by-step wizard the admin uses, shaped for food or quick commerce. See [Store Catalog](admin-panel/store-catalog.md).

![Store products](images/new/store-products.png)

## Partner registration

A new **Become a partner** page lets stores and drivers apply on the web. Drivers choose Food & Quick Delivery or Cab & Parcel first, and the form asks only what that choice needs. See [Partner Registration and Live Demo](admin-panel/partner-registration-and-demo.md).

![Partner registration](images/new/partner-register-choose.png)

## Live demo sign-in (optional)

For a public preview site you can show **view-only demo logins** on the sign-in page. Visitors click once and explore the whole panel; nothing can be changed. It is **off in a normal installation**.

## Customer Web is now static

The storefront is a React app you build once and upload as static files. No PHP, no database. See [Customer Web](customer-web/introduction.md) and [Deploying Customer Web](customer-web/deployment.md).

## Fixes

- The demo notice no longer disappears after four seconds, and notes inside dialogs stay put.
- Several pages that could error (error-log viewer, cron page, store Contact page) now open, and links to screens that never existed were removed.
- Order status changes saved by "Bulk Update" can no longer be reported as failed because a push notification could not be sent.

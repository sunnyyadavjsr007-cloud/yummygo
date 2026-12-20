# Flash Sale, Categories & Demo Catalog

## Flash Sale (countdown) section
1. Admin Panel -> **Home Sections** -> **Add section**.
2. Pick the service (grocery, fashion, electronics, kids, pharmacy ...) and the type **Flash Sale (countdown timer)**.
3. Choose the products: **Manual selection** (pick products) or filter by **category / sub-category**; leave both empty and the automatic popular list is used.
4. Set **Starts at** / **Ends at**. The customer app shows a live HH:MM:SS countdown to *Ends at*, and the section disappears by itself when the time is over.
5. Optional: *Badge text* (default FLASH SALE) and *Background colour* (the accent colour of the panel).
6. Rearrange it with the section order like any other block. A sale only shows on the service it was created for.

The countdown follows the server clock, so a wrong clock on the phone does not shift the timer.

## Category -> sub-category
Every service has a global category tree (Admin Panel -> **Categories**). Products belong to a store category that is linked to a global category and sub-category; the customer app builds its sub-category rail, price-range slider, rating and sort filters from that link.
Sellers create sub-categories from the same screen as categories.

## Pharmacy and prescriptions
* Mark a seller as a verified pharmacy (`php artisan pharmacy:approve <restaurant_id>`) and give the owner the **pharmacist** role.
* Mark medicines that need a prescription with **Rx required** on the product form.
* Customers upload a prescription (or list medicines), choose *all nearby pharmacies* or one, compare quotes, accept and pay online or by cash on delivery. The driver takes a handover photo for Rx orders.
* Settings (radius, quote window, photo proof ...) live under Settings -> Pharmacy.

## Demo catalog (optional)
`scripts/catalog/` contains a generator and an idempotent seeder that fill electronics, fashion, kids and pharmacy with stores, products, banners and home sections (`seed_catalog.php`, rollback with `SEED_ROLLBACK=1`), plus `remap_legacy.php` and `link_food_categories.php` which give existing grocery, fashion and food data a category -> sub-category structure.

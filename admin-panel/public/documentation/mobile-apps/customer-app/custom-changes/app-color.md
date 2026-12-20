# App Color (Theme)

The Customer App's primary/secondary brand colors are **not hardcoded in Flutter** — they're set once in the Admin Panel and fetched by every app at runtime.

## Set the Colors

Go to **Admin Panel → Settings → Branding → Branding Settings** and pick your **Primary Color** and **Secondary Color**. The Driver and Restaurant/Store apps have their own optional overrides (**Driver App Colors** / **Store App Colors**) further down the same page — leave them blank to fall back to the main Primary/Secondary Color.

![Primary and Secondary Color pickers in Admin Panel Branding settings](../../../images/custom-changes/admin-branding-colors.png)

## How the App Uses It

The color values are served from `/api/app/branding` as `primary_color` / `secondary_color` hex strings, parsed by `AppBranding`, and turned into a `BrandPalette` that the whole app's theme reads from:

```dart
// lib/theme/brand_palette.dart
BrandPalette.fromBranding(branding) // reads branding.primaryColorHex / secondaryColorHex
```

If the Admin Panel hasn't returned a value yet (e.g. no network on first launch), the app falls back to a built-in default (`#FF6E00` primary / `#111827` secondary) — this is only a fallback, not the value you should edit for branding.

> [!NOTE]
> There is no rebuild required to change the color — since it's fetched at runtime, updating it in the Admin Panel changes the app's look for all users the next time they open the app or refresh branding data.

## Verification

1. Save a new **Primary Color** / **Secondary Color** in **Admin Panel → Settings → Branding**.
2. Fully close and reopen the Customer App (or pull-to-refresh on a screen that reloads branding).
3. Confirm buttons, active tabs, and accent elements reflect the new color.

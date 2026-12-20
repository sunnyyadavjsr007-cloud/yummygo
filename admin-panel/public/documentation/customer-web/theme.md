# Theming — Customer Web (React)

The storefront does not hard-code your brand. It reads it from the Admin Panel, so a change in **Settings → Branding** shows up on the web without rebuilding.

## What comes from the Admin Panel

| You change | Where | Shows up in the storefront as |
| --- | --- | --- |
| App name and logo | Settings → Branding | Header, page titles, install prompt |
| Primary / secondary colour | Settings → Branding | Buttons, links, highlights |
| Currency symbol and decimals | Settings → Payment | Every price, cart total and coupon |
| Home sections and banners | Home Sections / Home Layouts | The order and content of every home screen |
| Languages | Settings → Language | The language menu and translated text |

Colours and text are fetched when the app opens and cached, so shoppers see your latest branding within a minute or two of saving it.

## What is in the project (change it, then rebuild)

| To change | File |
| --- | --- |
| Install icons and the splash look | `public/icons/` (192, 512, maskable 512 and Apple touch icon, PNG) |
| Favicon | `public/favicon.svg` |
| Install name, short name, shortcuts and theme colour | `vite.config.ts` (the `manifest` block) |
| Fonts | `public/fonts/` and `src/index.css` |
| Loading animation | `public/animations/delivery-boy-loading.json` |
| Page layouts and components | `src/pages/` and `src/components/` |

After any change in the project, run `npm run build` and upload `dist/` again.

## Brand checklist

1. Replace the icons in `public/icons/` with your own (keep the file names and sizes).
2. Set `name`, `short_name` and `theme_color` in `vite.config.ts` to your brand.
3. Save your colours in Settings → Branding.
4. Build, upload, then reopen the site and reinstall the app once to refresh the icon on your phone.

# Login & OTP Screen

The Customer, Store, and Delivery apps all share the same login and OTP verification screen design — a full-bleed hero image, a phone-number field with a country badge, a 3-D pressable "Continue" button, and box-style OTP entry. Only the branding assets and a few app-specific elements (email/password login, partner registration) differ between apps.

## Hero Background & Logo

The hero section at the top of the login screen (`_HeroBackground`, in `lib/screens/auth/login_screen.dart`) and the OTP screen's header logo (`lib/screens/auth/otp_verification_screen.dart`) both read from two static image files:

```
assets/images/background.png
assets/images/logo.png
```

> [!IMPORTANT]
> These files are **not included** in any of the three apps by default — `assets/images/` is already declared in `pubspec.yaml`, so you only need to drop the files in place, no config changes required.

Recommended specs:

| File | Recommended size | Notes |
| --- | --- | --- |
| `background.png` | ~1080×950 px (portrait, tall) | Rendered with `BoxFit.cover`, cropped to a 398–474 px tall hero panel depending on screen height. Keep the focal art centered/top since the bottom edge gets cropped on shorter screens. |
| `logo.png` | ~640×320 px, transparent background | Rendered with `BoxFit.contain` at ~190×96–216×110 px, overlaid near the top of the hero background. |

Place matching (or app-specific) copies of both files in each app you customize:

- `customer/assets/images/background.png`, `customer/assets/images/logo.png`
- `driver/assets/images/background.png`, `driver/assets/images/logo.png`
- `restaurant/assets/images/background.png`, `restaurant/assets/images/logo.png`

## Brand Color

The "Continue" / "Verify & Continue" buttons, the focused OTP box border, and the "Resend" link all use the app's branding color, not a hardcoded value:

- **Customer App** — `AppTheme.brandPrimary(context)` (Primary Color from Admin Panel branding).
- **Driver App** — `_branding.driverPrimaryColorHex` on the login screen, `Theme.of(context).colorScheme.primary` on the OTP screen.
- **Store App** — `_branding.restaurantPrimaryColorHex` on the login screen, `Theme.of(context).colorScheme.primary` on the OTP screen.

See [App Color](./app-color.md) for where these values are set in the Admin Panel — no code changes are needed to re-brand the button/accent color, only the two image assets above.

## App-Specific Differences

The Driver and Store apps keep functionality the Customer app doesn't need, styled to match:

- **OTP / Email toggle** — Driver and Store partners can also sign in with email + password (`_loginModeToggle()`), since staff accounts are provisioned by the business rather than self-registered by phone like customers.
- **Register as Partner** — A link below the Continue button opens the partner sign-up flow (`RegisterScreen`). The Customer app doesn't show this because phone signup happens inline in the same OTP flow.
- **Terms & Privacy footer** — Currently shown only on the Customer and Driver apps (both have a `/privacy-legal` route). To add it to the Store app, add an equivalent legal screen/route in `restaurant/lib/main.dart` and copy the `_TermsText` widget from `driver/lib/screens/auth/login_screen.dart`.
- **Social login (Google/Apple)** — Customer-app only. Driver and Store accounts are provisioned by the platform/business, so social sign-up isn't wired up for them.

## Verification

1. Drop `background.png` / `logo.png` into each app's `assets/images/` folder.
2. `flutter clean && flutter pub get && flutter run` for each app you changed.
3. Open the login screen and confirm the hero image and logo render (no broken-image icon).
4. Continue through to the OTP screen and confirm the logo/shield header, OTP boxes, and "Verify & Continue" button all pick up your branding color.

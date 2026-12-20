# Configuration

This section covers the custom changes you can make to configure and brand the Flutter Delivery App. The mechanisms are identical to the [Customer App](../customer-app/configuration.md) — just applied inside the `driver/` project instead of `customer/`.

## Available Customizations

1. **App Color** — Driver app colors are set via **Admin Panel → Settings → Branding → Driver App Colors**, which fall back to the main Primary/Secondary Color if left blank. See [App Color](../customer-app/custom-changes/app-color.md) for how the main colors work.
2. **App Package / Bundle Name** — Same mechanism as the Customer App: `applicationId`/`namespace` in `driver/android/app/build.gradle.kts` (currently `com.localgo.driver`) and the Bundle Identifier in `driver/ios/Runner.xcodeproj`. See [App Package / Bundle Name](../customer-app/custom-changes/app-package-name.md).
3. **App Logo** — Same `flutter_launcher_icons` approach, run from inside `driver/`. See [App Logo](../customer-app/custom-changes/app-logo.md).
4. **App Name** — Same `AndroidManifest.xml` (`android:label`) and `.xcconfig` (`APP_DISPLAY_NAME`) mechanism, edited inside `driver/`. See [App Name](../customer-app/custom-changes/app-name.md).
5. **App Base URL** — `lib/config/api_constants.dart` in the `driver/` project has the same `ApiConstants.baseUrl` pattern. See [App Base URL](../customer-app/custom-changes/app-url.md).
6. **Login & OTP Screen** — The Delivery App login/OTP screens use the same design as the Customer App. Drop your `background.png` / `logo.png` into `driver/assets/images/`. See [Login & OTP Screen](../customer-app/custom-changes/login-screen.md) for asset specs and the Delivery-App-specific differences (email/password login, "Register as Partner" link, terms/privacy footer, no social login).
7. **Google Maps API Keys** — See [Prerequisites → Google Maps](./prerequisites.md#3-google-maps) for the driver-app-specific steps (same mechanism as [Android Maps API Key](../customer-app/custom-changes/android-maps-key.md) / [iOS Maps API Key](../customer-app/custom-changes/ios-maps-key.md), applied in `driver/`).

## Custom Changes

There is no Google Sign-In / social login configuration for the Delivery App — drivers authenticate with phone OTP or email/password, so the [Google Web Client ID](../customer-app/custom-changes/firebase-client-id.md) page does not apply here.

## Quick Checklist

After making all changes, verify:

- ✅ Driver App Colors (or the fallback Primary/Secondary Color) reflect your branding
- ✅ App package name / bundle ID matches what you registered in Play Console / App Store Connect
- ✅ App logo appears correctly on both platforms
- ✅ App name displays correctly in app launcher and settings
- ✅ API calls work against your own Admin Panel URL
- ✅ Login/OTP screen shows your hero background and logo (no broken-image icon)
- ✅ Maps display correctly on both Android and iOS

## Next Steps

Once you've completed all custom changes, proceed to [Deployment](./deployment.md) to build and publish the app.

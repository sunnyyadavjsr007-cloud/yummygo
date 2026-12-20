# Configuration

This section covers the custom changes you can make to configure and brand the Flutter Store App. Most mechanisms are identical to the [Customer App](../customer-app/configuration.md) — just applied inside the `restaurant/` project instead of `customer/`.

## Available Customizations

1. **App Color** — Store App colors are set via **Admin Panel → Settings → Branding → Store App Colors**, which fall back to the main Primary/Secondary Color if left blank. See [App Color](../customer-app/custom-changes/app-color.md) for how the main colors work.
2. **App Package / Bundle Name** — `applicationId`/`namespace` in `restaurant/android/app/build.gradle.kts` (currently `com.localgo.seller`) and the Bundle Identifier in `restaurant/ios/Runner.xcodeproj`. See [App Package / Bundle Name](../customer-app/custom-changes/app-package-name.md).
3. **App Logo** — Same `flutter_launcher_icons` approach as the Customer App (it isn't a dependency yet, add it the same way), run from inside `restaurant/`. See [App Logo](../customer-app/custom-changes/app-logo.md).
4. **App Name** — Slightly different from the other two apps: `restaurant/android/app/src/main/AndroidManifest.xml` already reads `android:label="${APP_NAME}"` from the Gradle `manifestPlaceholders["APP_NAME"]` value (itself sourced from a `--dart-define=APP_NAME=...` flag, a Gradle property, or an environment variable) — so on Android you can set the name at **build time** without editing the manifest:

   ```bash
   flutter build apk --dart-define=APP_NAME="My Store App"
   ```

   Or edit `android/app/build.gradle.kts` to hardcode a fallback default. iOS still uses the `.xcconfig` mechanism — see [App Name](../customer-app/custom-changes/app-name.md) for the iOS steps (`ios/Flutter/Debug.xcconfig` / `Release.xcconfig`, `APP_DISPLAY_NAME`).
5. **App Base URL** — `lib/config/api_constants.dart` in the `restaurant/` project has the same `ApiConstants.baseUrl` pattern. See [App Base URL](../customer-app/custom-changes/app-url.md).
6. **Login & OTP Screen** — The Store App login/OTP screens use the same design as the Customer App. Drop your `background.png` / `logo.png` into `restaurant/assets/images/`. See [Login & OTP Screen](../customer-app/custom-changes/login-screen.md) for asset specs and the Store-App-specific differences (email/password login, "Register as Partner" link, no social login).
7. **Google Maps API Keys** — See [Prerequisites → Google Maps](./prerequisites.md#3-google-maps) for the store-app-specific steps (same mechanism as [Android Maps API Key](../customer-app/custom-changes/android-maps-key.md) / [iOS Maps API Key](../customer-app/custom-changes/ios-maps-key.md), applied in `restaurant/`).

## Not Applicable

There is no Google Sign-In / social login configuration for the Store App — owners and staff authenticate with phone OTP or email/password, so the [Google Web Client ID](../customer-app/custom-changes/firebase-client-id.md) page does not apply here.

## Quick Checklist

After making all changes, verify:

- ✅ Store App Colors (or the fallback Primary/Secondary Color) reflect your branding
- ✅ App package name / bundle ID matches what you registered in Play Console / App Store Connect
- ✅ App logo appears correctly on both platforms
- ✅ App name displays correctly in app launcher and settings
- ✅ API calls work against your own Admin Panel URL
- ✅ Login/OTP screen shows your hero background and logo (no broken-image icon)
- ✅ Maps display correctly on both Android and iOS

## Next Steps

Once you've completed all custom changes, proceed to [Deployment](./deployment.md) to build and publish the app.

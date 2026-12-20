# Prerequisites — Delivery App (Admin, Firebase & Maps)

Before running or deploying the Flutter Delivery App (Android/iOS), make sure the **Admin Panel**, **Firebase**, and **Google Maps API keys** are correctly set up. The Delivery App logs drivers in with **phone OTP or email/password** — it does **not** use Google/Apple social sign-in, so there's no social-login client ID to configure here (that only applies to the [Customer App](../customer-app/prerequisites.md)).

## 1) Admin Panel Setup

- Make sure the Admin Panel is fully installed and reachable at a URL (see [Admin Panel Installation](../../admin-panel/installation.md)).
- Get the **Admin URL** — the app's API base is configured the same way as the Customer App (see [App Base URL](../customer-app/custom-changes/app-url.md), same mechanism, different Flutter project).
- Branding (colors, currency, app name) is fetched by the app at runtime from `/api/app/branding` — configured entirely in **Admin Panel → Settings**, not in the Flutter code.

## 2) Firebase Configuration (Android & iOS)

The Delivery App uses Firebase for **phone (OTP) authentication** and **push notifications** (FCM) — enable only those two providers/services, not Google/Apple sign-in.

### Method 1: FlutterFire CLI (recommended)

This generates `lib/firebase_options.dart` and downloads the native config files for you in one step.

```bash
# 1. Install the Firebase CLI
npm install -g firebase-tools

# 2. Log in (opens a browser window)
firebase login

# 3. Activate the FlutterFire CLI
flutter pub global activate flutterfire_cli

# 4. From the driver app's project root, configure it
flutterfire configure
```

> [!NOTE]
> If you're on a remote machine with no browser, use `firebase login --no-localhost`.

`flutterfire configure` is interactive:

1. **Project** — select your Firebase project from the list (you can reuse the same Firebase project as the Customer App, or use a separate one — either works, since each app registers as its own Firebase "app").
2. **Platforms** — toggle **android** and **ios** with the spacebar, then press Enter.
3. If asked to overwrite `lib/firebase_options.dart`, answer **yes**.

It automatically places:
- `android/app/google-services.json`
- `ios/Runner/GoogleService-Info.plist`

### Method 2: Manual configuration

If you'd rather do it by hand in the [Firebase Console](https://console.firebase.google.com/):

1. **Create/open your project** in the Firebase Console.
2. **Add an Android app** — use the package name from `android/app/build.gradle.kts` (`applicationId`, currently `com.localgo.driver`). Download `google-services.json` and place it in `android/app/`.
3. **Add an iOS app** — use the bundle ID from `ios/Runner.xcodeproj` (`com.localgo.driver`). Download `GoogleService-Info.plist` and add it to `ios/Runner/` in Xcode (drag it into the `Runner` group so it's included in the target, not just copied into the folder).
4. **Add SHA-1/SHA-256 fingerprints** (required for phone-number auto-verification on Android):

   ```bash
   cd android
   ./gradlew signingReport
   ```

   This prints the SHA-1/SHA-256 for both the `debug` and `release` variants. Copy the ones you need into **Firebase Console → Project Settings → Your Android app → Add fingerprint**.

> [!TIP]
> Use the **debug** keystore's SHA-1 while developing, and your **release** keystore's SHA-1 (see [Deployment](./deployment.md) for generating one) before you publish.

### Common steps (either method)

1. **Initialize Firebase** — already wired in `lib/main.dart`:

   ```dart
   await Firebase.initializeApp(
     options: DefaultFirebaseOptions.currentPlatform,
   );
   ```

   You don't need to change this — it's only relevant if you're starting from a fresh Flutter project instead of this template.

2. **Enable Phone sign-in** — in **Firebase Console → Authentication → Sign-in method**, enable **Phone**. Google/Apple/Email providers do not need to be enabled in Firebase — email/password login is verified against the Admin Panel's own API, not Firebase Auth.
3. **Enable Cloud Messaging (FCM)** — no extra setup is required in the Firebase Console beyond having the project created; the app registers its own FCM token automatically on login.

## 3) Google Maps

The Delivery App uses Google Maps for live location tracking, route display, and navigation.

1. In [Google Cloud Console](https://console.cloud.google.com/), enable **Maps SDK for Android**, **Maps SDK for iOS**, and **Directions API** for your project.
2. Create an API key under **APIs & Services → Credentials**, and restrict it per platform (recommended).
3. Add the Android key to `android/app/build.gradle.kts` (`manifestPlaceholders["GOOGLE_MAPS_API_KEY"]`) and the iOS key to `ios/Runner/AppDelegate.swift` (`GMSServices.provideAPIKey(...)`) — the mechanism is identical to the Customer App; see [Android Maps API Key](../customer-app/custom-changes/android-maps-key.md) and [iOS Maps API Key](../customer-app/custom-changes/ios-maps-key.md) for the exact steps (just apply them inside the `driver/` project instead of `customer/`).
4. Add the **same key** (or a server-restricted one) in **Admin Panel → Settings → Map Settings**, so the Admin Panel's own map features work too.

## 4) Final Checklist

- ✅ Admin Panel is installed and reachable at a stable URL.
- ✅ `google-services.json` / `GoogleService-Info.plist` are in place for your own Firebase project.
- ✅ SHA-1/SHA-256 fingerprints are added in Firebase for Android phone-auth.
- ✅ Phone sign-in is enabled in **Firebase Console → Authentication**.
- ✅ Google Maps API keys are set in the app's native files **and** in **Admin Panel → Settings → Map Settings**.

Once these are in place, continue to [Installation](./installation.md) to install dependencies and run the app.

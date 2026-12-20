# Prerequisites — Store App (Admin, Firebase & Maps)

Before running or deploying the Flutter Store App (Android/iOS), make sure the **Admin Panel**, **Firebase**, and **Google Maps API keys** are correctly set up. The Store App logs owners/staff in with **phone OTP or email/password** — it does **not** use Google/Apple social sign-in, so there's no social-login client ID to configure here (that only applies to the [Customer App](../customer-app/prerequisites.md)).

## 1) Admin Panel Setup

- Make sure the Admin Panel is fully installed and reachable at a URL (see [Admin Panel Installation](../../admin-panel/installation.md)).
- Get the **Admin URL** — the app's API base is configured the same way as the Customer App (see [App Base URL](../customer-app/custom-changes/app-url.md), same mechanism, different Flutter project).
- The store owner account itself is created either through the **Partner Applications** approval flow or directly in **Admin Panel → User Management** — see [Admin Panel Overview](../../admin-panel/overview.md#partner-applications).

## 2) Firebase Configuration (Android & iOS)

The Store App uses Firebase for **phone (OTP) authentication** and **push notifications** (new order alerts) — enable only those, not Google/Apple sign-in.

### Method 1: FlutterFire CLI (recommended)

```bash
# 1. Install the Firebase CLI
npm install -g firebase-tools

# 2. Log in (opens a browser window)
firebase login

# 3. Activate the FlutterFire CLI
flutter pub global activate flutterfire_cli

# 4. From the restaurant app's project root, configure it
flutterfire configure
```

> [!NOTE]
> If you're on a remote machine with no browser, use `firebase login --no-localhost`.

`flutterfire configure` is interactive:

1. **Project** — select your Firebase project (you can reuse the same Firebase project as the Customer/Delivery apps, or use a separate one).
2. **Platforms** — toggle **android** and **ios** with the spacebar, then press Enter.
3. If asked to overwrite `lib/firebase_options.dart`, answer **yes**.

It automatically places:
- `android/app/google-services.json`
- `ios/Runner/GoogleService-Info.plist`

### Method 2: Manual configuration

1. **Create/open your project** in the [Firebase Console](https://console.firebase.google.com/).
2. **Add an Android app** — use the package name from `android/app/build.gradle.kts` (`applicationId`, currently `com.localgo.seller`). Download `google-services.json` and place it in `android/app/`.
3. **Add an iOS app** — use the bundle ID from `ios/Runner.xcodeproj` (`com.localgo.seller`). Download `GoogleService-Info.plist` and add it to `ios/Runner/` in Xcode (drag it into the `Runner` group so it's included in the target).
4. **Add SHA-1/SHA-256 fingerprints** (required for phone-number auto-verification on Android):

   ```bash
   cd android
   ./gradlew signingReport
   ```

   Copy the ones you need into **Firebase Console → Project Settings → Your Android app → Add fingerprint**.

> [!TIP]
> Use the **debug** keystore's SHA-1 while developing, and your **release** keystore's SHA-1 (see [Deployment](./deployment.md) for generating one) before you publish.

### Common steps (either method)

1. **Initialize Firebase** — already wired in `lib/main.dart`; no change needed unless starting from a fresh Flutter project.
2. **Enable Phone sign-in** — in **Firebase Console → Authentication → Sign-in method**, enable **Phone**. Email/password login is verified against the Admin Panel's own API, not Firebase Auth, so no extra provider is needed for it.
3. **Enable Cloud Messaging (FCM)** — no extra Console setup is required beyond having the project created; the app registers its own FCM token automatically on login.

## 3) Google Maps

The Store App uses Google Maps wherever store location/delivery-radius context is shown.

1. In [Google Cloud Console](https://console.cloud.google.com/), enable **Maps SDK for Android**, **Maps SDK for iOS**, and **Geocoding API** for your project.
2. Create an API key under **APIs & Services → Credentials**, and restrict it per platform (recommended).
3. Add the Android key to `android/app/build.gradle.kts` (`manifestPlaceholders["GOOGLE_MAPS_API_KEY"]`) and the iOS key to `ios/Runner/AppDelegate.swift` (`GMSServices.provideAPIKey(...)`) — the mechanism is identical to the Customer App; see [Android Maps API Key](../customer-app/custom-changes/android-maps-key.md) and [iOS Maps API Key](../customer-app/custom-changes/ios-maps-key.md) (apply the steps inside `restaurant/` instead of `customer/`).
4. Add the **same key** (or a server-restricted one) in **Admin Panel → Settings → Map Settings**.

## 4) Final Checklist

- ✅ Admin Panel is installed and reachable at a stable URL.
- ✅ `google-services.json` / `GoogleService-Info.plist` are in place for your own Firebase project.
- ✅ SHA-1/SHA-256 fingerprints are added in Firebase for Android phone-auth.
- ✅ Phone sign-in is enabled in **Firebase Console → Authentication**.
- ✅ Google Maps API keys are set in the app's native files **and** in **Admin Panel → Settings → Map Settings**.

Once these are in place, continue to [Installation](./installation.md) to install dependencies and run the app.

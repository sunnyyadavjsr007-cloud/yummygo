# Prerequisites — Customer App (Admin, Firebase & Maps)

Before running or deploying the Flutter Customer App (Android/iOS), make sure the **Admin Panel**, **Firebase**, and **Google Maps API keys** are correctly set up. Most of this configuration lives in two places: your **Firebase project** (native config files) and the **Admin Panel** (runtime settings the app fetches over the API) — very little needs to be hardcoded into the Flutter source itself.

## 1) Admin Panel Setup

- Make sure the Admin Panel is fully installed and reachable at a URL (see [Admin Panel Installation](../../admin-panel/installation.md)).
- Get the **Admin URL** and a login for it — you'll use this URL as the app's API base ([App Base URL](./custom-changes/app-url.md)).
- Social login, currency, branding, and Maps settings are configured **in the Admin Panel**, not in the Flutter code — the app reads them at runtime from `/api/app/branding`.

## 2) Firebase Configuration (Android & iOS)

The app uses Firebase for authentication (phone/Google/Apple sign-in) and push notifications. There are two ways to configure it — pick one.

### Method 1: FlutterFire CLI (recommended)

This generates `lib/firebase_options.dart` and downloads the native config files for you in one step.

```bash
# 1. Install the Firebase CLI
npm install -g firebase-tools

# 2. Log in (opens a browser window)
firebase login

# 3. Activate the FlutterFire CLI
flutter pub global activate flutterfire_cli

# 4. From the project root, configure the app
flutterfire configure
```

> [!NOTE]
> If you're on a remote machine with no browser, use `firebase login --no-localhost`.

`flutterfire configure` is interactive:

1. **Project** — select your Firebase project from the list (or create a new one).
2. **Platforms** — toggle **android** and **ios** with the spacebar, then press Enter.
3. If asked to overwrite `lib/firebase_options.dart`, answer **yes**.

It automatically places:
- `android/app/google-services.json`
- `ios/Runner/GoogleService-Info.plist`

### Method 2: Manual configuration

If you'd rather do it by hand in the [Firebase Console](https://console.firebase.google.com/):

1. **Create/open your project** in the Firebase Console.
2. **Add an Android app** — use the package name from `android/app/build.gradle.kts` (`applicationId`, currently `com.localgo.customers`). Download `google-services.json` and place it in `android/app/`.
3. **Add an iOS app** — use the bundle ID from `ios/Runner.xcodeproj` (`com.localgo.customers`). Download `GoogleService-Info.plist` and add it to `ios/Runner/` in Xcode (drag it into the `Runner` group so it's included in the target, not just copied into the folder).
4. **Add SHA-1/SHA-256 fingerprints** (required for Google Sign-In and phone auth on Android):

   ```bash
   cd android
   ./gradlew signingReport
   ```

   This prints the SHA-1/SHA-256 for both the `debug` and `release` variants. Copy the ones you need into **Firebase Console → Project Settings → Your Android app → Add fingerprint**.

> [!TIP]
> Use the **debug** keystore's SHA-1 while developing, and your **release** keystore's SHA-1 (see [Deployment](../delivery-app/deployment.md) for generating one) before you publish.

5. **iOS URL scheme for Google Sign-In** — open the downloaded `GoogleService-Info.plist`, copy the `REVERSED_CLIENT_ID` value, and add it as a URL scheme in `ios/Runner/Info.plist` under `CFBundleURLTypes → CFBundleURLSchemes`.

### Common steps (either method)

1. **Initialize Firebase** — already wired in `lib/main.dart`:

   ```dart
   await Firebase.initializeApp(
     options: DefaultFirebaseOptions.currentPlatform,
   );
   ```

   You don't need to change this — it's only relevant if you're starting from a fresh Flutter project instead of this template.

2. **Enable sign-in providers** — in **Firebase Console → Authentication → Sign-in method**, enable **Phone**, **Google**, and **Apple** (whichever you plan to offer).

3. **Copy the Google Web Client ID into the Admin Panel** — open `android/app/google-services.json`, find the `oauth_client` entry with `"client_type": 3`, and paste that `client_id` into **Admin Panel → Settings → Communication → Social Login → Google Web Client ID**. See [Firebase Server Client ID](./custom-changes/firebase-client-id.md) for the exact steps — this is a runtime setting, not a code change.

## 3) Google Maps

Both apps use Google Maps for store discovery, delivery tracking, and address selection.

1. In [Google Cloud Console](https://console.cloud.google.com/), enable **Maps SDK for Android**, **Maps SDK for iOS**, **Places API**, and **Geocoding API** for your project.
2. Create an API key under **APIs & Services → Credentials**, and restrict it per platform (recommended).
3. Add the Android key to `android/app/build.gradle.kts` and the iOS key to `ios/Runner/AppDelegate.swift` — see [Android Maps API Key](./custom-changes/android-maps-key.md) and [iOS Maps API Key](./custom-changes/ios-maps-key.md).
4. Add the **same key** (or a server-restricted one) in **Admin Panel → Settings → Map Settings**, so the Admin Panel's own map features work too.

## 4) Final Checklist

- ✅ Admin Panel is installed and reachable at a stable URL.
- ✅ `google-services.json` / `GoogleService-Info.plist` are in place for your own Firebase project.
- ✅ SHA-1/SHA-256 fingerprints are added in Firebase for Android sign-in.
- ✅ Google Web Client ID is saved in **Admin Panel → Settings → Communication**.
- ✅ Google Maps API keys are set in the app's native files **and** in **Admin Panel → Settings → Map Settings**.

Once these are in place, continue to [Installation](./installation.md) to install dependencies and run the app.

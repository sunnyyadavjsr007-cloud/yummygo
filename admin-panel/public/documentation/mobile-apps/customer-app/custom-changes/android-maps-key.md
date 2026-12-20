# Android Maps API Key

The Android Maps key is set in **one place**: `android/app/build.gradle.kts`. It's injected into `AndroidManifest.xml` automatically through a Gradle manifest placeholder — you don't edit the manifest or any Dart file directly.

## Step 1: Get Your Android Maps API Key

1. Go to [Google Cloud Console](https://console.cloud.google.com/).
2. Select your project (or create one).
3. Enable **Maps SDK for Android**, **Places API**, and **Geocoding API**.
4. Go to **APIs & Services → Credentials → Create Credentials → API Key**.
5. Restrict the key to **Maps SDK for Android** and, if you want, to your app's package name (`com.localgo.customers`) and signing certificate SHA-1 (recommended for production).
6. Copy the key.

## Step 2: Set the Key in `build.gradle.kts`

**File:** `android/app/build.gradle.kts`

```kotlin
// android/app/build.gradle.kts
manifestPlaceholders["GOOGLE_MAPS_API_KEY"] = "AIzaSyCNGOec3zc7sPQqpnh10yKIYQ7D97LQmj0"
```

Replace the value with your own key.

> [!NOTE]
> This line already exists in the template with a placeholder key checked in for development convenience — replace it before you build for production. For production builds, consider reading it from a Gradle property or environment variable (`project.findProperty("GOOGLE_MAPS_API_KEY")`) instead of committing a real key to source control.

`AndroidManifest.xml` already references this placeholder — you don't need to touch it:

```xml
<!-- android/app/src/main/AndroidManifest.xml -->
<meta-data
    android:name="com.google.android.geo.API_KEY"
    android:value="${GOOGLE_MAPS_API_KEY}"/>
```

## Step 3: Add the Same Key to the Admin Panel

Go to **Admin Panel → Settings → Map Settings** and paste the same key (or a server-restricted variant) into **Google Maps API Key**, so the Admin Panel's own map features (store location pickers, delivery zone maps) work too.

![Google Maps API key field in Admin Panel Map Settings](../../../images/custom-changes/admin-map-settings.png)

## Verification

1. Run `flutter clean && flutter pub get` after changing the key.
2. Run the app on an Android device/emulator: `flutter run`.
3. Open a screen that uses Google Maps (e.g. address selection, order tracking) and confirm the map tiles load — a blank grey map with a Google logo usually means the key is missing, restricted, or the required APIs aren't enabled.
4. Check **Google Cloud Console → APIs & Services → Credentials** for API usage to confirm requests are coming through.

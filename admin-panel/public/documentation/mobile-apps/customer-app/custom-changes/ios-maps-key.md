# iOS Maps API Key

The iOS Maps key is set in **one place**: `ios/Runner/AppDelegate.swift`, as a literal argument to `GMSServices.provideAPIKey(...)`. There is no separate constants file to edit.

## Step 1: Get Your iOS Maps API Key

1. Go to [Google Cloud Console](https://console.cloud.google.com/).
2. Select your project (or create a new one — you can reuse the same GCP project as Android, just create a **second, separate key** restricted to iOS).
3. Enable **Maps SDK for iOS**, **Places API**, and **Geocoding API**.
4. Go to **APIs & Services → Credentials → Create Credentials → API Key**.
5. Restrict the key to **Maps SDK for iOS** and, if you want, to your app's bundle identifier (`com.localgo.customers`) for production.
6. Copy the key.

## Step 2: Set the Key in `AppDelegate.swift`

**File:** `ios/Runner/AppDelegate.swift`

```swift
// ios/Runner/AppDelegate.swift
import UIKit
import Flutter
import GoogleMaps

@main
@objc class AppDelegate: FlutterAppDelegate {
  override func application(
    _ application: UIApplication,
    didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
  ) -> Bool {
    GMSServices.provideAPIKey("YOUR_IOS_MAPS_KEY") // <-- replace with your key
    GeneratedPluginRegistrant.register(with: self)
    return super.application(application, didFinishLaunchingWithOptions: launchOptions)
  }
}
```

Replace the string literal with your own key. This call must run before the app finishes launching, which is why it lives at the top of `application(_:didFinishLaunchingWithOptions:)`.

> [!NOTE]
> `AppDelegate.swift` may already contain other setup code (Firebase, plugin registration). Add the `provideAPIKey` line alongside it rather than replacing the whole file.

## Step 3: Add the Same Key to the Admin Panel

Go to **Admin Panel → Settings → Map Settings** and paste a key (the Android one, or a combined/unrestricted key for testing) into **Google Maps API Key**, so the Admin Panel's own map features work too.

![Google Maps API key field in Admin Panel Map Settings](../../../images/custom-changes/admin-map-settings.png)

## Verification

1. Run `flutter clean && flutter pub get` after changing the key.
2. Run the app on an iOS device or simulator: `flutter run`.
3. Open a screen that uses Google Maps (e.g. address selection, order tracking) and confirm the map tiles load — a blank grey map means the key is missing, restricted, or the required APIs aren't enabled for iOS.
4. Check **Google Cloud Console → APIs & Services → Credentials** for API usage to confirm requests are coming through.

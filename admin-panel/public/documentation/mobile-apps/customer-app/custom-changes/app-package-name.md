# App / Package Name (Bundle Identifier)

Changing the package name (Android `applicationId`) or bundle identifier (iOS) is a native-project change — it's not something you set from the Admin Panel, and it must be done **before** you generate Firebase config files, since they're tied to the package name.

## Android

**File:** `android/app/build.gradle.kts`

```kotlin
// android/app/build.gradle.kts
android {
    namespace = "com.localgo.customers"   // <-- change this
    defaultConfig {
        applicationId = "com.localgo.customers"   // <-- and this
    }
}
```

Update both `namespace` and `applicationId` to your new package name (they should normally match).

> [!NOTE]
> The default `applicationId` / `namespace` is `com.localgo.customers` (seller app: `com.localgo.seller`, driver app: `com.localgo.driver`). The Kotlin sources live under a legacy folder path that does **not** match it — `android/app/src/main/kotlin/com/swaadsathi/customer/` for the customer app, and `com/example/foodflow_restaurant/` / `com/example/foodflow_driver/` for the seller and driver apps. Their `package` declaration and the Gradle `namespace` are what the Android Gradle Plugin actually builds from, so the mismatch is harmless and the projects compile as-is. When you rebrand, update `namespace` + `applicationId` in `build.gradle.kts`, change the `package` line at the top of each `.kt` file to match, and (optionally, for tidiness) move the `.kt` files into a `com/yourcompany/yourapp/` folder that matches.

## iOS

In Xcode: open `ios/Runner.xcodeproj`, select the **Runner** target → **General** tab → **Bundle Identifier**, and change it from `com.localgo.customers` to your own (do this for both **Debug** and **Release** configurations, or set it once if your project uses a single value across configs).

## After Changing the Package Name

1. **Regenerate Firebase config** — your old `google-services.json` / `GoogleService-Info.plist` are registered against the old package name and will no longer match. Re-run `flutterfire configure` or re-download the config files from the Firebase Console after adding a new Android/iOS app with the new identifier (see [Prerequisites](../prerequisites.md#2-firebase-configuration-android--ios)).
2. **Update Google Maps key restrictions** — if your Maps API keys are restricted by package name / SHA-1 or bundle ID, update those restrictions in Google Cloud Console.
3. **Re-sign for release** — Android release builds still use the same keystore; you don't need a new one just for a package rename.

## Verification

```bash
flutter clean
flutter pub get
flutter run
```

Confirm the app installs under the new package name — on Android, check `adb shell pm list packages | grep <yournewpackage>`; on iOS, check the identifier in **Xcode → Runner → General**.

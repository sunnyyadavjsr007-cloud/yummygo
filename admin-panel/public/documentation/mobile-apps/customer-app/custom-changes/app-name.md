# App Name

Android and iOS store the display name differently in this project — Android is a direct manifest edit, iOS goes through an `.xcconfig` build setting. There is no shared Dart constant for this.

## Android

**File:** `android/app/src/main/AndroidManifest.xml`

```xml
<!-- android/app/src/main/AndroidManifest.xml -->
<application
    android:label="Hyperdash"
    android:name="${applicationName}"
    android:icon="@mipmap/ic_launcher">
    <!-- other configuration -->
</application>
```

Change the `android:label` value to your app's name and rebuild.

> [!NOTE]
> `build.gradle.kts` also defines a `manifestPlaceholders["APP_NAME"]` value that reads from a `--dart-define=APP_NAME=...` flag, a Gradle property, or an environment variable — but the manifest's `android:label` is currently a literal string, not `${APP_NAME}`, so that placeholder isn't wired to anything yet. Editing `android:label` directly is the reliable way to change the name today.

## iOS

**Files:** `ios/Flutter/Debug.xcconfig` and `ios/Flutter/Release.xcconfig`

```
// ios/Flutter/Debug.xcconfig and Release.xcconfig
APP_DISPLAY_NAME=Hyperdash
```

`Info.plist` reads this build setting — don't hardcode the name there:

```xml
<!-- ios/Runner/Info.plist -->
<key>CFBundleDisplayName</key>
<string>$(APP_DISPLAY_NAME)</string>
<key>CFBundleName</key>
<string>$(APP_DISPLAY_NAME)</string>
```

Update **both** `.xcconfig` files (Debug and Release) so the name is consistent across build configurations.

## Verification

After updating the app name:

1. Rebuild the app: `flutter clean && flutter pub get`
2. Run on device: `flutter run`
3. Check that the app name appears correctly:
   - In the app launcher/home screen
   - In device settings → Apps
   - On the iOS lock screen notification banner (uses `CFBundleDisplayName`)

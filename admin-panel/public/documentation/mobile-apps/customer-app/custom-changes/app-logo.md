# App Logo / Launcher Icon

The project ships with pre-generated launcher icons already in place (`android/app/src/main/res/mipmap-*/ic_launcher.png` and `ios/Runner/Assets.xcassets/AppIcon.appiconset/`), but the [`flutter_launcher_icons`](https://pub.dev/packages/flutter_launcher_icons) package that generates them is **not** currently added to `pubspec.yaml`. To replace the logo, add the package yourself and regenerate — this is the recommended approach since it produces every required icon size for both platforms automatically.

## Step 1: Add a Source Logo

Add your new logo image to the project, for example:

```
assets/images/app_launcher_logo/launcher_icon.png
```

> [!TIP]
> Format: PNG, square, **1024×1024 px**, no transparency/padding around the edges (Android adaptive icons crop it into a circle/rounded-square, so keep the important part of the logo centered).

## Step 2: Add and Configure `flutter_launcher_icons`

Add it under `dev_dependencies` in `pubspec.yaml` and configure it at the top level of the same file:

```yaml
# pubspec.yaml
dev_dependencies:
  flutter_launcher_icons: ^0.14.1

flutter_launcher_icons:
  android: "ic_launcher"
  ios: true
  image_path: "assets/images/app_launcher_logo/launcher_icon.png"
  min_sdk_android: 21
  adaptive_icon_background: "#ffffff"
  adaptive_icon_foreground: "assets/images/app_launcher_logo/launcher_icon.png"
```

- `android: "ic_launcher"` matches the existing mipmap file name so it overwrites the current icons in place instead of creating a second icon set.
- Set `adaptive_icon_background` to your brand color (see [App Color](./app-color.md)) instead of white, if you want a colored Android adaptive icon background.

## Step 3: Run the Icon Generator

```bash
flutter pub get
dart run flutter_launcher_icons
```

This overwrites:
- `android/app/src/main/res/mipmap-*/ic_launcher.png`
- `ios/Runner/Assets.xcassets/AppIcon.appiconset/`

## Verification

```bash
flutter clean
flutter pub get
flutter run
```

Check that:
- ✅ The new app icon appears in the device app launcher
- ✅ All icon sizes render properly on Android and iOS
- ✅ The Android adaptive icon (long-press the icon → check the shape on supported launchers) shows your foreground/background correctly

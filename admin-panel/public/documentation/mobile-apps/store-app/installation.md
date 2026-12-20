# Installation — Store App (Flutter)

This guide walks you through installing the tools you need and running the Store App (Flutter) on your computer.

## 1) What you'll need

- A computer with internet access
- The project's source code (the `restaurant` folder)
- An Android emulator, iOS simulator, or a physical device for testing

## 2) Install Flutter

1. Download the Flutter SDK from [flutter.dev](https://flutter.dev/docs/get-started/install).
2. Extract it and add the `flutter/bin` folder to your system `PATH`.
3. Open a terminal and verify the install:

```bash
flutter --version
```

4. Run Flutter's built-in environment checker and resolve anything relevant to the platforms you plan to build for:

```bash
flutter doctor
```

![flutter doctor output](../../images/flutter-doctor.png)

## 3) Install an editor

Use **Android Studio** or **VS Code** with the Flutter and Dart plugins installed. Either works — Android Studio bundles the Android SDK and emulator manager, which makes first-time setup easier.

## 4) Get the project files and install dependencies

Open the `restaurant` folder (from your CodeCanyon download) in your editor, then install the Dart/Flutter packages:

```bash
cd restaurant
flutter pub get
```

## 5) Point the app at your Admin Panel

The app's API base URL is defined in `lib/config/api_constants.dart`:

```dart
class ApiConstants {
  static const String baseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://your-admin-panel-url.com/api',
  );
  ...
}
```

Update `defaultValue` to your Admin Panel's URL with an `/api` suffix, or pass it at build/run time instead of editing the file:

```bash
flutter run --dart-define=API_BASE_URL=https://your-admin-panel-url.com/api
```

## 6) Add your Firebase configuration

The Store App uses Firebase for phone-number authentication and push notifications (new order alerts). Replace the placeholder Firebase config files with the ones generated for your own Firebase project (see [Prerequisites](./prerequisites.md)):

- `android/app/google-services.json`
- `ios/Runner/GoogleService-Info.plist`

The easiest way to generate both, plus `lib/firebase_options.dart`, is the FlutterFire CLI:

```bash
dart pub global activate flutterfire_cli
flutterfire configure
```

## 7) Run the app

With an emulator running or a device connected:

```bash
flutter run
```

To see connected devices/emulators first:

```bash
flutter devices
```

Log in with a `restaurant_owner` or `restaurant_staff` account — the same credentials used to sign into the web [Restaurant Panel](../../admin-panel/restaurant-panel-overview.md).

## 8) Troubleshooting

- If `flutter doctor` reports a missing Android toolchain, open Android Studio → SDK Manager and install the Android SDK, then accept the licenses with `flutter doctor --android-licenses`.
- If the app can't reach your Admin Panel, double-check `ApiConstants.baseUrl` and that the Admin Panel is publicly reachable (not `localhost`, unless you're running the emulator with a host-mapped address).
- If login fails, confirm the account has the `restaurant_owner` or `restaurant_staff` role assigned in **Admin Panel → User Management**, and that it's linked to at least one store.
- If push notifications for new orders don't arrive, confirm `google-services.json` / `GoogleService-Info.plist` belong to the same Firebase project as your Admin Panel's server credentials.

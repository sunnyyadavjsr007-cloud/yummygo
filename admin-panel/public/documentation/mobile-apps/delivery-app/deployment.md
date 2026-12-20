# Deploying the Delivery App (Flutter)

This guide explains how to build and release the Delivery App to the Google Play Store and Apple App Store.

## Before you deploy

- Confirm `lib/config/api_constants.dart` points at your **production** Admin Panel URL, not a local/dev server.
- Confirm your production `google-services.json` / `GoogleService-Info.plist` are in place (see [Installation](../delivery-app/installation.md)).
- Bump the version in `pubspec.yaml` (`version: 1.0.0+1` — the number after `+` is the build number and must increase on every store upload).

## Android: build a signed release

1. Generate a keystore if you don't already have one (skip this if `android/app/upload-keystore.jks` already exists in your project):

```bash
keytool -genkey -v -keystore upload-keystore.jks -keyalg RSA -keysize 2048 -validity 10000 -alias upload
```

2. Create `android/key.properties` with your keystore details (this file is git-ignored and must never be committed):

```properties
storePassword=your-store-password
keyPassword=your-key-password
keyAlias=upload
storeFile=upload-keystore.jks
```

3. Set your unique application ID in `android/app/build.gradle.kts` (`applicationId`). This must match the package name you register in Google Play Console.

4. Build the Android App Bundle (the format Play Console requires for new apps):

```bash
flutter build appbundle --release
```

The output is written to `build/app/outputs/bundle/release/app-release.aab`.

5. In [Google Play Console](https://play.google.com/console/), create an app (or open your existing one), go to **Production → Create new release**, and upload the `.aab` file.

## iOS: build and archive

1. Open `ios/Runner.xcworkspace` in Xcode.
2. Under **Signing & Capabilities**, select your Apple Developer team and confirm the Bundle Identifier matches what you registered in App Store Connect.
3. Build the release archive from the command line, or use Xcode's **Product → Archive**:

```bash
flutter build ipa --release
```

The output is written to `build/ios/ipa/`.

4. Upload the `.ipa` using **Xcode Organizer** or **Transporter**, then submit it for review in [App Store Connect](https://appstoreconnect.apple.com/).

## After release

- Keep the same signing key/keystore for every future update — Play Store and App Store both reject updates signed with a different key.
- Tag the release in your version control and keep a changelog; you'll need the version number again when publishing updates through **System Updates** in the [Admin Panel](../../admin-panel/overview.md).

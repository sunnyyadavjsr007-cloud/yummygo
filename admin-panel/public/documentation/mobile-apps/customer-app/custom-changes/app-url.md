# App Base URL (Admin Panel API)

The Customer App talks to your Admin Panel through a single base URL constant.

## Configuration

**File:** `lib/config/api_constants.dart`

```dart
// lib/config/api_constants.dart
class ApiConstants {
  static const String baseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://hype-admin.renjotech.in/api',
  );
  // ...
}
```

> [!IMPORTANT]
> The `defaultValue` above points at the developer's own demo/staging Admin Panel — it will **not** work for your deployment. You must change it before shipping.

You have two ways to set it:

### Option 1: Edit the default value directly (simplest)

Change the `defaultValue` string to your Admin Panel's API URL, including the `/api` suffix:

```dart
defaultValue: 'https://your-domain.com/api',
```

### Option 2: Pass it at build/run time (no source edit needed)

Since `baseUrl` reads from `String.fromEnvironment('API_BASE_URL', ...)`, you can override it per build without touching the file:

```bash
flutter run --dart-define=API_BASE_URL=https://your-domain.com/api
flutter build apk --dart-define=API_BASE_URL=https://your-domain.com/api
flutter build ipa --dart-define=API_BASE_URL=https://your-domain.com/api
```

This is useful if you maintain separate staging/production URLs and don't want to edit source between builds.

## Verification

1. Make sure your Admin Panel is reachable at the URL you configured (open it in a browser — you should see the storefront or admin login).
2. Run the app: `flutter run` (with `--dart-define` if using Option 2).
3. On the login screen, confirm the app loads branding (logo/colors) from your Admin Panel rather than showing default/blank branding — that confirms the API URL is reachable and correct.
4. If requests fail, check the URL includes `/api`, uses `https://` in production, and that your server's CORS settings allow the app's requests.

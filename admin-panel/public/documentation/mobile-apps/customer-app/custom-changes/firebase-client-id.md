# Google Web Client ID (Social Login)

Google Sign-In on the Customer App needs a **Web Client ID** to verify the ID token. This value is entered **once, in the Admin Panel** — it is not hardcoded anywhere in the Flutter source.

## Find Your Web Client ID

1. Open `android/app/google-services.json` (the file you downloaded while completing [Firebase Configuration](../prerequisites.md#2-firebase-configuration-android--ios)).
2. Find the `oauth_client` array and locate the entry with `"client_type": 3`:

```json
"oauth_client": [
  {
    "client_id": "123456789012-abcdefghijklmnopqrstuvwxyz012345.apps.googleusercontent.com",
    "client_type": 3
  }
]
```

3. Copy that `client_id` value — this is your **Web Client ID**.

## Save It in the Admin Panel

Go to **Admin Panel → Settings → Communication → Social Login**, paste the value into **Google Web Client ID**, and save.

![Google Web Client ID field in Admin Panel Communication settings](../../../images/custom-changes/admin-communication-settings.png)

## Why the Admin Panel and Not the App Code?

The Flutter app fetches this value at runtime from `/api/app/branding` and passes it into `GoogleSignIn(serverClientId: ...)`:

```dart
// lib/screens/auth/login_screen.dart
_socialAuthService.signInWithGoogle(webClientId: _branding.googleWebClientId);
```

```dart
// lib/models/app_branding.dart
googleWebClientId = json['web_client_id'];
```

This means you can update it later — for a new environment, a new Firebase project, or a key rotation — without rebuilding or resubmitting the app.

## Verification

1. In **Admin Panel → Settings → Communication**, confirm **Google Login** is set to **Enabled** and the **Google Web Client ID** field is saved.
2. Run the Customer App and tap **Continue with Google** on the login screen.
3. Confirm the Google account picker appears and sign-in completes successfully.
4. Check **Firebase Console → Authentication → Users** for the new sign-in event.

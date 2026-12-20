import 'dart:async';

import 'package:firebase_auth/firebase_auth.dart';
import 'package:firebase_core/firebase_core.dart';

import 'api_client.dart';

/// Phone sign-in through Firebase, used when the admin panel's OTP provider is Firebase: the phone sends the
/// code and checks it itself, then hands the server a Firebase ID token to confirm.
class FirebasePhone {
  static String? _verificationId;
  static int? _resendToken;
  static PhoneAuthCredential? _auto;

  static Future<void> _ensureStarted() async {
    if (Firebase.apps.isEmpty) await Firebase.initializeApp();
  }

  /// Sends the SMS. Completes when the code is on its way (or Android verified the number on its own).
  static Future<void> send(String phone) async {
    await _ensureStarted();
    _verificationId = null;
    _auto = null;
    final sent = Completer<void>();
    await FirebaseAuth.instance.verifyPhoneNumber(
      phoneNumber: phone,
      forceResendingToken: _resendToken,
      timeout: const Duration(seconds: 60),
      verificationCompleted: (cred) {
        _auto = cred;
        if (!sent.isCompleted) sent.complete();
      },
      verificationFailed: (e) {
        if (!sent.isCompleted) sent.completeError(Exception(_message(e)));
      },
      codeSent: (id, token) {
        _verificationId = id;
        _resendToken = token;
        if (!sent.isCompleted) sent.complete();
      },
      codeAutoRetrievalTimeout: (id) => _verificationId ??= id,
    );
    await sent.future;
  }

  /// Checks the typed code with Firebase and returns the ID token the server can verify.
  static Future<String> idTokenFor(String code) async {
    await _ensureStarted();
    final cred =
        _auto ??
        (_verificationId == null
            ? throw ApiException('Please request a new code.')
            : PhoneAuthProvider.credential(
                verificationId: _verificationId!,
                smsCode: code,
              ));
    try {
      final result = await FirebaseAuth.instance.signInWithCredential(cred);
      final token = await result.user?.getIdToken();
      if (token == null || token.isEmpty) {
        throw ApiException('Could not verify this mobile number. Please try again.');
      }
      return token;
    } on FirebaseAuthException catch (e) {
      throw ApiException(_message(e));
    } finally {
      // The server only needs the token; keep no Firebase session on the phone.
      try {
        await FirebaseAuth.instance.signOut();
      } catch (_) {}
    }
  }

  static String _message(FirebaseAuthException e) {
    switch (e.code) {
      case 'invalid-verification-code':
        return 'The code is incorrect.';
      case 'session-expired':
      case 'code-expired':
        return 'The code has expired. Please request a new one.';
      case 'invalid-phone-number':
        return 'Enter a valid mobile number.';
      case 'too-many-requests':
        return 'Too many attempts. Please try again later.';
      case 'network-request-failed':
        return 'Could not reach the server. Check your connection.';
      default:
        return e.message ?? 'Phone verification failed (${e.code}).';
    }
  }
}

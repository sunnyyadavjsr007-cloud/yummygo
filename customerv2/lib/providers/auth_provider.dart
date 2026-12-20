import 'package:flutter/foundation.dart';
import 'dart:convert';
import '../core/api_cache.dart';
import '../core/api_client.dart';
import '../core/firebase_phone.dart';
import '../models/order_models.dart';
import 'package:sendotp_flutter_sdk/sendotp_flutter_sdk.dart';
import '../l10n/tr.dart';

class AuthProvider extends ChangeNotifier {
  UserModel? _user;
  bool _loading = false;
  String? _error;

  UserModel? get user => _user;
  bool get loading => _loading;
  String? get error => _error;
  bool get isLoggedIn => ApiClient.isAuthenticated && _user != null;

  /// Restores the session from what is saved on the phone, so the app opens without waiting for the network.
  /// The saved sign-in is then confirmed in the background; a rejected token signs the person out.
  Future<void> hydrate() async {
    await ApiClient.init();
    if (!ApiClient.isAuthenticated) {
      ApiClient.cacheScope = 'guest';
      return;
    }
    final saved = await ApiCache.read('session', 'user');
    final json = saved?.json;
    if (json != null) {
      _user = UserModel.fromJson(json);
      ApiClient.cacheScope = 'user:${_user!.id}';
      _validateInBackground();
    } else {
      // First run after an update: nothing saved yet, so confirm once (bounded) like before.
      await _validate();
    }
  }

  void _validateInBackground() {
    _validate();
  }

  Future<void> _validate() async {
    try {
      final res = await ApiClient.get('/user');
      final raw = res['user'] ?? res['data'] ?? res;
      if (raw is Map) {
        final map = Map<String, dynamic>.from(raw);
        _user = UserModel.fromJson(map);
        ApiClient.cacheScope = 'user:${_user!.id}';
        await ApiCache.write('session', 'user', jsonEncode(map));
      }
      notifyListeners();
    } on ApiException catch (e) {
      // Only a real "not signed in" answer ends the session; being offline keeps the saved sign-in.
      if (e.statusCode == 401 || e.statusCode == 403) {
        await _signOutLocally();
      }
    } catch (_) {}
  }

  Future<void> _signOutLocally() async {
    final scope = ApiClient.cacheScope;
    await ApiClient.setToken(null);
    await ApiCache.clearScope(scope);
    await ApiCache.remove('session', 'user');
    ApiClient.cacheScope = 'guest';
    _user = null;
    notifyListeners();
  }

  Future<bool> loginWithPassword(String emailOrPhone, String password) async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      // The server's /login only takes an email; a phone number has its own endpoint.
      final id = emailOrPhone.trim();
      final isEmail = id.contains('@');
      final res = await ApiClient.post(
        isEmail ? '/login' : '/auth/login-with-mobile',
        body: isEmail
            ? {'email': id, 'password': password}
            : {'mobile': id, 'password': password},
      );
      await _applyAuthResponse(res);
      return true;
    } catch (e) {
      _error = e.toString();
      return false;
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  /// How many digits the code has (the server says so when it sends one). Drives the number of OTP boxes.
  int otpLength = 6;

  // MSG91 widget (client SDK) state: when the admin chose MSG91 in widget mode, this app sends and checks
  // the code through the MSG91 SDK itself, then hands the server the access token to confirm.
  bool _widgetFlow = false;
  String? _reqId;
  bool _firebaseFlow = false;

  void _readOtpLength(Map<String, dynamic> res) {
    final d = res['data'] is Map ? res['data'] as Map : res;
    final n = int.tryParse('${d['otp_length'] ?? res['otp_length'] ?? ''}');
    if (n != null && n >= 4 && n <= 8) otpLength = n;
  }

  /// Asks the server to send a code. Returns true when the code is on its way (server SMS or MSG91 SDK).
  Future<bool> _send(String phone, {String? flow}) async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      final res = await ApiClient.post(
        '/auth/otp/send',
        body: {
          'phone': phone,
          'platform': 'app',
          if (flow != null) 'flow': flow,
        },
      );
      _readOtpLength(res);
      final d = res['data'] is Map ? res['data'] as Map : res;
      _widgetFlow = d['provider'] == 'msg91' && d['otp_flow'] == 'widget';
      if (_widgetFlow) {
        final cfg = d['msg91_widget'] is Map
            ? d['msg91_widget'] as Map
            : const {};
        final id = '${cfg['widget_id'] ?? ''}';
        final token = '${cfg['token_auth'] ?? ''}';
        if (id.isEmpty || token.isEmpty) {
          throw ApiException(
            tr('Phone verification is not set up yet. Please try again later.'),
          );
        }
        final n = int.tryParse('${cfg['otp_length'] ?? ''}');
        if (n != null && n >= 4 && n <= 8) otpLength = n;
        OTPWidget.initializeWidget(id, token);
        // MSG91 wants the number with country code and without the "+".
        final identifier = '${d['phone'] ?? phone}'.replaceAll(
          RegExp(r'[^0-9]'),
          '',
        );
        final sent = await OTPWidget.sendOTP({'identifier': identifier});
        if (sent == null || '${sent['type']}'.toLowerCase() == 'error') {
          throw ApiException(
            '${sent?['message'] ?? 'Could not send the code. Please try again.'}',
          );
        }
        _reqId = '${sent['message']}';
      }
      // Firebase: the phone itself sends the SMS, and later proves the code to the server with an ID token.
      _firebaseFlow = d['provider'] == 'firebase';
      if (_firebaseFlow) await FirebasePhone.send('${d['phone'] ?? phone}');
      return true;
    } catch (e) {
      _error = e.toString();
      return false;
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  /// The body for /auth/otp/verify: the typed code, or (MSG91 widget) the access token the SDK gave us.
  Future<Map<String, dynamic>> _verifyBody(
    String phone,
    String otp, {
    String? flow,
  }) async {
    final body = <String, dynamic>{
      'phone': phone,
      'otp': otp,
      if (flow != null) 'flow': flow,
    };
    if (_widgetFlow) {
      final r = await OTPWidget.verifyOTP({'reqId': _reqId, 'otp': otp});
      if (r == null || '${r['type']}'.toLowerCase() == 'error') {
        throw ApiException(
          '${r?['message'] ?? 'The code is incorrect or has expired.'}',
        );
      }
      body['msg91_access_token'] = '${r['message']}';
      body['msg91_req_id'] = _reqId;
    }
    return body;
  }

  /// True/false when the server knows whether an account exists for [phone]; null if it could not be checked.
  Future<bool?> phoneRegistered(String phone) async {
    try {
      final res = await ApiClient.post(
        '/auth/phone/status',
        body: {'phone': phone, 'role': 'customer'},
      );
      final d = res['data'] is Map ? res['data'] as Map : res;
      return d['exists'] == true;
    } catch (_) {
      return null;
    }
  }

  Future<bool> sendOtp(String phone) => _send(phone);

  Future<bool> verifyOtp(String phone, String otp) async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      final res = _firebaseFlow
          ? await ApiClient.post(
              '/auth/login-with-phone',
              body: {
                'phone': phone,
                'firebase_id_token': await FirebasePhone.idTokenFor(otp),
              },
            )
          : await ApiClient.post(
              '/auth/otp/verify',
              body: await _verifyBody(phone, otp),
            );
      await _applyAuthResponse(res);
      return true;
    } catch (e) {
      _error = e.toString();
      return false;
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  /// Step 1 of signup: send a mobile OTP (flow = signup).
  Future<bool> sendSignupOtp(String phone) => _send(phone, flow: 'signup');

  /// Step 2 of signup: verify the OTP and return the verified_phone_token (null on failure).
  Future<String?> verifySignupOtp(String phone, String otp) async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      final res = _firebaseFlow
          ? await ApiClient.post(
              '/auth/phone/verify-firebase',
              body: {
                'phone': phone,
                'flow': 'signup',
                'firebase_id_token': await FirebasePhone.idTokenFor(otp),
              },
            )
          : await ApiClient.post(
              '/auth/otp/verify',
              body: await _verifyBody(phone, otp, flow: 'signup'),
            );
      final data = res['data'];
      final token = data is Map
          ? data['verified_phone_token']?.toString()
          : null;
      if (token == null || token.isEmpty) {
        _error = tr('Could not verify this mobile number. Please try again.');
        return null;
      }
      return token;
    } catch (e) {
      _error = e.toString();
      return null;
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  /// Step 3 of signup: create the account with the phone-verification token.
  Future<bool> register({
    required String name,
    required String email,
    required String phone,
    required String password,
    required String verifiedPhoneToken,
  }) async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      final res = await ApiClient.post(
        '/register',
        body: {
          'name': name,
          'email': email,
          'phone': phone,
          'password': password,
          'password_confirmation': password,
          'verified_phone_token': verifiedPhoneToken,
        },
      );
      await _applyAuthResponse(res);
      return true;
    } catch (e) {
      _error = e.toString();
      return false;
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  Future<void> logout() async {
    try {
      if (ApiClient.isAuthenticated) await ApiClient.post('/logout');
    } catch (_) {}
    await _signOutLocally();
  }

  Future<void> _applyAuthResponse(Map<String, dynamic> res) async {
    final token =
        res['token']?.toString() ??
        (res['data'] is Map ? (res['data'] as Map)['token']?.toString() : null);
    if (token != null && token.isNotEmpty) {
      await ApiClient.setToken(token);
    }
    final userRaw =
        res['user'] ??
        (res['data'] is Map ? (res['data'] as Map)['user'] : null);
    if (userRaw is Map) {
      final map = Map<String, dynamic>.from(userRaw);
      _user = UserModel.fromJson(map);
      ApiClient.cacheScope = 'user:${_user!.id}';
      await ApiCache.write('session', 'user', jsonEncode(map));
    }
  }
}

import 'package:flutter/foundation.dart';
import 'package:sendotp_flutter_sdk/sendotp_flutter_sdk.dart';
import 'core/api.dart';
import 'format.dart';

/// Who is signed in, and their technician profile. A person who signs in but is not (or no longer) a technician is
/// signed out again with a clear message, because the rest of the app has nothing to show them.
class Session extends ChangeNotifier {
  Map<String, dynamic>? profile;
  bool loading = true;
  bool busy = false;
  String? error;

  /// Country code and code length follow the admin's settings.
  String dialCode = '+91';
  int otpLength = 6;

  bool _widgetFlow = false;
  String? _reqId;

  bool get signedIn => profile != null;

  /// Called at start-up: reads the admin's region, restores a saved login and refreshes the profile.
  Future<void> restore() async {
    _loadRegion().then(
      (_) => notifyListeners(),
    ); // not awaited: the sign-in page must not wait for it
    if (Api.hasToken) await _loadProfile(quiet: true);
    loading = false;
    notifyListeners();
  }

  Future<void> _loadRegion() async {
    try {
      final res = await Api.get('/app/branding');
      final d = res['data'] is Map ? res['data'] as Map : res;
      final raw = '${d['default_mobile_country_code'] ?? ''}'.replaceAll(
        RegExp(r'[^0-9]'),
        '',
      );
      if (raw.isNotEmpty) dialCode = '+$raw';
      final sym = '${d['currency_symbol'] ?? ''}'.trim();
      if (sym.isNotEmpty) AppCurrency.symbol = sym;
      final dec = int.tryParse('${d['currency_decimals'] ?? ''}');
      if (dec != null && dec >= 0 && dec <= 4) AppCurrency.decimals = dec;
    } catch (_) {}
  }

  /// A typed mobile number as "+<code><digits>": leading zeros dropped, an already-typed code kept.
  String withCode(String input) {
    final raw = input.trim();
    final digits = raw.replaceAll(RegExp(r'[^0-9]'), '');
    if (raw.startsWith('+')) return '+$digits';
    final cc = dialCode.replaceAll('+', '');
    final local = digits.replaceFirst(RegExp(r'^0+'), '');
    if (local.startsWith(cc) && local.length >= cc.length + 8) return '+$local';
    return '$dialCode$local';
  }

  Future<bool> _guarded(Future<bool> Function() run) async {
    busy = true;
    error = null;
    notifyListeners();
    try {
      return await run();
    } on ApiException catch (e) {
      error = e.message;
      return false;
    } catch (_) {
      error = 'Could not reach the server. Check your connection.';
      return false;
    } finally {
      busy = false;
      notifyListeners();
    }
  }

  Future<bool> loginWithPassword(String emailOrPhone, String password) =>
      _guarded(() async {
        // The server's /login only takes an email; a phone number has its own endpoint.
        final id = emailOrPhone.trim();
        final isEmail = id.contains('@');
        final res = await Api.post(
          isEmail ? '/login' : '/auth/login-with-mobile',
          body: isEmail
              ? {'email': id, 'password': password}
              : {'mobile': id, 'password': password},
        );
        return _finishLogin(res);
      });

  /// Asks the server to send a code. True when it is on its way (server SMS or the MSG91 widget).
  Future<bool> sendOtp(String phone) => _guarded(() async {
    // Technicians are added by their service provider: an unknown number cannot sign up here.
    try {
      final st = await Api.post('/auth/phone/status', body: {'phone': phone});
      final sd = st['data'] is Map ? st['data'] as Map : st;
      if (sd['exists'] == false) {
        throw ApiException(
          'This number is not registered. Ask your service provider to add you as a technician.',
        );
      }
    } on ApiException {
      rethrow;
    } catch (_) {}
    final res = await Api.post(
      '/auth/otp/send',
      body: {'phone': phone, 'platform': 'app'},
    );
    final d = res['data'] is Map ? res['data'] as Map : res;
    final n = int.tryParse('${d['otp_length'] ?? res['otp_length'] ?? ''}');
    if (n != null && n >= 4 && n <= 8) otpLength = n;
    _widgetFlow = d['provider'] == 'msg91' && d['otp_flow'] == 'widget';
    if (_widgetFlow) {
      final cfg = d['msg91_widget'] is Map
          ? d['msg91_widget'] as Map
          : const {};
      final id = '${cfg['widget_id'] ?? ''}';
      final token = '${cfg['token_auth'] ?? ''}';
      if (id.isEmpty || token.isEmpty)
        throw ApiException(
          'Phone verification is not set up yet. Please try again later.',
        );
      final len = int.tryParse('${cfg['otp_length'] ?? ''}');
      if (len != null && len >= 4 && len <= 8) otpLength = len;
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
    return true;
  });

  Future<bool> verifyOtp(String phone, String otp) => _guarded(() async {
    final body = <String, dynamic>{'phone': phone, 'otp': otp};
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
    return _finishLogin(await Api.post('/auth/otp/verify', body: body));
  });

  Future<bool> _finishLogin(Map<String, dynamic> res) async {
    final token =
        res['token']?.toString() ??
        (res['data'] is Map ? (res['data'] as Map)['token']?.toString() : null);
    if (token == null || token.isEmpty)
      throw ApiException('Sign-in failed. Please try again.');
    await Api.setToken(token);
    return _loadProfile();
  }

  Future<bool> _loadProfile({bool quiet = false}) async {
    try {
      final res = await Api.get('/v1/technician/me');
      profile = Map<String, dynamic>.from(res['data'] as Map);
      return true;
    } on ApiException catch (e) {
      if (e.statusCode == 401 ||
          e.code == 'NO_TECHNICIAN' ||
          e.code == 'TECHNICIAN_INACTIVE') {
        await Api.setToken(null);
      }
      if (!quiet) error = e.message;
      profile = null;
      return false;
    } catch (_) {
      if (!quiet) error = 'Could not reach the server. Check your connection.';
      return profile !=
          null; // offline at start-up with a saved login: keep what we have
    }
  }

  Future<void> refresh() async {
    await _loadProfile(quiet: true);
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      if (Api.hasToken) await Api.post('/logout');
    } catch (_) {}
    await Api.setToken(null);
    profile = null;
    error = null;
    notifyListeners();
  }
}

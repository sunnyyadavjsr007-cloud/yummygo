import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'api_cache.dart';
import 'api_config.dart';

class ApiException implements Exception {
  ApiException(this.message, {this.statusCode, this.code});

  final String message;
  final int? statusCode;

  /// Machine-readable error code from the server (for example SLOT_UNAVAILABLE), when it sent one.
  final String? code;

  @override
  String toString() => message;
}

class ApiClient {
  static const _tokenKey = 'hyperdash_auth_token';
  static String? _token;
  static String languageCode = 'en';

  static Future<void> init() async {
    final prefs = await SharedPreferences.getInstance();
    _token = prefs.getString(_tokenKey);
  }

  static String? get token => _token;
  static bool get isAuthenticated => _token != null && _token!.isNotEmpty;

  static Future<void> setToken(String? token) async {
    _token = token;
    final prefs = await SharedPreferences.getInstance();
    if (token == null || token.isEmpty) {
      await prefs.remove(_tokenKey);
    } else {
      await prefs.setString(_tokenKey, token);
    }
  }

  static Map<String, String> _headers() => {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
    'Accept-Language': languageCode,
    if (_token != null && _token!.isNotEmpty) 'Authorization': 'Bearer $_token',
  };

  static Uri _uri(String path, [Map<String, String>? query]) {
    final normalized = path.startsWith('/') ? path : '/$path';
    final base = Uri.parse('${ApiConfig.baseUrl}$normalized');
    if (query == null || query.isEmpty) return base;
    return base.replace(queryParameters: query);
  }

  /// Who the saved data belongs to: 'user:{id}' once signed in, 'guest' before. Set by [AuthProvider].
  static String cacheScope = 'guest';

  /// Identical GET requests that are already on their way share one network call.
  static final Map<String, Future<http.Response>> _inflight = {};

  static Future<http.Response> _sharedGet(
    Uri uri,
    Map<String, String> headers,
  ) {
    final key =
        '${uri.toString()}|${headers['Authorization'] ?? ''}|${headers['If-None-Match'] ?? ''}';
    final existing = _inflight[key];
    if (existing != null) return existing;
    final f = http
        .get(uri, headers: headers)
        .timeout(const Duration(seconds: 20));
    _inflight[key] = f;
    f.whenComplete(() => _inflight.remove(key));
    return f;
  }

  static Future<Map<String, dynamic>> get(
    String path, {
    Map<String, String>? query,
  }) async {
    final res = await _sharedGet(_uri(path, query), _headers());
    return _decode(res);
  }

  /// Stale-while-revalidate for public GET endpoints (home layout, services, branding…):
  /// emits the saved copy at once (if any), then the fresh copy when the server has something new.
  /// A repeat open within [minGap] of the last check does not hit the network at all, and an unchanged
  /// response (HTTP 304 via ETag) costs almost nothing.
  static Stream<SwrResult> getSwr(
    String path, {
    Map<String, String>? query,
    Duration minGap = const Duration(seconds: 20),
  }) async* {
    final uri = _uri(path, query);
    final key = uri.toString();
    final cached = await ApiCache.read('public', key);
    final cachedJson = cached?.json;
    if (cachedJson != null) {
      yield SwrResult(cachedJson, fromCache: true);
      if (cached!.age < minGap) return;
    }
    try {
      final headers = _headers();
      if (cached?.etag != null) headers['If-None-Match'] = cached!.etag!;
      final res = await _sharedGet(uri, headers);
      if (res.statusCode == 304 && cachedJson != null) {
        await ApiCache.touch('public', key);
        return;
      }
      final data = _decode(res);
      await ApiCache.write('public', key, res.body, etag: res.headers['etag']);
      yield SwrResult(data, fromCache: false);
    } catch (e) {
      if (cachedJson == null) {
        rethrow; // nothing to show: let the screen handle the error
      }
    }
  }

  static Future<Map<String, dynamic>> post(
    String path, {
    Map<String, dynamic>? body,
  }) async {
    final res = await http
        .post(
          _uri(path),
          headers: _headers(),
          body: jsonEncode(body ?? const <String, dynamic>{}),
        )
        .timeout(const Duration(seconds: 20));
    return _decode(res);
  }

  static Future<Map<String, dynamic>> put(
    String path, {
    Map<String, dynamic>? body,
  }) async {
    final res = await http
        .put(
          _uri(path),
          headers: _headers(),
          body: jsonEncode(body ?? const <String, dynamic>{}),
        )
        .timeout(const Duration(seconds: 20));
    return _decode(res);
  }

  static Future<Map<String, dynamic>> delete(String path) async {
    final res = await http
        .delete(_uri(path), headers: _headers())
        .timeout(const Duration(seconds: 20));
    return _decode(res);
  }

  static Map<String, dynamic> _decode(http.Response res) {
    Map<String, dynamic> decoded = const {};
    try {
      final raw = jsonDecode(res.body);
      if (raw is Map<String, dynamic>) {
        decoded = raw;
      } else if (raw is List) {
        decoded = {'data': raw};
      }
    } catch (_) {
      if (res.statusCode >= 400) {
        throw ApiException(
          'Server error (${res.statusCode})',
          statusCode: res.statusCode,
        );
      }
    }

    if (res.statusCode >= 400) {
      String? firstValidation;
      final errs = decoded['errors'];
      if (errs is Map && errs.isNotEmpty) {
        final first = errs.values.first;
        firstValidation =
            (first is List && first.isNotEmpty ? first.first : first)
                .toString();
      }
      final msg =
          firstValidation ??
          decoded['message']?.toString() ??
          decoded['error']?.toString() ??
          'Request failed (${res.statusCode})';
      throw ApiException(
        msg,
        statusCode: res.statusCode,
        code: decoded['code']?.toString(),
      );
    }

    return decoded;
  }
}

class SwrResult {
  const SwrResult(this.data, {required this.fromCache});

  final Map<String, dynamic> data;
  final bool fromCache;
}

/// A list of records from an API answer, wherever the server put it: `data: [...]`, `data: {products: [...]}`,
/// `data: {items: [...]}` or a top-level `products` / `items`.
List<dynamic> listFrom(
  Map<String, dynamic> res, [
  List<String> keys = const ['products', 'items', 'data'],
]) {
  final d = res['data'];
  if (d is List) return d;
  if (d is Map) {
    for (final k in keys) {
      if (d[k] is List) return d[k] as List;
    }
  }
  for (final k in keys) {
    if (res[k] is List) return res[k] as List;
  }
  return const [];
}

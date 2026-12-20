import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

/// Where the server lives. Override when building: --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
const String apiBaseUrl = String.fromEnvironment(
  'API_BASE_URL',
  defaultValue: 'https://admin.yummygo.app/api',
);

class ApiException implements Exception {
  ApiException(this.message, {this.statusCode, this.code});
  final String message;
  final int? statusCode;

  /// Machine-readable error code from the server (for example NO_TECHNICIAN), when it sent one.
  final String? code;

  @override
  String toString() => message;
}

/// One small client for the technician app: bearer token, JSON in and out, errors turned into [ApiException].
class Api {
  static const _tokenKey = 'technician_auth_token';
  static String? _token;

  static Future<void> init() async {
    _token = (await SharedPreferences.getInstance()).getString(_tokenKey);
  }

  static bool get hasToken => _token != null && _token!.isNotEmpty;

  static Future<void> setToken(String? token) async {
    _token = token;
    final prefs = await SharedPreferences.getInstance();
    token == null || token.isEmpty
        ? await prefs.remove(_tokenKey)
        : await prefs.setString(_tokenKey, token);
  }

  /// The header an image request needs: photos are private and are only served to the signed-in people on the job.
  static Map<String, String> get authHeaders => {
    if (hasToken) 'Authorization': 'Bearer $_token',
  };

  /// A server path such as /api/v1/... as a full address.
  static String absolute(String path) {
    if (path.startsWith('http')) return path;
    final u = Uri.parse(apiBaseUrl);
    return '${u.scheme}://${u.host}${u.hasPort ? ':${u.port}' : ''}$path';
  }

  /// Uploads one file (a job photo) with some form fields.
  static Future<Map<String, dynamic>> postFile(
    String urlPath, {
    required String field,
    required String path,
    Map<String, String>? fields,
  }) async {
    final req = http.MultipartRequest('POST', _uri(urlPath))
      ..headers.addAll({'Accept': 'application/json', ...authHeaders})
      ..fields.addAll(fields ?? const {})
      ..files.add(await http.MultipartFile.fromPath(field, path));
    final res = await http.Response.fromStream(
      await req.send().timeout(const Duration(seconds: 60)),
    );
    return _decode(res);
  }

  static Map<String, String> _headers() => {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
    if (hasToken) 'Authorization': 'Bearer $_token',
  };

  static Uri _uri(String path, [Map<String, String>? query]) => Uri.parse(
    '$apiBaseUrl${path.startsWith('/') ? path : '/$path'}',
  ).replace(queryParameters: query?.isEmpty ?? true ? null : query);

  static Future<Map<String, dynamic>> get(
    String path, {
    Map<String, String>? query,
  }) async => _decode(
    await http
        .get(_uri(path, query), headers: _headers())
        .timeout(const Duration(seconds: 20)),
  );

  static Future<Map<String, dynamic>> post(
    String path, {
    Map<String, dynamic>? body,
  }) async => _decode(
    await http
        .post(_uri(path), headers: _headers(), body: jsonEncode(body ?? {}))
        .timeout(const Duration(seconds: 20)),
  );

  static Future<Map<String, dynamic>> put(
    String path, {
    Map<String, dynamic>? body,
  }) async => _decode(
    await http
        .put(_uri(path), headers: _headers(), body: jsonEncode(body ?? {}))
        .timeout(const Duration(seconds: 20)),
  );

  static Map<String, dynamic> _decode(http.Response res) {
    Map<String, dynamic> out = const {};
    try {
      final raw = jsonDecode(res.body);
      if (raw is Map<String, dynamic>) out = raw;
    } catch (_) {
      if (res.statusCode >= 400)
        throw ApiException(
          'Server error (${res.statusCode})',
          statusCode: res.statusCode,
        );
    }
    if (res.statusCode >= 400) {
      String? first;
      final errs = out['errors'];
      if (errs is Map && errs.isNotEmpty) {
        final v = errs.values.first;
        first = (v is List && v.isNotEmpty ? v.first : v).toString();
      }
      throw ApiException(
        first ??
            out['message']?.toString() ??
            'Something went wrong (${res.statusCode})',
        statusCode: res.statusCode,
        code: out['code']?.toString(),
      );
    }
    return out;
  }
}

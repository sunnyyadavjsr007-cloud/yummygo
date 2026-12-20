class ApiConfig {
  /// Override at build time with:
  /// flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
  static const String baseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://admin.yummygo.app/api',
  );

  static String get origin {
    final uri = Uri.tryParse(baseUrl);
    if (uri == null || !uri.hasScheme) return baseUrl;
    return '${uri.scheme}://${uri.host}${uri.hasPort ? ':${uri.port}' : ''}';
  }

  static String? resolveMedia(dynamic raw) {
    final value = raw?.toString().trim() ?? '';
    if (value.isEmpty) return null;
    if (value.startsWith('http://') || value.startsWith('https://')) {
      return value;
    }
    if (value.startsWith('/')) return '$origin$value';
    return '$origin/storage/$value';
  }
}

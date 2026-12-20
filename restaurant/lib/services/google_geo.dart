import 'dart:convert';
import 'package:http/http.dart' as http;

/// Google Geocoding / Places adapter. It answers the same calls the app used to send to
/// OpenStreetMap Nominatim and returns the same JSON shape, so the callers did not need to change.
class GoogleGeo {
  static const String key = String.fromEnvironment(
    'GOOGLE_MAPS_API_KEY',
    defaultValue: 'AIzaSyDY9R-N8xYPFbH0DuAHcAM4AIIroMbyC4k',
  );

  static Map<String, String> _address(List comps) {
    final a = <String, String>{};
    for (final c in comps) {
      if (c is! Map) continue;
      final name = '${c['long_name'] ?? c['longText'] ?? ''}';
      final types = (c['types'] as List? ?? const []).map((e) => '$e').toList();
      if (name.isEmpty) continue;
      if (types.contains('route')) a['road'] = name;
      if (types.contains('neighborhood') || types.contains('sublocality_level_2')) {
        a['neighbourhood'] = name;
      }
      if (types.contains('sublocality_level_1') || types.contains('sublocality')) {
        a['suburb'] = name;
      }
      if (types.contains('locality')) a['city'] = name;
      if (types.contains('administrative_area_level_3')) a['village'] = name;
      if (types.contains('administrative_area_level_2')) a['county'] = name;
      if (types.contains('administrative_area_level_1')) a['state'] = name;
      if (types.contains('postal_code')) a['postcode'] = name;
    }
    return a;
  }

  /// Accepts a Nominatim-style URL (`.../reverse?lat=&lon=` or `.../search?q=&limit=`).
  static Future<http.Response> get(String nominatimUrl) async {
    final u = Uri.parse(nominatimUrl);
    final q = u.queryParameters;
    try {
      if (u.path.endsWith('/reverse')) {
        final res = await http
            .get(
              Uri.https('maps.googleapis.com', '/maps/api/geocode/json', {
                'latlng': '${q['lat']},${q['lon']}',
                'language': 'en',
                'key': key,
              }),
            )
            .timeout(const Duration(seconds: 12));
        final results = ((jsonDecode(res.body) as Map)['results'] as List? ?? const [])
            .whereType<Map>()
            .toList();
        if (results.isEmpty) return http.Response('{}', 404);
        final best = results.firstWhere(
          (r) => !'${r['types']}'.contains('plus_code'),
          orElse: () => results.first,
        );
        return http.Response(
          jsonEncode({
            'display_name': best['formatted_address'] ?? '',
            'lat': q['lat'],
            'lon': q['lon'],
            'address': _address(best['address_components'] as List? ?? const []),
          }),
          200,
        );
      }
      final limit = int.tryParse(q['limit'] ?? '') ?? 6;
      final res = await http
          .post(
            Uri.https('places.googleapis.com', '/v1/places:searchText'),
            headers: {
              'Content-Type': 'application/json',
              'X-Goog-Api-Key': key,
              'X-Goog-FieldMask':
                  'places.displayName,places.formattedAddress,places.location,places.addressComponents',
            },
            body: jsonEncode({
              'textQuery': q['q'] ?? '',
              'regionCode': 'IN',
              'languageCode': 'en',
              'maxResultCount': limit.clamp(1, 20),
            }),
          )
          .timeout(const Duration(seconds: 12));
      final places = ((jsonDecode(res.body) as Map)['places'] as List? ?? const [])
          .whereType<Map>();
      final out = <Map<String, dynamic>>[];
      for (final p in places) {
        final loc = p['location'];
        if (loc is! Map) continue;
        final name = '${(p['displayName'] as Map?)?['text'] ?? ''}'.trim();
        final addr = '${p['formattedAddress'] ?? ''}'.trim();
        out.add({
          'display_name': name.isEmpty
              ? addr
              : (addr.isEmpty || addr.startsWith(name) ? addr : '$name, $addr'),
          'lat': '${loc['latitude']}',
          'lon': '${loc['longitude']}',
          'address': _address(p['addressComponents'] as List? ?? const []),
        });
      }
      return http.Response(jsonEncode(out), 200);
    } catch (_) {
      return http.Response('[]', 500);
    }
  }
}

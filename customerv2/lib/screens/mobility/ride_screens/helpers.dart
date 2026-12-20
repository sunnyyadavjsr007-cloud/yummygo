part of '../ride_screens.dart';

const _amber = Color(0xFFF59E0B);

const _ink = Color(0xFF111827);

IconData _tierIcon(String? key, String name) {
  switch ((key ?? '').toLowerCase()) {
    case 'two_wheeler':
    case 'bike':
      return Icons.two_wheeler_rounded;
    case 'electric_rickshaw':
    case 'auto':
      return Icons.electric_rickshaw_rounded;
    case 'local_taxi':
      return Icons.local_taxi_rounded;
    case 'directions_car':
      return Icons.directions_car_rounded;
  }
  final n = name.toLowerCase();
  if (n.contains('bike')) return Icons.two_wheeler_rounded;
  if (n.contains('auto')) return Icons.electric_rickshaw_rounded;
  return Icons.local_taxi_rounded;
}

String _money(num v) =>
    '${AppCurrency.symbol}${v.toStringAsFixed(AppCurrency.decimals)}';

Future<bool> _ensureLoggedIn(BuildContext context) async {
  if (ApiClient.isAuthenticated) return true;
  final ok = await Navigator.of(
    context,
  ).push<bool>(MaterialPageRoute(builder: (_) => const LoginScreen()));
  return ok == true && ApiClient.isAuthenticated;
}

void _toast(BuildContext context, String msg) {
  ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
}

const _rYellow = Color(0xFFFFCC1D);

/// Road route between two points (Google Directions). Returns null when unavailable; callers fall back to a straight line.
Future<_RouteInfo?> _fetchRoute(LatLng a, LatLng b) async {
  try {
    final uri = Uri.https('maps.googleapis.com', '/maps/api/directions/json', {
      'origin': '${a.latitude},${a.longitude}',
      'destination': '${b.latitude},${b.longitude}',
      'mode': 'driving',
      'key': MapConfig.googleKey,
    });
    final res = await http.get(uri).timeout(const Duration(seconds: 10));
    final j = jsonDecode(res.body) as Map;
    final r = (j['routes'] as List).first as Map;
    final leg = (r['legs'] as List).first as Map;
    final coords = _decodePolyline(
      '${(r['overview_polyline'] as Map)['points']}',
    );
    if (coords.isEmpty) return null;
    return _RouteInfo(
      coords,
      ((leg['distance'] as Map)['value'] as num) / 1000,
      ((leg['duration'] as Map)['value'] as num) / 60,
    );
  } catch (_) {
    return null;
  }
}

/// Google encoded-polyline decoder.
List<LatLng> _decodePolyline(String encoded) {
  final out = <LatLng>[];
  var index = 0, lat = 0, lng = 0;
  while (index < encoded.length) {
    var shift = 0, result = 0, byte;
    do {
      byte = encoded.codeUnitAt(index++) - 63;
      result |= (byte & 0x1f) << shift;
      shift += 5;
    } while (byte >= 0x20);
    lat += (result & 1) != 0 ? ~(result >> 1) : (result >> 1);
    shift = 0;
    result = 0;
    do {
      byte = encoded.codeUnitAt(index++) - 63;
      result |= (byte & 0x1f) << shift;
      shift += 5;
    } while (byte >= 0x20);
    lng += (result & 1) != 0 ? ~(result >> 1) : (result >> 1);
    out.add(LatLng(lat / 1e5, lng / 1e5));
  }
  return out;
}

String _clock(DateTime t) {
  final h = t.hour % 12 == 0 ? 12 : t.hour % 12;
  return '$h:${t.minute.toString().padLeft(2, '0')} ${t.hour >= 12 ? 'pm' : 'am'}';
}

double _kmBetween(LatLng a, LatLng b) => kmBetweenPoints(a, b);

/// Google Places (New) text search, biased to India and to [near].
Future<List<Map>> _placesTextSearch(
  String q, {
  LatLng? near,
  double radiusM = 50000,
  String? type,
  int max = 8,
}) async {
  final res = await http
      .post(
        Uri.https('places.googleapis.com', '/v1/places:searchText'),
        headers: {
          'Content-Type': 'application/json',
          'X-Goog-Api-Key': MapConfig.googleKey,
          'X-Goog-FieldMask':
              'places.displayName,places.formattedAddress,places.location,places.types',
        },
        body: jsonEncode({
          'textQuery': q,
          'regionCode': 'IN',
          'maxResultCount': max,
          if (type != null) 'includedType': type,
          if (near != null)
            'locationBias': {
              'circle': {
                'center': {
                  'latitude': near.latitude,
                  'longitude': near.longitude,
                },
                'radius': radiusM.clamp(1.0, 50000.0),
              },
            },
        }),
      )
      .timeout(const Duration(seconds: 12));
  final raw = jsonDecode(res.body);
  return raw is Map && raw['places'] is List
      ? (raw['places'] as List).whereType<Map>().toList()
      : <Map>[];
}

RidePlace? _placeFromGoogle(Map e) {
  final loc = e['location'];
  if (loc is! Map) return null;
  final lat = (loc['latitude'] as num?)?.toDouble();
  final lng = (loc['longitude'] as num?)?.toDouble();
  if (lat == null || lng == null) return null;
  final name = '${(e['displayName'] as Map?)?['text'] ?? ''}'.trim();
  final addr = '${e['formattedAddress'] ?? ''}'.trim();
  return RidePlace.fromDisplayName(
    name.isEmpty ? addr : (addr.isEmpty ? name : '$name, $addr'),
    lat,
    lng,
  );
}

Future<List<RidePlace>> _searchPlaces(String q, LatLng? near) async {
  final rows = await _placesTextSearch(q, near: near);
  final out = <RidePlace>[
    for (final e in rows) ?_placeFromGoogle(e),
  ];
  if (near != null) {
    out.sort(
      (a, b) => _kmBetween(near, a.point).compareTo(_kmBetween(near, b.point)),
    );
  }
  return out;
}

/// Nearest airport / railway station / bus station to [near], searched in widening rings
/// (about 45 km, 165 km, then 440 km). Returns the place and its straight-line distance.
Future<(RidePlace, double)?> findNearestPlace(
  String kind,
  String query,
  LatLng near,
) async {
  final type = switch (kind) {
    'airport' => 'airport',
    'railway' => 'train_station',
    'bus' => 'bus_station',
    _ => null,
  };
  try {
    // Places biases to at most 50 km; widen by searching again without bias and keeping the closest hit.
    for (final bias in const [true, false]) {
      final rows = await _placesTextSearch(
        query,
        near: bias ? near : null,
        type: type,
        max: 20,
      );
      RidePlace? best;
      var bestKm = double.infinity;
      for (final e in rows) {
        final place = _placeFromGoogle(e);
        if (place == null) continue;
        final km = _kmBetween(near, place.point);
        if (km < bestKm) {
          bestKm = km;
          best = place;
        }
      }
      if (best != null) return (best, bestKm);
    }
  } catch (_) {
    return null;
  }
  return null;
}

Future<RidePlace?> _reverseGeocode(LatLng p) async {
  try {
    final res = await http
        .get(
          Uri.https('maps.googleapis.com', '/maps/api/geocode/json', {
            'latlng': '${p.latitude},${p.longitude}',
            'key': MapConfig.googleKey,
          }),
        )
        .timeout(const Duration(seconds: 10));
    final j = jsonDecode(res.body) as Map;
    final results = j['results'];
    if (results is! List || results.isEmpty) return null;
    // Prefer a street/premise-level result over a plus-code one.
    final pick = results.whereType<Map>().firstWhere(
      (r) => !'${r['types']}'.contains('plus_code'),
      orElse: () => results.first as Map,
    );
    final display = '${pick['formatted_address'] ?? ''}';
    if (display.isEmpty) return null;
    return RidePlace.fromDisplayName(display, p.latitude, p.longitude);
  } catch (_) {
    return null;
  }
}

/// Height of a bottom sheet once laid out (used to keep the route clear of it).
double _sheetHeight(GlobalKey key, double fallback) {
  final box = key.currentContext?.findRenderObject();
  return box is RenderBox && box.hasSize ? box.size.height : fallback;
}

Widget _roundMapButton(IconData icon, VoidCallback onTap) => Material(
  color: Colors.white,
  shape: const CircleBorder(),
  elevation: 3,
  child: InkWell(
    customBorder: const CircleBorder(),
    onTap: onTap,
    child: Padding(
      padding: const EdgeInsets.all(10),
      child: Icon(icon, color: _ink, size: 22),
    ),
  ),
);

YgMarker _vehicleMarker(String id, LatLng at, String type, {double size = 30}) =>
    YgMarker(
      id: id,
      point: at,
      icon: type == 'bike'
          ? Icons.two_wheeler_rounded
          : (type == 'auto'
                ? Icons.electric_rickshaw_rounded
                : Icons.local_taxi_rounded),
      color: _ink,
      size: size,
    );


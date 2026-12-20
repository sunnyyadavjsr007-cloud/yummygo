part of '../ride_screens.dart';

/// A searchable / saveable place (drop-off or pickup).
class RidePlace {
  const RidePlace({
    required this.title,
    required this.address,
    required this.lat,
    required this.lng,
  });
  final String title;
  final String address;
  final double lat;
  final double lng;

  LatLng get point => LatLng(lat, lng);
  String get full => address.isEmpty ? title : '$title, $address';

  Map<String, dynamic> toJson() => {
    'title': title,
    'address': address,
    'lat': lat,
    'lng': lng,
  };

  factory RidePlace.fromJson(Map<String, dynamic> j) => RidePlace(
    title: '${j['title']}',
    address: '${j['address'] ?? ''}',
    lat: (j['lat'] as num).toDouble(),
    lng: (j['lng'] as num).toDouble(),
  );

  factory RidePlace.fromDisplayName(String display, double lat, double lng) {
    final parts = display
        .split(',')
        .map((e) => e.trim())
        .where((e) => e.isNotEmpty)
        .toList();
    return RidePlace(
      title: parts.isEmpty ? display : parts.first,
      address: parts.length > 1 ? parts.skip(1).join(', ') : '',
      lat: lat,
      lng: lng,
    );
  }

  bool sameAs(RidePlace o) =>
      (lat - o.lat).abs() < 0.0003 && (lng - o.lng).abs() < 0.0003;
}

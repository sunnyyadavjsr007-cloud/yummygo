import 'dart:async';
import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:http/http.dart' as http;
import 'package:provider/provider.dart';
import '../../core/app_theme.dart';
import '../../core/map_config.dart';
import '../../widgets/yg_map.dart';
import '../../models/order_models.dart';
import '../../providers/app_shell_provider.dart';
import '../../l10n/tr.dart';

/// Chunky white startup location selector:
/// 1) Ask GPS current location, 2) Manual Google Places search, 3) Manual pin-drop on real OpenStreetMap.
class LocationOnboardingScreen extends StatefulWidget {
  const LocationOnboardingScreen({super.key, this.canPop = false});

  final bool canPop;

  @override
  State<LocationOnboardingScreen> createState() =>
      _LocationOnboardingScreenState();
}

class _LocationOnboardingScreenState extends State<LocationOnboardingScreen> {
  final _searchCtrl = TextEditingController();
  final _mapCtrl = YgMapController();
  Timer? _debounce;
  Timer? _reverseDebounce;

  LatLng _center = const LatLng(25.6093, 85.1376);
  String _label = tr('Move map or tap GPS');
  String _addressLine = tr('Drag the map pin or search your area above');
  String? _city;
  bool _locatingGps = false;
  bool _searching = false;
  bool _resolvingPin = false;
  List<_Place> _results = const [];

  @override
  void initState() {
    super.initState();
    final existing = context.read<AppShellProvider>().selectedAddress;
    if (existing != null &&
        existing.latitude != null &&
        existing.longitude != null) {
      _center = LatLng(existing.latitude!, existing.longitude!);
      _label = existing.label;
      _addressLine = existing.addressLine;
      _city = existing.city;
    } else {
      _reverseGeocode(_center);
    }
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _reverseDebounce?.cancel();
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _useCurrentLocation() async {
    setState(() => _locatingGps = true);
    try {
      final serviceEnabled = await Geolocator.isLocationServiceEnabled();
      if (!serviceEnabled) {
        _showMsg(
          tr('Location services are disabled. Please enable GPS or pick on map.'),
        );
        return;
      }

      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (permission == LocationPermission.denied ||
          permission == LocationPermission.deniedForever) {
        _showMsg(
          tr('Location permission denied. You can search or pick manually on the map.'),
        );
        return;
      }

      final pos = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(
          accuracy: LocationAccuracy.high,
          timeLimit: Duration(seconds: 12),
        ),
      );
      final pt = LatLng(pos.latitude, pos.longitude);
      if (!mounted) return;
      setState(() {
        _center = pt;
        _results = const [];
      });
      _mapCtrl.move(pt, 16.0);
      await _reverseGeocode(pt);
    } catch (_) {
      _showMsg(tr('Could not get GPS fix. You can search or drag the map pin.'));
    } finally {
      if (mounted) setState(() => _locatingGps = false);
    }
  }

  void _onSearchChanged(String query) {
    _debounce?.cancel();
    final trimmed = query.trim();
    if (trimmed.length < 3) {
      setState(() {
        _results = const [];
        _searching = false;
      });
      return;
    }
    _debounce = Timer(const Duration(milliseconds: 450), () async {
      if (!mounted) return;
      setState(() => _searching = true);
      try {
        final res = await http
            .post(
              Uri.https('places.googleapis.com', '/v1/places:searchText'),
              headers: {
                'Content-Type': 'application/json',
                'X-Goog-Api-Key': MapConfig.googleKey,
                'X-Goog-FieldMask':
                    'places.displayName,places.formattedAddress,places.location,places.addressComponents',
              },
              body: jsonEncode({
                'textQuery': trimmed,
                'regionCode': 'IN',
                'maxResultCount': 6,
                'locationBias': {
                  'circle': {
                    'center': {
                      'latitude': _center.latitude,
                      'longitude': _center.longitude,
                    },
                    'radius': 50000.0,
                  },
                },
              }),
            )
            .timeout(const Duration(seconds: 10));
        if (res.statusCode == 200) {
          final body = jsonDecode(res.body);
          final list = body is Map ? (body['places'] as List? ?? const []) : const [];
          final parsed = list
              .whereType<Map>()
              .map((m) => _Place.fromGoogle(Map<String, dynamic>.from(m)))
              .whereType<_Place>()
              .toList();
          if (mounted) setState(() => _results = parsed);
        }
      } catch (_) {
      } finally {
        if (mounted) setState(() => _searching = false);
      }
    });
  }

  Future<void> _reverseGeocode(LatLng pt) async {
    setState(() => _resolvingPin = true);
    try {
      final res = await http
          .get(
            Uri.https('maps.googleapis.com', '/maps/api/geocode/json', {
              'latlng':
                  '${pt.latitude.toStringAsFixed(6)},${pt.longitude.toStringAsFixed(6)}',
              'key': MapConfig.googleKey,
            }),
          )
          .timeout(const Duration(seconds: 10));
      if (res.statusCode == 200) {
        final data = jsonDecode(res.body) as Map<String, dynamic>;
        final results = (data['results'] as List? ?? const []).whereType<Map>().toList();
        if (results.isNotEmpty) {
          final best = results.firstWhere(
            (r) => !'${r['types']}'.contains('plus_code'),
            orElse: () => results.first,
          );
          String? comp(List<String> types) {
            for (final c in (best['address_components'] as List? ?? const [])) {
              if (c is Map && (c['types'] as List? ?? const []).any(types.contains)) {
                return '${c['long_name']}';
              }
            }
            return null;
          }

          final label =
              comp(['sublocality_level_1', 'sublocality', 'neighborhood']) ??
              comp(['route']) ??
              comp(['locality']) ??
              tr('Selected Location');
          final city = comp(['locality']) ?? comp(['administrative_area_level_2']);
          final display =
              '${best['formatted_address'] ?? '${pt.latitude.toStringAsFixed(4)}, ${pt.longitude.toStringAsFixed(4)}'}';
          if (mounted) {
            setState(() {
              _label = label;
              _addressLine = display;
              _city = city;
              _resolvingPin = false;
            });
          }
          return;
        }
      }
    } catch (_) {}

    if (mounted) {
      setState(() {
        _label = tr('Pinned Location');
        _addressLine =
            tr('Lat {0}, Lng {1}', [pt.latitude.toStringAsFixed(5), pt.longitude.toStringAsFixed(5)]);
        _resolvingPin = false;
      });
    }
  }

  void _selectSearchResult(_Place place) {
    FocusScope.of(context).unfocus();
    final pt = LatLng(place.lat, place.lng);
    setState(() {
      _center = pt;
      _label = place.title;
      _addressLine = place.subtitle;
      _city = place.city;
      _results = const [];
      _searchCtrl.text = place.title;
    });
    _mapCtrl.move(pt, 16.0);
  }

  Future<void> _confirmLocation() async {
    final address = AddressModel(
      id: 0, // not saved on the server: orders send the text + coordinates
      label: _label,
      addressLine: _addressLine,
      city: _city,
      latitude: _center.latitude,
      longitude: _center.longitude,
      isDefault: true,
    );
    await context.read<AppShellProvider>().confirmLocation(address);
    if (mounted && widget.canPop) {
      Navigator.of(context).pop(address);
    }
  }

  void _showMsg(String text) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.white,
      body: SafeArea(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // 1. Chunky White Header
            Padding(
              padding: const EdgeInsets.fromLTRB(18, 14, 18, 10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      if (widget.canPop) ...[
                        GestureDetector(
                          onTap: () => Navigator.of(context).pop(),
                          child: Container(
                            width: 40,
                            height: 40,
                            decoration: BoxDecoration(
                              color: const Color(0xFFF3F4F6),
                              borderRadius: BorderRadius.circular(14),
                              border: Border.all(
                                color: const Color(0xFFE5E7EB),
                                width: 1.5,
                              ),
                            ),
                            child: const Icon(
                              Icons.arrow_back_rounded,
                              size: 20,
                              color: AppTheme.ink,
                            ),
                          ),
                        ),
                        const SizedBox(width: 12),
                      ],
                      Expanded(
                        child: Text(
                          tr('Set Your Location'),
                          style: TextStyle(
                            fontSize: 24,
                            fontWeight: FontWeight.w900,
                            color: AppTheme.ink,
                            letterSpacing: -0.6,
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Text(
                    tr('Use GPS, search manually, or drag the pin on the map.'),
                    style: TextStyle(
                      fontSize: 13.5,
                      fontWeight: FontWeight.w600,
                      color: AppTheme.muted,
                    ),
                  ),
                  const SizedBox(height: 14),

                  // 2. Chunky Search Bar (Google Places live search)
                  Container(
                    decoration: BoxDecoration(
                      color: const Color(0xFFF8FAFC),
                      borderRadius: BorderRadius.circular(18),
                      border: Border.all(
                        color: const Color(0xFFE2E8F0),
                        width: 2,
                      ),
                    ),
                    child: TextField(
                      controller: _searchCtrl,
                      onChanged: _onSearchChanged,
                      style: const TextStyle(
                        fontSize: 14.5,
                        fontWeight: FontWeight.w700,
                        color: AppTheme.ink,
                      ),
                      decoration: InputDecoration(
                        prefixIcon: const Icon(
                          Icons.search_rounded,
                          color: AppTheme.ink,
                          size: 22,
                        ),
                        suffixIcon: _searching
                            ? const Padding(
                                padding: EdgeInsets.all(12),
                                child: SizedBox(
                                  width: 18,
                                  height: 18,
                                  child: CircularProgressIndicator(
                                    strokeWidth: 2.2,
                                  ),
                                ),
                              )
                            : _searchCtrl.text.isNotEmpty
                            ? IconButton(
                                icon: const Icon(Icons.close_rounded, size: 19),
                                onPressed: () {
                                  _searchCtrl.clear();
                                  setState(() => _results = const []);
                                },
                              )
                            : null,
                        hintText: tr('Search area, street, or landmark…'),
                        hintStyle: const TextStyle(
                          color: AppTheme.muted,
                          fontWeight: FontWeight.w600,
                        ),
                        border: InputBorder.none,
                        contentPadding: const EdgeInsets.symmetric(
                          horizontal: 14,
                          vertical: 15,
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(height: 10),

                  // 3. Chunky GPS Current Location Button
                  GestureDetector(
                    onTap: _locatingGps ? null : _useCurrentLocation,
                    child: Container(
                      width: double.infinity,
                      padding: const EdgeInsets.symmetric(
                        horizontal: 16,
                        vertical: 13,
                      ),
                      decoration: BoxDecoration(
                        color: const Color(0xFFECFDF5),
                        borderRadius: BorderRadius.circular(18),
                        border: Border.all(
                          color: AppTheme.qcGreen.withValues(alpha: 0.4),
                          width: 2,
                        ),
                      ),
                      child: Row(
                        children: [
                          Container(
                            width: 34,
                            height: 34,
                            decoration: BoxDecoration(
                              color: AppTheme.qcGreen,
                              borderRadius: BorderRadius.circular(11),
                            ),
                            child: _locatingGps
                                ? const Padding(
                                    padding: EdgeInsets.all(8),
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2.2,
                                      color: Colors.white,
                                    ),
                                  )
                                : const Icon(
                                    Icons.my_location_rounded,
                                    color: Colors.white,
                                    size: 18,
                                  ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  _locatingGps
                                      ? tr('Detecting your GPS location…')
                                      : tr('Use Current Location'),
                                  style: const TextStyle(
                                    fontSize: 14.5,
                                    fontWeight: FontWeight.w900,
                                    color: AppTheme.qcGreen,
                                  ),
                                ),
                                Text(
                                  tr('Using device GPS + Google Maps'),
                                  style: TextStyle(
                                    fontSize: 11.5,
                                    fontWeight: FontWeight.w600,
                                    color: AppTheme.muted,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          const Icon(
                            Icons.chevron_right_rounded,
                            color: AppTheme.qcGreen,
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),

            // 4. Live Search Results OR Interactive Google Map Pin Picker
            Expanded(
              child: _results.isNotEmpty
                  ? ListView.separated(
                      padding: const EdgeInsets.fromLTRB(18, 4, 18, 16),
                      itemCount: _results.length,
                      separatorBuilder: (_, _) => const SizedBox(height: 8),
                      itemBuilder: (_, i) {
                        final place = _results[i];
                        return GestureDetector(
                          onTap: () => _selectSearchResult(place),
                          child: Container(
                            padding: const EdgeInsets.all(14),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(16),
                              border: Border.all(
                                color: const Color(0xFFE5E7EB),
                                width: 1.6,
                              ),
                            ),
                            child: Row(
                              children: [
                                const Icon(
                                  Icons.location_on_rounded,
                                  color: AppTheme.qcGreen,
                                ),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        place.title,
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(
                                          fontWeight: FontWeight.w900,
                                          fontSize: 14,
                                          color: AppTheme.ink,
                                        ),
                                      ),
                                      Text(
                                        place.subtitle,
                                        maxLines: 2,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(
                                          fontSize: 11.5,
                                          color: AppTheme.muted,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              ],
                            ),
                          ),
                        );
                      },
                    )
                  : Padding(
                      padding: const EdgeInsets.fromLTRB(18, 4, 18, 12),
                      child: Container(
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(24),
                          border: Border.all(
                            color: const Color(0xFFE2E8F0),
                            width: 2.2,
                          ),
                        ),
                        clipBehavior: Clip.antiAlias,
                        child: Stack(
                          children: [
                            YgMap(
                              controller: _mapCtrl,
                              initialCenter: _center,
                              initialZoom: 15.0,
                              onUserMove: (c) => _center = c,
                              onUserMoveEnd: (c) {
                                _center = c;
                                _reverseDebounce?.cancel();
                                _reverseDebounce = Timer(
                                  const Duration(milliseconds: 350),
                                  () => _reverseGeocode(_center),
                                );
                              },
                            ),

                            // Fixed Center Drop Pin
                            const Center(
                              child: Padding(
                                padding: EdgeInsets.only(bottom: 34),
                                child: Icon(
                                  Icons.location_on_rounded,
                                  size: 46,
                                  color: Color(0xFFDC2626),
                                ),
                              ),
                            ),

                            // Helper Pill at Top of Map
                            Positioned(
                              top: 12,
                              left: 12,
                              right: 12,
                              child: Center(
                                child: Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 14,
                                    vertical: 7,
                                  ),
                                  decoration: BoxDecoration(
                                    color: const Color(0xFF111827),
                                    borderRadius: BorderRadius.circular(99),
                                  ),
                                  child: Text(
                                    tr('Move map to adjust your exact pin'),
                                    style: TextStyle(
                                      color: Colors.white,
                                      fontSize: 11.5,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
            ),

            // 5. Chunky White Bottom Confirm Card
            Container(
              padding: const EdgeInsets.fromLTRB(18, 14, 18, 18),
              decoration: const BoxDecoration(
                color: Colors.white,
                border: Border(
                  top: BorderSide(color: Color(0xFFE5E7EB), width: 2),
                ),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Row(
                    children: [
                      Container(
                        width: 40,
                        height: 40,
                        decoration: BoxDecoration(
                          color: const Color(0xFFF3F4F6),
                          borderRadius: BorderRadius.circular(13),
                        ),
                        child: _resolvingPin
                            ? const Padding(
                                padding: EdgeInsets.all(10),
                                child: CircularProgressIndicator(
                                  strokeWidth: 2.2,
                                ),
                              )
                            : const Icon(
                                Icons.place_rounded,
                                color: AppTheme.qcGreen,
                                size: 22,
                              ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              _label,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontSize: 16,
                                fontWeight: FontWeight.w900,
                                color: AppTheme.ink,
                              ),
                            ),
                            Text(
                              _addressLine,
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                                color: AppTheme.muted,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  SizedBox(
                    width: double.infinity,
                    height: 54,
                    child: FilledButton(
                      onPressed: _confirmLocation,
                      style: FilledButton.styleFrom(
                        backgroundColor: const Color(0xFF111827),
                        foregroundColor: Colors.white,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(18),
                        ),
                      ),
                      child: Text(
                        tr('Confirm Location  →'),
                        style: TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.w900,
                          letterSpacing: -0.2,
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Place {
  const _Place({
    required this.title,
    required this.subtitle,
    required this.lat,
    required this.lng,
    this.city,
  });

  final String title;
  final String subtitle;
  final double lat;
  final double lng;
  final String? city;

  static _Place? fromGoogle(Map<String, dynamic> j) {
    final loc = j['location'];
    if (loc is! Map) return null;
    final name = '${(j['displayName'] as Map?)?['text'] ?? ''}'.trim();
    final addr = '${j['formattedAddress'] ?? ''}'.trim();
    String? city;
    for (final c in (j['addressComponents'] as List? ?? const [])) {
      if (c is Map && (c['types'] as List? ?? const []).contains('locality')) {
        city = '${c['longText']}';
        break;
      }
    }
    return _Place(
      title: name.isNotEmpty ? name : tr('Selected Place'),
      subtitle: addr.isEmpty ? name : addr,
      lat: (loc['latitude'] as num).toDouble(),
      lng: (loc['longitude'] as num).toDouble(),
      city: city,
    );
  }
}

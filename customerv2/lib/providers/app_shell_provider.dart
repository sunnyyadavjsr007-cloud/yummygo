import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:http/http.dart' as http;
import '../core/map_config.dart';
import '../widgets/yg_map.dart' show LatLng;
import 'package:shared_preferences/shared_preferences.dart';
import '../core/api_cache.dart';
import '../core/api_client.dart';
import '../core/api_config.dart';
import '../core/app_theme.dart';
import '../models/order_models.dart';
import '../models/service_model.dart';

class AppShellProvider extends ChangeNotifier {
  static const _kLocLabel = 'v2_loc_label';
  static const _kLocLine = 'v2_loc_line';
  static const _kLocCity = 'v2_loc_city';
  static const _kLocLat = 'v2_loc_lat';
  static const _kLocLng = 'v2_loc_lng';

  List<ServiceTabModel> _services = [];
  String _activeServiceSlug = 'food';
  bool _servicePicked = false; // the user tapped a tab: stop following the admin's default screen
  Map<String, dynamic> _defaultCardDesign = const {};
  AddressModel? _selectedAddress;
  String _appName = 'YummyGo';
  String? _appLogo;
  String? _appIcon;
  bool _loading = true;
  bool _hasConfirmedLocation = false;
  int _locationVersion = 0;

  List<ServiceTabModel> get services => _services;

  /// Tabs for the home header: only services the admin shows there, in the admin's sort order.
  List<ServiceTabModel> get headerServices {
    final shown = _services.where((s) => s.headerVisible).toList();
    return shown.isEmpty ? _services : shown;
  }
  String get activeServiceSlug => _activeServiceSlug;
  Map<String, dynamic> get defaultCardDesign => _defaultCardDesign;
  AddressModel? get selectedAddress => _selectedAddress;
  String get appName => _appName;
  String? get appLogo => _appLogo;
  String? get appIcon => _appIcon;
  bool get loading => _loading;
  bool get hasConfirmedLocation => _hasConfirmedLocation;
  int get locationVersion => _locationVersion;

  // ---------------------------------------------------------------------------
  // Live GPS position, used by rides: pickup, nearby vehicles, recents, Go Places.
  // Delivery (Quick / Food / Services) keeps using the saved delivery address; for a ride the rider is
  // wherever they are standing, unless they explicitly chose a different pickup.
  // ---------------------------------------------------------------------------
  LatLng? _livePoint;
  String? _liveTitle;
  String? _liveLine;
  bool _liveBusy = false;
  bool _userPickedPickup = false;
  DateTime? _liveAt;
  int _liveVersion = 0;

  bool get liveBusy => _liveBusy;
  bool get ridePickupIsLive => !_userPickedPickup && _livePoint != null;

  LatLng? get ridePickupPoint {
    if (ridePickupIsLive) return _livePoint;
    final a = _selectedAddress;
    if (a != null && a.latitude != null && a.longitude != null) {
      return LatLng(a.latitude!, a.longitude!);
    }
    return _livePoint;
  }

  String get ridePickupTitle {
    if (ridePickupIsLive) return _liveTitle ?? 'Current location';
    return _selectedAddress?.label ??
        (_livePoint != null ? (_liveTitle ?? 'Current location') : 'Pickup');
  }

  String get ridePickupLine {
    if (ridePickupIsLive) return _liveLine ?? '';
    return _selectedAddress?.addressLine ?? (_liveLine ?? '');
  }

  /// Changes whenever the ride pickup changes (new GPS fix or a different chosen address).
  int get rideLocationVersion => _locationVersion * 100000 + _liveVersion;

  /// Asks the device where it is now. Safe to call often: a fix younger than two minutes is reused.
  Future<bool> refreshLivePosition({bool force = false}) async {
    if (_liveBusy) return _livePoint != null;
    if (!force &&
        _liveAt != null &&
        DateTime.now().difference(_liveAt!) < const Duration(minutes: 2)) {
      return _livePoint != null;
    }
    _liveBusy = true;
    notifyListeners();
    var ok = false;
    try {
      if (await Geolocator.isLocationServiceEnabled()) {
        var perm = await Geolocator.checkPermission();
        if (perm == LocationPermission.denied) {
          perm = await Geolocator.requestPermission();
        }
        if (perm != LocationPermission.denied &&
            perm != LocationPermission.deniedForever) {
          Position? pos;
          try {
            pos = await Geolocator.getCurrentPosition(
              locationSettings: const LocationSettings(
                accuracy: LocationAccuracy.high,
                timeLimit: Duration(seconds: 10),
              ),
            );
          } catch (_) {
            pos = await Geolocator.getLastKnownPosition();
          }
          if (pos != null) {
            _livePoint = LatLng(pos.latitude, pos.longitude);
            _liveAt = DateTime.now();
            _userPickedPickup = false;
            ok = true;
            await _reverseLive(_livePoint!);
            _liveVersion++;
          }
        }
      }
    } catch (_) {
    } finally {
      _liveBusy = false;
      notifyListeners();
    }
    return ok;
  }

  Future<void> _reverseLive(LatLng p) async {
    try {
      final res = await http
          .get(
            Uri.https('maps.googleapis.com', '/maps/api/geocode/json', {
              'latlng': '${p.latitude},${p.longitude}',
              'key': MapConfig.googleKey,
            }),
          )
          .timeout(const Duration(seconds: 8));
      final j = jsonDecode(res.body) as Map;
      final results = (j['results'] as List? ?? const []).whereType<Map>().toList();
      if (results.isEmpty) throw StateError('no result');
      final best = results.firstWhere(
        (r) => !'${r['types']}'.contains('plus_code'),
        orElse: () => results.first,
      );
      String? comp(List<String> types) {
        for (final c in (best['address_components'] as List? ?? const [])) {
          if (c is Map && (c['types'] as List? ?? const []).any(types.contains)) {
            return '${c['long_name']}'.trim();
          }
        }
        return null;
      }

      final title =
          comp(['sublocality_level_1', 'sublocality', 'neighborhood']) ??
          comp(['locality']) ??
          'Current location';
      _liveTitle = title;
      _liveLine = '${best['formatted_address'] ?? title}';
    } catch (_) {
      _liveTitle ??= 'Current location';
      _liveLine ??= 'Current location';
    }
  }

  Map<String, String> get locationQuery {
    final a = _selectedAddress;
    if (a == null || a.latitude == null || a.longitude == null) {
      return const {};
    }
    return {
      'lat': a.latitude!.toStringAsFixed(6),
      'lng': a.longitude!.toStringAsFixed(6),
    };
  }

  ServiceTabModel get activeService {
    return _services.firstWhere(
      (s) => s.slug == _activeServiceSlug,
      orElse: () => _services.isNotEmpty
          ? _services.first
          : const ServiceTabModel(
              slug: 'grocery',
              name: 'Express',
              headerLabel: 'Express',
              headerColor: AppTheme.qcGreen,
            ),
    );
  }

  Future<void> bootstrap() async {
    _loading = true;
    notifyListeners();

    await _hydrateSavedLocation();
    // Saved copies first: if the phone already knows the services, the app shows them straight away and the
    // network only refreshes them in the background.
    await _applySavedStartupData();
    if (_services.isNotEmpty) {
      _loading = false;
      notifyListeners();
    }
    await Future.wait([
      _loadServices(),
      _loadBranding(),
      _loadDefaultProductCard(),
      _loadDefaultAddress(),
    ]);

    _loading = false;
    notifyListeners();
  }

  Future<void> _applySavedStartupData() async {
    try {
      final services = (await ApiCache.read(
        'public',
        Uri.parse('${ApiConfig.baseUrl}/services').toString(),
      ))?.json;
      if (services != null) _applyServices(services);
      final branding = (await ApiCache.read(
        'public',
        Uri.parse('${ApiConfig.baseUrl}/app/branding').toString(),
      ))?.json;
      if (branding != null) _applyBranding(branding);
      final card = (await ApiCache.read(
        'public',
        Uri.parse('${ApiConfig.baseUrl}/v2/product-card-designs').toString(),
      ))?.json;
      if (card != null) _applyDefaultCard(card);
    } catch (_) {}
  }

  Future<void> _hydrateSavedLocation() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final label = prefs.getString(_kLocLabel);
      final line = prefs.getString(_kLocLine);
      if (label != null && label.isNotEmpty && line != null) {
        _selectedAddress = AddressModel(
          id: 0,
          label: label,
          addressLine: line,
          city: prefs.getString(_kLocCity),
          latitude: prefs.getDouble(_kLocLat),
          longitude: prefs.getDouble(_kLocLng),
          isDefault: true,
        );
        _hasConfirmedLocation = true;
      }
    } catch (_) {}
  }

  Future<void> confirmLocation(AddressModel address) async {
    _selectedAddress = address;
    _hasConfirmedLocation = true;
    _userPickedPickup = true;
    _locationVersion++;
    notifyListeners();
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_kLocLabel, address.label);
      await prefs.setString(_kLocLine, address.addressLine);
      if (address.city != null) {
        await prefs.setString(_kLocCity, address.city!);
      }
      if (address.latitude != null) {
        await prefs.setDouble(_kLocLat, address.latitude!);
      }
      if (address.longitude != null) {
        await prefs.setDouble(_kLocLng, address.longitude!);
      }
    } catch (_) {}
  }

  Future<void> _loadServices() async {
    try {
      await for (final r in ApiClient.getSwr(
        '/services',
        minGap: const Duration(seconds: 60),
      )) {
        if (!r.fromCache) _applyServices(r.data);
      }
    } catch (_) {}
    if (_services.isEmpty) _applyServices(const {});
    notifyListeners();
  }

  void _applyServices(Map<String, dynamic> res) {
    final loaded = <ServiceTabModel>[];
    final raw = res['data'] as List? ?? const [];
    for (final item in raw) {
      if (item is Map) {
        loaded.add(ServiceTabModel.fromJson(Map<String, dynamic>.from(item)));
      }
    }

    // Stable sort keeps the server's order for equal values.
    final indexed = loaded.asMap().entries.toList()
      ..sort((a, b) {
        final c = a.value.sortOrder.compareTo(b.value.sortOrder);
        return c != 0 ? c : a.key.compareTo(b.key);
      });
    loaded
      ..clear()
      ..addAll(indexed.map((e) => e.value));

    if (loaded.isEmpty) {
      loaded.addAll(const [
        ServiceTabModel(
          slug: 'grocery',
          name: 'Quick Commerce',
          headerLabel: 'Quick',
          headerColor: AppTheme.qcGreen,
        ),
        ServiceTabModel(
          slug: 'food',
          name: 'Food Delivery',
          headerLabel: 'Food',
          headerColor: AppTheme.foodCoral,
        ),
        ServiceTabModel(
          slug: 'parcel',
          name: 'Ride & Parcel',
          headerLabel: 'Ride & Parcel',
          headerColor: Color(0xFFF59E0B),
        ),
        ServiceTabModel(
          slug: 'services',
          name: 'Service Booking',
          headerLabel: 'Services',
          headerColor: AppTheme.servicesViolet,
          isTemplateOnly: true,
        ),
      ]);
    }

    _services = loaded;
    // The app opens on the service chosen in Admin -> Services (default screen) until the user picks a tab.
    final def = '${res['default_service'] ?? ''}';
    if (!_servicePicked && def.isNotEmpty && _services.any((s) => s.slug == def)) {
      _activeServiceSlug = def;
    }
    if (!_services.any((s) => s.slug == _activeServiceSlug)) {
      _activeServiceSlug = _services.first.slug;
    }
  }

  bool _codEnabled = true;
  List<String> _paymentGateways = const [];

  /// Payment options the admin has switched on (Cash on Delivery / online gateways).
  bool get codEnabled => _codEnabled;
  List<String> get paymentGateways => _paymentGateways;

  Future<void> _loadBranding() async {
    try {
      await for (final r in ApiClient.getSwr(
        '/app/branding',
        minGap: const Duration(minutes: 5),
      )) {
        if (!r.fromCache) {
          _applyBranding(r.data);
          notifyListeners();
        }
      }
    } catch (_) {}
  }

  void _applyBranding(Map<String, dynamic> res) {
    final data = res['data'] is Map ? res['data'] as Map : res;
    AppCurrency.apply(data);
    if (data['cod_enabled'] != null) {
      _codEnabled = '${data['cod_enabled']}' == 'true' || '${data['cod_enabled']}' == '1';
    }
    if (data['payment_gateways'] is List) {
      _paymentGateways = [
        for (final g in data['payment_gateways'] as List)
          if (g is Map && g['key'] != null) '${g['key']}'.toLowerCase(),
      ];
    }
    AppRegion.apply(data);
    final name = data['app_name'] ?? data['site_name'] ?? data['name'];
    if (name != null && name.toString().trim().isNotEmpty) {
      _appName = name.toString().trim();
    }
    final logo = ApiConfig.resolveMedia(data['app_logo'] ?? data['logo']);
    if (logo != null && logo.isNotEmpty) _appLogo = logo;
    final icon = ApiConfig.resolveMedia(data['app_icon']);
    if (icon != null && icon.isNotEmpty) _appIcon = icon;
  }

  Future<void> _loadDefaultProductCard() async {
    try {
      await for (final r in ApiClient.getSwr(
        '/v2/product-card-designs',
        minGap: const Duration(minutes: 2),
      )) {
        if (!r.fromCache) {
          _applyDefaultCard(r.data);
          notifyListeners();
        }
      }
    } catch (_) {}
  }

  void _applyDefaultCard(Map<String, dynamic> res) {
    if (res['default'] is Map) {
      _defaultCardDesign = Map<String, dynamic>.from(res['default'] as Map);
    }
  }

  Future<void> _loadDefaultAddress() async {
    if (!ApiClient.isAuthenticated) return;
    try {
      final res = await ApiClient.get('/addresses');
      final list = (res['data'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => AddressModel.fromJson(Map<String, dynamic>.from(e)))
          .toList();
      if (list.isNotEmpty) {
        _selectedAddress = list.firstWhere(
          (a) => a.isDefault,
          orElse: () => list.first,
        );
      }
    } catch (_) {}
  }

  void selectService(String slug) {
    _servicePicked = true;
    if (_activeServiceSlug == slug) return;
    _activeServiceSlug = slug;
    notifyListeners();
  }

  void selectAddress(AddressModel address) {
    confirmLocation(address);
  }
}

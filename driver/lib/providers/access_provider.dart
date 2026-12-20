import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../services/driver_access_service.dart';

/// Which set of screens the driver sees. A driver enabled for Delivery keeps today's dashboard, one enabled for Ride & Parcel
/// gets the ride screens, one with both can switch, and one with neither is sent to ask for access.
class AccessProvider extends ChangeNotifier {
  AccessProvider({DriverAccessService? service}) : _service = service ?? DriverAccessService();

  static const _lastKey = 'driver_last_product';
  static const askForAccess = 'access';

  /// Switched on, but the driver's vehicle allows none of it: the driver is sent to My vehicle.
  static const needsVehicle = 'vehicle';

  final DriverAccessService _service;

  AccessSummary? _summary;
  String? _chosen;
  bool _loading = false;
  Object? _error;

  AccessSummary? get summary => _summary;
  bool get loading => _loading;
  Object? get error => _error;

  /// 'delivery', 'ride_parcel' or 'access'.
  String get shell => resolveShell(_summary, _chosen);

  /// The services this driver is enabled for (more than one means a switch is shown).
  List<String> get open => _summary?.open ?? const [DriverProduct.delivery];

  @visibleForTesting
  static String resolveShell(AccessSummary? s, String? chosen) {
    // Unknown (first load, or no network): never lock out a driver who was working a moment ago.
    if (s == null) return DriverProduct.delivery;
    if (s.open.isEmpty) return s.allBlockedByVehicle ? needsVehicle : askForAccess;
    if (chosen != null && s.open.contains(chosen)) return chosen;
    return s.open.contains(DriverProduct.delivery) ? DriverProduct.delivery : s.open.first;
  }

  Future<void> restoreChoice() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      _chosen = prefs.getString(_lastKey);
    } catch (_) {}
  }

  Future<void> load() async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      _summary = await _service.summary();
    } catch (e) {
      _error = e; // keep what we knew
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  /// Forgets the previous driver's answer (on login), so nothing carries over between accounts.
  void reset() {
    _summary = null;
    _error = null;
  }

  Future<void> choose(String product) async {
    _chosen = product;
    notifyListeners();
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_lastKey, product);
    } catch (_) {}
  }

  void apply(AccessSummary s) {
    _summary = s;
    notifyListeners();
  }
}

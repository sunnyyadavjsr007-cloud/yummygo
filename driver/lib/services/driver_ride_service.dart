import 'api_service.dart';
import 'driver_access_service.dart' show SubscriptionApi, ServerSubscriptionApi;

/// One ride or rental request, as the driver sees it.
class RideJob {
  const RideJob({
    required this.id,
    required this.rideNumber,
    required this.status,
    required this.vehicleName,
    required this.pickup,
    required this.drop,
    required this.distanceKm,
    required this.fare,
    required this.paymentMethod,
    required this.bookingType,
    this.pickupLat,
    this.pickupLng,
    this.dropLat,
    this.dropLng,
    this.customerName,
    this.customerPhone,
    this.driverId,
    this.scheduledAt,
    this.surge = 1,
  });

  final int id;
  final String rideNumber;
  final String status;
  final String vehicleName;
  final String pickup;
  final String drop;
  final double distanceKm;
  final double fare;
  final String paymentMethod;
  final String bookingType;
  final double? pickupLat;
  final double? pickupLng;
  final double? dropLat;
  final double? dropLng;
  final String? customerName;
  final String? customerPhone;
  final int? driverId;
  final DateTime? scheduledAt;
  final double surge;

  bool get isRental => bookingType == 'rental';
  bool get isOpen => driverId == null && (status == 'pending' || status == 'scheduled');
  bool isMine(int? me) => me != null && driverId == me;

  /// What the driver does next, and the status the server expects for it.
  RideStep? get nextStep => switch (status) {
    'accepted' => const RideStep('I have arrived', 'pick_up'),
    'pick_up' => const RideStep('Start trip', 'ongoing', needsPin: true),
    'ongoing' => const RideStep('Complete trip', 'completed'),
    _ => null,
  };

  bool get canCancel => status == 'accepted' || status == 'pick_up';

  factory RideJob.fromJson(Map j) {
    final customer = j['customer'] is Map ? j['customer'] as Map : const {};
    final driver = j['driver'] is Map ? j['driver'] as Map : const {};
    double? d(dynamic v) => double.tryParse('$v');
    return RideJob(
      id: int.parse('${j['id']}'),
      rideNumber: '${j['ride_number'] ?? ''}',
      status: '${j['status'] ?? ''}',
      vehicleName: '${j['vehicle_name'] ?? 'Ride'}',
      pickup: '${j['pickup_address'] ?? ''}',
      drop: '${j['drop_address'] ?? ''}',
      distanceKm: d(j['distance_km']) ?? 0,
      fare: d(j['fare']) ?? 0,
      paymentMethod: '${j['payment_method'] ?? ''}',
      bookingType: '${j['booking_type'] ?? 'ride'}',
      pickupLat: d(j['pickup_lat']),
      pickupLng: d(j['pickup_lng']),
      dropLat: d(j['drop_lat']),
      dropLng: d(j['drop_lng']),
      customerName: customer['name']?.toString(),
      customerPhone: customer['phone']?.toString(),
      driverId: int.tryParse('${driver['id'] ?? ''}'),
      scheduledAt: DateTime.tryParse('${j['scheduled_at'] ?? ''}')?.toLocal(),
      surge: d(j['surge_multiplier']) ?? 1,
    );
  }
}

class RideStep {
  const RideStep(this.label, this.status, {this.needsPin = false});

  final String label;
  final String status;
  final bool needsPin;
}

class DriverRideService {
  DriverRideService([SubscriptionApi? api]) : _api = api ?? ServerSubscriptionApi();

  final SubscriptionApi _api;

  List<RideJob> _jobs(Map<String, dynamic> res) => (res['data'] as List? ?? const [])
      .whereType<Map>()
      .map(RideJob.fromJson)
      .toList();

  /// Tells the server the driver is available for rides (or not), so rides can be assigned to them without a gig.
  Future<void> setOnline(bool online) async {
    await _api.post('/driver/toggle-status', {'is_online': online, 'service_mode': 'ride'});
  }

  /// Where the driver is, so the nearest driver can be picked.
  Future<void> reportLocation(double lat, double lng) async {
    await _api.post('/driver/location', {'lat': lat, 'lng': lng});
  }

  /// Open requests plus the driver's own unfinished rides.
  Future<List<RideJob>> list() async => _jobs(await _api.get('/driver/rides'));

  Future<RideJob> accept(int id) async {
    final res = await _api.post('/driver/rides/$id/accept', {});
    return RideJob.fromJson(res['data'] as Map);
  }

  Future<RideJob> setStatus(int id, String status, {String? pin}) async {
    final res = await _api.post('/driver/rides/$id/status', {
      'status': status,
      if (pin != null) 'pin': pin,
    });
    return RideJob.fromJson(res['data'] as Map);
  }
}

/// A short, human message for a failed call.
String rideErrorMessage(Object e) {
  final text = e is ApiException ? e.message : '$e';
  return text.replaceFirst('Exception: ', '');
}

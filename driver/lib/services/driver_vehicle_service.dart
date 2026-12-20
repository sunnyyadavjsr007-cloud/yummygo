import 'api_service.dart';
import 'driver_access_service.dart' show SubscriptionApi, ServerSubscriptionApi;

/// A paper the driver has to upload for a vehicle class.
class DocSpec {
  const DocSpec({required this.id, required this.name, this.help, this.hasNumber = false, this.needsExpiry = false});

  final int id;
  final String name;
  final String? help;
  final bool hasNumber;
  final bool needsExpiry;

  factory DocSpec.fromJson(Map j) => DocSpec(
    id: int.parse('${j['id']}'),
    name: '${j['name']}',
    help: (j['help'] ?? '').toString().isEmpty ? null : '${j['help']}',
    hasNumber: j['has_number'] == true,
    needsExpiry: j['needs_expiry'] == true,
  );
}

/// One uploaded document and where it stands with admin.
class DocState extends DocSpec {
  const DocState({
    required super.id,
    required super.name,
    super.help,
    super.hasNumber,
    super.needsExpiry,
    required this.status,
    this.reason,
    this.number,
    this.expiryDate,
    this.expired = false,
    this.expiresInDays,
  });

  /// missing | pending | approved | rejected
  final String status;
  final String? reason;
  final String? number;
  final String? expiryDate;
  final bool expired;
  final int? expiresInDays;

  bool get approved => status == 'approved';
  bool get rejected => status == 'rejected';
  bool get missing => status == 'missing';

  /// Within the warning window but not yet expired.
  bool get expiringSoon => !expired && expiresInDays != null && expiresInDays! <= 30;

  factory DocState.fromJson(Map j) => DocState(
    id: int.parse('${j['id']}'),
    name: '${j['name']}',
    help: (j['help'] ?? '').toString().isEmpty ? null : '${j['help']}',
    hasNumber: j['has_number'] == true,
    needsExpiry: j['needs_expiry'] == true,
    status: '${j['status'] ?? 'missing'}',
    reason: (j['reason'] ?? '').toString().isEmpty ? null : '${j['reason']}',
    number: j['number']?.toString(),
    expiryDate: j['expiry_date']?.toString(),
    expired: j['expired'] == true,
    expiresInDays: int.tryParse('${j['expires_in_days'] ?? ''}'),
  );
}

/// What a vehicle lets the driver do, in the words the app shows.
class VehicleAllows {
  const VehicleAllows({required this.delivery, required this.rideTiers, required this.parcels});

  final bool delivery;
  final List<String> rideTiers;
  final List<String> parcels; // e.g. "2 Wheeler (0 to 20 kg)"

  factory VehicleAllows.fromJson(Map j) => VehicleAllows(
    delivery: j['delivery'] == true,
    rideTiers: [for (final t in (j['ride_tiers'] as List? ?? const [])) '$t'],
    parcels: [
      for (final p in (j['parcels'] as List? ?? const []))
        if (p is Map) '${p['name']} (${p['range']})',
    ],
  );

  bool get isEmpty => !delivery && rideTiers.isEmpty && parcels.isEmpty;
}

class VehicleClassInfo {
  const VehicleClassInfo({required this.id, required this.name, required this.documents, required this.allows, this.image});

  final int id;
  final String name;
  final String? image;
  final List<DocSpec> documents;
  final VehicleAllows allows;

  factory VehicleClassInfo.fromJson(Map j) => VehicleClassInfo(
    id: int.parse('${j['id']}'),
    name: '${j['name']}',
    image: j['image']?.toString(),
    documents: [for (final d in (j['documents'] as List? ?? const [])) if (d is Map) DocSpec.fromJson(d)],
    allows: VehicleAllows.fromJson(j['allows'] is Map ? j['allows'] as Map : const {}),
  );
}

class DriverVehicle {
  const DriverVehicle({
    required this.id,
    required this.status,
    required this.statusLabel,
    required this.className,
    required this.allows,
    required this.documents,
    this.reason,
    this.vehicleNumber,
    this.make,
    this.model,
    this.year,
    this.needsReview = false,
  });

  final int id;

  /// pending | approved | rejected | suspended
  final String status;
  final String statusLabel;
  final String? reason;
  final String className;
  final String? vehicleNumber;
  final String? make;
  final String? model;
  final int? year;
  final bool needsReview;
  final VehicleAllows allows;
  final List<DocState> documents;

  bool get approved => status == 'approved';
  bool get pending => status == 'pending';
  bool get rejected => status == 'rejected';
  bool get suspended => status == 'suspended';

  String get title => [make, model].where((e) => (e ?? '').isNotEmpty).join(' ');

  /// Documents that need the driver to act: sent back, missing, expired, or about to expire.
  List<DocState> get needAttention => documents.where((d) => d.rejected || d.missing || d.expired || d.expiringSoon).toList();

  factory DriverVehicle.fromJson(Map j) {
    final cls = j['class'] is Map ? j['class'] as Map : const {};
    return DriverVehicle(
      id: int.parse('${j['id']}'),
      status: '${j['status']}',
      statusLabel: '${j['status_label'] ?? j['status']}',
      reason: (j['reason'] ?? '').toString().isEmpty ? null : '${j['reason']}',
      className: '${cls['name'] ?? ''}',
      vehicleNumber: j['vehicle_number']?.toString(),
      make: j['make']?.toString(),
      model: j['model']?.toString(),
      year: int.tryParse('${j['year'] ?? ''}'),
      needsReview: j['needs_review'] == true,
      allows: VehicleAllows.fromJson(j['allows'] is Map ? j['allows'] as Map : const {}),
      documents: [for (final d in (j['documents'] as List? ?? const [])) if (d is Map) DocState.fromJson(d)],
    );
  }
}

class VehicleOverview {
  const VehicleOverview({this.current, this.submission, this.classes = const []});

  final DriverVehicle? current;

  /// A new vehicle waiting for review, or one that was sent back.
  final DriverVehicle? submission;
  final List<VehicleClassInfo> classes;

  factory VehicleOverview.fromJson(Map j) => VehicleOverview(
    current: j['current'] is Map ? DriverVehicle.fromJson(j['current'] as Map) : null,
    submission: j['submission'] is Map ? DriverVehicle.fromJson(j['submission'] as Map) : null,
    classes: [for (final c in (j['classes'] as List? ?? const [])) if (c is Map) VehicleClassInfo.fromJson(c)],
  );
}

/// What the driver typed and picked for one document.
class DocEntry {
  DocEntry({this.path, this.number, this.expiry});

  String? path;
  String? number;
  String? expiry; // yyyy-mm-dd
}

class DriverVehicleService {
  DriverVehicleService([SubscriptionApi? api]) : _api = api ?? ServerSubscriptionApi();

  final SubscriptionApi _api;

  Future<VehicleOverview> load() async {
    final res = await _api.get('/driver/vehicle');
    return VehicleOverview.fromJson(res['data'] is Map ? res['data'] as Map : res);
  }

  /// Registers a vehicle, or a replacement for the current one. It waits for admin approval.
  Future<DriverVehicle> register({
    required int classId,
    required String number,
    String? make,
    String? model,
    int? year,
    required Map<int, DocEntry> documents,
  }) async {
    final fields = <String, String>{
      'class_id': '$classId',
      'vehicle_number': number,
      if ((make ?? '').isNotEmpty) 'make': make!,
      if ((model ?? '').isNotEmpty) 'model': model!,
      if (year != null) 'year': '$year',
    };
    final files = <String, String>{};
    documents.forEach((id, d) {
      if ((d.path ?? '').isNotEmpty) files['documents[$id]'] = d.path!;
      if ((d.number ?? '').isNotEmpty) fields['document_numbers[$id]'] = d.number!;
      if ((d.expiry ?? '').isNotEmpty) fields['document_expiry[$id]'] = d.expiry!;
    });
    final res = await _api.postMultipart('/driver/vehicle', fields, files);
    return DriverVehicle.fromJson((res['data'] ?? const {}) as Map);
  }

  /// One document again: one that was sent back, or a renewal.
  Future<DriverVehicle> replaceDocument(int typeId, DocEntry entry) async {
    final res = await _api.postMultipart(
      '/driver/vehicle/documents/$typeId',
      {
        if ((entry.number ?? '').isNotEmpty) 'number': entry.number!,
        if ((entry.expiry ?? '').isNotEmpty) 'expiry': entry.expiry!,
      },
      {if ((entry.path ?? '').isNotEmpty) 'document': entry.path!},
    );
    return DriverVehicle.fromJson((res['data'] ?? const {}) as Map);
  }
}

String vehicleErrorMessage(Object e) => (e is ApiException ? e.message : '$e').replaceFirst('Exception: ', '');

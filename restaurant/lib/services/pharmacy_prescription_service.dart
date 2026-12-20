import '../config/api_constants.dart';
import 'api_service.dart';

double _d(dynamic v) => double.tryParse('${v ?? ''}') ?? 0;
int _i(dynamic v) => int.tryParse('${v ?? ''}') ?? 0;

class RxInboxItem {
  const RxInboxItem({
    required this.id,
    required this.reference,
    required this.patientName,
    required this.status,
    required this.rxStatus,
    required this.requestStatus,
    required this.createdAt,
  });

  final int id;
  final String reference;
  final String patientName;

  /// sent | viewed | quoted | declined
  final String status;

  /// pending | verified | rejected
  final String rxStatus;

  /// requested | quoted | accepted
  final String requestStatus;
  final DateTime? createdAt;

  factory RxInboxItem.fromMap(Map<String, dynamic> m) => RxInboxItem(
        id: _i(m['id']),
        reference: (m['reference'] ?? '').toString(),
        patientName: (m['patient_name'] ?? '').toString(),
        status: (m['status'] ?? '').toString(),
        rxStatus: (m['rx_status'] ?? '').toString(),
        requestStatus: (m['request_status'] ?? '').toString(),
        createdAt: DateTime.tryParse('${m['created_at'] ?? ''}')?.toLocal(),
      );
}

class RxFile {
  const RxFile({required this.url, required this.isPdf});

  final String url;
  final bool isPdf;
}

/// A medicine from the pharmacy's own catalog, used to fill a quote line.
class CatalogItem {
  const CatalogItem({
    required this.id,
    required this.name,
    required this.mrp,
    required this.unitPrice,
    required this.isRxRequired,
    required this.inStock,
  });

  final int id;
  final String name;
  final double mrp;
  final double unitPrice;
  final bool isRxRequired;
  final bool inStock;

  factory CatalogItem.fromMap(Map<String, dynamic> m) => CatalogItem(
        id: _i(m['id']),
        name: (m['name'] ?? '').toString(),
        mrp: _d(m['mrp']),
        unitPrice: _d(m['unit_price']),
        isRxRequired: m['is_rx_required'] == true,
        inStock: m['in_stock'] != false,
      );
}

class RxCase {
  const RxCase({
    required this.id,
    required this.reference,
    required this.patientName,
    required this.note,
    required this.typedMedicines,
    required this.allowSubstitutes,
    required this.deliveryAddress,
    required this.requestStatus,
    required this.status,
    required this.rxStatus,
    required this.rxRejectReason,
    required this.files,
    required this.hasQuote,
  });

  final int id;
  final String reference;
  final String patientName;
  final String? note;
  final List<String> typedMedicines;
  final bool allowSubstitutes;
  final String deliveryAddress;
  final String requestStatus;
  final String status;
  final String rxStatus;
  final String? rxRejectReason;
  final List<RxFile> files;
  final bool hasQuote;

  bool get isOpen => requestStatus == 'requested' || requestStatus == 'quoted';
  bool get canQuote => isOpen && status != 'declined';

  factory RxCase.fromMap(Map<String, dynamic> m) => RxCase(
        id: _i(m['id']),
        reference: (m['reference'] ?? '').toString(),
        patientName: (m['patient_name'] ?? '').toString(),
        note: m['note']?.toString(),
        typedMedicines: m['typed_medicines'] is List
            ? (m['typed_medicines'] as List).map((e) => e.toString()).toList()
            : const [],
        allowSubstitutes: m['allow_substitutes'] != false,
        deliveryAddress: (m['delivery_address'] ?? '').toString(),
        requestStatus: (m['request_status'] ?? '').toString(),
        status: (m['status'] ?? '').toString(),
        rxStatus: (m['rx_status'] ?? '').toString(),
        rxRejectReason: m['rx_reject_reason']?.toString(),
        files: m['files'] is List
            ? (m['files'] as List)
                .whereType<Map>()
                .where((e) => (e['url'] ?? '').toString().isNotEmpty)
                .map((e) => RxFile(
                      url: e['url'].toString(),
                      isPdf: (e['mime'] ?? '').toString().contains('pdf'),
                    ))
                .toList()
            : const [],
        hasQuote: m['quote'] is Map,
      );
}

class RxChatMessage {
  const RxChatMessage({required this.id, required this.body, required this.mine});

  final int id;
  final String body;
  final bool mine;

  factory RxChatMessage.fromMap(Map<String, dynamic> m) => RxChatMessage(
        id: _i(m['id']),
        body: (m['body'] ?? '').toString(),
        mine: m['mine'] == true,
      );
}

/// One editable line of a quote.
class QuoteLineDraft {
  QuoteLineDraft({
    this.menuItemId,
    this.name = '',
    this.quantity = 1,
    this.unitPrice = 0,
    this.mrp,
    this.isAvailable = true,
    this.isSubstitute = false,
    this.substituteFor = '',
    this.isRxRequired = false,
  });

  int? menuItemId;
  String name;
  int quantity;
  double unitPrice;
  double? mrp;
  bool isAvailable;
  bool isSubstitute;
  String substituteFor;
  bool isRxRequired;

  double get lineTotal => isAvailable ? quantity * unitPrice : 0;

  Map<String, dynamic> toJson() => {
        if (menuItemId != null) 'menu_item_id': menuItemId,
        'name': name.trim(),
        'quantity': quantity,
        'unit_price': isAvailable ? unitPrice : 0,
        if (mrp != null) 'mrp': mrp,
        'is_available': isAvailable,
        'is_substitute': isSubstitute,
        if (isSubstitute && substituteFor.trim().isNotEmpty)
          'substitute_for': substituteFor.trim(),
        'is_rx_required': isRxRequired,
      };
}

class PharmacyPrescriptionService {
  PharmacyPrescriptionService({ApiService? api}) : _api = api ?? ApiService();

  final ApiService _api;

  Future<List<RxInboxItem>> inbox() async {
    final res = await _api.get(ApiConstants.pharmacyPrescriptions);
    final raw = res is Map ? res['data'] : null;
    if (raw is! List) return const [];
    return raw
        .whereType<Map>()
        .map((e) => RxInboxItem.fromMap(Map<String, dynamic>.from(e)))
        .toList();
  }

  Future<List<CatalogItem>> searchCatalog(String query) async {
    final res = await _api.get(
      ApiConstants.pharmacyPrescriptionCatalog,
      queryParams: {'q': query},
    );
    final raw = res is Map ? res['data'] : null;
    if (raw is! List) return const [];
    return raw
        .whereType<Map>()
        .map((e) => CatalogItem.fromMap(Map<String, dynamic>.from(e)))
        .toList();
  }

  Future<RxCase> detail(int id) async {
    final res = await _api.get(ApiConstants.pharmacyPrescription(id));
    final data = res is Map ? res['data'] : null;
    return RxCase.fromMap(
      data is Map ? Map<String, dynamic>.from(data) : <String, dynamic>{},
    );
  }

  Future<void> verify(int id, {required bool approved, String? reason}) async {
    await _api.post(
      ApiConstants.pharmacyPrescriptionVerify(id),
      data: {'approved': approved, if (reason != null) 'reason': reason},
    );
  }

  Future<List<RxChatMessage>> messages(int id) async {
    final res = await _api.get(ApiConstants.pharmacyPrescriptionMessages(id));
    final raw = res is Map ? res['data'] : null;
    if (raw is! List) return const [];
    return raw
        .whereType<Map>()
        .map((e) => RxChatMessage.fromMap(Map<String, dynamic>.from(e)))
        .toList();
  }

  Future<void> sendMessage(int id, String body) async {
    await _api.post(
      ApiConstants.pharmacyPrescriptionMessages(id),
      data: {'body': body},
    );
  }

  Future<void> decline(int id, {String? reason}) async {
    await _api.post(
      ApiConstants.pharmacyPrescriptionDecline(id),
      data: {if (reason != null && reason.isNotEmpty) 'reason': reason},
    );
  }

  Future<void> sendQuote(
    int id, {
    required List<QuoteLineDraft> lines,
    required double deliveryFee,
    required double discount,
    int? etaMinutes,
    int validMinutes = 60,
    String? note,
  }) async {
    await _api.post(
      ApiConstants.pharmacyPrescriptionQuote(id),
      data: {
        'items': lines.map((l) => l.toJson()).toList(),
        'delivery_fee': deliveryFee,
        'discount': discount,
        if (etaMinutes != null) 'eta_minutes': etaMinutes,
        'valid_minutes': validMinutes,
        if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
      },
    );
  }
}

import 'dart:convert';

import 'api_service.dart';

/// The two sets of work a driver can be enabled for.
class DriverProduct {
  static const delivery = 'delivery'; // food and grocery orders
  static const rideParcel = 'ride_parcel'; // rides, hourly rentals and parcels

  static String label(String product) =>
      product == rideParcel ? 'Ride & Parcel' : 'Delivery';

  static String blurb(String product) => product == rideParcel
      ? 'Rides, hourly rentals and parcels booked by customers'
      : 'Food and grocery orders from nearby stores';
}

/// How the driver stands with one service.
class ProductAccess {
  const ProductAccess({
    required this.product,
    required this.label,
    required this.status,
    this.note,
    this.vehicleBlocked = false,
    this.vehicleMessage,
  });

  final String product;
  final String label;

  /// The service is switched on for the driver, but their vehicle does not allow it (or it is not approved).
  final bool vehicleBlocked;
  final String? vehicleMessage;

  /// enabled | requested | rejected | none
  final String status;

  /// The admin's reason when a request was declined.
  final String? note;

  bool get enabled => status == 'enabled';
  bool get requested => status == 'requested';
  bool get rejected => status == 'rejected';

  factory ProductAccess.fromJson(String product, Map json) {
    final enabled = json['enabled'] == true || json['entitled'] == true;
    final raw = '${json['status'] ?? (enabled ? 'enabled' : 'none')}';
    return ProductAccess(
      product: product,
      label: '${json['label'] ?? DriverProduct.label(product)}',
      status: enabled ? 'enabled' : raw,
      note: (json['note'] ?? '').toString().isEmpty ? null : '${json['note']}',
      vehicleBlocked: json['vehicle_blocked'] == true,
      vehicleMessage: (json['vehicle_block_message'] ?? '').toString().isEmpty ? null : '${json['vehicle_block_message']}',
    );
  }
}

class AccessSummary {
  const AccessSummary({required this.products, required this.open, this.vehicleMessage, this.allBlockedByVehicle = false});

  final Map<String, ProductAccess> products;

  /// The services this driver can work in now: switched on by admin AND allowed by their vehicle.
  final List<String> open;

  /// Why a switched-on service is closed because of the vehicle (shown as a note, or on My vehicle when nothing is open).
  final String? vehicleMessage;

  /// Services are switched on, but none is allowed by the vehicle.
  final bool allBlockedByVehicle;

  ProductAccess? of(String product) => products[product];

  /// The first service the driver is not enabled for, to offer a request for it.
  ProductAccess? get firstMissing {
    for (final p in const [DriverProduct.rideParcel, DriverProduct.delivery]) {
      final a = products[p];
      if (a != null && !a.enabled) return a;
    }
    return null;
  }

  factory AccessSummary.fromJson(Map json) {
    final raw = json['products'] is Map ? json['products'] as Map : const {};
    final products = <String, ProductAccess>{
      for (final e in raw.entries)
        '${e.key}': ProductAccess.fromJson('${e.key}', e.value as Map),
    };
    final switchedOn = (json['open'] is List)
        ? (json['open'] as List).map((e) => '$e').toList()
        : <String>[DriverProduct.delivery];
    // a service the vehicle does not allow is not open, even when admin switched it on
    final open = switchedOn.where((p) => products[p]?.vehicleBlocked != true).toList();
    String? message;
    for (final p in switchedOn) {
      final m = products[p]?.vehicleMessage;
      if (products[p]?.vehicleBlocked == true && m != null) {
        message = m;
        break;
      }
    }
    return AccessSummary(products: products, open: open, vehicleMessage: message, allBlockedByVehicle: open.isEmpty && switchedOn.isNotEmpty);
  }
}

/// One choice in a select or multi-select question.
class FormOption {
  const FormOption(this.value, this.label);

  final String value;
  final String label;
}

/// One question of the request form. The server decides which questions exist, so the form can change without a new app.
class RequestQuestion {
  const RequestQuestion({
    required this.key,
    required this.label,
    required this.type,
    this.required = false,
    this.hint,
    this.section,
    this.min,
    this.max,
    this.future = false,
    this.options = const [],
  });

  final String key;
  final String label;

  /// text | textarea | number | phone | select | multiselect | date | photo | checkbox
  final String type;
  final bool required;
  final String? hint;
  final String? section;
  final num? min;
  final num? max;
  final bool future;
  final List<FormOption> options;

  factory RequestQuestion.fromJson(Map j) => RequestQuestion(
    key: '${j['key']}',
    label: '${j['label']}',
    type: '${j['type'] ?? 'text'}',
    required: j['required'] == true,
    hint: j['hint']?.toString(),
    section: j['section']?.toString(),
    min: num.tryParse('${j['min'] ?? ''}'),
    max: num.tryParse('${j['max'] ?? ''}'),
    future: j['future'] == true,
    options: (j['options'] is List)
        ? (j['options'] as List).whereType<Map>().map((o) => FormOption('${o['value']}', '${o['label']}')).toList()
        : const [],
  );
}

class AccessForm {
  const AccessForm({required this.product, required this.title, required this.fields});

  final String product;
  final String title;
  final List<RequestQuestion> fields;

  factory AccessForm.fromJson(Map j) => AccessForm(
    product: '${j['product']}',
    title: '${j['title'] ?? 'Request access'}',
    fields: (j['fields'] as List? ?? const []).whereType<Map>().map(RequestQuestion.fromJson).toList(),
  );
}

/// What the screens need from the server, kept small so tests can stand in for it.
abstract class SubscriptionApi {
  Future<Map<String, dynamic>> get(String path);
  Future<Map<String, dynamic>> post(String path, Map<String, dynamic> body);
  Future<Map<String, dynamic>> postMultipart(String path, Map<String, String> fields, Map<String, String> files);
}

class ServerSubscriptionApi implements SubscriptionApi {
  final ApiService _api = ApiService();

  @override
  Future<Map<String, dynamic>> get(String path) async =>
      Map<String, dynamic>.from(await _api.get(path) as Map);

  @override
  Future<Map<String, dynamic>> post(
    String path,
    Map<String, dynamic> body,
  ) async => Map<String, dynamic>.from(await _api.post(path, data: body) as Map);

  @override
  Future<Map<String, dynamic>> postMultipart(
    String path,
    Map<String, String> fields,
    Map<String, String> files,
  ) async => Map<String, dynamic>.from(await _api.postMultipart(path, fields: fields, files: files) as Map);
}

class DriverAccessService {
  DriverAccessService([SubscriptionApi? api]) : _api = api ?? ServerSubscriptionApi();

  final SubscriptionApi _api;

  Map _data(Map<String, dynamic> res) =>
      res['data'] is Map ? res['data'] as Map : res;

  Future<AccessSummary> summary() async =>
      AccessSummary.fromJson(_data(await _api.get('/driver/access')));

  /// The questions for one service.
  Future<AccessForm> form(String product) async =>
      AccessForm.fromJson(_data(await _api.get('/driver/access/form?product=$product')));

  /// Sends the filled-in form: the answers, and the paths of the photos picked on the phone. Returns the fresh summary.
  Future<AccessSummary> submit(
    String product, {
    required Map<String, dynamic> answers,
    Map<String, String> files = const {},
  }) async {
    final res = await _api.postMultipart(
      '/driver/access/request',
      {'product': product, 'answers': jsonEncode(answers)},
      {for (final e in files.entries) 'files[${e.key}]': e.value},
    );
    return AccessSummary.fromJson(_data(res));
  }
}

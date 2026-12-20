import '../screens/services/service_payment.dart' show OnlinePaymentLauncher, RazorpayLauncher;
import 'dart:async';
import 'dart:convert';
import 'package:flutter/material.dart';
import '../core/api_cache.dart';
import '../core/api_client.dart';
import '../models/catalog_models.dart';
import '../widgets/app_confirm_dialog.dart';
import '../main.dart' show appNavigatorKey;
import '../models/order_models.dart';
import '../l10n/tr.dart';

/// One cart. Every service has its own (see [CartHub]): its own items, coupon, saved copy and checkout.
class CartProvider extends ChangeNotifier {
  CartProvider({this.service = 'grocery'}) {
    _restore();
  }

  /// The service this cart belongs to ('grocery', 'food', 'pharmacy', …).
  final String service;

  final Map<int, CartLine> _lines = {};
  String? _couponCode;
  double _discount = 0;

  String get _key => 'cart:$service';

  /// Items grouped by the store/restaurant they come from (a food order is one order per restaurant).
  Map<int?, List<CartLine>> get groups {
    final out = <int?, List<CartLine>>{};
    for (final l in _lines.values) {
      (out[l.product.restaurantId] ??= []).add(l);
    }
    return out;
  }

  /// The cart survives closing the app. It is saved per account (and cleared with it on logout).
  Timer? _saveTimer;

  Future<void> _restore() async {
    var saved = await ApiCache.read(ApiClient.cacheScope, _key);
    // Before each service had its own cart there was a single saved 'cart': hand it to the service it was for.
    if (saved == null) {
      final legacy = await ApiCache.read(ApiClient.cacheScope, 'cart');
      if (legacy?.json?['service_type'] == service) {
        saved = legacy;
        await ApiCache.remove(ApiClient.cacheScope, 'cart');
      }
    }
    final j = saved?.json;
    if (j == null || _lines.isNotEmpty) return;
    for (final raw in (j['lines'] as List? ?? const [])) {
      if (raw is Map) {
        final m = Map<String, dynamic>.from(raw);
        final qty = (m['quantity'] as num?)?.toInt() ?? 0;
        if (qty > 0) {
          final p = ProductItem.fromJson(
            Map<String, dynamic>.from(m['product'] as Map),
          );
          if (p.id != 0) _lines[p.id] = CartLine(product: p, quantity: qty);
        }
      }
    }
    _couponCode = j['coupon']?.toString();
    _discount = (j['discount'] as num?)?.toDouble() ?? 0;
    notifyListeners();
  }

  void _persist() {
    _saveTimer?.cancel();
    _saveTimer = Timer(const Duration(milliseconds: 400), () {
      final lines = [
        for (final l in _lines.values)
          {
            'quantity': l.quantity,
            'product': {
              'id': l.product.id,
              'restaurant_id': l.product.restaurantId,
              'restaurant_name': l.product.restaurantName,
              'name': l.product.name,
              'price': l.product.price,
              'mrp': l.product.mrp,
              'unit': l.product.unit,
              'description': l.product.description,
              'image': l.product.image,
              'rating': l.product.rating,
              'is_veg': l.product.isVeg,
              'eta': l.product.eta,
            },
          },
      ];
      if (lines.isEmpty && _couponCode == null) {
        ApiCache.remove(ApiClient.cacheScope, _key);
      } else {
        ApiCache.write(
          ApiClient.cacheScope,
          _key,
          jsonEncode({
            'lines': lines,
            'service_type': service,
            'coupon': _couponCode,
            'discount': _discount,
          }),
        );
      }
    });
  }

  List<CartLine> get lines => _lines.values.toList();
  String get serviceType => service;
  String? get couponCode => _couponCode;
  double get discount => _discount;

  /// The server's own bill for this bag (delivery, platform fee, taxes, discounts); null until fetched.
  Map<String, double>? _quote;
  Map<String, double>? get quote => _quote;

  /// What the customer will actually be charged: the server's total when known, else the items total.
  double get toPay => _quote?['total'] ?? payable;

  Future<void> refreshQuote(AddressModel? address) async {
    if (_lines.isEmpty || address == null) {
      _quote = null;
      notifyListeners();
      return;
    }
    final sum = <String, double>{};
    var first = true;
    try {
      for (final entry in groups.entries) {
        final rid = entry.key;
        if (rid == null) continue;
        final res = await ApiClient.post('/orders/summary', body: {
          'restaurant_id': rid,
          'order_type': 'delivery',
          if (address.id > 0 && address.id < 1000000000) 'delivery_address_id': address.id,
          if (address.latitude != null) 'delivery_lat': address.latitude,
          if (address.longitude != null) 'delivery_lng': address.longitude,
          if (first && _couponCode != null && _couponCode!.isNotEmpty) 'coupon_code': _couponCode,
          'items': [for (final l in entry.value) {'id': l.product.id, 'quantity': l.quantity}],
        });
        final d = res['data'] is Map ? res['data'] as Map : res;
        for (final k in ['subtotal', 'customer_delivery_fee', 'platform_fee', 'tax', 'discount', 'total']) {
          sum[k] = (sum[k] ?? 0) + (double.tryParse('${d[k] ?? 0}') ?? 0);
        }
        first = false;
      }
      _quote = sum.isEmpty ? null : sum;
    } catch (_) {
      _quote = null;
    }
    notifyListeners();
  }
  int get itemCount => _lines.values.fold(0, (s, l) => s + l.quantity);
  double get subtotal => _lines.values.fold(0.0, (s, l) => s + l.lineTotal);
  double get payable => (subtotal - _discount).clamp(0.0, double.infinity);

  int quantityOf(int productId) => _lines[productId]?.quantity ?? 0;

  void setQuantity(
    ProductItem product,
    int qty, {
    String serviceType = 'grocery',
  }) {
    // One shop per cart: adding something from a different restaurant/store asks first.
    if (qty > 0 && !_lines.containsKey(product.id) && _otherShop(product)) {
      _askToReplace(product, qty);
      return;
    }
    _apply(product, qty);
  }

  bool _otherShop(ProductItem p) =>
      p.restaurantId != null &&
      _lines.values.any(
        (l) =>
            l.product.restaurantId != null &&
            l.product.restaurantId != p.restaurantId,
      );

  bool _asking = false;

  Future<void> _askToReplace(ProductItem product, int qty) async {
    final ctx = appNavigatorKey.currentContext;
    if (ctx == null || _asking) return;
    _asking = true;
    // Name the shop the cart is actually from (the line that conflicts), not just the first line.
    final clash = _lines.values.firstWhere(
      (l) =>
          l.product.restaurantId != null &&
          l.product.restaurantId != product.restaurantId,
      orElse: () => _lines.values.first,
    );
    final current = clash.product.restaurantName ?? 'another shop';
    final next = product.restaurantName ?? 'this shop';
    final noun = service == 'food' ? 'restaurant' : 'store';
    final ok = await showAppConfirmDialog(
      context: ctx,
      title: tr('Replace cart items?'),
      message:
          tr('You can order from one {0} at a time. Adding from {1} will clear your current cart.', [noun, next]),
      icon: Icons.shopping_bag_rounded,
      cancelLabel: tr('Keep cart'),
      confirmLabel: tr('Clear & add'),
      fromLabel: current,
      toLabel: next,
    );
    _asking = false;
    if (ok == true) {
      _lines.clear();
      _couponCode = null;
      _discount = 0;
      _apply(product, qty);
    }
  }

  void _apply(ProductItem product, int qty) {
    if (qty <= 0) {
      _lines.remove(product.id);
    } else if (_lines.containsKey(product.id)) {
      _lines[product.id]!.quantity = qty;
    } else {
      _lines[product.id] = CartLine(product: product, quantity: qty);
    }
    notifyListeners();
    _persist();
  }

  Future<String?> applyCoupon(String code) async {
    try {
      final res = await ApiClient.post(
        '/coupons/validate',
        body: {'code': code.trim(), 'subtotal': subtotal},
      );
      final data = res['data'] is Map ? res['data'] as Map : res;
      _couponCode = code.trim();
      _discount =
          double.tryParse(
            '${data['discount'] ?? data['discount_amount'] ?? 0}',
          ) ??
          0;
      notifyListeners();
      _persist();
      return null;
    } catch (e) {
      return e.toString();
    }
  }

  /// Places the order(s) for this cart: one order per store/restaurant, exactly as the orders API expects
  /// (`items[].id`, `delivery_address_id`, `special_instructions`, `scheduled_time`). The cart is cleared once all
  /// orders went through; if one fails, the items already ordered are removed so nothing is ordered twice.
  Future<List<OrderModel>> placeOrders({
    required AddressModel? address,
    required String paymentMethod,
    String? instructions,
    DateTime? scheduledFor,
    OnlinePaymentLauncher? launcher,
    String? customerPhone,
  }) async {
    final online = paymentMethod != 'cod' && paymentMethod != 'wallet';
    final placed = <OrderModel>[];
    for (final entry in groups.entries.toList()) {
      final restaurantId = entry.key;
      if (restaurantId == null) {
        throw ApiException(
          tr('Some items in your bag are no longer available. Please remove them and try again.'),
        );
      }
      final body = <String, dynamic>{
        'restaurant_id': restaurantId,
        'order_type': 'delivery',
        // Only addresses saved on the server have a real id; a pin chosen on the map carries a local
        // (timestamp) id and must travel as plain text + coordinates instead.
        if (address != null && address.id > 0 && address.id < 1000000000)
          'delivery_address_id': address.id,
        if (address != null && (address.id <= 0 || address.id >= 1000000000))
          'delivery_address': address.addressLine,
        if (address?.latitude != null) 'delivery_lat': address!.latitude,
        if (address?.longitude != null) 'delivery_lng': address!.longitude,
        'payment_method': paymentMethod,
        if (_couponCode != null && _couponCode!.isNotEmpty && placed.isEmpty)
          'coupon_code': _couponCode,
        if (instructions != null && instructions.trim().isNotEmpty)
          'special_instructions': instructions.trim(),
        if (scheduledFor != null)
          'scheduled_time': scheduledFor.toUtc().toIso8601String(),
        if (customerPhone != null && customerPhone.isNotEmpty)
          'customer_phone': customerPhone,
        'items': [
          for (final l in entry.value)
            {'id': l.product.id, 'quantity': l.quantity},
        ],
      };

      Map<String, dynamic> res;
      if (online) {
        // Pay first: the server creates the order only after it has verified the payment with the gateway.
        res = await _payThenOrder(body, paymentMethod, launcher ?? RazorpayLauncher());
      } else {
        res = await ApiClient.post('/orders', body: body);
      }
      // The API answers { data: { order: {…}, order_number, total, … } }.
      dynamic raw = res['order'] ?? res['data'] ?? res;
      if (raw is Map && raw['order'] is Map) raw = raw['order'];
      placed.add(
        OrderModel.fromJson(
          raw is Map ? Map<String, dynamic>.from(raw) : const {},
        ),
      );
      for (final l in entry.value) {
        _lines.remove(l.product.id);
      }
      notifyListeners();
      _persist();
    }
    clear();
    return placed;
  }

  Future<Map<String, dynamic>> _payThenOrder(
    Map<String, dynamic> body,
    String gateway,
    OnlinePaymentLauncher launcher,
  ) async {
    final created = await ApiClient.post('/payments/checkout/create', body: body);
    final client = Map<String, dynamic>.from(
      (created['data'] is Map ? created['data'] : created) as Map,
    );
    final token = '${client['checkout_payment_token'] ?? ''}';
    if (token.isEmpty) {
      throw ApiException(tr('Could not start the payment. Please try again.'));
    }
    final proof = await launcher.pay(
      client,
      name: 'YummyGo',
      phone: '${client['contact'] ?? client['customer_phone'] ?? ''}',
      email: '${client['customer_email'] ?? ''}',
    );
    if (proof == null) {
      throw ApiException(
        launcher.lastError ?? tr('Payment was not completed. No order was placed.'),
      );
    }
    final verifyBody = {
      'checkout_payment_token': token,
      'payment_method': gateway,
      'payment_id': proof['razorpay_payment_id'] ?? '',
      'razorpay_order_id': proof['order_id'] ?? '',
      'razorpay_signature': proof['razorpay_signature'] ?? '',
    };
    for (var i = 0; i < 3; i++) {
      try {
        return await ApiClient.post('/payments/checkout/verify', body: verifyBody);
      } on ApiException catch (e) {
        // A 4xx means the server looked at the payment and refused it; only retry connection problems.
        if (e.statusCode != null && e.statusCode! < 500) rethrow;
      } catch (_) {}
      await Future<void>.delayed(const Duration(seconds: 2));
    }
    throw ApiException(
      tr('Your payment went through but we could not confirm the order yet (ref {0}). Please check Orders in a minute or contact support.',
          ['${proof['razorpay_payment_id']}']),
    );
  }

  /// Single-order convenience used by older call sites.
  Future<OrderModel> placeOrder({
    required AddressModel? address,
    required String paymentMethod,
    String? notes,
  }) async {
    final orders = await placeOrders(
      address: address,
      paymentMethod: paymentMethod,
      instructions: notes,
    );
    return orders.first;
  }

  void clear() {
    _lines.clear();
    _couponCode = null;
    _discount = 0;
    notifyListeners();
    _persist();
  }
}

/// Holds one [CartProvider] per service, so Quick Commerce, Food, Pharmacy… never share items, coupons or checkout.
class CartHub extends ChangeNotifier {
  final Map<String, CartProvider> _carts = {};

  static String keyFor(String slug) => (slug == 'dining') ? 'food' : slug;

  CartProvider forService(String slug) {
    final key = keyFor(slug);
    return _carts.putIfAbsent(key, () {
      final c = CartProvider(service: key);
      c.addListener(
        notifyListeners,
      ); // lets a badge for another service rebuild when that cart changes
      return c;
    });
  }

  /// Items across every cart (e.g. for a "you left something in your bag" nudge).
  int get totalItems => _carts.values.fold(0, (s, c) => s + c.itemCount);

  void clearAll() {
    for (final c in _carts.values) {
      c.clear();
    }
  }

  @override
  void dispose() {
    for (final c in _carts.values) {
      c.dispose();
    }
    super.dispose();
  }
}

import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../l10n/tr.dart';
import '../../models/order_models.dart';
import '../../providers/app_shell_provider.dart';
import '../../widgets/yg_map.dart';
import '../auth/auth_screens.dart';

const _bg = Color(0xFFF4F5F7);
const _textMuted = Color(0xFF7E808C);
const _textSecondary = Color(0xFF535665);
const _divider = Color(0xFFECEEF2);
const _danger = Color(0xFFE43B4F);
const _success = Color(0xFF1BA672);

Map<String, dynamic> _asMap(dynamic v) =>
    v is Map ? Map<String, dynamic>.from(v) : <String, dynamic>{};
double _num(dynamic v) => double.tryParse('${v ?? ''}') ?? 0;

bool _isActive(String s) =>
    !const ['delivered', 'cancelled', 'rejected', 'completed'].contains(s);

String _readable(String s) {
  const m = {
    'pending': 'Order Placed',
    'confirmed': 'Confirmed',
    'preparing': 'Preparing',
    'ready_for_pickup': 'Ready for Pickup',
    'picked_up': 'Picked Up',
    'on_the_way': 'On the Way',
    'delivered': 'Delivered',
    'cancelled': 'Cancelled',
  };
  return tr(
    m[s] ??
        s
            .replaceAll('_', ' ')
            .replaceFirstMapped(
              RegExp(r'^.'),
              (x) => x.group(0)!.toUpperCase(),
            ),
  );
}

String _itemsText(Map<String, dynamic> raw) {
  final items = raw['items'];
  if (items is! List) return '';
  return items
      .whereType<Map>()
      .map(
        (i) =>
            '${_num(i['quantity']).toInt().clamp(1, 999)}x ${i['name'] ?? i['item_name'] ?? ''}',
      )
      .join(', ');
}

Widget _card({required Widget child, EdgeInsets? padding}) => Container(
  width: double.infinity,
  padding: padding ?? const EdgeInsets.all(16),
  decoration: BoxDecoration(
    color: Colors.white,
    borderRadius: BorderRadius.circular(18),
  ),
  child: child,
);

Widget _sectionLabel(String t) => Text(
  t.toUpperCase(),
  style: const TextStyle(
    fontSize: 11.5,
    fontWeight: FontWeight.w800,
    color: _textMuted,
  ),
);

const _heroA = Color(0xFF02060C);
const _heroB = Color(0xFF2B1C17);

class _Hero extends StatelessWidget {
  const _Hero({required this.title, this.subtitle, this.actions = const []});
  final String title;
  final String? subtitle;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          colors: [_heroA, _heroB],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.vertical(bottom: Radius.circular(30)),
      ),
      child: SafeArea(
        bottom: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(8, 6, 12, 20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  IconButton(
                    onPressed: () => Navigator.of(context).maybePop(),
                    icon: const Icon(
                      Icons.arrow_back_rounded,
                      color: Colors.white,
                    ),
                  ),
                  const Spacer(),
                  ...actions,
                ],
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 6, 4, 0),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 22,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    if (subtitle != null) ...[
                      const SizedBox(height: 4),
                      Text(
                        subtitle!,
                        style: TextStyle(
                          color: Colors.white.withValues(alpha: 0.85),
                          fontSize: 14,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

// ───────────────────────────── Orders list ─────────────────────────────

class OrdersScreen extends StatefulWidget {
  const OrdersScreen({super.key, this.serviceFilter});

  final String? serviceFilter;

  @override
  State<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends State<OrdersScreen> {
  List<OrderModel> _orders = [];
  bool _loading = true;
  String? _error;
  int _tab = 0; // 0 all, 1 orders, 2 shipments

  @override
  void initState() {
    super.initState();
    _load();
  }

  /// Orders arrive either as a plain list or wrapped by a paginator ({data: {data: [...]}}).
  static List _rows(dynamic res) {
    dynamic d = res is Map
        ? (res['data'] ?? res['orders'] ?? res['items'])
        : res;
    for (var i = 0; i < 3 && d is Map; i++) {
      d = d['data'] ?? d['orders'] ?? d['items'] ?? d['results'];
    }
    return d is List ? d : const [];
  }

  Future<void> _load() async {
    if (!ApiClient.isAuthenticated) {
      setState(() {
        _loading = false;
        _error = tr('Sign in to view your orders and parcel shipments.');
      });
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final results = await Future.wait([
        ApiClient.get('/orders').catchError((_) => const <String, dynamic>{}),
        ApiClient.get(
          '/parcel/orders',
        ).catchError((_) => const <String, dynamic>{}),
      ]);
      final standard = _rows(results[0])
          .whereType<Map>()
          .map((e) => OrderModel.fromJson(Map<String, dynamic>.from(e)))
          .toList();
      final parcels = _rows(results[1])
          .whereType<Map>()
          .map(
            (e) =>
                OrderModel.fromJson(Map<String, dynamic>.from(e), parcel: true),
          )
          .toList();
      var all = [...standard, ...parcels];
      if (widget.serviceFilter != null && widget.serviceFilter!.isNotEmpty) {
        final filtered = all
            .where((o) => o.serviceType == widget.serviceFilter)
            .toList();
        if (filtered.isNotEmpty) all = filtered;
      }
      all.sort((a, b) => (b.createdAt ?? '').compareTo(a.createdAt ?? ''));
      if (mounted) setState(() => _orders = all);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final accent = context.watch<AppShellProvider>().activeService.headerColor;
    final list = _orders
        .where((o) => _tab == 0 || (_tab == 1 ? !o.isParcel : o.isParcel))
        .toList();

    return Scaffold(
      backgroundColor: _bg,
      body: Column(
        children: [
          _Hero(
            title: tr('Orders & Shipments'),
            subtitle: _error != null
                ? tr('Sign in to track your orders')
                : '${_orders.length} ${tr('total')} · ${_orders.where((o) => _isActive(o.status)).length} ${tr('active')}',
            actions: [
              IconButton(
                onPressed: _load,
                icon: const Icon(Icons.refresh_rounded, color: Colors.white),
              ),
            ],
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _error != null
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: _card(
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            const Icon(
                              Icons.receipt_long_outlined,
                              size: 40,
                              color: _textMuted,
                            ),
                            const SizedBox(height: 8),
                            Text(
                              _error!,
                              textAlign: TextAlign.center,
                              style: const TextStyle(
                                color: _textSecondary,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                            const SizedBox(height: 14),
                            FilledButton(
                              style: FilledButton.styleFrom(
                                backgroundColor: accent,
                                shape: const StadiumBorder(),
                              ),
                              onPressed: () => Navigator.of(context).push(
                                MaterialPageRoute(
                                  builder: (_) => const LoginScreen(),
                                ),
                              ),
                              child: Text(
                                tr('Sign In'),
                                style: const TextStyle(
                                  fontWeight: FontWeight.w900,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  )
                : RefreshIndicator(
                    onRefresh: _load,
                    child: ListView(
                      padding: const EdgeInsets.fromLTRB(16, 12, 16, 108),
                      children: [
                        Row(
                          children: [
                            for (final e in [
                              (0, tr('All')),
                              (1, tr('Orders')),
                              (2, tr('Shipments')),
                            ])
                              Padding(
                                padding: const EdgeInsets.only(right: 8),
                                child: ChoiceChip(
                                  label: Text(e.$2),
                                  selected: _tab == e.$1,
                                  showCheckmark: false,
                                  selectedColor: accent,
                                  backgroundColor: Colors.white,
                                  side: BorderSide.none,
                                  labelStyle: TextStyle(
                                    fontWeight: FontWeight.w800,
                                    fontSize: 12.5,
                                    color: _tab == e.$1
                                        ? Colors.white
                                        : _textSecondary,
                                  ),
                                  onSelected: (_) =>
                                      setState(() => _tab = e.$1),
                                ),
                              ),
                          ],
                        ),
                        const SizedBox(height: 12),
                        if (list.isEmpty)
                          _card(
                            padding: const EdgeInsets.all(22),
                            child: Column(
                              children: [
                                const Icon(
                                  Icons.receipt_long_outlined,
                                  size: 40,
                                  color: _textMuted,
                                ),
                                const SizedBox(height: 8),
                                Text(
                                  tr('No orders yet.'),
                                  style: const TextStyle(
                                    color: _textSecondary,
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        for (final o in list)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 12),
                            child: _OrderCard(
                              order: o,
                              accent: accent,
                              onTap: () => Navigator.of(context)
                                  .push(
                                    MaterialPageRoute(
                                      builder: (_) =>
                                          OrderTrackingScreen(order: o),
                                    ),
                                  )
                                  .then((_) => _load()),
                            ),
                          ),
                      ],
                    ),
                  ),
          ),
        ],
      ),
    );
  }
}

class _OrderCard extends StatelessWidget {
  const _OrderCard({
    required this.order,
    required this.accent,
    required this.onTap,
  });
  final OrderModel order;
  final Color accent;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final o = order;
    final active = _isActive(o.status);
    final cancelled = o.status == 'cancelled';
    final pill = cancelled ? _danger : (active ? accent : _success);
    final title =
        o.storeName ??
        (o.isParcel ? tr('Parcel delivery') : o.serviceType.toUpperCase());
    final sub = o.isParcel ? '' : _itemsText(o.raw);
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(18),
      child: InkWell(
        borderRadius: BorderRadius.circular(18),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Icon(
                    o.isParcel
                        ? Icons.local_shipping_rounded
                        : Icons.shopping_bag_rounded,
                    size: 18,
                    color: _textMuted,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 15.5,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 4,
                    ),
                    decoration: BoxDecoration(
                      color: pill.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Text(
                      _readable(o.status),
                      style: TextStyle(
                        fontSize: 11.5,
                        fontWeight: FontWeight.w800,
                        color: pill,
                      ),
                    ),
                  ),
                ],
              ),
              if (sub.isNotEmpty) ...[
                const SizedBox(height: 6),
                Text(
                  sub,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontSize: 13, color: _textSecondary),
                ),
              ],
              const SizedBox(height: 10),
              const Divider(height: 1, color: _divider),
              const SizedBox(height: 10),
              Row(
                children: [
                  Text(
                    '${tr('Order')} ${o.orderNumber}',
                    style: const TextStyle(fontSize: 12, color: _textMuted),
                  ),
                  const Spacer(),
                  Text(
                    AppTheme.formatMoney(o.total),
                    style: const TextStyle(
                      fontSize: 15,
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                  const SizedBox(width: 4),
                  const Icon(
                    Icons.chevron_right_rounded,
                    size: 18,
                    color: _textMuted,
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

// ──────────────────────── Order details + tracking ────────────────────────

const _steps = <(String, String)>[
  ('pending', 'Order Placed'),
  ('confirmed', 'Confirmed'),
  ('preparing', 'Preparing'),
  ('on_the_way', 'Out for Delivery'),
  ('delivered', 'Delivered'),
];

int _stepIndex(String s) => switch (s) {
  'pending' => 0,
  'confirmed' => 1,
  'preparing' || 'ready_for_pickup' || 'reached_pickup' => 2,
  'picked_up' || 'on_the_way' => 3,
  'delivered' => 4,
  _ => 0,
};

class OrderTrackingScreen extends StatefulWidget {
  const OrderTrackingScreen({super.key, required this.order});

  final OrderModel order;

  @override
  State<OrderTrackingScreen> createState() => _OrderTrackingScreenState();
}

class _OrderTrackingScreenState extends State<OrderTrackingScreen> {
  Map<String, dynamic> _t = {}; // /track data
  Map<String, dynamic> _d = {}; // order detail
  bool _loading = true;
  Timer? _timer;
  final _map = YgMapController();

  String get _status =>
      _d['status']?.toString() ??
      _asMap(_t['order'])['status']?.toString() ??
      widget.order.status;

  @override
  void initState() {
    super.initState();
    _d = Map<String, dynamic>.from(widget.order.raw);
    _load();
    _timer = Timer.periodic(const Duration(seconds: 12), (_) {
      if (_isActive(_status)) _load(silent: true);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load({bool silent = false}) async {
    if (!silent && mounted) setState(() => _loading = true);
    final o = widget.order;
    final base = o.isParcel ? '/parcel/orders/${o.id}' : '/orders/${o.id}';
    try {
      final r = await Future.wait([
        ApiClient.get(base).catchError((_) => const <String, dynamic>{}),
        ApiClient.get(
          '$base/track',
        ).catchError((_) => const <String, dynamic>{}),
      ]);
      if (!mounted) return;
      setState(() {
        final d = r[0]['data'] is Map ? _asMap(r[0]['data']) : _asMap(r[0]);
        if (d.isNotEmpty) _d = d;
        _t = r[1]['data'] is Map ? _asMap(r[1]['data']) : _asMap(r[1]);
      });
      _fit();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  LatLng? _pt(dynamic lat, dynamic lng) {
    final a = double.tryParse('${lat ?? ''}');
    final b = double.tryParse('${lng ?? ''}');
    if (a == null || b == null || (a == 0 && b == 0)) return null;
    return LatLng(a, b);
  }

  LatLng? get _dest {
    final o = _asMap(_t['order']);
    return _pt(
      o['delivery_lat'] ?? _d['delivery_lat'],
      o['delivery_lng'] ?? _d['delivery_lng'],
    );
  }

  LatLng? get _store {
    final r = _asMap(_asMap(_t['order'])['restaurant']);
    return _pt(r['latitude'], r['longitude']);
  }

  LatLng? get _driver {
    final d = _asMap(_t['driver_location']);
    return _pt(d['lat'] ?? d['latitude'], d['lng'] ?? d['longitude']);
  }

  void _fit() {
    final pts = [_store, _dest, _driver].whereType<LatLng>().toList();
    if (pts.isNotEmpty) _map.fit(pts, padding: 70);
  }

  static const _cancelReasons = [
    'Changed my mind',
    'Ordered by mistake',
    'Order is taking too long',
    'Want to change items or address',
    'Found a better price elsewhere',
    'Other',
  ];

  /// Asks why the order is being cancelled (the server requires a reason). Returns it, or null if dismissed.
  Future<String?> _askReason(Color accent) {
    String? picked;
    final other = TextEditingController();
    return showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setM) {
          final isOther = picked == 'Other';
          final ready =
              picked != null && (!isOther || other.text.trim().length >= 3);
          return SafeArea(
            top: false,
            child: Padding(
              padding: EdgeInsets.fromLTRB(
                20,
                18,
                20,
                16 + MediaQuery.of(ctx).viewInsets.bottom,
              ),
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Container(
                          width: 28,
                          height: 28,
                          decoration: BoxDecoration(
                            color: _danger,
                            borderRadius: BorderRadius.circular(8),
                          ),
                          child: const Icon(
                            Icons.close_rounded,
                            color: Colors.white,
                            size: 18,
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Text(
                            tr('Why do you want to cancel?'),
                            style: const TextStyle(
                              fontSize: 16.5,
                              fontWeight: FontWeight.w900,
                              height: 1.25,
                            ),
                          ),
                        ),
                        IconButton(
                          onPressed: () => Navigator.of(ctx).pop(),
                          icon: const Icon(Icons.close_rounded, size: 20),
                        ),
                      ],
                    ),
                    const SizedBox(height: 16),
                    Container(
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(color: AppTheme.border),
                      ),
                      child: Column(
                        children: [
                          for (var i = 0; i < _cancelReasons.length; i++) ...[
                            if (i > 0)
                              const Divider(height: 1, color: _divider),
                            ListTile(
                              onTap: () =>
                                  setM(() => picked = _cancelReasons[i]),
                              title: Text(
                                tr(_cancelReasons[i]),
                                style: const TextStyle(
                                  fontWeight: FontWeight.w700,
                                  fontSize: 14.5,
                                ),
                              ),
                              trailing: Icon(
                                picked == _cancelReasons[i]
                                    ? Icons.check_circle_rounded
                                    : Icons.radio_button_unchecked_rounded,
                                color: picked == _cancelReasons[i]
                                    ? accent
                                    : _textMuted,
                              ),
                            ),
                          ],
                        ],
                      ),
                    ),
                    if (isOther) ...[
                      const SizedBox(height: 12),
                      TextField(
                        controller: other,
                        maxLines: 2,
                        maxLength: 200,
                        onChanged: (_) => setM(() {}),
                        decoration: InputDecoration(
                          hintText: tr('Tell us more'),
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(14),
                          ),
                        ),
                      ),
                    ],
                    const SizedBox(height: 14),
                    SizedBox(
                      width: double.infinity,
                      height: 52,
                      child: FilledButton(
                        style: FilledButton.styleFrom(
                          backgroundColor: _danger,
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(14),
                          ),
                        ),
                        onPressed: ready
                            ? () => Navigator.of(
                                ctx,
                              ).pop(isOther ? other.text.trim() : picked)
                            : null,
                        child: Text(
                          tr('CANCEL ORDER'),
                          style: const TextStyle(
                            fontWeight: FontWeight.w900,
                            fontSize: 14,
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    );
  }

  Future<void> _cancel() async {
    final accent = context.read<AppShellProvider>().activeService.headerColor;
    final reason = await _askReason(accent);
    if (reason == null || !mounted) return;
    try {
      await ApiClient.post(
        '/orders/${widget.order.id}/cancel',
        body: {'reason': reason},
      );
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(tr('Order cancelled.'))));
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              e is ApiException
                  ? e.message
                  : e.toString().replaceFirst('Exception: ', ''),
            ),
          ),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final accent = context.watch<AppShellProvider>().activeService.headerColor;
    final o = widget.order;
    final status = _status;
    final cancelled = status == 'cancelled';
    final delivered = status == 'delivered';
    final stepIdx = _stepIndex(status);
    final rest = _asMap(_d['restaurant']);
    final storeName =
        (rest['name'] ??
                o.storeName ??
                (o.isParcel ? tr('Parcel delivery') : tr('Order')))
            .toString();
    final eta = _t['estimated_delivery_label']?.toString();
    final deliveryOtp = (_d['delivery_otp'] ?? o.deliveryOtp)?.toString();
    final addr = (_d['delivery_address'] ?? '').toString();
    final driver = _asMap(_d['driver']);
    final driverName = (driver['name'] ?? '').toString();
    final driverPhone = (driver['phone'] ?? '').toString();
    final items = _d['items'] is List ? _d['items'] as List : const [];
    final subtotal = _num(_d['subtotal']);
    final fee = _num(_d['delivery_fee']);
    final discount = _num(_d['discount']);
    final platformFee = _num(_d['platform_fee']);
    final tax = _num(_d['tax']);
    final total = _d['total'] != null ? _num(_d['total']) : o.total;

    final center = _driver ?? _dest ?? _store;
    final markers = <YgMarker>[
      if (_store != null)
        YgMarker(
          id: 'store',
          point: _store!,
          icon: Icons.storefront_rounded,
          color: AppTheme.ink,
        ),
      if (_dest != null)
        YgMarker(
          id: 'dest',
          point: _dest!,
          icon: Icons.home_rounded,
          color: _success,
        ),
      if (_driver != null)
        YgMarker(
          id: 'drv',
          point: _driver!,
          icon: Icons.delivery_dining_rounded,
          color: accent,
          size: 34,
        ),
    ];

    return Scaffold(
      backgroundColor: _bg,
      appBar: AppBar(
        backgroundColor: Colors.white,
        foregroundColor: AppTheme.ink,
        elevation: 0,
        scrolledUnderElevation: 0,
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              storeName,
              style: const TextStyle(
                fontWeight: FontWeight.w900,
                fontSize: 16.5,
              ),
            ),
            Text(
              '${tr('Order')} ${o.orderNumber}',
              style: const TextStyle(fontSize: 12, color: _textMuted),
            ),
          ],
        ),
        actions: [
          IconButton(onPressed: _load, icon: const Icon(Icons.refresh_rounded)),
        ],
      ),
      body: Column(
        children: [
          Expanded(
            child: _loading && _d.isEmpty
                ? const Center(child: CircularProgressIndicator())
                : RefreshIndicator(
                    onRefresh: _load,
                    child: ListView(
                      padding: EdgeInsets.fromLTRB(
                        16,
                        16,
                        16,
                        24 + MediaQuery.of(context).padding.bottom,
                      ),
                      children: [
                        // Status hero
                        Container(
                          padding: const EdgeInsets.all(20),
                          decoration: BoxDecoration(
                            color: cancelled ? _danger : accent,
                            borderRadius: BorderRadius.circular(22),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  _heroChip(
                                    cancelled
                                        ? tr('CANCELLED')
                                        : delivered
                                        ? tr('DELIVERED')
                                        : (eta != null && eta.isNotEmpty
                                              ? 'ETA: $eta'
                                              : tr('IN PROGRESS')),
                                  ),
                                  const Spacer(),
                                  if (deliveryOtp != null &&
                                      deliveryOtp.isNotEmpty &&
                                      !cancelled &&
                                      !delivered)
                                    _heroChip('OTP: $deliveryOtp'),
                                ],
                              ),
                              const SizedBox(height: 12),
                              Text(
                                _t['status_text']?.toString() ??
                                    _readable(status),
                                style: const TextStyle(
                                  color: Colors.white,
                                  fontSize: 22,
                                  fontWeight: FontWeight.w900,
                                ),
                              ),
                              const SizedBox(height: 4),
                              Text(
                                addr.isNotEmpty
                                    ? '${tr('Delivering to')}: $addr'
                                    : tr('We will keep you posted here.'),
                                style: TextStyle(
                                  color: Colors.white.withValues(alpha: 0.9),
                                  fontSize: 13,
                                ),
                              ),
                            ],
                          ),
                        ),

                        if (center != null && !cancelled && !delivered) ...[
                          const SizedBox(height: 14),
                          ClipRRect(
                            borderRadius: BorderRadius.circular(18),
                            child: SizedBox(
                              height: 220,
                              child: YgMap(
                                initialCenter: center,
                                markers: markers,
                                controller: _map,
                                onReady: _fit,
                              ),
                            ),
                          ),
                        ],

                        if (!cancelled) ...[
                          const SizedBox(height: 14),
                          _card(
                            padding: const EdgeInsets.all(18),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                _sectionLabel(tr('Live order progress')),
                                const SizedBox(height: 14),
                                for (var i = 0; i < _steps.length; i++)
                                  _stepRow(i, stepIdx, accent),
                              ],
                            ),
                          ),
                        ],

                        if (driverName.isNotEmpty) ...[
                          const SizedBox(height: 14),
                          _card(
                            padding: const EdgeInsets.all(14),
                            child: Row(
                              children: [
                                CircleAvatar(
                                  backgroundColor: accent.withValues(
                                    alpha: 0.12,
                                  ),
                                  child: Icon(
                                    Icons.delivery_dining_rounded,
                                    color: accent,
                                  ),
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        driverName,
                                        style: const TextStyle(
                                          fontWeight: FontWeight.w800,
                                          fontSize: 15,
                                        ),
                                      ),
                                      Text(
                                        tr('YummyGo Delivery Partner'),
                                        style: const TextStyle(
                                          fontSize: 12,
                                          color: _textMuted,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                                if (driverPhone.isNotEmpty)
                                  IconButton(
                                    onPressed: () => launchUrl(
                                      Uri.parse('tel:$driverPhone'),
                                    ),
                                    icon: Icon(
                                      Icons.call_rounded,
                                      color: accent,
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        ],

                        const SizedBox(height: 14),
                        _card(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              _sectionLabel(tr('Order summary')),
                              const SizedBox(height: 12),
                              for (final it in items)
                                Padding(
                                  padding: const EdgeInsets.only(bottom: 10),
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          '${_num(_asMap(it)['quantity']).toInt().clamp(1, 999)}x ${_asMap(it)['name'] ?? _asMap(it)['item_name'] ?? ''}',
                                          style: const TextStyle(
                                            fontWeight: FontWeight.w700,
                                          ),
                                        ),
                                      ),
                                      Text(
                                        AppTheme.formatMoney(
                                          _num(_asMap(it)['price']) *
                                              _num(_asMap(it)['quantity']),
                                        ),
                                        style: const TextStyle(
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              if (items.isNotEmpty)
                                const Divider(height: 20, color: _divider),
                              if (subtotal > 0) _line(tr('Subtotal'), subtotal),
                              if (fee > 0) _line(tr('Delivery'), fee),
                              if (platformFee > 0)
                                _line(tr('Platform Fee'), platformFee),
                              if (tax > 0) _line(tr('Taxes & charges'), tax),
                              if (discount > 0)
                                _line(tr('Discount'), -discount),
                              Row(
                                children: [
                                  Text(
                                    tr('Total Paid'),
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w900,
                                      fontSize: 15.5,
                                    ),
                                  ),
                                  const Spacer(),
                                  Text(
                                    AppTheme.formatMoney(total),
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w900,
                                      fontSize: 16,
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),

                        if (!o.isParcel &&
                            (status == 'pending' || status == 'confirmed')) ...[
                          const SizedBox(height: 16),
                          OutlinedButton(
                            style: OutlinedButton.styleFrom(
                              foregroundColor: _danger,
                              side: const BorderSide(color: _danger),
                              shape: const StadiumBorder(),
                              padding: const EdgeInsets.symmetric(vertical: 14),
                            ),
                            onPressed: _cancel,
                            child: Text(
                              tr('Cancel Order'),
                              style: const TextStyle(
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
          ),
        ],
      ),
    );
  }

  Widget _heroChip(String t) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
    decoration: BoxDecoration(
      color: Colors.white.withValues(alpha: 0.22),
      borderRadius: BorderRadius.circular(12),
    ),
    child: Text(
      t,
      style: const TextStyle(
        color: Colors.white,
        fontWeight: FontWeight.w900,
        fontSize: 11.5,
      ),
    ),
  );

  Widget _line(String l, double v) => Padding(
    padding: const EdgeInsets.only(bottom: 6),
    child: Row(
      children: [
        Expanded(
          child: Text(
            l,
            style: const TextStyle(color: _textSecondary, fontSize: 13),
          ),
        ),
        Text(
          AppTheme.formatMoney(v),
          style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700),
        ),
      ],
    ),
  );

  Widget _stepRow(int i, int stepIdx, Color accent) {
    final done = i <= stepIdx;
    final current = i == stepIdx;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Column(
          children: [
            Container(
              width: 22,
              height: 22,
              decoration: BoxDecoration(
                color: done ? accent : _bg,
                shape: BoxShape.circle,
                border: current
                    ? Border.all(
                        color: accent.withValues(alpha: 0.35),
                        width: 3,
                      )
                    : null,
              ),
              child: Icon(
                done ? Icons.check_rounded : Icons.circle,
                size: done ? 14 : 6,
                color: done ? Colors.white : _textMuted,
              ),
            ),
            if (i < _steps.length - 1)
              Container(
                width: 2,
                height: 26,
                color: i < stepIdx ? accent : _divider,
              ),
          ],
        ),
        const SizedBox(width: 12),
        Padding(
          padding: const EdgeInsets.only(top: 2),
          child: Text(
            tr(_steps[i].$2),
            style: TextStyle(
              fontSize: 14,
              fontWeight: current
                  ? FontWeight.w900
                  : (done ? FontWeight.w700 : FontWeight.w500),
              color: done ? AppTheme.ink : _textMuted,
            ),
          ),
        ),
      ],
    );
  }
}

import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../config/api_constants.dart';
import '../../models/order.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../services/driver_ride_service.dart';
import '../../services/location_service.dart';
import '../../theme/foodflow_theme.dart';
import '../../utils/currency_utils.dart';
import '../../widgets/aurora/aurora.dart';
import '../../widgets/aurora/swipe_to_confirm.dart';
import '../../widgets/parcel_weight_verification_sheet.dart';

String _money(double v) =>
    '${getGlobalCurrencySymbol()}${v.toStringAsFixed(getGlobalCurrencyDecimals())}';

/// Complete Ride & Parcel Dashboard matching Delivery Dashboard's layout & polish:
/// - Online/Offline status pill & gradient KPI hero card (Open requests, Rides, Parcels)
/// - Active Ride card with SwipeToConfirm + Active Parcel cards with inline Parcel Weight Validation
/// - Incoming open Ride & Parcel requests with service badges & declared weight
class RideJobsTab extends StatefulWidget {
  const RideJobsTab({
    super.key,
    this.service,
    this.pollEvery = const Duration(seconds: 8),
    this.myId,
    this.locate,
    this.onSwitchTab,
  });

  final DriverRideService? service;
  final Duration pollEvery;
  final int? myId;
  final Future<(double, double)?> Function()? locate;
  final ValueChanged<int>? onSwitchTab;

  @override
  State<RideJobsTab> createState() => _RideJobsTabState();
}

class _RideJobsTabState extends State<RideJobsTab> {
  late final DriverRideService _service =
      widget.service ?? DriverRideService();
  final ApiService _api = ApiService();

  List<RideJob> _jobs = const [];
  List<Order> _parcelOrders = const [];
  bool _available = true;
  bool _loading = true;
  bool _busy = false;
  String? _error;
  Timer? _timer;
  Timer? _locationTimer;

  Future<(double, double)?> _where() async {
    if (widget.locate != null) return widget.locate!();
    try {
      final p =
          await LocationService().getCurrentLocation(requestPermission: false);
      return p == null ? null : (p.latitude, p.longitude);
    } catch (_) {
      return null;
    }
  }

  Future<void> _reportOnce() async {
    final here = await _where();
    if (here == null || !_available) return;
    try {
      await _service.reportLocation(here.$1, here.$2);
    } catch (_) {}
  }

  Future<void> _setAvailable(bool on) async {
    setState(() => _available = on);
    try {
      await _service.setOnline(on);
      if (on) await _reportOnce();
    } catch (e) {
      if (!mounted) return;
      setState(() => _available = !on);
      _tell(rideErrorMessage(e), error: true);
    }
  }

  int? get _me {
    if (widget.myId != null) return widget.myId;
    try {
      return context.read<AuthProvider>().currentUser?.id;
    } catch (_) {
      return null;
    }
  }

  RideJob? get _active {
    final me = _me;
    for (final j in _jobs) {
      if (j.isMine(me) && j.status != 'completed' && j.status != 'cancelled') {
        return j;
      }
    }
    return null;
  }

  List<RideJob> get _open => _jobs.where((j) => j.isOpen).toList();

  List<Order> get _activeParcels => _parcelOrders
      .where((o) => !o.isDelivered && !o.isDeliveryFailed && o.driverId != null)
      .toList();

  List<Order> get _openParcels => _parcelOrders
      .where((o) => !o.isDelivered && !o.isDeliveryFailed && o.driverId == null)
      .toList();

  @override
  void initState() {
    super.initState();
    _refresh();
    _timer = Timer.periodic(widget.pollEvery, (_) {
      if (_available && !_busy) _refresh(quiet: true);
    });
    _locationTimer =
        Timer.periodic(const Duration(seconds: 20), (_) => _reportOnce());
    _service.setOnline(true).then((_) => _reportOnce()).catchError((_) {});
  }

  @override
  void dispose() {
    _timer?.cancel();
    _locationTimer?.cancel();
    super.dispose();
  }

  Future<void> _refresh({bool quiet = false}) async {
    if (!quiet) setState(() => _loading = true);
    try {
      final results = await Future.wait<dynamic>([
        _service.list(),
        _fetchParcelOrders().catchError((_) => <Order>[]),
      ]);
      if (!mounted) return;
      setState(() {
        _jobs = results[0] as List<RideJob>;
        _parcelOrders = results[1] as List<Order>;
        _error = null;
      });
    } catch (e) {
      if (mounted && !quiet) setState(() => _error = rideErrorMessage(e));
    } finally {
      if (mounted && !quiet) setState(() => _loading = false);
    }
  }

  Future<List<Order>> _fetchParcelOrders() async {
    final res = await _api.get(ApiConstants.driverOrders);
    if (res['success'] != true) return const [];
    final data = res['data'];
    final raw = data is List
        ? data
        : (data is Map && data['data'] is List)
            ? data['data'] as List
            : (data is Map && data['orders'] is List)
                ? data['orders'] as List
                : const [];
    final out = <Order>[];
    for (final item in raw) {
      if (item is! Map) continue;
      final map = Map<String, dynamic>.from(item);
      final svc =
          '${map['service_type'] ?? map['order_type'] ?? map['booking_type'] ?? ''}'
              .toLowerCase();
      if (svc.contains('parcel') || svc.contains('courier')) {
        out.add(Order.fromJson(map));
      }
    }
    return out;
  }

  void _tell(String message, {bool error = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(
        content: Text(message),
        backgroundColor: error ? foodflow.danger : null,
      ));
  }

  Future<void> _run(Future<void> Function() action) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await action();
      await _refresh(quiet: true);
    } catch (e) {
      _tell(rideErrorMessage(e), error: true);
      await _refresh(quiet: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _accept(RideJob job) => _run(() async {
        await _service.accept(job.id);
        _tell('Ride accepted. Head to the pickup.');
      });

  Future<void> _acceptParcel(Order order) => _run(() async {
        await _api.post(ApiConstants.driverAcceptOrder(order.id));
        _tell('Parcel accepted. Verify weight at pickup.');
      });

  Future<void> _advance(RideJob job) async {
    final step = job.nextStep;
    if (step == null) return;
    String? pin;
    if (step.needsPin) {
      pin = await _askPin();
      if (pin == null) return;
    }
    await _run(() async {
      await _service.setStatus(job.id, step.status, pin: pin);
      if (step.status == 'completed') {
        _tell(job.paymentMethod == 'cash'
            ? 'Trip complete. Collect ${_money(job.fare)} in cash.'
            : 'Trip complete.');
      }
    });
  }

  Future<void> _cancel(RideJob job) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Cancel this ride?'),
        content: const Text(
          'The rider will be told, and the ride goes back to other drivers.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(c, false),
            child: const Text('Keep it'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(c, true),
            child: const Text('Cancel ride'),
          ),
        ],
      ),
    );
    if (ok == true) {
      await _run(() async => _service.setStatus(job.id, 'cancelled'));
    }
  }

  Future<String?> _askPin() async {
    final ctl = TextEditingController();
    final pin = await showDialog<String>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Rider PIN'),
        content: TextField(
          key: const Key('pinField'),
          controller: ctl,
          autofocus: true,
          keyboardType: TextInputType.number,
          maxLength: 4,
          decoration: const InputDecoration(
            hintText: '4 digit PIN',
            helperText: 'Ask the rider for the PIN shown in their app.',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(c),
            child: const Text('Back'),
          ),
          FilledButton(
            key: const Key('pinOk'),
            onPressed: () {
              final v = ctl.text.trim();
              if (v.length >= 4) Navigator.pop(c, v);
            },
            child: const Text('Start trip'),
          ),
        ],
      ),
    );
    ctl.dispose();
    return pin;
  }

  Future<void> _navigate(RideJob job) async {
    final toDrop = job.status == 'ongoing';
    final lat = toDrop ? job.dropLat : job.pickupLat;
    final lng = toDrop ? job.dropLng : job.pickupLng;
    final uri = (lat != null && lng != null)
        ? Uri.parse(
            'https://www.google.com/maps/dir/?api=1&destination=$lat,$lng',
          )
        : Uri.parse(
            'https://www.google.com/maps/search/?api=1&query=${Uri.encodeComponent(toDrop ? job.drop : job.pickup)}',
          );
    try {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    } catch (_) {
      _tell('Could not open maps.', error: true);
    }
  }

  String _greeting() {
    final h = DateTime.now().hour;
    if (h < 12) return 'Good morning';
    if (h < 17) return 'Good afternoon';
    return 'Good evening';
  }

  @override
  Widget build(BuildContext context) {
    final active = _active;
    final open = _open;
    final activeParcels = _activeParcels;
    final openParcels = _openParcels;
    final user = context.watch<AuthProvider>().currentUser;
    final name = (user?.name ?? 'Ride & Parcel Partner').trim();
    final initial = name.isNotEmpty ? name[0].toUpperCase() : 'R';
    final accent = foodflow.orange;

    return AuroraScaffold(
      body: RefreshIndicator(
        onRefresh: _refresh,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 110),
          children: [
            // Top header matching Delivery Dashboard
            Row(
              children: [
                Container(
                  width: 42,
                  height: 42,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    gradient: foodflow.brandGradient,
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Text(
                    initial,
                    style: GoogleFonts.poppins(
                      color: Colors.white,
                      fontSize: 17,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                const SizedBox(width: 11),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '${_greeting()} 👋',
                        style: GoogleFonts.poppins(
                          color: foodflow.muted,
                          fontSize: 11.5,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      Text(
                        name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: GoogleFonts.poppins(
                          color: foodflow.ink,
                          fontSize: 16,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ],
                  ),
                ),
                Container(
                  padding: const EdgeInsets.fromLTRB(4, 2, 10, 2),
                  decoration: BoxDecoration(
                    color: (_available ? foodflow.success : foodflow.muted)
                        .withOpacity(0.12),
                    borderRadius: BorderRadius.circular(99),
                    border: Border.all(
                      color: (_available ? foodflow.success : foodflow.muted)
                          .withOpacity(0.28),
                    ),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Transform.scale(
                        scale: 0.78,
                        child: Switch(
                          key: const Key('availableSwitch'),
                          value: _available,
                          activeColor: foodflow.success,
                          materialTapTargetSize:
                              MaterialTapTargetSize.shrinkWrap,
                          onChanged: _setAvailable,
                        ),
                      ),
                      Text(
                        _available ? 'Online' : 'Paused',
                        style: GoogleFonts.poppins(
                          fontSize: 11.5,
                          fontWeight: FontWeight.w800,
                          color: _available ? foodflow.success : foodflow.muted,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 14),

            // Brand Gradient Hero Status Card (matches Delivery Dashboard)
            Container(
              padding: const EdgeInsets.all(18),
              decoration: foodflow.orangeBand(radius: 22),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Container(
                        width: 8,
                        height: 8,
                        decoration: BoxDecoration(
                          color: _available ? Colors.white : Colors.white54,
                          shape: BoxShape.circle,
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          _available
                              ? 'Ride & Parcel online'
                              : 'Ride & Parcel paused',
                          style: GoogleFonts.poppins(
                            color: Colors.white,
                            fontSize: 16.5,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ),
                      BrandStatusPill(
                        label: 'Weight check on',
                        icon: Icons.scale_rounded,
                        color: Colors.white,
                      ),
                    ],
                  ),
                  const SizedBox(height: 2),
                  Text(
                    _available
                        ? 'Receiving ride & parcel pickup requests'
                        : 'Turn online to accept new rides and parcels',
                    style: GoogleFonts.poppins(
                      color: Colors.white.withOpacity(0.86),
                      fontSize: 12,
                    ),
                  ),
                  const SizedBox(height: 14),
                  Divider(color: Colors.white.withOpacity(0.22), height: 1),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: _heroStat(
                          '${open.length + openParcels.length}',
                          'Open',
                        ),
                      ),
                      Container(
                        width: 1,
                        height: 28,
                        color: Colors.white.withOpacity(0.24),
                      ),
                      Expanded(
                        child: _heroStat('${_jobs.length}', 'Rides'),
                      ),
                      Container(
                        width: 1,
                        height: 28,
                        color: Colors.white.withOpacity(0.24),
                      ),
                      Expanded(
                        child: _heroStat('${_parcelOrders.length}', 'Parcels'),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            // Quick Actions Row
            Row(
              children: [
                Expanded(
                  child: _quickTile(
                    icon: Icons.receipt_long_rounded,
                    label: 'Orders',
                    color: accent,
                    onTap: () => widget.onSwitchTab?.call(1),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: _quickTile(
                    icon: Icons.bar_chart_rounded,
                    label: 'Earnings',
                    color: foodflow.success,
                    onTap: () => widget.onSwitchTab?.call(2),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: _quickTile(
                    icon: Icons.account_balance_wallet_rounded,
                    label: 'Wallet',
                    color: const Color(0xFF6D28D9),
                    onTap: () => widget.onSwitchTab?.call(3),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),

            if (_loading && _jobs.isEmpty && _parcelOrders.isEmpty)
              const Padding(
                padding: EdgeInsets.only(top: 60),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (_error != null && _jobs.isEmpty && _parcelOrders.isEmpty)
              _Notice(
                icon: Icons.cloud_off,
                title: 'Could not load rides & parcels',
                text: _error!,
                action: TextButton(
                  onPressed: _refresh,
                  child: const Text('Try again'),
                ),
              )
            else ...[
              if (active != null)
                _ActiveCard(
                  job: active,
                  busy: _busy,
                  onAdvance: () => _advance(active),
                  onCancel: () => _cancel(active),
                  onNavigate: () => _navigate(active),
                ),

              // Active Parcel Orders with inline Weight Validation
              for (final parcel in activeParcels) ...[
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Column(
                    children: [
                      _ParcelRequestCard(
                        order: parcel,
                        isActive: true,
                        busy: _busy,
                        onOpen: () async {
                          await Navigator.pushNamed(
                            context,
                            '/driver/order',
                            arguments: parcel.id,
                          );
                          if (mounted) _refresh(quiet: true);
                        },
                      ),
                      if (parcel.needsParcelWeightVerification) ...[
                        const SizedBox(height: 8),
                        ParcelWeightCard(
                          order: parcel,
                          onVerified: (_) => _refresh(quiet: true),
                        ),
                      ],
                    ],
                  ),
                ),
              ],

              if (active == null &&
                  activeParcels.isEmpty &&
                  ((open.isEmpty && openParcels.isEmpty) || !_available))
                _Notice(
                  icon: Icons.local_taxi_outlined,
                  title: _available ? 'No requests right now' : 'You are paused',
                  text: _available
                      ? 'New ride & parcel requests appear here automatically.'
                      : 'Switch online to start receiving ride & parcel requests.',
                ),

              if (active == null && _available) ...[
                for (final parcel in openParcels)
                  _ParcelRequestCard(
                    order: parcel,
                    isActive: false,
                    busy: _busy,
                    onAccept: () => _acceptParcel(parcel),
                    onOpen: () async {
                      await Navigator.pushNamed(
                        context,
                        '/driver/order',
                        arguments: parcel.id,
                      );
                      if (mounted) _refresh(quiet: true);
                    },
                  ),
                for (final job in open)
                  _RequestCard(
                    job: job,
                    busy: _busy,
                    onAccept: () => _accept(job),
                  ),
              ],
            ],
          ],
        ),
      ),
    );
  }

  Widget _heroStat(String value, String label) {
    return Column(
      children: [
        Text(
          value,
          style: GoogleFonts.poppins(
            color: Colors.white,
            fontSize: 18,
            fontWeight: FontWeight.w800,
          ),
        ),
        Text(
          label,
          style: GoogleFonts.poppins(
            color: Colors.white.withOpacity(0.82),
            fontSize: 11,
            fontWeight: FontWeight.w500,
          ),
        ),
      ],
    );
  }

  Widget _quickTile({
    required IconData icon,
    required String label,
    required Color color,
    required VoidCallback onTap,
  }) {
    return GlassCard(
      solid: true,
      radius: 18,
      padding: const EdgeInsets.symmetric(vertical: 14, horizontal: 8),
      onTap: onTap,
      child: Column(
        children: [
          Icon(icon, color: color, size: 22),
          const SizedBox(height: 6),
          Text(
            label,
            style: GoogleFonts.poppins(
              fontSize: 12,
              fontWeight: FontWeight.w700,
              color: foodflow.ink,
            ),
          ),
        ],
      ),
    );
  }
}

class _ParcelRequestCard extends StatelessWidget {
  const _ParcelRequestCard({
    required this.order,
    required this.isActive,
    required this.busy,
    required this.onOpen,
    this.onAccept,
  });

  final Order order;
  final bool isActive;
  final bool busy;
  final VoidCallback onOpen;
  final VoidCallback? onAccept;

  @override
  Widget build(BuildContext context) {
    const parcelViolet = Color(0xFF6D28D9);
    final declared = order.parcelDeclaredWeightKg;

    return GlassCard(
      solid: true,
      radius: 20,
      margin: EdgeInsets.only(bottom: isActive ? 0 : 10),
      onTap: onOpen,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const BrandStatusPill(
                label: 'Parcel',
                icon: Icons.local_shipping_rounded,
                color: parcelViolet,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  '#${order.orderNumber}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: GoogleFonts.poppins(
                    fontWeight: FontWeight.w800,
                    color: foodflow.ink,
                  ),
                ),
              ),
              Text(
                formatCurrency(
                  context,
                  order.driverEarningAmount > 0
                      ? order.driverEarningAmount
                      : order.total,
                ),
                style: GoogleFonts.poppins(
                  fontSize: 17,
                  fontWeight: FontWeight.w800,
                  color: foodflow.success,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              if (declared != null) ...[
                Icon(Icons.scale_rounded, size: 14, color: parcelViolet),
                const SizedBox(width: 4),
                Text(
                  'Declared ${declared.toStringAsFixed(1)} kg',
                  style: GoogleFonts.poppins(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                    color: parcelViolet,
                  ),
                ),
                const SizedBox(width: 10),
              ],
              Text(
                order.isCodPayment ? 'COD' : 'Prepaid',
                style: GoogleFonts.poppins(
                  fontSize: 12,
                  color: foodflow.muted,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          _Route(
            pickup: order.restaurant?.address ?? order.restaurant?.name ?? 'Pickup',
            drop: order.deliveryAddress,
          ),
          const SizedBox(height: 12),
          if (!isActive && onAccept != null)
            GlassButton(
              compact: true,
              label: 'Accept Parcel',
              loading: busy,
              onPressed: busy ? null : onAccept,
            )
          else
            GlassButton(
              compact: true,
              icon: Icons.navigation_rounded,
              label: 'Continue Parcel Delivery',
              onPressed: onOpen,
            ),
        ],
      ),
    );
  }
}

class _ActiveCard extends StatelessWidget {
  const _ActiveCard({
    required this.job,
    required this.busy,
    required this.onAdvance,
    required this.onCancel,
    required this.onNavigate,
  });

  final RideJob job;
  final bool busy;
  final Future<void> Function() onAdvance;
  final VoidCallback onCancel;
  final VoidCallback onNavigate;

  @override
  Widget build(BuildContext context) {
    final step = job.nextStep;
    final toDrop = job.status == 'ongoing';
    return GlassCard(
      key: const Key('activeRide'),
      solid: true,
      radius: 22,
      margin: const EdgeInsets.only(bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  'Current ${job.isRental ? 'rental' : 'ride'} · ${job.rideNumber}',
                  style: GoogleFonts.poppins(
                    fontWeight: FontWeight.w800,
                    color: foodflow.ink,
                  ),
                ),
              ),
              _Pill(
                label: switch (job.status) {
                  'accepted' => 'Going to pickup',
                  'pick_up' => 'At pickup',
                  'ongoing' => 'On the trip',
                  _ => job.status,
                },
              ),
            ],
          ),
          const SizedBox(height: 10),
          _Route(pickup: job.pickup, drop: job.drop),
          const SizedBox(height: 10),
          Row(
            children: [
              Text(
                _money(job.fare),
                style: GoogleFonts.poppins(
                  fontSize: 20,
                  fontWeight: FontWeight.w800,
                  color: foodflow.ink,
                ),
              ),
              const SizedBox(width: 8),
              Text(
                '${job.paymentMethod.toUpperCase()} · ${job.distanceKm.toStringAsFixed(1)} km',
                style: GoogleFonts.poppins(
                  color: foodflow.muted,
                  fontSize: 12,
                ),
              ),
            ],
          ),
          if (job.customerName != null) ...[
            const SizedBox(height: 6),
            Text(
              'Rider: ${job.customerName}${job.customerPhone != null ? ' · ${job.customerPhone}' : ''}',
              style: GoogleFonts.poppins(color: foodflow.muted, fontSize: 12),
            ),
          ],
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: onNavigate,
                  icon: const Icon(Icons.navigation_outlined, size: 18),
                  label: Text(toDrop ? 'Navigate to drop' : 'Navigate to pickup'),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          if (step != null)
            SwipeToConfirm(
              key: ValueKey('active_ride_${job.id}_${job.status}'),
              label: 'Swipe · ${step.label}',
              confirmedLabel: 'Updating…',
              loading: busy,
              accent: foodflow.success,
              height: 54,
              onConfirmed: onAdvance,
            ),
          if (job.canCancel)
            Center(
              child: TextButton(
                onPressed: busy ? null : onCancel,
                child: Text(
                  'Cancel ride',
                  style: TextStyle(color: foodflow.danger),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _RequestCard extends StatelessWidget {
  const _RequestCard({
    required this.job,
    required this.busy,
    required this.onAccept,
  });

  final RideJob job;
  final bool busy;
  final VoidCallback onAccept;

  @override
  Widget build(BuildContext context) {
    return GlassCard(
      solid: true,
      radius: 20,
      margin: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              BrandStatusPill(
                label: job.isRental ? 'Rental' : 'Ride',
                icon: Icons.local_taxi_rounded,
                color: const Color(0xFF2563EB),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  job.vehicleName,
                  style: GoogleFonts.poppins(
                    fontWeight: FontWeight.w800,
                    color: foodflow.ink,
                  ),
                ),
              ),
              Text(
                _money(job.fare),
                style: GoogleFonts.poppins(
                  fontSize: 18,
                  fontWeight: FontWeight.w800,
                  color: foodflow.success,
                ),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            '${job.distanceKm.toStringAsFixed(1)} km · ${job.paymentMethod.toUpperCase()}${job.surge > 1 ? ' · surge x${job.surge}' : ''}${job.scheduledAt != null ? ' · scheduled' : ''}',
            style: GoogleFonts.poppins(color: foodflow.muted, fontSize: 12),
          ),
          const SizedBox(height: 10),
          _Route(pickup: job.pickup, drop: job.drop),
          const SizedBox(height: 12),
          GlassButton(
            key: Key('accept_${job.id}'),
            compact: true,
            label: 'Accept Ride',
            loading: busy,
            onPressed: busy ? null : onAccept,
          ),
        ],
      ),
    );
  }
}

class _Route extends StatelessWidget {
  const _Route({required this.pickup, required this.drop});

  final String pickup;
  final String drop;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Column(
          children: [
            Icon(Icons.circle, size: 10, color: foodflow.success),
            Container(width: 2, height: 24, color: foodflow.line),
            Icon(Icons.location_on, size: 16, color: foodflow.danger),
          ],
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                pickup.isEmpty ? 'Pickup' : pickup,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: GoogleFonts.poppins(
                  fontWeight: FontWeight.w600,
                  fontSize: 13,
                  color: foodflow.ink,
                ),
              ),
              const SizedBox(height: 14),
              Text(
                drop.isEmpty ? 'Drop' : drop,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: GoogleFonts.poppins(
                  color: foodflow.muted,
                  fontSize: 12.5,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _Pill extends StatelessWidget {
  const _Pill({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
        decoration: BoxDecoration(
          color: foodflow.orange.withOpacity(0.14),
          borderRadius: BorderRadius.circular(99),
        ),
        child: Text(
          label,
          style: GoogleFonts.poppins(
            color: foodflow.orange,
            fontWeight: FontWeight.w800,
            fontSize: 11,
          ),
        ),
      );
}

class _Notice extends StatelessWidget {
  const _Notice({
    required this.icon,
    required this.title,
    required this.text,
    this.action,
  });

  final IconData icon;
  final String title;
  final String text;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 42, horizontal: 12),
        child: Column(
          children: [
            Icon(icon, size: 44, color: foodflow.faint),
            const SizedBox(height: 12),
            Text(
              title,
              style: GoogleFonts.poppins(
                fontWeight: FontWeight.w800,
                fontSize: 16,
                color: foodflow.ink,
              ),
            ),
            const SizedBox(height: 6),
            Text(
              text,
              textAlign: TextAlign.center,
              style: GoogleFonts.poppins(
                color: foodflow.muted,
                fontSize: 13,
                height: 1.4,
              ),
            ),
            if (action != null) action!,
          ],
        ),
      );
}

import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';

import '../../config/api_constants.dart';
import '../../models/order.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../services/driver_ride_service.dart';
import '../../theme/foodflow_theme.dart';
import '../../utils/currency_utils.dart';
import '../../widgets/aurora/aurora.dart';
import '../../widgets/aurora/swipe_to_confirm.dart';
import '../../widgets/parcel_weight_verification_sheet.dart';

/// Dedicated service-aware Trips & Orders screen for the Ride & Parcel mode.
/// Shows all ride, rental, and parcel jobs/orders in one clean list with
/// service & status filter chips.
class RideOrdersTab extends StatefulWidget {
  const RideOrdersTab({super.key, this.rideService});

  final DriverRideService? rideService;

  @override
  State<RideOrdersTab> createState() => _RideOrdersTabState();
}

class _RideOrdersTabState extends State<RideOrdersTab> {
  late final DriverRideService _rideService =
      widget.rideService ?? DriverRideService();
  final ApiService _api = ApiService();

  List<RideJob> _rides = const [];
  List<Order> _parcelOrders = const [];
  bool _loading = true;
  bool _busy = false;
  String _filter = 'all'; // all | ride | parcel | active | completed
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  int? get _me {
    try {
      return context.read<AuthProvider>().currentUser?.id;
    } catch (_) {
      return null;
    }
  }

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      final results = await Future.wait<dynamic>([
        _rideService.list().catchError((_) => <RideJob>[]),
        _fetchParcelOrders().catchError((_) => <Order>[]),
      ]);
      if (!mounted) return;
      setState(() {
        _rides = results[0] as List<RideJob>;
        _parcelOrders = results[1] as List<Order>;
        _error = null;
      });
    } catch (e) {
      if (mounted && !quiet) {
        setState(() => _error = rideErrorMessage(e));
      }
    } finally {
      if (mounted) setState(() => _loading = false);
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
      if (_isParcelOrRideMap(map)) {
        out.add(Order.fromJson(map));
      }
    }
    return out;
  }

  bool _isParcelOrRideMap(Map<String, dynamic> m) {
    final svc = '${m['service_type'] ?? m['order_type'] ?? m['booking_type'] ?? m['type'] ?? ''}'
        .toLowerCase()
        .trim();
    return svc.contains('parcel') ||
        svc.contains('courier') ||
        svc.contains('ride') ||
        svc.contains('cab') ||
        svc.contains('bike_taxi');
  }

  bool _isRideParcel(RideJob j) {
    final b = j.bookingType.toLowerCase();
    final v = j.vehicleName.toLowerCase();
    return b.contains('parcel') ||
        b.contains('courier') ||
        v.contains('parcel') ||
        v.contains('courier');
  }

  bool _isRideActive(RideJob j) {
    return j.status != 'completed' && j.status != 'cancelled';
  }

  Future<void> _advanceRide(RideJob job) async {
    final step = job.nextStep;
    if (step == null || _busy) return;
    String? pin;
    if (step.needsPin) {
      pin = await _askPin();
      if (pin == null) return;
    }
    setState(() => _busy = true);
    try {
      await _rideService.setStatus(job.id, step.status, pin: pin);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('${step.label} updated')),
        );
      }
      await _load(quiet: true);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(rideErrorMessage(e)),
            backgroundColor: foodflow.danger,
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<String?> _askPin() async {
    final ctl = TextEditingController();
    final pin = await showDialog<String>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Rider / Parcel PIN'),
        content: TextField(
          controller: ctl,
          autofocus: true,
          keyboardType: TextInputType.number,
          maxLength: 4,
          decoration: const InputDecoration(
            hintText: '4-digit PIN',
            helperText: 'Enter the PIN shown in the customer app.',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(c),
            child: const Text('Back'),
          ),
          FilledButton(
            onPressed: () {
              final v = ctl.text.trim();
              if (v.length >= 4) Navigator.pop(c, v);
            },
            child: const Text('Confirm'),
          ),
        ],
      ),
    );
    ctl.dispose();
    return pin;
  }

  @override
  Widget build(BuildContext context) {
    final me = _me;
    final filteredRides = _rides.where((j) {
      final isParcel = _isRideParcel(j);
      return switch (_filter) {
        'ride' => !isParcel,
        'parcel' => isParcel,
        'active' => _isRideActive(j) && (j.isMine(me) || j.isOpen),
        'completed' => j.status == 'completed',
        _ => true,
      };
    }).toList();

    final filteredParcels = _parcelOrders.where((o) {
      return switch (_filter) {
        'ride' => false,
        'parcel' => true,
        'active' => !o.isDelivered && !o.isDeliveryFailed,
        'completed' => o.isDelivered,
        _ => true,
      };
    }).toList();

    final totalCount = filteredRides.length + filteredParcels.length;

    return AuroraScaffold(
      appBar: GlassAppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Ride & Parcel Orders',
              style: GoogleFonts.poppins(
                color: foodflow.ink,
                fontSize: 18,
                fontWeight: FontWeight.w800,
              ),
            ),
            Text(
              '$totalCount trip${totalCount == 1 ? '' : 's'} & parcel${totalCount == 1 ? '' : 's'}',
              style: GoogleFonts.poppins(
                color: foodflow.muted,
                fontSize: 11.5,
                fontWeight: FontWeight.w500,
              ),
            ),
          ],
        ),
      ),
      body: Column(
        children: [
          SizedBox(
            height: 46,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 6),
              children: [
                _chip('All', 'all'),
                _chip('Ride', 'ride'),
                _chip('Parcel', 'parcel'),
                _chip('Active', 'active'),
                _chip('Completed', 'completed'),
              ],
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => _load(quiet: true),
              child: _loading && totalCount == 0
                  ? const Center(child: CircularProgressIndicator())
                  : _error != null && totalCount == 0
                      ? ListView(
                          children: [
                            const SizedBox(height: 140),
                            Center(
                              child: Text(
                                _error!,
                                style: TextStyle(color: foodflow.danger),
                              ),
                            ),
                            Center(
                              child: TextButton(
                                onPressed: _load,
                                child: const Text('Try again'),
                              ),
                            ),
                          ],
                        )
                      : totalCount == 0
                          ? ListView(
                              padding: const EdgeInsets.all(24),
                              children: [
                                const SizedBox(height: 80),
                                foodflow.emptyState(
                                  icon: Icons.local_taxi_rounded,
                                  title: 'No ride or parcel orders yet',
                                  subtitle:
                                      'Accepted rides and parcel drop-offs will appear here.',
                                ),
                              ],
                            )
                          : ListView(
                              physics: const AlwaysScrollableScrollPhysics(),
                              padding: const EdgeInsets.fromLTRB(16, 6, 16, 110),
                              children: [
                                for (final job in filteredRides)
                                  _rideCard(context, job, me),
                                for (final order in filteredParcels)
                                  _parcelOrderCard(context, order),
                              ],
                            ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _chip(String label, String key) {
    final active = _filter == key;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: GestureDetector(
        onTap: () => setState(() => _filter = key),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
          decoration: BoxDecoration(
            color: active ? foodflow.orange : foodflow.surfaceColor,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: active ? foodflow.orange : foodflow.line,
            ),
          ),
          child: Text(
            label,
            style: GoogleFonts.poppins(
              fontSize: 12.5,
              fontWeight: FontWeight.w700,
              color: active ? Colors.white : foodflow.ink,
            ),
          ),
        ),
      ),
    );
  }

  Widget _serviceBadge({required bool isParcel, required bool isRental}) {
    final (label, color, icon) = isParcel
        ? ('Parcel', const Color(0xFF6D28D9), Icons.local_shipping_rounded)
        : isRental
            ? ('Rental', const Color(0xFF0D9488), Icons.schedule_rounded)
            : ('Ride', const Color(0xFF2563EB), Icons.local_taxi_rounded);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: color.withOpacity(0.10),
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: color.withOpacity(0.22)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 12, color: color),
          const SizedBox(width: 4),
          Text(
            label,
            style: GoogleFonts.poppins(
              fontSize: 10.5,
              fontWeight: FontWeight.w800,
              color: color,
            ),
          ),
        ],
      ),
    );
  }

  Widget _statusPill(String status) {
    final s = status.toLowerCase();
    final (label, color) = switch (s) {
      'completed' || 'delivered' => ('Completed', foodflow.success),
      'cancelled' || 'failed' => ('Cancelled', foodflow.danger),
      'ongoing' || 'on_the_way' => ('In progress', foodflow.orange),
      'accepted' || 'pick_up' => ('Active', const Color(0xFFD97706)),
      _ => (status.replaceAll('_', ' '), foodflow.muted),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3.5),
      decoration: BoxDecoration(
        color: color.withOpacity(0.11),
        borderRadius: BorderRadius.circular(99),
      ),
      child: Text(
        label,
        style: GoogleFonts.poppins(
          fontSize: 10.5,
          fontWeight: FontWeight.w800,
          color: color,
        ),
      ),
    );
  }

  Widget _rideCard(BuildContext context, RideJob job, int? me) {
    final isParcel = _isRideParcel(job);
    final step = job.isMine(me) ? job.nextStep : null;

    return GlassCard(
      solid: true,
      radius: 20,
      margin: const EdgeInsets.only(bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              _serviceBadge(isParcel: isParcel, isRental: job.isRental),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  job.rideNumber.isNotEmpty
                      ? '#${job.rideNumber}'
                      : '${job.vehicleName} #${job.id}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: GoogleFonts.poppins(
                    fontSize: 14,
                    fontWeight: FontWeight.w800,
                    color: foodflow.ink,
                  ),
                ),
              ),
              _statusPill(job.status),
            ],
          ),
          const SizedBox(height: 12),
          _stopRow(
            Icons.radio_button_checked_rounded,
            foodflow.orange,
            'Pickup',
            job.pickup,
          ),
          const SizedBox(height: 8),
          _stopRow(
            Icons.location_on_rounded,
            foodflow.success,
            'Drop-off',
            job.drop,
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Icon(Icons.route_rounded, size: 14, color: foodflow.muted),
              const SizedBox(width: 4),
              Text(
                '${job.distanceKm.toStringAsFixed(1)} km',
                style: GoogleFonts.poppins(
                  fontSize: 12,
                  color: foodflow.muted,
                  fontWeight: FontWeight.w600,
                ),
              ),
              const SizedBox(width: 12),
              Icon(Icons.payments_outlined, size: 14, color: foodflow.muted),
              const SizedBox(width: 4),
              Text(
                job.paymentMethod.isEmpty
                    ? 'Prepaid'
                    : job.paymentMethod.toUpperCase(),
                style: GoogleFonts.poppins(
                  fontSize: 12,
                  color: foodflow.muted,
                  fontWeight: FontWeight.w600,
                ),
              ),
              const Spacer(),
              Text(
                formatCurrency(context, job.fare),
                style: GoogleFonts.poppins(
                  fontSize: 15,
                  fontWeight: FontWeight.w800,
                  color: foodflow.success,
                ),
              ),
            ],
          ),
          if (step != null) ...[
            const SizedBox(height: 12),
            SwipeToConfirm(
              key: ValueKey('ride_${job.id}_${job.status}'),
              label: 'Swipe · ${step.label}',
              confirmedLabel: 'Updating…',
              loading: _busy,
              accent: foodflow.success,
              height: 52,
              onConfirmed: () => _advanceRide(job),
            ),
          ],
        ],
      ),
    );
  }

  Widget _parcelOrderCard(BuildContext context, Order order) {
    return GlassCard(
      solid: true,
      radius: 20,
      margin: const EdgeInsets.only(bottom: 12),
      onTap: () async {
        await Navigator.pushNamed(context, '/driver/order', arguments: order.id);
        if (mounted) _load(quiet: true);
      },
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              _serviceBadge(isParcel: true, isRental: false),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  '#${order.orderNumber}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: GoogleFonts.poppins(
                    fontSize: 14,
                    fontWeight: FontWeight.w800,
                    color: foodflow.ink,
                  ),
                ),
              ),
              _statusPill(order.status),
            ],
          ),
          const SizedBox(height: 12),
          _stopRow(
            Icons.storefront_rounded,
            foodflow.orange,
            order.restaurant?.name ?? 'Pickup',
            order.restaurant?.address ?? '',
          ),
          const SizedBox(height: 8),
          _stopRow(
            Icons.location_on_rounded,
            foodflow.success,
            order.customerName,
            order.deliveryAddress,
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Text(
                order.isCodPayment ? 'COD' : 'Prepaid',
                style: GoogleFonts.poppins(
                  fontSize: 12,
                  color: foodflow.muted,
                  fontWeight: FontWeight.w600,
                ),
              ),
              if (order.parcelDeclaredWeightKg != null) ...[
                const SizedBox(width: 10),
                Icon(
                  Icons.scale_rounded,
                  size: 14,
                  color: order.isParcelWeightVerified
                      ? foodflow.success
                      : foodflow.orange,
                ),
                const SizedBox(width: 4),
                Text(
                  '${(order.parcelActualWeightKg ?? order.parcelDeclaredWeightKg)!.toStringAsFixed(1)} kg'
                  '${order.isParcelWeightVerified ? ' · Verified' : ''}',
                  style: GoogleFonts.poppins(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                    color: order.isParcelWeightVerified
                        ? foodflow.success
                        : foodflow.orange,
                  ),
                ),
              ],
              const Spacer(),
              Text(
                formatCurrency(context, order.driverEarningAmount > 0 ? order.driverEarningAmount : order.total),
                style: GoogleFonts.poppins(
                  fontSize: 15,
                  fontWeight: FontWeight.w800,
                  color: foodflow.success,
                ),
              ),
            ],
          ),
          if (order.needsParcelWeightVerification) ...[
            const SizedBox(height: 10),
            GlassButton(
              compact: true,
              icon: Icons.scale_rounded,
              label: 'Verify parcel weight',
              onPressed: () async {
                final updated = await showParcelWeightVerificationSheet(
                  context,
                  order: order,
                );
                if (updated != null && mounted) {
                  await _load(quiet: true);
                }
              },
            ),
          ],
        ],
      ),
    );
  }

  Widget _stopRow(IconData icon, Color tint, String title, String sub) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Container(
          width: 28,
          height: 28,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: tint.withOpacity(0.11),
            borderRadius: BorderRadius.circular(9),
          ),
          child: Icon(icon, size: 15, color: tint),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: GoogleFonts.poppins(
                  fontSize: 13,
                  fontWeight: FontWeight.w700,
                  color: foodflow.ink,
                ),
              ),
              if (sub.trim().isNotEmpty)
                Text(
                  sub,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: GoogleFonts.poppins(
                    fontSize: 11.5,
                    color: foodflow.muted,
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

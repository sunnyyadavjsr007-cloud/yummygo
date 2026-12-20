part of '../mobility_screens.dart';

/// Live Parcel Tracking & Weight Verification Screen wired to GET /parcel/orders/{id}/track.
class ParcelTrackingScreen extends StatefulWidget {
  const ParcelTrackingScreen({
    super.key,
    required this.orderId,
    this.initialOrder,
  });

  final int orderId;
  final ParcelOrderModel? initialOrder;

  @override
  State<ParcelTrackingScreen> createState() => _ParcelTrackingScreenState();
}

class _ParcelTrackingScreenState extends State<ParcelTrackingScreen> {
  static const _accent = AppTheme.mobilityBlue;

  ParcelOrderModel? _order;
  LatLng? _driverLoc;
  String _statusText = '';
  bool _loading = true;
  Timer? _poll;

  @override
  void initState() {
    super.initState();
    _order = widget.initialOrder;
    _load();
    _poll = Timer.periodic(const Duration(seconds: 8), (_) {
      if (_order != null && !_order!.isDelivered && !_order!.isCancelled) {
        _load(quiet: true);
      }
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) setState(() => _loading = true);
    try {
      final res = await ApiClient.get('/parcel/orders/${widget.orderId}/track');
      final data = res['data'] is Map
          ? Map<String, dynamic>.from(res['data'] as Map)
          : Map<String, dynamic>.from(res);
      final rawOrder = data['order'] is Map
          ? Map<String, dynamic>.from(data['order'] as Map)
          : data;
      final dl = data['driver_location'];
      LatLng? dPt;
      if (dl is Map) {
        final lat = double.tryParse('${dl['lat'] ?? dl['latitude'] ?? ''}');
        final lng = double.tryParse('${dl['lng'] ?? dl['longitude'] ?? ''}');
        if (lat != null && lng != null) dPt = LatLng(lat, lng);
      }
      if (mounted) {
        setState(() {
          _order = ParcelOrderModel.fromJson(rawOrder);
          _driverLoc = dPt;
          _statusText = '${data['status_text'] ?? ''}'.trim();
        });
      }
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  int _stageIndex(ParcelOrderModel o) {
    if (o.isDelivered) return 4;
    if (o.status == 'on_the_way' || o.status == 'picked_up') return 3;
    if (o.isWeightVerified) return 2;
    if (o.status == 'reached_pickup' || o.status == 'ready_for_pickup') {
      return 1;
    }
    return 0;
  }

  @override
  Widget build(BuildContext context) {
    final o = _order;
    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        title: Text(o != null ? 'Parcel #${o.orderNumber}' : 'Track Parcel'),
        actions: [
          IconButton(
            onPressed: _load,
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      body: _loading && o == null
          ? const Center(child: CircularProgressIndicator())
          : o == null
              ? const Center(child: Text('Could not load parcel details.'))
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
                    children: [
                      _mapCard(o),
                      const SizedBox(height: 12),
                      if (o.isWeightVerified ||
                          o.weightVerificationStatus == 'overweight' ||
                          o.needsAdjustmentPayment)
                        _weightStatusCard(o),
                      _progressCard(o),
                      const SizedBox(height: 12),
                      if (!o.isDelivered && !o.isCancelled) _otpCard(o),
                      if (o.driverName != null && o.driverName!.isNotEmpty) ...[
                        const SizedBox(height: 12),
                        _driverCard(o),
                      ],
                      const SizedBox(height: 12),
                      _summaryCard(o),
                    ],
                  ),
                ),
    );
  }

  Widget _mapCard(ParcelOrderModel o) {
    final pickup = (o.pickupLat != null && o.pickupLng != null)
        ? LatLng(o.pickupLat!, o.pickupLng!)
        : null;
    final drop = (o.dropLat != null && o.dropLng != null)
        ? LatLng(o.dropLat!, o.dropLng!)
        : null;
    final center = _driverLoc ?? pickup ?? drop ?? const LatLng(25.6093, 85.1376);

    return ClipRRect(
      borderRadius: BorderRadius.circular(20),
      child: SizedBox(
        height: 185,
        child: Stack(
          children: [
            YgMap(
              initialCenter: center,
              initialZoom: 13.2,
              polylines: [
                if (pickup != null && drop != null)
                  YgPolyline(points: [pickup, drop], color: _accent, width: 4),
              ],
              markers: [
                if (pickup != null)
                  YgMarker(
                    id: 'pickup',
                    point: pickup,
                    icon: Icons.radio_button_checked_rounded,
                    color: _accent,
                    size: 26,
                    pin: true,
                  ),
                if (drop != null)
                  YgMarker(
                    id: 'drop',
                    point: drop,
                    icon: Icons.location_on_rounded,
                    color: AppTheme.qcGreen,
                    size: 30,
                    pin: true,
                  ),
                if (_driverLoc != null)
                  YgMarker(
                    id: 'driver',
                    point: _driverLoc!,
                    icon: Icons.two_wheeler_rounded,
                    color: AppTheme.ink,
                    size: 34,
                  ),
              ],
            ),
            if (_statusText.isNotEmpty)
              Positioned(
                left: 10,
                top: 10,
                child: Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 10,
                    vertical: 5,
                  ),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.95),
                    borderRadius: BorderRadius.circular(99),
                  ),
                  child: Text(
                    _statusText,
                    style: const TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w800,
                      color: AppTheme.ink,
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _weightStatusCard(ParcelOrderModel o) {
    final isOver = o.weightVerificationStatus == 'overweight';
    final isAdj =
        o.weightVerificationStatus == 'adjusted' || o.needsAdjustmentPayment;
    final color = isOver
        ? const Color(0xFFE5484D)
        : isAdj
            ? const Color(0xFFD97706)
            : AppTheme.qcGreen;

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: color.withValues(alpha: 0.35), width: 1.3),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(Icons.scale_rounded, size: 18, color: color),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  isOver
                      ? 'Parcel Overweight for Vehicle'
                      : isAdj
                          ? 'Weight Adjusted at Pickup'
                          : 'Parcel Weight Verified',
                  style: TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w800,
                    color: color,
                  ),
                ),
              ),
              if (o.weightAdjustmentAmount > 0)
                Text(
                  '+ ${AppTheme.formatMoney(o.weightAdjustmentAmount)}',
                  style: TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w900,
                    color: color,
                  ),
                ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            'Declared: ${o.declaredWeightKg.toStringAsFixed(1)} kg'
            '${o.actualWeightKg != null ? ' · Verified: ${o.actualWeightKg!.toStringAsFixed(1)} kg' : ''}',
            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
          ),
          if (o.needsAdjustmentPayment) ...[
            const SizedBox(height: 6),
            const Text(
              'Extra weight adjustment payment is pending before final handover.',
              style: TextStyle(fontSize: 11.5, color: AppTheme.ink),
            ),
          ],
        ],
      ),
    );
  }

  Widget _progressCard(ParcelOrderModel o) {
    final stage = _stageIndex(o);
    const labels = ['Booked', 'Pickup', 'Weight', 'On Way', 'Done'];
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Row(
        children: [
          for (var i = 0; i < labels.length; i++)
            Expanded(
              child: Column(
                children: [
                  Container(
                    width: 26,
                    height: 26,
                    decoration: BoxDecoration(
                      color: i < stage
                          ? AppTheme.qcGreen
                          : i == stage
                              ? _accent
                              : const Color(0xFFF8FAFC),
                      shape: BoxShape.circle,
                      border: Border.all(
                        color: i <= stage
                            ? Colors.transparent
                            : const Color(0xFFE2E8F0),
                      ),
                    ),
                    child: Icon(
                      i < stage ? Icons.check_rounded : Icons.circle,
                      size: i < stage ? 15 : 8,
                      color: i <= stage ? Colors.white : AppTheme.muted,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    labels[i],
                    style: TextStyle(
                      fontSize: 10,
                      fontWeight:
                          i <= stage ? FontWeight.w800 : FontWeight.w500,
                      color: i <= stage ? AppTheme.ink : AppTheme.muted,
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }

  Widget _otpCard(ParcelOrderModel o) {
    final isPickupPhase = o.status == 'pending' ||
        o.status == 'ready_for_pickup' ||
        o.status == 'reached_pickup';
    final otp = isPickupPhase ? o.pickupOtp : o.deliveryOtp;
    if (otp == null || otp.isEmpty) return const SizedBox.shrink();

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: const Color(0xFFF8FAFC),
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: _accent.withValues(alpha: 0.30)),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  isPickupPhase ? 'Pickup Handover OTP' : 'Delivery Receiver OTP',
                  style: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                Text(
                  isPickupPhase
                      ? 'Share with partner at pickup'
                      : 'Share with partner on delivery',
                  style: const TextStyle(fontSize: 11, color: AppTheme.muted),
                ),
              ],
            ),
          ),
          Row(
            children: [
              for (final ch in otp.split(''))
                Container(
                  width: 30,
                  height: 34,
                  margin: const EdgeInsets.only(left: 5),
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(9),
                    border: Border.all(color: _accent, width: 1.4),
                  ),
                  child: Text(
                    ch,
                    style: const TextStyle(
                      fontSize: 15,
                      fontWeight: FontWeight.w900,
                      color: _accent,
                    ),
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _driverCard(ParcelOrderModel o) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Row(
        children: [
          Container(
            width: 44,
            height: 44,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: _accent.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(14),
            ),
            child: const Icon(Icons.two_wheeler_rounded, color: _accent),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  o.driverName!,
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                Text(
                  [o.vehicleName, o.driverPhone]
                      .where((s) => s != null && s.isNotEmpty)
                      .join(' · '),
                  style: const TextStyle(fontSize: 11.5, color: AppTheme.muted),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _summaryCard(ParcelOrderModel o) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                '${o.packageType} · ${o.declaredWeightKg.toStringAsFixed(1)} kg',
                style: const TextStyle(
                  fontSize: 13.5,
                  fontWeight: FontWeight.w800,
                ),
              ),
              Text(
                AppTheme.formatMoney(o.total),
                style: const TextStyle(
                  fontSize: 15,
                  fontWeight: FontWeight.w900,
                  color: AppTheme.qcGreen,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            'Pickup: ${o.pickupAddress}',
            style: const TextStyle(fontSize: 12, color: AppTheme.ink),
          ),
          const SizedBox(height: 4),
          Text(
            'Drop: ${o.dropAddress}',
            style: const TextStyle(fontSize: 12, color: AppTheme.muted),
          ),
        ],
      ),
    );
  }
}

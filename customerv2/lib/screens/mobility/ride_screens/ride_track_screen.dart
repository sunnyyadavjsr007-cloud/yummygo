part of '../ride_screens.dart';

/// Live ride tracking, Rapido-style: map with route and driver, searching pulse, driver card with call,
/// start PIN, trip progress and - once completed - fare summary and driver rating.
class RideTrackScreen extends StatefulWidget {
  const RideTrackScreen({super.key, required this.rideId});
  final int rideId;

  @override
  State<RideTrackScreen> createState() => _RideTrackScreenState();
}

class _RideTrackScreenState extends State<RideTrackScreen>
    with SingleTickerProviderStateMixin {
  final GlobalKey _sheetKey = GlobalKey();
  final DraggableScrollableController _sheetCtrl =
      DraggableScrollableController();
  double _sheetFraction = 0.45;
  String? _fittedFor;
  Map<String, dynamic>? _t;
  Timer? _timer;
  String? _error;
  bool _cancelling = false;
  bool _routeTried = false;
  _RouteInfo? _route;
  final YgMapController _map = YgMapController();
  late final AnimationController _pulse = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1900),
  )..repeat();
  int _stars = 0;
  final TextEditingController _feedback = TextEditingController();
  bool _rating = false;

  @override
  void initState() {
    super.initState();
    _poll();
    _timer = Timer.periodic(const Duration(seconds: 5), (_) => _poll());
  }

  @override
  void dispose() {
    _timer?.cancel();
    _sheetCtrl.dispose();
    _pulse.dispose();
    _feedback.dispose();
    super.dispose();
  }

  Future<void> _poll() async {
    try {
      final res = await ApiClient.get('/rides/${widget.rideId}/track');
      if (!mounted) return;
      setState(() {
        _t = res;
        _error = null;
      });
      _ensureRoute();
      // Re-frame the map when the stage changes (the sheet changes height and the driver moves).
      if (_fittedFor != '${res['status']}') {
        _fittedFor = '${res['status']}';
        _animateSheet('${res['status']}');
        _fit();
      }
      final st = res['status'];
      if ((st == 'completed' && res['rating'] != null) || st == 'cancelled') {
        _timer?.cancel();
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted && _t == null) {
        setState(() => _error = tr('Could not load this ride.'));
      }
    }
  }

  Future<void> _ensureRoute() async {
    if (_routeTried) return;
    final pick = _ll(_t?['pickup']);
    final drop = _ll(_t?['drop']);
    if (pick == null || drop == null) return;
    _routeTried = true;
    final r = await _fetchRoute(pick, drop);
    if (!mounted) return;
    setState(() => _route = r);
    _fit();
  }

  void _fit() {
    final pick = _ll(_t?['pickup']);
    final drop = _ll(_t?['drop']);
    final drv = _ll(_t?['driver_location']);
    if (pick == null || drop == null) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      try {
        final pts = <LatLng>[
          ...((_route?.points.isNotEmpty ?? false)
              ? _route!.points
              : [pick, drop]),
          ?drv,
        ];
        _map.fit(pts, padding: 40);
      } catch (_) {}
    });
  }

  /// Sensible sheet height per stage (the rider can still drag it anywhere between collapsed and expanded).
  double _sizeFor(String status) {
    switch (status) {
      case 'searching':
        return 0.44;
      case 'driver_assigned':
        return 0.68;
      case 'arriving':
        return 0.6;
      case 'in_progress':
        return 0.5;
      case 'completed':
        return 0.66;
      default:
        return 0.42;
    }
  }

  void _animateSheet(String status) {
    final size = _sizeFor(status);
    _sheetFraction = size;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted && _sheetCtrl.isAttached) {
        _sheetCtrl.animateTo(
          size,
          duration: const Duration(milliseconds: 320),
          curve: Curves.easeOutCubic,
        );
      }
    });
  }

  static const _headline = {
    'searching': 'Looking for your ride…',
    'driver_assigned': 'Your driver is on the way',
    'arriving': 'Your driver is arriving',
    'in_progress': 'Enjoy your ride',
    'completed': 'You\'ve arrived',
    'cancelled': 'Ride cancelled',
  };

  Future<void> _cancel() async {
    final ok = await showAppConfirmDialog(
      context: context,
      title: tr('Cancel this ride?'),
      message:
          tr('Your driver will be notified immediately if you cancel this trip.'),
      icon: Icons.local_taxi_rounded,
      cancelLabel: tr('Keep ride'),
      confirmLabel: tr('Cancel ride'),
      destructive: true,
    );
    if (ok != true) return;
    setState(() => _cancelling = true);
    try {
      await ApiClient.post(
        '/rides/${widget.rideId}/cancel',
        body: {'reason': tr('Cancelled by customer')},
      );
      await _poll();
    } on ApiException catch (e) {
      if (mounted) _toast(context, e.message);
    } finally {
      if (mounted) setState(() => _cancelling = false);
    }
  }

  Future<void> _submitRating() async {
    if (_stars == 0) return;
    setState(() => _rating = true);
    try {
      await ApiClient.post(
        '/rides/${widget.rideId}/rate',
        body: {'rating': _stars, 'feedback': _feedback.text.trim()},
      );
      await _poll();
    } on ApiException catch (e) {
      if (mounted) _toast(context, e.message);
    } finally {
      if (mounted) setState(() => _rating = false);
    }
  }

  Future<void> _call(String phone) async {
    final ok = await launchUrl(Uri(scheme: 'tel', path: phone));
    if (!ok && mounted) _toast(context, tr('Could not open the dialer.'));
  }

  LatLng? _ll(dynamic m) {
    if (m is! Map) return null;
    final lat = (m['lat'] as num?)?.toDouble();
    final lng = (m['lng'] as num?)?.toDouble();
    if (lat == null || lng == null || (lat == 0 && lng == 0)) return null;
    return LatLng(lat, lng);
  }

  Widget _addresses(Map<String, dynamic> t) {
    final pickup = (t['pickup'] as Map?)?['address'] ?? '';
    final drop = (t['drop'] as Map?)?['address'] ?? '';
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: AppTheme.border),
      ),
      child: Column(
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Padding(
                padding: EdgeInsets.only(top: 4),
                child: Icon(Icons.circle, size: 11, color: Color(0xFF16A34A)),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  '$pickup',
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontWeight: FontWeight.w700,
                    fontSize: 13,
                  ),
                ),
              ),
            ],
          ),
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 6),
            child: Divider(height: 1),
          ),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Padding(
                padding: EdgeInsets.only(top: 4),
                child: Icon(Icons.square, size: 11, color: Color(0xFFDC2626)),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  '$drop',
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontWeight: FontWeight.w700,
                    fontSize: 13,
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _driverCard(Map driver, String vehicle) {
    final name = '${driver['name'] ?? tr('Your driver')}';
    final number = '${driver['vehicle_number'] ?? ''}'.trim();
    final phone = '${driver['phone'] ?? ''}'.trim();
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: AppTheme.border),
      ),
      child: Row(
        children: [
          CircleAvatar(
            radius: 24,
            backgroundColor: _ink,
            child: Text(
              name.isEmpty ? 'D' : name[0].toUpperCase(),
              style: const TextStyle(
                color: Colors.white,
                fontWeight: FontWeight.w900,
                fontSize: 18,
              ),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  name,
                  style: const TextStyle(
                    fontWeight: FontWeight.w900,
                    fontSize: 16,
                  ),
                ),
                Text(
                  [vehicle, if (number.isNotEmpty) number].join(' • '),
                  style: const TextStyle(
                    color: AppTheme.muted,
                    fontWeight: FontWeight.w600,
                    fontSize: 12.5,
                  ),
                ),
              ],
            ),
          ),
          if (phone.isNotEmpty)
            Material(
              color: const Color(0xFFDCFCE7),
              shape: const CircleBorder(),
              child: InkWell(
                customBorder: const CircleBorder(),
                onTap: () => _call(phone),
                child: const Padding(
                  padding: EdgeInsets.all(12),
                  child: Icon(Icons.call_rounded, color: Color(0xFF15803D)),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _pinCard(String pin) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
    decoration: BoxDecoration(
      color: const Color(0xFFFFF7D6),
      borderRadius: BorderRadius.circular(16),
      border: Border.all(color: _rYellow, width: 1.4),
    ),
    child: Row(
      children: [
        const Icon(Icons.lock_outline_rounded, color: Color(0xFF92400E)),
        const SizedBox(width: 10),
        Expanded(
          child: Text(
            tr('Share this PIN with your driver to start the ride'),
            style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
          ),
        ),
        Row(
          children: [
            for (final d in pin.split(''))
              Container(
                margin: const EdgeInsets.only(left: 4),
                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 6),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  d,
                  style: const TextStyle(
                    fontSize: 20,
                    fontWeight: FontWeight.w900,
                  ),
                ),
              ),
          ],
        ),
      ],
    ),
  );

  Widget _fareRow(Map<String, dynamic> t, {String? label}) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
    decoration: BoxDecoration(
      color: Colors.white,
      borderRadius: BorderRadius.circular(16),
      border: Border.all(color: AppTheme.border),
    ),
    child: Row(
      children: [
        const Icon(Icons.payments_outlined, color: _ink),
        const SizedBox(width: 10),
        Expanded(
          child: Text(
            label ?? tr('Pay driver in cash'),
            style: const TextStyle(fontWeight: FontWeight.w700),
          ),
        ),
        Text(
          _money((t['fare'] as num?) ?? 0),
          style: const TextStyle(fontWeight: FontWeight.w900, fontSize: 19),
        ),
      ],
    ),
  );

  Widget _ratingBlock(Map<String, dynamic> t) {
    final rated = (t['rating'] as num?)?.toInt();
    if (rated != null) {
      return Column(
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              for (var i = 1; i <= 5; i++)
                Icon(
                  i <= rated ? Icons.star_rounded : Icons.star_outline_rounded,
                  color: _rYellow,
                  size: 34,
                ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            tr('Thanks for rating your ride!'),
            style: TextStyle(
              fontWeight: FontWeight.w800,
              color: AppTheme.muted,
            ),
          ),
        ],
      );
    }
    return Column(
      children: [
        Text(
          tr('How was your ride?'),
          style: TextStyle(fontWeight: FontWeight.w900, fontSize: 16),
        ),
        const SizedBox(height: 6),
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            for (var i = 1; i <= 5; i++)
              IconButton(
                onPressed: () => setState(() => _stars = i),
                icon: Icon(
                  i <= _stars ? Icons.star_rounded : Icons.star_outline_rounded,
                  color: _rYellow,
                  size: 38,
                ),
              ),
          ],
        ),
        if (_stars > 0) ...[
          TextField(
            controller: _feedback,
            maxLength: 200,
            decoration: InputDecoration(
              hintText: tr('Add a comment (optional)'),
              border: OutlineInputBorder(
                borderRadius: BorderRadius.circular(12),
              ),
              isDense: true,
            ),
          ),
          SizedBox(
            width: double.infinity,
            child: FilledButton(
              onPressed: _rating ? null : _submitRating,
              style: FilledButton.styleFrom(
                backgroundColor: _rYellow,
                foregroundColor: _ink,
                padding: const EdgeInsets.symmetric(vertical: 14),
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(14),
                ),
              ),
              child: _rating
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : Text(
                      tr('Submit rating'),
                      style: TextStyle(fontWeight: FontWeight.w900),
                    ),
            ),
          ),
        ],
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final t = _t;
    if (t == null) {
      return Scaffold(
        appBar: AppBar(title: Text(tr('Your ride'))),
        body: Center(
          child: _error != null
              ? Padding(padding: const EdgeInsets.all(24), child: Text(_error!))
              : const CircularProgressIndicator(),
        ),
      );
    }

    final status = '${t['status'] ?? ''}';
    final pick = _ll(t['pickup']);
    final drop = _ll(t['drop']);
    final drv = _ll(t['driver_location']);
    final driver = t['driver'] as Map?;
    final pin = t['start_pin']?.toString();
    final vehicle = '${t['vehicle_name'] ?? tr('Ride')}';
    final canCancel = status == 'searching' || status == 'driver_assigned';
    final searching = status == 'searching';
    final done = status == 'completed' || status == 'cancelled';
    final top = MediaQuery.of(context).padding.top;
    final eta = t['eta_mins'];

    return Scaffold(
      backgroundColor: Colors.white,
      body: Stack(
        children: [
          Positioned.fill(
            child: YgMap(
              controller: _map,
              initialCenter: drv ?? pick ?? const LatLng(20.5937, 78.9629),
              initialZoom: 14.5,
              onReady: _fit,
              padding: EdgeInsets.only(
                top: 110,
                bottom: _sheetFraction * MediaQuery.of(context).size.height + 36,
              ),
              polylines: [
                if (pick != null && drop != null)
                  YgPolyline(
                    points: (_route?.points.isNotEmpty ?? false)
                        ? _route!.points
                        : [pick, drop],
                    width: 5,
                    color: _ink,
                  ),
              ],
              markers: [
                if (pick != null)
                  YgMarker(
                    id: 'pickup',
                    point: pick,
                    dot: true,
                    size: searching ? 64 : 34,
                    color: const Color(0xFF16A34A),
                  ),
                if (drop != null)
                  YgMarker(
                    id: 'drop',
                    point: drop,
                    icon: Icons.location_on_rounded,
                    color: const Color(0xFFDC2626),
                    size: 38,
                    pin: true,
                  ),
                if (drv != null)
                  _vehicleMarker(
                    'driver',
                    drv,
                    vehicle.toLowerCase().contains('bike')
                        ? 'bike'
                        : (vehicle.toLowerCase().contains('auto')
                              ? 'auto'
                              : 'cab'),
                    size: 38,
                  ),
              ],
            ),
          ),
          Positioned(
            top: top + 8,
            left: 12,
            child: _roundMapButton(
              Icons.arrow_back_rounded,
              () => Navigator.of(context).pop(),
            ),
          ),
          Positioned(
            top: top + 14,
            right: 14,
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(20),
                boxShadow: [
                  BoxShadow(
                    color: Colors.black.withValues(alpha: 0.14),
                    blurRadius: 8,
                  ),
                ],
              ),
              child: Text(
                '${t['ride_number'] ?? ''}',
                style: const TextStyle(
                  fontWeight: FontWeight.w800,
                  fontSize: 12,
                ),
              ),
            ),
          ),
          DraggableScrollableSheet(
            controller: _sheetCtrl,
            initialChildSize: _sizeFor(status),
            minChildSize: 0.18,
            maxChildSize: 0.92,
            snap: true,
            snapSizes: const [0.18, 0.44, 0.68, 0.92],
            builder: (context, scroll) => Container(
              key: _sheetKey,
              decoration: BoxDecoration(
                color: const Color(0xFFF8FAFC),
                borderRadius: const BorderRadius.vertical(
                  top: Radius.circular(24),
                ),
                boxShadow: [
                  BoxShadow(
                    color: Colors.black.withValues(alpha: 0.18),
                    blurRadius: 18,
                  ),
                ],
              ),
              child: SafeArea(
                top: false,
                child: SingleChildScrollView(
                  controller: scroll,
                  padding: const EdgeInsets.fromLTRB(16, 10, 16, 14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Center(
                        child: Container(
                          width: 38,
                          height: 4,
                          decoration: BoxDecoration(
                            color: Colors.black.withValues(alpha: 0.14),
                            borderRadius: BorderRadius.circular(99),
                          ),
                        ),
                      ),
                      const SizedBox(height: 12),
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              tr(_headline[status] ?? status),
                              style: const TextStyle(
                                fontSize: 20,
                                fontWeight: FontWeight.w900,
                              ),
                            ),
                          ),
                          if (eta != null && !done && !searching)
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 12,
                                vertical: 6,
                              ),
                              decoration: BoxDecoration(
                                color: const Color(0xFF16A34A),
                                borderRadius: BorderRadius.circular(20),
                              ),
                              child: Text(
                                tr('{0} min', [eta]),
                                style: const TextStyle(
                                  color: Colors.white,
                                  fontWeight: FontWeight.w900,
                                ),
                              ),
                            ),
                        ],
                      ),
                      if (searching) ...[
                        const SizedBox(height: 4),
                        Text(
                          tr('We\'re connecting you with a nearby driver.'),
                          style: TextStyle(
                            color: AppTheme.muted,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        const SizedBox(height: 12),
                        ClipRRect(
                          borderRadius: BorderRadius.circular(8),
                          child: const LinearProgressIndicator(
                            minHeight: 5,
                            color: _rYellow,
                            backgroundColor: Color(0xFFE5E7EB),
                          ),
                        ),
                      ],
                      const SizedBox(height: 14),
                      if (driver != null && !done) ...[
                        _driverCard(driver, vehicle),
                        const SizedBox(height: 10),
                      ],
                      if (!done &&
                          !searching &&
                          pin != null &&
                          pin.isNotEmpty &&
                          status != 'in_progress') ...[
                        _pinCard(pin),
                        const SizedBox(height: 10),
                      ],
                      if (status == 'completed') ...[
                        _fareRow(t, label: tr('Pay your driver in cash')),
                        if ((t['distance_km'] as num? ?? 0) > 0)
                          Padding(
                            padding: const EdgeInsets.only(top: 6, bottom: 4),
                            child: Text(
                              tr('{0} km · {1} min · {2}', [t['distance_km'], t['duration_min'] ?? '-', vehicle]),
                              style: const TextStyle(
                                color: AppTheme.muted,
                                fontWeight: FontWeight.w600,
                                fontSize: 12.5,
                              ),
                            ),
                          ),
                        const SizedBox(height: 10),
                        _ratingBlock(t),
                        const SizedBox(height: 8),
                        SizedBox(
                          width: double.infinity,
                          child: OutlinedButton(
                            onPressed: () => Navigator.of(
                              context,
                            ).popUntil((r) => r.isFirst),
                            style: OutlinedButton.styleFrom(
                              foregroundColor: _ink,
                              padding: const EdgeInsets.symmetric(vertical: 14),
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(14),
                              ),
                            ),
                            child: Text(
                              tr('Done'),
                              style: TextStyle(fontWeight: FontWeight.w900),
                            ),
                          ),
                        ),
                      ] else if (status == 'cancelled') ...[
                        _addresses(t),
                        const SizedBox(height: 12),
                        SizedBox(
                          width: double.infinity,
                          child: FilledButton(
                            onPressed: () => Navigator.of(
                              context,
                            ).popUntil((r) => r.isFirst),
                            style: FilledButton.styleFrom(
                              backgroundColor: _rYellow,
                              foregroundColor: _ink,
                              padding: const EdgeInsets.symmetric(vertical: 15),
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(14),
                              ),
                            ),
                            child: Text(
                              tr('Book another ride'),
                              style: TextStyle(fontWeight: FontWeight.w900),
                            ),
                          ),
                        ),
                      ] else ...[
                        _addresses(t),
                        const SizedBox(height: 10),
                        _fareRow(t),
                        if (canCancel) ...[
                          const SizedBox(height: 12),
                          SizedBox(
                            width: double.infinity,
                            child: OutlinedButton(
                              onPressed: _cancelling ? null : _cancel,
                              style: OutlinedButton.styleFrom(
                                foregroundColor: const Color(0xFFDC2626),
                                side: const BorderSide(
                                  color: Color(0xFFFCA5A5),
                                ),
                                padding: const EdgeInsets.symmetric(
                                  vertical: 14,
                                ),
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(14),
                                ),
                              ),
                              child: Text(
                                tr('Cancel ride'),
                                style: TextStyle(fontWeight: FontWeight.w900),
                              ),
                            ),
                          ),
                        ],
                      ],
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

part of '../ride_screens.dart';

/// Rapido-style booking: map with the road route, vehicle list (ETA, drop time, seats, fare), Cash row and a
/// "Book" button for the chosen vehicle. Fares come from POST /api/rides/estimate; booking from POST /api/rides.
class RideBookingScreen extends StatefulWidget {
  const RideBookingScreen({
    super.key,
    this.initialMode,
    this.presetDrop,
    this.presetPlace,
  });

  /// Name of the tier to pre-select (e.g. "Bike").
  final String? initialMode;

  /// Text to pre-fill in the search (e.g. "Airport").
  final String? presetDrop;

  /// A fully resolved drop (e.g. from recent trips); skips the search step.
  final RidePlace? presetPlace;

  @override
  State<RideBookingScreen> createState() => _RideBookingScreenState();
}

class _RideBookingScreenState extends State<RideBookingScreen> {
  final YgMapController _map = YgMapController();
  final GlobalKey _sheetKey = GlobalKey();
  final DraggableScrollableController _sheetCtrl =
      DraggableScrollableController();

  @override
  void dispose() {
    _sheetCtrl.dispose();
    super.dispose();
  }

  RidePlace? _drop;
  _RouteInfo? _route;
  Map<String, dynamic>? _estimate;
  int? _tierId;
  List<Map<String, dynamic>> _tiers = [];
  List<Map<String, dynamic>> _nearby = [];
  bool _estimating = false;
  bool _booking = false;
  bool _signInNeeded = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadTiers();
    _loadNearby();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (widget.presetPlace != null) {
        _setDrop(widget.presetPlace!);
      } else {
        _openSearch(first: true, query: widget.presetDrop ?? '');
      }
    });
  }

  LatLng? get _pickup {
    return context.read<AppShellProvider>().ridePickupPoint;
  }

  Future<void> _loadTiers() async {
    try {
      final res = await ApiClient.get('/rides/vehicle-tiers');
      final list = (res['data'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      if (!mounted) return;
      setState(() {
        _tiers = list;
        final want = widget.initialMode?.toLowerCase().split(' ').first;
        final match = want == null
            ? null
            : list.where((t) => '${t['name']}'.toLowerCase().contains(want));
        _tierId =
            (match != null && match.isNotEmpty
                    ? match.first
                    : (list.isNotEmpty ? list.first : null))?['id']
                as int?;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) {
        setState(() => _error = tr('Could not load rides. Check your connection.'));
      }
    }
  }

  Future<void> _loadNearby() async {
    final p = _pickup;
    if (p == null) return;
    try {
      final res = await ApiClient.get(
        '/rides/nearby-vehicles',
        query: {'lat': '${p.latitude}', 'lng': '${p.longitude}'},
      );
      if (mounted) {
        setState(
          () => _nearby = (res['data'] as List? ?? const [])
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList(),
        );
      }
    } catch (_) {}
  }

  Future<void> _openSearch({bool first = false, String query = ''}) async {
    final p = await Navigator.of(context).push<RidePlace>(
      MaterialPageRoute(builder: (_) => RideSearchScreen(initialQuery: query)),
    );
    if (!mounted) return;
    if (p == null) {
      if (first && _drop == null) Navigator.of(context).pop();
      return;
    }
    _setDrop(p);
  }

  Future<void> _editPickup() async {
    await Navigator.of(
      context,
    ).push(MaterialPageRoute(builder: (_) => const AddressBookScreen()));
    if (!mounted) return;
    _loadNearby();
    if (_drop != null) _setDrop(_drop!);
  }

  Future<void> _setDrop(RidePlace place) async {
    setState(() {
      _drop = place;
      _route = null;
      _estimate = null;
      _error = null;
      _signInNeeded = false;
    });
    final pick = _pickup;
    if (pick == null) return;
    _fit();
    final route = await _fetchRoute(pick, place.point);
    if (mounted && _drop == place) {
      setState(() => _route = route);
      _fit();
    }
    await _estimateFares();
  }

  void _fit() {
    final pick = _pickup;
    final drop = _drop;
    if (pick == null || drop == null) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      try {
        final pts = (_route?.points.isNotEmpty ?? false)
            ? _route!.points
            : [pick, drop.point];
        _map.fit(pts, padding: 40);
      } catch (_) {}
    });
  }

  Future<void> _estimateFares() async {
    final pick = _pickup;
    final drop = _drop;
    if (pick == null || drop == null) return;
    if (!ApiClient.isAuthenticated) {
      setState(() => _signInNeeded = true);
      return;
    }
    setState(() {
      _estimating = true;
      _error = null;
      _signInNeeded = false;
    });
    try {
      final res = await ApiClient.post(
        '/rides/estimate',
        body: {
          'pickup_lat': pick.latitude,
          'pickup_lng': pick.longitude,
          'drop_lat': drop.lat,
          'drop_lng': drop.lng,
        },
      );
      if (mounted) setState(() => _estimate = res);
      _fit();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = tr('Could not calculate fares.'));
    } finally {
      if (mounted) setState(() => _estimating = false);
    }
  }

  Future<void> _signIn() async {
    if (await _ensureLoggedIn(context)) _estimateFares();
  }

  num? _fareFor(int tierId) {
    final fares = _estimate?['fares'] as List? ?? const [];
    for (final f in fares) {
      if (f is Map && f['vehicle_tier_id'] == tierId) return f['total'] as num?;
    }
    return null;
  }

  Map<String, dynamic>? get _tier {
    for (final t in _tiers) {
      if (t['id'] == _tierId) return t;
    }
    return null;
  }

  Future<void> _book() async {
    final pick = _pickup;
    final drop = _drop;
    final shell = context.read<AppShellProvider>();
    if (pick == null || drop == null || _tierId == null) return;
    if (!await _ensureLoggedIn(context)) return;
    setState(() => _booking = true);
    try {
      final res = await ApiClient.post(
        '/rides',
        body: {
          'vehicle_tier_id': _tierId,
          'pickup_address': shell.ridePickupLine.isEmpty
              ? 'Pickup'
              : shell.ridePickupLine,
          'pickup_lat': pick.latitude,
          'pickup_lng': pick.longitude,
          'drop_address': drop.full,
          'drop_lat': drop.lat,
          'drop_lng': drop.lng,
          'payment_method': 'cash',
        },
      );
      if (!mounted) return;
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(
          builder: (_) => RideTrackScreen(rideId: (res['id'] as num).toInt()),
        ),
      );
    } on ApiException catch (e) {
      if (mounted) _toast(context, e.message);
    } catch (_) {
      if (mounted) _toast(context, tr('Booking failed. Please try again.'));
    } finally {
      if (mounted) setState(() => _booking = false);
    }
  }

  Widget _placeChip(
    String text,
    Color dot,
    IconData trailing,
    VoidCallback onTap, {
    bool square = false,
  }) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.fromLTRB(12, 9, 6, 9),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(14),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withValues(alpha: 0.14),
              blurRadius: 8,
              offset: const Offset(0, 2),
            ),
          ],
        ),
        child: Row(
          children: [
            Container(
              width: 10,
              height: 10,
              decoration: BoxDecoration(
                color: dot,
                shape: square ? BoxShape.rectangle : BoxShape.circle,
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                text,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontWeight: FontWeight.w800,
                  fontSize: 13.5,
                ),
              ),
            ),
            Container(
              padding: const EdgeInsets.all(6),
              decoration: const BoxDecoration(
                color: Color(0xFFF1F5F9),
                shape: BoxShape.circle,
              ),
              child: Icon(trailing, size: 15, color: _ink),
            ),
          ],
        ),
      ),
    );
  }

  Widget _tierRow(Map<String, dynamic> t) {
    final selected = _tierId == t['id'];
    final fare = _fareFor(t['id'] as int);
    final eta = (t['eta_mins'] as num?)?.toInt() ?? 5;
    final dur = (_estimate?['duration_mins'] as num?)?.round();
    final cap = (t['capacity'] as num?)?.toInt() ?? 1;
    return GestureDetector(
      onTap: () => setState(() => _tierId = t['id'] as int),
      child: Container(
        margin: const EdgeInsets.fromLTRB(12, 0, 12, 8),
        padding: const EdgeInsets.fromLTRB(12, 12, 14, 12),
        decoration: BoxDecoration(
          color: selected ? const Color(0xFFF8FAFF) : Colors.white,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(
            color: selected ? const Color(0xFF1E3A8A) : Colors.transparent,
            width: selected ? 1.8 : 1,
          ),
        ),
        child: Row(
          children: [
            Container(
              width: 58,
              height: 58,
              decoration: BoxDecoration(
                color: const Color(0xFFF1F5F9),
                borderRadius: BorderRadius.circular(14),
              ),
              child: Icon(
                _tierIcon(t['icon']?.toString(), '${t['name']}'),
                size: 32,
                color: _ink,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    '${t['name']}',
                    style: const TextStyle(
                      fontWeight: FontWeight.w900,
                      fontSize: 16,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Row(
                    children: [
                      Flexible(
                        child: Text(
                          dur == null
                              ? tr('{0} mins away', [eta])
                              : tr('{0} mins away • Drop {1}', [eta, _clock(DateTime.now().add(Duration(minutes: eta + dur)))]),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 12,
                            color: AppTheme.muted,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                      const SizedBox(width: 6),
                      const Icon(
                        Icons.person_rounded,
                        size: 13,
                        color: AppTheme.muted,
                      ),
                      Text(
                        '$cap',
                        style: const TextStyle(
                          fontSize: 12,
                          color: AppTheme.muted,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                  ),
                  if ((t['surge_multiplier'] as num? ?? 1) > 1)
                    Text(
                      tr('{0}× demand pricing', [t['surge_multiplier']]),
                      style: const TextStyle(
                        fontSize: 11,
                        color: Color(0xFFB45309),
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                ],
              ),
            ),
            Text(
              fare != null
                  ? _money(fare)
                  : (_estimating
                        ? '…'
                        : tr('from {0}', [_money(t['minimum_fare'] ?? t['base_fare'] ?? 0)])),
              style: const TextStyle(fontWeight: FontWeight.w900, fontSize: 17),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final shell = context.watch<AppShellProvider>();
    final pick = _pickup;
    final drop = _drop;
    final top = MediaQuery.of(context).padding.top;
    final tier = _tier;
    final fare = tier == null ? null : _fareFor(tier['id'] as int);

    String cta;
    if (_booking) {
      cta = tr('Booking…');
    } else if (drop == null) {
      cta = tr('Choose a drop location');
    } else if (_signInNeeded) {
      cta = tr('Sign in to see fares');
    } else if (_estimate == null) {
      cta = _estimating ? tr('Calculating fares…') : tr('Fares unavailable');
    } else {
      cta = tr('Book {0}', [tier?['name'] ?? 'ride']);
    }
    final canTap =
        !_booking && (_signInNeeded || (_estimate != null && _tierId != null));

    return Scaffold(
      backgroundColor: Colors.white,
      body: Stack(
        children: [
          Positioned.fill(
            child: YgMap(
              controller: _map,
              initialCenter: pick ?? const LatLng(20.5937, 78.9629),
              initialZoom: pick == null ? 4.5 : 14.5,
              padding: EdgeInsets.only(
                top: 150,
                bottom: _sheetHeight(_sheetKey, 440) + 36,
              ),
              polylines: [
                if (pick != null && drop != null)
                  YgPolyline(
                    points: (_route?.points.isNotEmpty ?? false)
                        ? _route!.points
                        : [pick, drop.point],
                    width: 5,
                    color: _ink,
                  ),
              ],
              markers: [
                for (var i = 0; i < _nearby.length; i++)
                  _vehicleMarker(
                    'v$i',
                    LatLng(
                      (_nearby[i]['lat'] as num).toDouble(),
                      (_nearby[i]['lng'] as num).toDouble(),
                    ),
                    '${_nearby[i]['type']}',
                  ),
                if (pick != null)
                  YgMarker(
                    id: 'pickup',
                    point: pick,
                    dot: true,
                    size: 34,
                    color: const Color(0xFF16A34A),
                  ),
                if (drop != null)
                  YgMarker(
                    id: 'drop',
                    point: drop.point,
                    icon: Icons.location_on_rounded,
                    color: const Color(0xFFDC2626),
                    size: 38,
                    pin: true,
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
            top: top + 8,
            left: 64,
            right: 12,
            child: Column(
              children: [
                _placeChip(
                  shell.ridePickupIsLive
                      ? tr('Current location · {0}', [shell.ridePickupTitle])
                      : shell.ridePickupTitle,
                  const Color(0xFF16A34A),
                  Icons.edit_rounded,
                  _editPickup,
                ),
                const SizedBox(height: 6),
                _placeChip(
                  drop?.title ?? tr('Where to?'),
                  const Color(0xFFDC2626),
                  Icons.edit_rounded,
                  () => _openSearch(),
                  square: true,
                ),
              ],
            ),
          ),
          // Slide the sheet up for the full list, down to see more of the map.
          DraggableScrollableSheet(
            controller: _sheetCtrl,
            initialChildSize: 0.5,
            minChildSize: 0.2,
            maxChildSize: 0.9,
            snap: true,
            snapSizes: const [0.2, 0.5, 0.9],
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
              child: Column(
                children: [
                  Expanded(
                    child: ListView(
                      controller: scroll,
                      padding: const EdgeInsets.only(bottom: 4),
                      children: [
                        const SizedBox(height: 8),
                        Center(
                          child: Container(
                            width: 38,
                            height: 4,
                            decoration: BoxDecoration(
                              color: Colors.black.withValues(alpha: 0.18),
                              borderRadius: BorderRadius.circular(99),
                            ),
                          ),
                        ),
                        const SizedBox(height: 12),
                        if (pick == null)
                          Padding(
                            padding: EdgeInsets.fromLTRB(16, 8, 16, 12),
                            child: Text(
                              tr('Select a pickup address with a map location to see fares.'),
                              style: TextStyle(color: AppTheme.muted),
                            ),
                          ),
                        if (_error != null)
                          Padding(
                            padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
                            child: Text(
                              _error!,
                              style: const TextStyle(
                                color: Color(0xFFDC2626),
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                        if (_tiers.isEmpty && _error == null)
                          const Padding(
                            padding: EdgeInsets.all(20),
                            child: Center(child: CircularProgressIndicator()),
                          ),
                        for (final t in _tiers) _tierRow(t),
                      ],
                    ),
                  ),
                  Container(
                    color: Colors.white,
                    padding: EdgeInsets.fromLTRB(
                      16,
                      10,
                      16,
                      12 + MediaQuery.of(context).padding.bottom,
                    ),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Row(
                          children: [
                            const Icon(Icons.payments_outlined, color: _ink),
                            const SizedBox(width: 8),
                            Text(
                              tr('Cash'),
                              style: TextStyle(
                                fontWeight: FontWeight.w900,
                                fontSize: 15,
                              ),
                            ),
                            const Spacer(),
                            Text(
                              fare != null && _estimate != null
                                  ? tr('{0} km · {1} min', [_estimate!['distance_km'], _estimate!['duration_mins']])
                                  : tr('Pay the driver after the ride'),
                              style: const TextStyle(
                                fontSize: 12,
                                color: AppTheme.muted,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 10),
                        SizedBox(
                          width: double.infinity,
                          child: FilledButton(
                            onPressed: canTap
                                ? (_signInNeeded ? _signIn : _book)
                                : null,
                            style: FilledButton.styleFrom(
                              backgroundColor: _rYellow,
                              foregroundColor: _ink,
                              disabledBackgroundColor: const Color(0xFFE5E7EB),
                              padding: const EdgeInsets.symmetric(vertical: 16),
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(16),
                              ),
                            ),
                            child: _booking
                                ? const SizedBox(
                                    width: 20,
                                    height: 20,
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                    ),
                                  )
                                : Text(
                                    cta,
                                    style: const TextStyle(
                                      fontSize: 16,
                                      fontWeight: FontWeight.w900,
                                    ),
                                  ),
                          ),
                        ),
                      ],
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

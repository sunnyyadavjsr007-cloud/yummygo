part of '../mobility_screens.dart';

/// Rapido-inspired Ride & Parcel home with a real interactive Google Map +
/// Recent Destinations, 4-tile Explore strip, Promo Banner, Go Places, and live /api/parcel/vehicles.
class MobilityHomeScreen extends StatefulWidget {
  const MobilityHomeScreen({super.key});

  @override
  State<MobilityHomeScreen> createState() => _MobilityHomeScreenState();
}

class _MobilityHomeScreenState extends State<MobilityHomeScreen> {
  HomeLayoutResponse? _layout;
  List<Map<String, dynamic>> _vehicles = [];
  bool _loading = true;
  int _lastLocVersion = -1;
  final YgMapController _mapCtrl = YgMapController();

  // Default pickup center fallback when GPS/address coordinates are absent
  static const LatLng _defaultPickup = LatLng(25.6093, 85.1376);

  /// Where the rider is: live GPS (or the pickup they chose), never a stale delivery address.
  LatLng _pickupFor(AppShellProvider shell) =>
      shell.ridePickupPoint ?? _defaultPickup;

  static const _rapidoGold = Color(0xFFF59E0B);
  static const _rapidoDark = Color(0xFF111827);

  // Real data only: recent drops come from the rider's own trip history, vehicles from live online drivers.
  List<RidePlace> _recents = [];
  List<Map<String, dynamic>> _nearby = [];

  // (label, icon, tile colour, icon colour, kind, search text) - resolved to the nearest real place.
  static const _goPlaces = [
    (
      'Airport',
      Icons.flight_takeoff_rounded,
      Color(0xFFFEF3C7),
      Color(0xFFD97706),
      'airport',
      'airport',
    ),
    (
      'Railway Station',
      Icons.train_rounded,
      Color(0xFFDBEAFE),
      Color(0xFF1D4ED8),
      'railway',
      'railway station',
    ),
    (
      'Bus Stand',
      Icons.directions_bus_rounded,
      Color(0xFFDCFCE7),
      Color(0xFF15803D),
      'bus',
      'bus station',
    ),
  ];

  /// Nearest place per kind to the current pickup, with distance in km. Null while loading / not found.
  final Map<String, (RidePlace, double)?> _nearestGo = {};
  int _goToken = 0;

  Future<void> _loadGoPlaces() async {
    final token = ++_goToken;
    final pt = _pickupFor(context.read<AppShellProvider>());
    setState(() => _nearestGo.clear());
    for (final gp in _goPlaces) {
      final found = await findNearestPlace(gp.$5, gp.$6, pt);
      if (!mounted || token != _goToken) return;
      setState(() => _nearestGo[gp.$5] = found);
      await Future<void>.delayed(const Duration(milliseconds: 1100));
    }
  }

  @override
  void initState() {
    super.initState();
    // Ask the device where it is now; everything below follows the answer.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<AppShellProvider>().refreshLivePosition();
    });
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final shell = context.watch<AppShellProvider>();
    if (shell.rideLocationVersion != _lastLocVersion) {
      final hadPrev = _lastLocVersion != -1;
      _lastLocVersion = shell.rideLocationVersion;
      _load();
      _loadGoPlaces();
      if (hadPrev) {
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (mounted) _mapCtrl.move(_pickupFor(shell), 14.5);
        });
      }
    }
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    final here = _pickupFor(context.read<AppShellProvider>());
    final loc = {
      'lat': here.latitude.toStringAsFixed(6),
      'lng': here.longitude.toStringAsFixed(6),
    };
    try {
      final results = await Future.wait([
        ApiClient.get(
          '/v2/home-layout',
          query: {'service': 'parcel', ...loc},
        ).catchError((_) => const <String, dynamic>{}),
        ApiClient.get(
          '/parcel/vehicle-types',
        ).catchError((_) => const <String, dynamic>{}),
      ]);
      _loadNearbyAndRecents();
      final parsed = HomeLayoutResponse.fromJson(results[0], 'parcel');
      final rawVeh = results[1]['data'] is List
          ? results[1]['data'] as List
          : (results[1]['vehicles'] as List? ?? const []);
      if (mounted) {
        setState(() {
          _layout = parsed;
          _vehicles = rawVeh
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList();
        });
      }
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadNearbyAndRecents() async {
    final pt = _pickupFor(context.read<AppShellProvider>());
    try {
      final res = await ApiClient.get(
        '/rides/nearby-vehicles',
        query: {'lat': '${pt.latitude}', 'lng': '${pt.longitude}'},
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
    if (!ApiClient.isAuthenticated) {
      if (mounted && _recents.isNotEmpty) setState(() => _recents = []);
      return;
    }
    try {
      final res = await ApiClient.get('/rides');
      final out = <RidePlace>[];
      for (final r in (res['data'] as List? ?? const []).whereType<Map>()) {
        final lat = double.tryParse('${r['drop_lat']}');
        final lng = double.tryParse('${r['drop_lng']}');
        final addr = '${r['drop_address'] ?? ''}'.trim();
        if (lat == null ||
            lng == null ||
            addr.isEmpty ||
            (lat == 0 && lng == 0)) {
          continue;
        }
        final place = RidePlace.fromDisplayName(addr, lat, lng);
        if (out.any((e) => e.sameAs(place))) continue;
        out.add(place);
        if (out.length >= 3) break;
      }
      if (mounted) setState(() => _recents = out);
    } catch (_) {}
  }

  void _openRideBooking({
    String initialMode = 'Bike',
    String? presetDrop,
    RidePlace? presetPlace,
  }) {
    Navigator.of(context)
        .push(
          MaterialPageRoute(
            builder: (_) => RideBookingScreen(
              initialMode: initialMode,
              presetDrop: presetDrop,
              presetPlace: presetPlace,
            ),
          ),
        )
        .then((_) {
          if (mounted) _loadNearbyAndRecents();
        });
  }

  void _openParcelBooking({Map<String, dynamic>? vehicle}) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ParcelBookingScreen(initialVehicle: vehicle),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final shell = context.watch<AppShellProvider>();
    final accent = _layout?.headerBg ?? _rapidoGold;
    final pickupPt = _pickupFor(shell);
    final pickupLabel = shell.ridePickupTitle;
    final pickupAddress = shell.ridePickupLine.isEmpty
        ? (shell.liveBusy
              ? tr('Finding your location…')
              : tr('Tap to set pickup location'))
        : shell.ridePickupLine;

    return RefreshIndicator(
      onRefresh: _load,
      child: CustomScrollView(
        slivers: [
          SliverToBoxAdapter(
            child: HypercomHomeHeader(
              services: shell.headerServices,
              activeServiceSlug: shell.activeServiceSlug,
              onSelectService: shell.selectService,
              headerColor: accent,
              etaLabel: _layout?.etaLabel ?? tr('2 min ETA'),
              locationTitle: pickupLabel,
              locationSubtitle: pickupAddress,
              searchHint: tr('Where do you want to go?'),
              bagCount: 0,
              onLocationTap: () => Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const AddressBookScreen()),
              ),
              onSearchTap: () => _openRideBooking(),
              onBagTap: () => Navigator.of(context).push(
                MaterialPageRoute(
                  builder: (_) => const OrdersScreen(serviceFilter: 'parcel'),
                ),
              ),
              onProfileTap: () => Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const AccountWalletScreen()),
              ),
              categoryTabs: const [],
              selectedCategoryId: null,
              onSelectCategory: (_) {},
            ),
          ),

          SliverToBoxAdapter(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                // 1. Real interactive Google Map hero (Rapido style)
                SizedBox(
                  height: 215,
                  width: double.infinity,
                  child: Stack(
                    children: [
                      YgMap(
                        controller: _mapCtrl,
                        initialCenter: pickupPt,
                        initialZoom: 14.5,
                        markers: [
                          // Pickup center pin
                          YgMarker(
                            id: 'pickup',
                            point: pickupPt,
                            dot: true,
                            size: 34,
                            color: const Color(0xFF16A34A),
                          ),
                          // Real online drivers around the pickup (none when nobody is online)
                          for (var i = 0; i < _nearby.length; i++)
                            YgMarker(
                              id: 'v$i',
                              point: LatLng(
                                (_nearby[i]['lat'] as num).toDouble(),
                                (_nearby[i]['lng'] as num).toDouble(),
                              ),
                              icon: _nearby[i]['type'] == 'bike'
                                  ? Icons.two_wheeler_rounded
                                  : (_nearby[i]['type'] == 'auto'
                                        ? Icons.electric_rickshaw_rounded
                                        : Icons.local_taxi_rounded),
                              color: _nearby[i]['type'] == 'bike'
                                  ? _rapidoDark
                                  : (_nearby[i]['type'] == 'auto'
                                        ? const Color(0xFF059669)
                                        : const Color(0xFF1D4ED8)),
                              size: 30,
                            ),
                        ],
                      ),

                      // Floating Pickup Pill (Exact Rapido style)
                      Positioned(
                        top: 12,
                        left: 14,
                        right: 54,
                        child: GestureDetector(
                          onTap: () => Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => const AddressBookScreen(),
                            ),
                          ),
                          child: Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 12,
                              vertical: 9,
                            ),
                            decoration: BoxDecoration(
                              color: Colors.white.withValues(alpha: 0.96),
                              borderRadius: BorderRadius.circular(24),
                              boxShadow: [
                                BoxShadow(
                                  color: Colors.black.withValues(alpha: 0.14),
                                  blurRadius: 10,
                                  offset: const Offset(0, 3),
                                ),
                              ],
                            ),
                            child: Row(
                              children: [
                                Container(
                                  width: 10,
                                  height: 10,
                                  decoration: const BoxDecoration(
                                    color: Color(0xFF16A34A),
                                    shape: BoxShape.circle,
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: Text(
                                    '$pickupLabel · $pickupAddress',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      fontSize: 12.5,
                                      fontWeight: FontWeight.w800,
                                      color: AppTheme.ink,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                      ),

                      // Recenter button
                      Positioned(
                        top: 12,
                        right: 12,
                        child: GestureDetector(
                          onTap: () async {
                            await shell.refreshLivePosition(force: true);
                            if (mounted) _mapCtrl.move(_pickupFor(shell), 15);
                          },
                          child: Container(
                            width: 36,
                            height: 36,
                            decoration: BoxDecoration(
                              color: Colors.white.withValues(alpha: 0.95),
                              shape: BoxShape.circle,
                              boxShadow: [
                                BoxShadow(
                                  color: Colors.black.withValues(alpha: 0.12),
                                  blurRadius: 8,
                                ),
                              ],
                            ),
                            child: const Icon(
                              Icons.my_location_rounded,
                              size: 18,
                              color: AppTheme.ink,
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),

                // 2. Rapido Curved Frosted Sheet directly over Map bottom edge
                Transform.translate(
                  offset: const Offset(0, -14),
                  child: ClipRRect(
                    borderRadius: const BorderRadius.vertical(
                      top: Radius.circular(24),
                    ),
                    child: BackdropFilter(
                      filter: ImageFilter.blur(sigmaX: 16, sigmaY: 16),
                      child: Container(
                        padding: const EdgeInsets.fromLTRB(14, 10, 14, 110),
                        decoration: const BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.vertical(
                            top: Radius.circular(24),
                          ),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            // Drag handle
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

                            // 3. Recent Destinations (Exact Rapido style)
                            for (int i = 0; i < _recents.length; i++) ...[
                              InkWell(
                                onTap: () =>
                                    _openRideBooking(presetPlace: _recents[i]),
                                child: Padding(
                                  padding: const EdgeInsets.symmetric(
                                    vertical: 10,
                                    horizontal: 4,
                                  ),
                                  child: Row(
                                    children: [
                                      const Icon(
                                        Icons.history_rounded,
                                        color: AppTheme.muted,
                                        size: 20,
                                      ),
                                      const SizedBox(width: 12),
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              _recents[i].title,
                                              style: const TextStyle(
                                                fontSize: 14,
                                                fontWeight: FontWeight.w800,
                                                color: AppTheme.ink,
                                              ),
                                            ),
                                            Text(
                                              _recents[i].address,
                                              maxLines: 1,
                                              overflow: TextOverflow.ellipsis,
                                              style: const TextStyle(
                                                fontSize: 11.5,
                                                color: AppTheme.muted,
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      const Icon(
                                        Icons.favorite_border_rounded,
                                        size: 18,
                                        color: AppTheme.muted,
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                              if (i < _recents.length - 1)
                                Divider(
                                  height: 1,
                                  color: Colors.black.withValues(alpha: 0.06),
                                ),
                            ],
                            const SizedBox(height: 14),

                            // 4. Explore Strip (Exact Rapido 4 tiles: Parcel on Bike, Auto, Cab Economy, Bike)
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Text(
                                  tr('Explore'),
                                  style: TextStyle(
                                    fontSize: 16,
                                    fontWeight: FontWeight.w900,
                                    color: AppTheme.ink,
                                  ),
                                ),
                                GestureDetector(
                                  onTap: () => _openParcelBooking(),
                                  child: Text(
                                    tr('View All  ›'),
                                    style: TextStyle(
                                      fontSize: 12.5,
                                      fontWeight: FontWeight.w800,
                                      color: AppTheme.ink,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 10),
                            Row(
                              children: [
                                Expanded(
                                  child: _RapidoExploreTile(
                                    icon: Icons.inventory_2_rounded,
                                    label: tr('Parcel'),
                                    tint: const Color(0xFFFEF3C7),
                                    iconColor: const Color(0xFFD97706),
                                    onTap: () => _openParcelBooking(),
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: _RapidoExploreTile(
                                    icon: Icons.electric_rickshaw_rounded,
                                    label: tr('Auto'),
                                    tint: const Color(0xFFD1FAE5),
                                    iconColor: const Color(0xFF059669),
                                    onTap: () =>
                                        _openRideBooking(initialMode: 'Auto'),
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: _RapidoExploreTile(
                                    icon: Icons.local_taxi_rounded,
                                    label: tr('Cab'),
                                    tint: const Color(0xFFDBEAFE),
                                    iconColor: const Color(0xFF1D4ED8),
                                    onTap: () =>
                                        _openRideBooking(initialMode: 'Cab AC'),
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: _RapidoExploreTile(
                                    icon: Icons.two_wheeler_rounded,
                                    label: tr('Bike'),
                                    tint: const Color(0xFFFEE2E2),
                                    iconColor: const Color(0xFFDC2626),
                                    onTap: () =>
                                        _openRideBooking(initialMode: 'Bike'),
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 16),

                            // 5. Rapido Navy/Gold Promo Banner
                            GestureDetector(
                              onTap: () => _openParcelBooking(),
                              child: ClipRRect(
                                borderRadius: BorderRadius.circular(18),
                                child: AspectRatio(
                                  aspectRatio: 1672 / 941,
                                  child: Image.asset(
                                    'assets/images/parcel_promo_banner.jpg',
                                    fit: BoxFit.cover,
                                    semanticLabel: tr('Send Parcel Now →'),
                                  ),
                                ),
                              ),
                            ),
                            const SizedBox(height: 18),

                            // 6. Go Places Strip (Rapido style)
                            Text(
                              tr('Go Places'),
                              style: TextStyle(
                                fontSize: 15.5,
                                fontWeight: FontWeight.w900,
                                color: AppTheme.ink,
                              ),
                            ),
                            const SizedBox(height: 10),
                            SizedBox(
                              height: 122,
                              child: ListView.separated(
                                scrollDirection: Axis.horizontal,
                                itemCount: _goPlaces.length,
                                separatorBuilder: (_, _) =>
                                    const SizedBox(width: 10),
                                itemBuilder: (_, i) {
                                  final gp = _goPlaces[i];
                                  final near = _nearestGo[gp.$5];
                                  return GestureDetector(
                                    onTap: () => near != null
                                        ? _openRideBooking(presetPlace: near.$1)
                                        : _openRideBooking(presetDrop: gp.$6),
                                    child: Container(
                                      width: 138,
                                      padding: const EdgeInsets.all(10),
                                      decoration: BoxDecoration(
                                        color: gp.$3,
                                        borderRadius: BorderRadius.circular(16),
                                        border: Border.all(
                                          color: Colors.white,
                                          width: 1.2,
                                        ),
                                      ),
                                      child: Column(
                                        mainAxisAlignment:
                                            MainAxisAlignment.center,
                                        children: [
                                          Icon(gp.$2, color: gp.$4, size: 30),
                                          const SizedBox(height: 6),
                                          Text(
                                            tr(gp.$1),
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: const TextStyle(
                                              fontSize: 12.5,
                                              fontWeight: FontWeight.w900,
                                              color: AppTheme.ink,
                                            ),
                                          ),
                                          const SizedBox(height: 2),
                                          Text(
                                            near != null
                                                ? tr('{0} · {1} km', [near.$1.title, near.$2.toStringAsFixed(near.$2 < 10 ? 1 : 0)])
                                                : (_nearestGo.containsKey(gp.$5)
                                                      ? tr('Search nearby')
                                                      : tr('Finding nearest…')),
                                            maxLines: 2,
                                            textAlign: TextAlign.center,
                                            overflow: TextOverflow.ellipsis,
                                            style: const TextStyle(
                                              fontSize: 10.5,
                                              fontWeight: FontWeight.w600,
                                              color: AppTheme.muted,
                                              height: 1.2,
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                  );
                                },
                              ),
                            ),
                            const SizedBox(height: 18),

                            // 7. Live Parcel Fleet from /api/parcel/vehicles
                            if (_loading)
                              const Padding(
                                padding: EdgeInsets.all(20),
                                child: Center(
                                  child: CircularProgressIndicator(),
                                ),
                              )
                            else if (_vehicles.isNotEmpty) ...[
                              Text(
                                tr('Active Parcel Fleet'),
                                style: TextStyle(
                                  fontSize: 15.5,
                                  fontWeight: FontWeight.w900,
                                  color: AppTheme.ink,
                                ),
                              ),
                              const SizedBox(height: 10),
                              for (final v in _vehicles)
                                Padding(
                                  padding: const EdgeInsets.only(bottom: 10),
                                  child: GestureDetector(
                                    onTap: () => _openParcelBooking(vehicle: v),
                                    child: Container(
                                      padding: const EdgeInsets.all(13),
                                      decoration: BoxDecoration(
                                        color: Colors.white,
                                        borderRadius: BorderRadius.circular(16),
                                        border: Border.all(
                                          color: AppTheme.border,
                                        ),
                                      ),
                                      child: Row(
                                        children: [
                                          Container(
                                            width: 44,
                                            height: 44,
                                            decoration: BoxDecoration(
                                              color: _rapidoGold.withValues(
                                                alpha: 0.16,
                                              ),
                                              borderRadius:
                                                  BorderRadius.circular(12),
                                            ),
                                            child: const Icon(
                                              Icons.two_wheeler_rounded,
                                              color: Color(0xFFB45309),
                                            ),
                                          ),
                                          const SizedBox(width: 12),
                                          Expanded(
                                            child: Column(
                                              crossAxisAlignment:
                                                  CrossAxisAlignment.start,
                                              children: [
                                                Text(
                                                  (v['name'] ?? tr('Vehicle'))
                                                      .toString(),
                                                  style: const TextStyle(
                                                    fontWeight: FontWeight.w900,
                                                    fontSize: 14,
                                                  ),
                                                ),
                                                Text(
                                                  tr('Up to {0} kg · {1}{2}/km', [v['max_weight_kg'] ?? 20, AppCurrency.symbol, v['per_km_rate'] ?? 10]),
                                                  style: const TextStyle(
                                                    fontSize: 11.5,
                                                    color: AppTheme.muted,
                                                  ),
                                                ),
                                              ],
                                            ),
                                          ),
                                          Text(
                                            AppTheme.formatMoney(
                                              double.tryParse(
                                                    '${v['base_fare'] ?? 0}',
                                                  ) ??
                                                  0,
                                            ),
                                            style: const TextStyle(
                                              fontWeight: FontWeight.w900,
                                              fontSize: 15,
                                              color: AppTheme.ink,
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                  ),
                                ),
                            ],
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

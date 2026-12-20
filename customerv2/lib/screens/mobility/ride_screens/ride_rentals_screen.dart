part of '../ride_screens.dart';

/// Redesigned Hourly Rentals experience wired 100% to live
/// GET /api/rides/rental-packages and POST /api/rides/rentals.
class RideRentalsScreen extends StatefulWidget {
  const RideRentalsScreen({super.key});

  @override
  State<RideRentalsScreen> createState() => _RideRentalsScreenState();
}

class _RideRentalsScreenState extends State<RideRentalsScreen> {
  static const _accent = AppTheme.mobilityBlue;
  static const _teal = Color(0xFF0D9488);

  List<Map<String, dynamic>> _packages = [];
  bool _loading = true;
  String? _error;
  int? _selectedId;
  int? _selectedHours; // null = All durations
  bool _booking = false;
  String _paymentMethod = 'cash'; // cash | wallet | online

  String _pickupAddress = '';
  LatLng? _pickupPoint;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _initPickup());
    _load();
  }

  Future<void> _initPickup() async {
    if (!mounted) return;
    final shell = context.read<AppShellProvider>();
    if (shell.ridePickupPoint == null) {
      await shell.refreshLivePosition();
    }
    if (!mounted) return;
    setState(() {
      _pickupPoint = shell.ridePickupPoint;
      _pickupAddress = shell.ridePickupLine.isNotEmpty
          ? shell.ridePickupLine
          : (shell.selectedAddress?.addressLine ?? '');
    });
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get('/rides/rental-packages');
      final list = (res['data'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      if (mounted) {
        setState(() {
          _packages = list;
          if (_selectedId == null && list.isNotEmpty) {
            _selectedId = int.tryParse('${list.first['id']}');
          }
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) {
        setState(() => _error = tr('Could not load rental packages.'));
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _pickLocation() async {
    final place = await Navigator.of(context).push<RidePlace>(
      MaterialPageRoute(
        builder: (_) => RideSearchScreen(initialQuery: _pickupAddress),
      ),
    );
    if (place == null || !mounted) return;
    setState(() {
      _pickupAddress = place.full;
      _pickupPoint = place.point;
    });
  }

  List<int> get _availableHours {
    final set = <int>{};
    for (final p in _packages) {
      final h = int.tryParse('${p['hours'] ?? ''}');
      if (h != null && h > 0) set.add(h);
    }
    final sorted = set.toList()..sort();
    return sorted;
  }

  List<Map<String, dynamic>> get _visiblePackages {
    if (_selectedHours == null) return _packages;
    return _packages
        .where((p) => int.tryParse('${p['hours'] ?? ''}') == _selectedHours)
        .toList();
  }

  Map<String, dynamic>? get _selectedPkg {
    final vis = _visiblePackages;
    if (vis.isEmpty) return null;
    for (final p in vis) {
      if (int.tryParse('${p['id']}') == _selectedId) return p;
    }
    return vis.first;
  }

  IconData _vehicleIcon(Map<String, dynamic> pkg) {
    final name = '${pkg['name'] ?? ''} ${pkg['vehicle_name'] ?? ''}'.toLowerCase();
    if (name.contains('suv') || name.contains('sedan') || name.contains('cab') || name.contains('car')) {
      return Icons.local_taxi_rounded;
    }
    if (name.contains('auto') || name.contains('rickshaw')) {
      return Icons.electric_rickshaw_rounded;
    }
    if (name.contains('bike') || name.contains('moto')) {
      return Icons.two_wheeler_rounded;
    }
    return Icons.schedule_rounded;
  }

  Future<void> _confirmAndBook(Map<String, dynamic> pkg) async {
    var here = _pickupPoint;
    var addrLine = _pickupAddress.trim();
    if (here == null) {
      final shell = context.read<AppShellProvider>();
      await shell.refreshLivePosition();
      if (!mounted) return;
      here = shell.ridePickupPoint;
      if (addrLine.isEmpty) addrLine = shell.ridePickupLine;
    }
    if (here == null) {
      _toast(context, tr('Please select a pickup location first.'));
      await _pickLocation();
      return;
    }
    if (addrLine.isEmpty) addrLine = 'Current Pickup Location';
    if (!await _ensureLoggedIn(context) || !mounted) return;

    var chosenPay = _paymentMethod;
    final confirmed = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 40,
                  height: 4,
                  decoration: BoxDecoration(
                    color: const Color(0xFFE2E8F0),
                    borderRadius: BorderRadius.circular(99),
                  ),
                ),
              ),
              const SizedBox(height: 16),
              Row(
                children: [
                  Container(
                    width: 46,
                    height: 46,
                    decoration: BoxDecoration(
                      color: _accent.withValues(alpha: 0.11),
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: Icon(_vehicleIcon(pkg), color: _accent, size: 24),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '${pkg['name']}',
                          style: const TextStyle(
                            fontSize: 17,
                            fontWeight: FontWeight.w800,
                            color: AppTheme.ink,
                          ),
                        ),
                        Text(
                          '${pkg['hours']} hrs · ${pkg['km_included']} km included',
                          style: const TextStyle(
                            fontSize: 12,
                            color: AppTheme.muted,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                    ),
                  ),
                  Text(
                    _money(pkg['price'] ?? 0),
                    style: const TextStyle(
                      fontSize: 18,
                      fontWeight: FontWeight.w900,
                      color: _accent,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: const Color(0xFFF8FAFC),
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(color: const Color(0xFFE2E8F0)),
                ),
                child: Column(
                  children: [
                    Row(
                      children: [
                        const Icon(
                          Icons.radio_button_checked_rounded,
                          size: 16,
                          color: _accent,
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            addrLine,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const Divider(height: 16, color: Color(0xFFE2E8F0)),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(
                          'Extra km: ${_money(pkg['extra_km_fare'] ?? 0)}/km',
                          style: const TextStyle(
                            fontSize: 11.5,
                            color: AppTheme.muted,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        Text(
                          'Extra hr: ${_money(pkg['extra_hour_fare'] ?? 0)}/hr',
                          style: const TextStyle(
                            fontSize: 11.5,
                            color: AppTheme.muted,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),
              const Text(
                'Payment Method',
                style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 8),
              Row(
                children: [
                  for (final (k, lbl, ic) in const [
                    ('cash', 'Cash', Icons.payments_outlined),
                    ('wallet', 'Wallet', Icons.account_balance_wallet_outlined),
                    ('online', 'Online', Icons.credit_card_rounded),
                  ])
                    Expanded(
                      child: Padding(
                        padding: EdgeInsets.only(right: k == 'online' ? 0 : 8),
                        child: GestureDetector(
                          onTap: () => setSheet(() => chosenPay = k),
                          child: Container(
                            padding: const EdgeInsets.symmetric(vertical: 10),
                            decoration: BoxDecoration(
                              color: chosenPay == k
                                  ? _accent.withValues(alpha: 0.10)
                                  : const Color(0xFFF8FAFC),
                              borderRadius: BorderRadius.circular(13),
                              border: Border.all(
                                color: chosenPay == k
                                    ? _accent
                                    : const Color(0xFFE2E8F0),
                                width: chosenPay == k ? 1.5 : 1,
                              ),
                            ),
                            child: Column(
                              children: [
                                Icon(
                                  ic,
                                  size: 18,
                                  color: chosenPay == k
                                      ? _accent
                                      : AppTheme.muted,
                                ),
                                const SizedBox(height: 3),
                                Text(
                                  lbl,
                                  style: TextStyle(
                                    fontSize: 11.5,
                                    fontWeight: FontWeight.w700,
                                    color: chosenPay == k
                                        ? _accent
                                        : AppTheme.ink,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                height: 50,
                child: FilledButton(
                  onPressed: () => Navigator.pop(ctx, true),
                  style: FilledButton.styleFrom(
                    backgroundColor: _accent,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(16),
                    ),
                  ),
                  child: Text(
                    'Confirm Rental · ${_money(pkg['price'] ?? 0)}',
                    style: const TextStyle(
                      fontWeight: FontWeight.w800,
                      fontSize: 14.5,
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );

    if (confirmed != true || !mounted) return;
    setState(() {
      _paymentMethod = chosenPay;
      _booking = true;
    });
    try {
      final res = await ApiClient.post(
        '/rides/rentals',
        body: {
          'rental_package_id': pkg['id'],
          'pickup_address': addrLine,
          'pickup_lat': here.latitude,
          'pickup_lng': here.longitude,
          'payment_method': chosenPay,
        },
      );
      if (!mounted) return;
      final rideId = int.tryParse('${res['id'] ?? res['data']?['id'] ?? ''}');
      if (rideId != null && rideId > 0) {
        Navigator.of(context).push(
          MaterialPageRoute(builder: (_) => RideTrackScreen(rideId: rideId)),
        );
      } else {
        _toast(context, tr('Hourly rental booked!'));
      }
    } on ApiException catch (e) {
      if (mounted) _toast(context, e.message);
    } finally {
      if (mounted) setState(() => _booking = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final visible = _visiblePackages;
    final selected = _selectedPkg;
    final hours = _availableHours;

    return Scaffold(
      backgroundColor: Colors.white,
      body: Stack(
        children: [
          Positioned(
            top: -75,
            right: -55,
            child: IgnorePointer(
              child: Container(
                width: 240,
                height: 240,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  gradient: RadialGradient(
                    colors: [
                      _accent.withValues(alpha: 0.16),
                      _accent.withValues(alpha: 0.0),
                    ],
                  ),
                ),
              ),
            ),
          ),
          SafeArea(
            child: Column(
              children: [
                // Top Bar
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 10),
                  child: Row(
                    children: [
                      GestureDetector(
                        onTap: () => Navigator.of(context).maybePop(),
                        child: Container(
                          width: 38,
                          height: 38,
                          decoration: BoxDecoration(
                            color: Colors.white,
                            borderRadius: BorderRadius.circular(13),
                            border: Border.all(
                              color: _accent.withValues(alpha: 0.22),
                              width: 1.2,
                            ),
                            boxShadow: [
                              BoxShadow(
                                color: AppTheme.ink.withValues(alpha: 0.05),
                                blurRadius: 10,
                                offset: const Offset(0, 3),
                              ),
                            ],
                          ),
                          child: const Icon(
                            Icons.arrow_back_rounded,
                            size: 20,
                            color: AppTheme.ink,
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              tr('Hourly Rentals'),
                              style: const TextStyle(
                                fontSize: 17,
                                fontWeight: FontWeight.w800,
                                color: AppTheme.ink,
                              ),
                            ),
                            const Text(
                              'Dedicated ride for multiple stops',
                              style: TextStyle(
                                fontSize: 11.5,
                                color: AppTheme.muted,
                              ),
                            ),
                          ],
                        ),
                      ),
                      GestureDetector(
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute(
                            builder: (_) => const RideTripsScreen(),
                          ),
                        ),
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 10,
                            vertical: 6,
                          ),
                          decoration: BoxDecoration(
                            color: _accent.withValues(alpha: 0.10),
                            borderRadius: BorderRadius.circular(99),
                            border: Border.all(
                              color: _accent.withValues(alpha: 0.22),
                            ),
                          ),
                          child: const Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(
                                Icons.history_rounded,
                                size: 14,
                                color: _accent,
                              ),
                              SizedBox(width: 4),
                              Text(
                                'Trips',
                                style: TextStyle(
                                  fontSize: 11.5,
                                  fontWeight: FontWeight.w800,
                                  color: _accent,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),

                // Content
                Expanded(
                  child: _loading
                      ? const Center(child: CircularProgressIndicator())
                      : _error != null
                          ? Center(
                              child: Padding(
                                padding: const EdgeInsets.all(24),
                                child: Column(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Text(
                                      _error!,
                                      textAlign: TextAlign.center,
                                      style: const TextStyle(
                                        color: AppTheme.muted,
                                      ),
                                    ),
                                    const SizedBox(height: 10),
                                    FilledButton(
                                      onPressed: _load,
                                      child: Text(tr('Retry')),
                                    ),
                                  ],
                                ),
                              ),
                            )
                          : RefreshIndicator(
                              onRefresh: _load,
                              child: ListView(
                                padding: const EdgeInsets.fromLTRB(
                                  16,
                                  4,
                                  16,
                                  24,
                                ),
                                children: [
                                  // Hero Banner
                                  Container(
                                    padding: const EdgeInsets.all(16),
                                    decoration: BoxDecoration(
                                      gradient: const LinearGradient(
                                        begin: Alignment.topLeft,
                                        end: Alignment.bottomRight,
                                        colors: [Color(0xFF3B82F6), _accent],
                                      ),
                                      borderRadius: BorderRadius.circular(22),
                                      boxShadow: [
                                        BoxShadow(
                                          color: _accent.withValues(alpha: 0.26),
                                          blurRadius: 18,
                                          offset: const Offset(0, 8),
                                        ),
                                      ],
                                    ),
                                    child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        const Text(
                                          'Book by the hour',
                                          style: TextStyle(
                                            color: Colors.white,
                                            fontSize: 17,
                                            fontWeight: FontWeight.w900,
                                          ),
                                        ),
                                        const SizedBox(height: 4),
                                        Text(
                                          'Meetings, shopping or city errands — keep your driver on standby.',
                                          style: TextStyle(
                                            color: Colors.white
                                                .withValues(alpha: 0.88),
                                            fontSize: 12,
                                          ),
                                        ),
                                        const SizedBox(height: 12),
                                        Wrap(
                                          spacing: 6,
                                          runSpacing: 6,
                                          children: [
                                            for (final tag in const [
                                              'Multiple Stops',
                                              'Dedicated Partner',
                                              'Transparent Extra Rates',
                                            ])
                                              Container(
                                                padding:
                                                    const EdgeInsets.symmetric(
                                                  horizontal: 9,
                                                  vertical: 4,
                                                ),
                                                decoration: BoxDecoration(
                                                  color: Colors.white
                                                      .withValues(alpha: 0.18),
                                                  borderRadius:
                                                      BorderRadius.circular(99),
                                                ),
                                                child: Text(
                                                  tag,
                                                  style: const TextStyle(
                                                    color: Colors.white,
                                                    fontSize: 10.5,
                                                    fontWeight: FontWeight.w700,
                                                  ),
                                                ),
                                              ),
                                          ],
                                        ),
                                      ],
                                    ),
                                  ),
                                  const SizedBox(height: 14),

                                  // Pickup Location Card
                                  GestureDetector(
                                    onTap: _pickLocation,
                                    child: Container(
                                      padding: const EdgeInsets.all(13),
                                      decoration: BoxDecoration(
                                        color: const Color(0xFFF8FAFC),
                                        borderRadius: BorderRadius.circular(18),
                                        border: Border.all(
                                          color: const Color(0xFFE2E8F0),
                                        ),
                                      ),
                                      child: Row(
                                        children: [
                                          Container(
                                            width: 36,
                                            height: 36,
                                            decoration: BoxDecoration(
                                              color: _accent
                                                  .withValues(alpha: 0.12),
                                              borderRadius:
                                                  BorderRadius.circular(11),
                                            ),
                                            child: const Icon(
                                              Icons.my_location_rounded,
                                              size: 18,
                                              color: _accent,
                                            ),
                                          ),
                                          const SizedBox(width: 10),
                                          Expanded(
                                            child: Column(
                                              crossAxisAlignment:
                                                  CrossAxisAlignment.start,
                                              children: [
                                                const Text(
                                                  'Pickup Location',
                                                  style: TextStyle(
                                                    fontSize: 10.5,
                                                    fontWeight: FontWeight.w700,
                                                    color: AppTheme.muted,
                                                  ),
                                                ),
                                                Text(
                                                  _pickupAddress.isEmpty
                                                      ? 'Tap to choose pickup location'
                                                      : _pickupAddress,
                                                  maxLines: 1,
                                                  overflow:
                                                      TextOverflow.ellipsis,
                                                  style: const TextStyle(
                                                    fontSize: 13,
                                                    fontWeight: FontWeight.w700,
                                                    color: AppTheme.ink,
                                                  ),
                                                ),
                                              ],
                                            ),
                                          ),
                                          const Text(
                                            'Change',
                                            style: TextStyle(
                                              fontSize: 12,
                                              fontWeight: FontWeight.w800,
                                              color: _accent,
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                  ),
                                  const SizedBox(height: 14),

                                  // Duration Filter Chips
                                  if (hours.length > 1) ...[
                                    const Text(
                                      'Choose Duration',
                                      style: TextStyle(
                                        fontSize: 13.5,
                                        fontWeight: FontWeight.w800,
                                      ),
                                    ),
                                    const SizedBox(height: 8),
                                    SingleChildScrollView(
                                      scrollDirection: Axis.horizontal,
                                      child: Row(
                                        children: [
                                          _hourChip('All', null),
                                          for (final h in hours)
                                            _hourChip('$h hr', h),
                                        ],
                                      ),
                                    ),
                                    const SizedBox(height: 14),
                                  ],

                                  // Packages List
                                  const Text(
                                    'Select Rental Package',
                                    style: TextStyle(
                                      fontSize: 13.5,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                  const SizedBox(height: 10),
                                  if (visible.isEmpty)
                                    Padding(
                                      padding: const EdgeInsets.all(32),
                                      child: Center(
                                        child: Text(
                                          tr(
                                            'No rental packages available right now.',
                                          ),
                                          style: const TextStyle(
                                            color: AppTheme.muted,
                                          ),
                                        ),
                                      ),
                                    )
                                  else
                                    for (final pkg in visible)
                                      _packageCard(
                                        pkg,
                                        isSelected: selected != null &&
                                            pkg['id'] == selected['id'],
                                      ),
                                ],
                              ),
                            ),
                ),

                // Sticky Bottom CTA
                if (selected != null)
                  Container(
                    padding: const EdgeInsets.fromLTRB(16, 10, 16, 14),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      border: const Border(
                        top: BorderSide(color: Color(0xFFE2E8F0)),
                      ),
                      boxShadow: [
                        BoxShadow(
                          color: AppTheme.ink.withValues(alpha: 0.05),
                          blurRadius: 12,
                          offset: const Offset(0, -4),
                        ),
                      ],
                    ),
                    child: Row(
                      children: [
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              '${selected['hours']} hr · ${selected['km_included']} km',
                              style: const TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w700,
                                color: AppTheme.muted,
                              ),
                            ),
                            Text(
                              _money(selected['price'] ?? 0),
                              style: const TextStyle(
                                fontSize: 18,
                                fontWeight: FontWeight.w900,
                                color: AppTheme.ink,
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: SizedBox(
                            height: 48,
                            child: FilledButton(
                              onPressed: _booking
                                  ? null
                                  : () => _confirmAndBook(selected),
                              style: FilledButton.styleFrom(
                                backgroundColor: _accent,
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(16),
                                ),
                              ),
                              child: _booking
                                  ? const SizedBox(
                                      width: 20,
                                      height: 20,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2.2,
                                        color: Colors.white,
                                      ),
                                    )
                                  : const Text(
                                      'Book Hourly Rental',
                                      style: TextStyle(
                                        fontWeight: FontWeight.w800,
                                        fontSize: 14,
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
          ),
        ],
      ),
    );
  }

  Widget _hourChip(String label, int? h) {
    final active = _selectedHours == h;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        label: Text(label),
        selected: active,
        selectedColor: _accent,
        labelStyle: TextStyle(
          color: active ? Colors.white : AppTheme.ink,
          fontWeight: FontWeight.w700,
          fontSize: 12,
        ),
        onSelected: (_) => setState(() => _selectedHours = h),
      ),
    );
  }

  Widget _packageCard(Map<String, dynamic> pkg, {required bool isSelected}) {
    return GestureDetector(
      onTap: () => setState(() => _selectedId = int.tryParse('${pkg['id']}')),
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 160),
        margin: const EdgeInsets.only(bottom: 10),
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: isSelected ? _accent.withValues(alpha: 0.05) : Colors.white,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(
            color: isSelected ? _accent : const Color(0xFFE2E8F0),
            width: isSelected ? 1.6 : 1.1,
          ),
          boxShadow: isSelected
              ? [
                  BoxShadow(
                    color: _accent.withValues(alpha: 0.12),
                    blurRadius: 14,
                    offset: const Offset(0, 5),
                  ),
                ]
              : null,
        ),
        child: Row(
          children: [
            Container(
              width: 48,
              height: 48,
              decoration: BoxDecoration(
                color: isSelected
                    ? _accent.withValues(alpha: 0.13)
                    : const Color(0xFFF8FAFC),
                borderRadius: BorderRadius.circular(14),
              ),
              child: Icon(
                _vehicleIcon(pkg),
                color: isSelected ? _accent : AppTheme.ink,
                size: 24,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    '${pkg['name']}',
                    style: const TextStyle(
                      fontSize: 14.5,
                      fontWeight: FontWeight.w800,
                      color: AppTheme.ink,
                    ),
                  ),
                  const SizedBox(height: 3),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 8,
                      vertical: 2.5,
                    ),
                    decoration: BoxDecoration(
                      color: _teal.withValues(alpha: 0.10),
                      borderRadius: BorderRadius.circular(99),
                    ),
                    child: Text(
                      '${pkg['hours']} hr · ${pkg['km_included']} km included',
                      style: const TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w800,
                        color: _teal,
                      ),
                    ),
                  ),
                  const SizedBox(height: 5),
                  Text(
                    'Extra: ${_money(pkg['extra_km_fare'] ?? 0)}/km · ${_money(pkg['extra_hour_fare'] ?? 0)}/hr',
                    style: const TextStyle(
                      fontSize: 11,
                      color: AppTheme.muted,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ],
              ),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Text(
                  _money(pkg['price'] ?? 0),
                  style: TextStyle(
                    fontSize: 16.5,
                    fontWeight: FontWeight.w900,
                    color: isSelected ? _accent : AppTheme.ink,
                  ),
                ),
                const SizedBox(height: 4),
                Icon(
                  isSelected
                      ? Icons.check_circle_rounded
                      : Icons.radio_button_unchecked_rounded,
                  size: 18,
                  color: isSelected ? _accent : const Color(0xFFCBD5E1),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

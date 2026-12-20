part of '../mobility_screens.dart';

/// Complete 4-step Customer Parcel Booking flow wired 100% to live Laravel ParcelController:
/// - GET /parcel/vehicle-types
/// - POST /parcel/estimate
/// - POST /parcel/orders
class ParcelBookingScreen extends StatefulWidget {
  const ParcelBookingScreen({super.key, this.initialVehicle});

  final Map<String, dynamic>? initialVehicle;

  @override
  State<ParcelBookingScreen> createState() => _ParcelBookingScreenState();
}

class _ParcelBookingScreenState extends State<ParcelBookingScreen> {
  static const _accent = AppTheme.mobilityBlue;
  static const _violet = AppTheme.servicesViolet;

  static const _categories = <(String, IconData)>[
    ('Documents', Icons.description_outlined),
    ('Food / Tiffin', Icons.lunch_dining_outlined),
    ('Electronics', Icons.devices_other_rounded),
    ('Clothes', Icons.checkroom_rounded),
    ('Medicines', Icons.medication_outlined),
    ('Heavy Box', Icons.inventory_2_outlined),
  ];

  int _step = 0; // 0: Route & Contacts, 1: Package & Weight, 2: Vehicle & Fare, 3: Checkout

  final _pickupCtrl = TextEditingController();
  final _dropCtrl = TextEditingController();
  final _senderNameCtrl = TextEditingController();
  final _senderPhoneCtrl = TextEditingController();
  final _receiverNameCtrl = TextEditingController();
  final _receiverPhoneCtrl = TextEditingController();
  final _contentCtrl = TextEditingController(text: 'Parcel package');
  final _notesCtrl = TextEditingController();
  final _couponCtrl = TextEditingController();

  double? _pickupLat;
  double? _pickupLng;
  double? _dropLat;
  double? _dropLng;

  String _packageType = 'Documents';
  double _weightKg = 2.0;
  String _deliveryOption = 'standard'; // standard | express | same_day
  bool _isFragile = false;
  bool _insuranceRequested = false;
  String _paymentMethod = 'cod'; // cod | wallet | razorpay

  List<ParcelVehicleType> _vehicles = [];
  int? _vehicleId;
  ParcelEstimate? _estimate;
  bool _loadingVehicles = true;
  bool _estimating = false;
  bool _booking = false;
  String? _estimateError;

  @override
  void initState() {
    super.initState();
    _vehicleId = int.tryParse('${widget.initialVehicle?['id'] ?? ''}');
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final shell = context.read<AppShellProvider>();
      final addr = shell.selectedAddress;
      final pt = shell.ridePickupPoint;
      if (addr != null) {
        _pickupCtrl.text = addr.addressLine;
        _pickupLat = addr.latitude ?? pt?.latitude;
        _pickupLng = addr.longitude ?? pt?.longitude;
      } else if (pt != null) {
        _pickupLat = pt.latitude;
        _pickupLng = pt.longitude;
      }
      setState(() {});
    });
    _loadVehicles();
  }

  @override
  void dispose() {
    _pickupCtrl.dispose();
    _dropCtrl.dispose();
    _senderNameCtrl.dispose();
    _senderPhoneCtrl.dispose();
    _receiverNameCtrl.dispose();
    _receiverPhoneCtrl.dispose();
    _contentCtrl.dispose();
    _notesCtrl.dispose();
    _couponCtrl.dispose();
    super.dispose();
  }

  double get _approxDistanceKm {
    if (_pickupLat == null ||
        _pickupLng == null ||
        _dropLat == null ||
        _dropLng == null) {
      return 0;
    }
    return kmBetweenPoints(
      LatLng(_pickupLat!, _pickupLng!),
      LatLng(_dropLat!, _dropLng!),
    );
  }

  Future<void> _loadVehicles() async {
    setState(() => _loadingVehicles = true);
    try {
      final res = await ApiClient.get('/parcel/vehicle-types');
      final raw = res['data'] is List
          ? res['data'] as List
          : (res['vehicles'] as List? ?? const []);
      final list = raw
          .whereType<Map>()
          .map((e) => ParcelVehicleType.fromJson(Map<String, dynamic>.from(e)))
          .where((v) => v.id > 0)
          .toList();
      if (mounted) {
        setState(() {
          _vehicles = list;
          _ensureFittingVehicle();
        });
      }
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loadingVehicles = false);
    }
  }

  void _ensureFittingVehicle() {
    if (_vehicles.isEmpty) return;
    final cur = _vehicles.where((v) => v.id == _vehicleId).firstOrNull;
    if (cur == null || _weightKg > cur.maxWeightKg) {
      final fit = _vehicles.where((v) => _weightKg <= v.maxWeightKg).firstOrNull;
      _vehicleId = fit?.id ?? _vehicles.last.id;
    }
  }

  Future<void> _pickPlace({required bool isPickup}) async {
    final place = await Navigator.of(context).push<RidePlace>(
      MaterialPageRoute(
        builder: (_) => RideSearchScreen(
          initialQuery: isPickup ? _pickupCtrl.text : _dropCtrl.text,
        ),
      ),
    );
    if (place == null || !mounted) return;
    setState(() {
      final full = place.full;
      if (isPickup) {
        _pickupCtrl.text = full;
        _pickupLat = place.lat;
        _pickupLng = place.lng;
      } else {
        _dropCtrl.text = full;
        _dropLat = place.lat;
        _dropLng = place.lng;
      }
      _estimate = null;
    });
  }

  void _swapLocations() {
    setState(() {
      final t = _pickupCtrl.text;
      _pickupCtrl.text = _dropCtrl.text;
      _dropCtrl.text = t;
      final lat = _pickupLat;
      final lng = _pickupLng;
      _pickupLat = _dropLat;
      _pickupLng = _dropLng;
      _dropLat = lat;
      _dropLng = lng;
      _estimate = null;
    });
  }

  Future<void> _fetchEstimate() async {
    if (_vehicleId == null) return;
    setState(() {
      _estimating = true;
      _estimateError = null;
    });
    try {
      final res = await ApiClient.post(
        '/parcel/estimate',
        body: {
          'vehicle_type_id': _vehicleId,
          'package_type': _packageType,
          'weight_kg': _weightKg,
          'delivery_option': _deliveryOption,
          'pickup_address': _pickupCtrl.text.trim(),
          if (_pickupLat != null) 'pickup_lat': _pickupLat,
          if (_pickupLng != null) 'pickup_lng': _pickupLng,
          'drop_address': _dropCtrl.text.trim(),
          if (_dropLat != null) 'drop_lat': _dropLat,
          if (_dropLng != null) 'drop_lng': _dropLng,
          'is_fragile': _isFragile,
          'insurance_requested': _insuranceRequested,
          if (_couponCtrl.text.trim().isNotEmpty)
            'coupon_code': _couponCtrl.text.trim().toUpperCase(),
        },
      );
      if (!mounted) return;
      final data = res['data'] is Map
          ? Map<String, dynamic>.from(res['data'] as Map)
          : Map<String, dynamic>.from(res);
      setState(() => _estimate = ParcelEstimate.fromJson(data));
    } catch (e) {
      if (mounted) {
        setState(() => _estimateError = e.toString().replaceFirst('Exception: ', ''));
      }
    } finally {
      if (mounted) setState(() => _estimating = false);
    }
  }

  Future<void> _bookParcel() async {
    if (!ApiClient.isAuthenticated) {
      final ok = await Navigator.of(context).push<bool>(
        MaterialPageRoute(builder: (_) => const LoginScreen()),
      );
      if (ok != true || !mounted) return;
    }
    if (_vehicleId == null) {
      _snack('Please select a vehicle type.');
      return;
    }
    setState(() => _booking = true);
    try {
      final res = await ApiClient.post(
        '/parcel/orders',
        body: {
          'vehicle_type_id': _vehicleId,
          'package_type': _packageType,
          'weight_kg': _weightKg,
          'content': _contentCtrl.text.trim().isEmpty
              ? _packageType
              : _contentCtrl.text.trim(),
          'delivery_option': _deliveryOption,
          'pickup_address': _pickupCtrl.text.trim(),
          if (_pickupLat != null) 'pickup_lat': _pickupLat,
          if (_pickupLng != null) 'pickup_lng': _pickupLng,
          'drop_address': _dropCtrl.text.trim(),
          if (_dropLat != null) 'drop_lat': _dropLat,
          if (_dropLng != null) 'drop_lng': _dropLng,
          if (_senderNameCtrl.text.trim().isNotEmpty)
            'sender_name': _senderNameCtrl.text.trim(),
          if (_senderPhoneCtrl.text.trim().isNotEmpty)
            'sender_phone': _senderPhoneCtrl.text.trim(),
          'receiver_name': _receiverNameCtrl.text.trim(),
          'receiver_phone': _receiverPhoneCtrl.text.trim(),
          'is_fragile': _isFragile,
          'insurance_requested': _insuranceRequested,
          'payment_method': _paymentMethod,
          if (_notesCtrl.text.trim().isNotEmpty)
            'notes': _notesCtrl.text.trim(),
          if (_couponCtrl.text.trim().isNotEmpty)
            'coupon_code': _couponCtrl.text.trim().toUpperCase(),
        },
      );
      if (!mounted) return;
      final data = res['data'] is Map
          ? Map<String, dynamic>.from(res['data'] as Map)
          : const <String, dynamic>{};
      final created = ParcelOrderModel.fromJson(data);
      _snack('Parcel booked successfully!');
      if (created.id > 0) {
        Navigator.of(context).pushReplacement(
          MaterialPageRoute(
            builder: (_) => ParcelTrackingScreen(
              orderId: created.id,
              initialOrder: created,
            ),
          ),
        );
      } else {
        Navigator.of(context).pop(true);
      }
    } catch (e) {
      if (mounted) {
        _snack(e.toString().replaceFirst('Exception: ', ''), isError: true);
      }
    } finally {
      if (mounted) setState(() => _booking = false);
    }
  }

  void _snack(String msg, {bool isError = false}) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(
        content: Text(msg),
        backgroundColor: isError ? const Color(0xFFE5484D) : null,
      ));
  }

  void _nextStep() {
    if (_step == 0) {
      if (_pickupCtrl.text.trim().isEmpty || _dropCtrl.text.trim().isEmpty) {
        _snack('Please select both pickup and drop locations.', isError: true);
        return;
      }
      if (_pickupLat == null || _dropLat == null) {
        _snack('Tap Pickup & Drop to select map coordinates.', isError: true);
        return;
      }
      if (_receiverNameCtrl.text.trim().isEmpty ||
          _receiverPhoneCtrl.text.trim().length < 8) {
        _snack('Enter receiver name and valid phone number.', isError: true);
        return;
      }
      setState(() => _step = 1);
      return;
    }
    if (_step == 1) {
      _ensureFittingVehicle();
      setState(() => _step = 2);
      _fetchEstimate();
      return;
    }
    if (_step == 2) {
      if (_vehicleId == null) {
        _snack('Please choose a vehicle.', isError: true);
        return;
      }
      setState(() => _step = 3);
      return;
    }
    _bookParcel();
  }

  void _prevStep() {
    if (_step > 0) {
      setState(() => _step -= 1);
    } else {
      Navigator.of(context).maybePop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final titles = [
      ('Pickup & Drop Contacts', 'Step 1 of 4 · Route & Contacts'),
      ('Package & Weight', 'Step 2 of 4 · Declare Weight Accurately'),
      ('Select Vehicle & Fare', 'Step 3 of 4 · Capacity Matched'),
      ('Review & Checkout', 'Step 4 of 4 · Confirm Booking'),
    ];
    final (title, subtitle) = titles[_step];
    final selectedVeh =
        _vehicles.where((v) => v.id == _vehicleId).firstOrNull;

    return PopScope(
      canPop: _step == 0,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop && _step > 0) setState(() => _step -= 1);
      },
      child: Scaffold(
        backgroundColor: Colors.white,
        body: Stack(
          children: [
            // Ambient glow orbs matching Customer v2 Login aesthetic
            Positioned(
              top: -70,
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
                  // Header
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 10),
                    child: Row(
                      children: [
                        GestureDetector(
                          onTap: _prevStep,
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
                                tr(title),
                                style: const TextStyle(
                                  fontSize: 16,
                                  fontWeight: FontWeight.w800,
                                  color: AppTheme.ink,
                                ),
                              ),
                              Text(
                                tr(subtitle),
                                style: const TextStyle(
                                  fontSize: 11.5,
                                  color: AppTheme.muted,
                                  fontWeight: FontWeight.w500,
                                ),
                              ),
                            ],
                          ),
                        ),
                        GestureDetector(
                          onTap: () => Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => const ParcelOrdersScreen(),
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
                                  Icons.inventory_2_outlined,
                                  size: 14,
                                  color: _accent,
                                ),
                                SizedBox(width: 4),
                                Text(
                                  'Orders',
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
                  // Progress Bar
                  LinearProgressIndicator(
                    value: (_step + 1) / 4,
                    minHeight: 3,
                    backgroundColor: const Color(0xFFE2E8F0),
                    valueColor: const AlwaysStoppedAnimation<Color>(_accent),
                  ),
                  // Body
                  Expanded(
                    child: ListView(
                      padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
                      children: [
                        if (_step == 0) _buildRouteAndContacts(),
                        if (_step == 1) _buildPackageAndWeight(),
                        if (_step == 2) _buildVehicleAndEstimate(),
                        if (_step == 3) _buildCheckout(selectedVeh),
                      ],
                    ),
                  ),
                  // Sticky Bottom CTA
                  Container(
                    padding: const EdgeInsets.fromLTRB(16, 10, 16, 14),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      border: const Border(
                        top: BorderSide(color: Color(0xFFE2E8F0)),
                      ),
                      boxShadow: [
                        BoxShadow(
                          color: AppTheme.ink.withValues(alpha: 0.04),
                          blurRadius: 12,
                          offset: const Offset(0, -4),
                        ),
                      ],
                    ),
                    child: SizedBox(
                      width: double.infinity,
                      height: 50,
                      child: FilledButton(
                        onPressed: (_booking || _estimating) ? null : _nextStep,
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
                            : Text(
                                _step == 0
                                    ? tr('Next: Package & Weight')
                                    : _step == 1
                                        ? tr('Choose Vehicle & View Fare')
                                        : _step == 2
                                            ? (_estimate != null
                                                ? 'Review & Pay ${AppTheme.formatMoney(_estimate!.total)}'
                                                : tr('Continue to Review'))
                                            : (_estimate != null
                                                ? 'Book Parcel · ${AppTheme.formatMoney(_estimate!.total)}'
                                                : tr('Confirm Parcel Booking')),
                                style: const TextStyle(
                                  fontWeight: FontWeight.w800,
                                  fontSize: 14.5,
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
    );
  }

  Widget _buildRouteAndContacts() {
    final center = LatLng(_pickupLat ?? 25.6093, _pickupLng ?? 85.1376);
    final km = _approxDistanceKm;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        // Mini Map Preview
        ClipRRect(
          borderRadius: BorderRadius.circular(20),
          child: SizedBox(
            height: 156,
            child: Stack(
              children: [
                YgMap(
                  initialCenter: center,
                  initialZoom: 13.0,
                  interactive: false,
                  polylines: [
                    if (_pickupLat != null && _dropLat != null)
                      YgPolyline(
                        points: [
                          LatLng(_pickupLat!, _pickupLng!),
                          LatLng(_dropLat!, _dropLng!),
                        ],
                        color: _accent,
                        width: 4,
                      ),
                  ],
                  markers: [
                    if (_pickupLat != null)
                      YgMarker(
                        id: 'pickup',
                        point: LatLng(_pickupLat!, _pickupLng!),
                        icon: Icons.radio_button_checked_rounded,
                        color: _accent,
                        size: 28,
                        pin: true,
                      ),
                    if (_dropLat != null)
                      YgMarker(
                        id: 'drop',
                        point: LatLng(_dropLat!, _dropLng!),
                        icon: Icons.location_on_rounded,
                        color: AppTheme.qcGreen,
                        size: 32,
                        pin: true,
                      ),
                  ],
                ),
                if (km > 0)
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
                        boxShadow: [
                          BoxShadow(
                            color: Colors.black.withValues(alpha: 0.08),
                            blurRadius: 8,
                          ),
                        ],
                      ),
                      child: Text(
                        '${km.toStringAsFixed(1)} km route',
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
        ),
        const SizedBox(height: 14),

        // Pickup & Drop Card
        _card(
          child: Stack(
            children: [
              Column(
                children: [
                  _locationTile(
                    label: 'Pickup Address',
                    value: _pickupCtrl.text,
                    hint: 'Tap to pick pickup location on map',
                    color: _accent,
                    onTap: () => _pickPlace(isPickup: true),
                  ),
                  const Divider(height: 18, color: Color(0xFFE2E8F0)),
                  _locationTile(
                    label: 'Drop-off Address',
                    value: _dropCtrl.text,
                    hint: 'Tap to pick drop-off location on map',
                    color: AppTheme.qcGreen,
                    onTap: () => _pickPlace(isPickup: false),
                  ),
                ],
              ),
              Positioned(
                right: 0,
                top: 40,
                child: GestureDetector(
                  onTap: _swapLocations,
                  child: Container(
                    width: 32,
                    height: 32,
                    decoration: BoxDecoration(
                      color: Colors.white,
                      shape: BoxShape.circle,
                      border: Border.all(color: const Color(0xFFE2E8F0)),
                      boxShadow: [
                        BoxShadow(
                          color: Colors.black.withValues(alpha: 0.06),
                          blurRadius: 6,
                        ),
                      ],
                    ),
                    child: const Icon(
                      Icons.swap_vert_rounded,
                      size: 18,
                      color: _accent,
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 12),

        // Sender & Receiver Card
        _card(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Sender Details (Optional)',
                style: TextStyle(fontSize: 13, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    child: _input(_senderNameCtrl, 'Sender Name'),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: _input(
                      _senderPhoneCtrl,
                      'Sender Phone',
                      keyboard: TextInputType.phone,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              const Text(
                'Receiver Details (Required)',
                style: TextStyle(fontSize: 13, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    child: _input(_receiverNameCtrl, 'Receiver Name *'),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: _input(
                      _receiverPhoneCtrl,
                      'Receiver Phone *',
                      keyboard: TextInputType.phone,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              _input(_notesCtrl, 'Delivery instructions (optional)'),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildPackageAndWeight() {
    final fitCount = _vehicles.where((v) => _weightKg <= v.maxWeightKg).length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _card(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Package Category',
                style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 10),
              GridView.count(
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                crossAxisCount: 3,
                crossAxisSpacing: 8,
                mainAxisSpacing: 8,
                childAspectRatio: 1.22,
                children: [
                  for (final (name, icon) in _categories)
                    GestureDetector(
                      onTap: () => setState(() {
                        _packageType = name;
                        if (_contentCtrl.text.trim().isEmpty ||
                            _contentCtrl.text == 'Parcel package') {
                          _contentCtrl.text = name;
                        }
                      }),
                      child: Container(
                        decoration: BoxDecoration(
                          color: _packageType == name
                              ? _accent.withValues(alpha: 0.10)
                              : const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(
                            color: _packageType == name
                                ? _accent
                                : const Color(0xFFE2E8F0),
                            width: _packageType == name ? 1.5 : 1,
                          ),
                        ),
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Icon(
                              icon,
                              size: 22,
                              color: _packageType == name
                                  ? _accent
                                  : AppTheme.ink,
                            ),
                            const SizedBox(height: 4),
                            Text(
                              name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontSize: 10.5,
                                fontWeight: FontWeight.w700,
                                color: _packageType == name
                                    ? _accent
                                    : AppTheme.ink,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 12),
              _input(_contentCtrl, 'What is inside? (e.g. Laptop, Docs)'),
            ],
          ),
        ),
        const SizedBox(height: 12),

        // Declared Weight Card
        _card(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  const Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Declared Weight',
                        style: TextStyle(
                          fontSize: 13.5,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      Text(
                        'Partner verifies scale weight at pickup',
                        style: TextStyle(fontSize: 11, color: AppTheme.muted),
                      ),
                    ],
                  ),
                  Text(
                    '${_weightKg.toStringAsFixed(1)} kg',
                    style: const TextStyle(
                      fontSize: 22,
                      fontWeight: FontWeight.w900,
                      color: _accent,
                    ),
                  ),
                ],
              ),
              Slider(
                value: _weightKg.clamp(0.5, 50.0),
                min: 0.5,
                max: 50.0,
                divisions: 99,
                activeColor: _accent,
                onChanged: (v) => setState(() {
                  _weightKg = double.parse(v.toStringAsFixed(1));
                  _ensureFittingVehicle();
                }),
              ),
              Wrap(
                spacing: 6,
                runSpacing: 6,
                children: [
                  for (final w in const [1.0, 2.0, 5.0, 10.0, 20.0, 35.0])
                    ChoiceChip(
                      label: Text('${w.round()} kg'),
                      selected: _weightKg == w,
                      selectedColor: _accent,
                      labelStyle: TextStyle(
                        color: _weightKg == w ? Colors.white : AppTheme.ink,
                        fontWeight: FontWeight.w700,
                        fontSize: 11.5,
                      ),
                      onSelected: (_) => setState(() {
                        _weightKg = w;
                        _ensureFittingVehicle();
                      }),
                    ),
                ],
              ),
              if (_vehicles.isNotEmpty) ...[
                const SizedBox(height: 10),
                Container(
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: _accent.withValues(alpha: 0.07),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Row(
                    children: [
                      const Icon(Icons.scale_rounded, size: 16, color: _accent),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          '$fitCount vehicle type${fitCount == 1 ? '' : 's'} suitable for ${_weightKg.toStringAsFixed(1)} kg.',
                          style: const TextStyle(
                            fontSize: 11.5,
                            fontWeight: FontWeight.w600,
                            color: AppTheme.ink,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ],
          ),
        ),
        const SizedBox(height: 12),

        // Speed & Handling
        _card(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Delivery Speed & Handling',
                style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 10),
              Wrap(
                spacing: 8,
                children: [
                  for (final (key, lbl) in const [
                    ('standard', 'Standard'),
                    ('express', 'Express'),
                    ('same_day', 'Same Day'),
                  ])
                    ChoiceChip(
                      label: Text(lbl),
                      selected: _deliveryOption == key,
                      selectedColor: _accent,
                      labelStyle: TextStyle(
                        color:
                            _deliveryOption == key ? Colors.white : AppTheme.ink,
                        fontWeight: FontWeight.w700,
                      ),
                      onSelected: (_) => setState(() => _deliveryOption = key),
                    ),
                ],
              ),
              const SizedBox(height: 8),
              Wrap(
                spacing: 8,
                children: [
                  FilterChip(
                    label: const Text('Fragile Item'),
                    selected: _isFragile,
                    selectedColor: _violet.withValues(alpha: 0.14),
                    checkmarkColor: _violet,
                    onSelected: (v) => setState(() => _isFragile = v),
                  ),
                  FilterChip(
                    label: const Text('Parcel Insurance'),
                    selected: _insuranceRequested,
                    selectedColor: AppTheme.qcGreen.withValues(alpha: 0.14),
                    checkmarkColor: AppTheme.qcGreen,
                    onSelected: (v) => setState(() => _insuranceRequested = v),
                  ),
                ],
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildVehicleAndEstimate() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (_loadingVehicles)
          const Padding(
            padding: EdgeInsets.all(32),
            child: Center(child: CircularProgressIndicator()),
          )
        else if (_vehicles.isEmpty)
          _card(
            child: const Text(
              'No parcel vehicles configured yet.',
              style: TextStyle(color: AppTheme.muted),
            ),
          )
        else
          for (final v in _vehicles) _vehicleTile(v),
        const SizedBox(height: 6),
        if (_estimating)
          const Padding(
            padding: EdgeInsets.all(16),
            child: Center(child: CircularProgressIndicator()),
          )
        else if (_estimateError != null)
          _card(
            child: Row(
              children: [
                const Icon(
                  Icons.error_outline_rounded,
                  color: Color(0xFFE5484D),
                  size: 18,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    _estimateError!,
                    style: const TextStyle(
                      color: Color(0xFFE5484D),
                      fontSize: 12.5,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
                TextButton(
                  onPressed: _fetchEstimate,
                  child: const Text('Retry'),
                ),
              ],
            ),
          )
        else if (_estimate != null)
          _card(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text(
                      'Fare Breakdown',
                      style: TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    if (_estimate!.distanceKm != null)
                      Text(
                        '${_estimate!.distanceKm!.toStringAsFixed(1)} km',
                        style: const TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                          color: _accent,
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 10),
                _fareRow('Base Fare', _estimate!.baseFare),
                _fareRow('Distance Charge', _estimate!.distanceCharge),
                if (_estimate!.weightCharge > 0)
                  _fareRow(
                    'Weight (${_weightKg.toStringAsFixed(1)} kg)',
                    _estimate!.weightCharge,
                  ),
                if (_estimate!.optionCharge > 0)
                  _fareRow('Speed Option', _estimate!.optionCharge),
                if (_estimate!.fragileCharge > 0)
                  _fareRow('Fragile Handling', _estimate!.fragileCharge),
                if (_estimate!.insuranceCharge > 0)
                  _fareRow('Insurance', _estimate!.insuranceCharge),
                if (_estimate!.platformFee > 0)
                  _fareRow('Platform Fee', _estimate!.platformFee),
                if (_estimate!.tax > 0) _fareRow('Tax / GST', _estimate!.tax),
                if (_estimate!.discount > 0)
                  _fareRow('Promo Discount', -_estimate!.discount, green: true),
                const Divider(height: 18, color: Color(0xFFE2E8F0)),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text(
                      'Total Payable',
                      style: TextStyle(
                        fontSize: 14.5,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    Text(
                      AppTheme.formatMoney(_estimate!.total),
                      style: const TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w900,
                        color: _accent,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
      ],
    );
  }

  Widget _vehicleTile(ParcelVehicleType v) {
    final fits = _weightKg <= v.maxWeightKg;
    final selected = _vehicleId == v.id;
    return GestureDetector(
      onTap: fits
          ? () {
              setState(() => _vehicleId = v.id);
              _fetchEstimate();
            }
          : null,
      child: Opacity(
        opacity: fits ? 1.0 : 0.48,
        child: Container(
          margin: const EdgeInsets.only(bottom: 10),
          padding: const EdgeInsets.all(13),
          decoration: BoxDecoration(
            color: selected ? _accent.withValues(alpha: 0.05) : Colors.white,
            borderRadius: BorderRadius.circular(18),
            border: Border.all(
              color: selected ? _accent : const Color(0xFFE2E8F0),
              width: selected ? 1.6 : 1.1,
            ),
          ),
          child: Row(
            children: [
              Container(
                width: 46,
                height: 46,
                decoration: BoxDecoration(
                  color: selected
                      ? _accent.withValues(alpha: 0.12)
                      : const Color(0xFFF8FAFC),
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Icon(
                  v.iconData,
                  color: selected ? _accent : AppTheme.ink,
                  size: 24,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      v.name,
                      style: const TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    Text(
                      'Max ${v.maxWeightKg.toStringAsFixed(0)} kg · ${v.description.isNotEmpty ? v.description : 'Base ${AppTheme.formatMoney(v.baseFare)}'}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 11.5,
                        color: AppTheme.muted,
                      ),
                    ),
                    if (!fits)
                      const Padding(
                        padding: EdgeInsets.only(top: 3),
                        child: Text(
                          'Overweight for this vehicle',
                          style: TextStyle(
                            fontSize: 10.5,
                            fontWeight: FontWeight.w800,
                            color: Color(0xFFE5484D),
                          ),
                        ),
                      ),
                  ],
                ),
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(
                    AppTheme.formatMoney(v.baseFare),
                    style: const TextStyle(
                      fontSize: 14.5,
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                  Text(
                    '${AppTheme.formatMoney(v.perKmFare)}/km',
                    style: const TextStyle(
                      fontSize: 10.5,
                      color: AppTheme.muted,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildCheckout(ParcelVehicleType? veh) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _card(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(
                      color: _accent.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(13),
                    ),
                    child: Icon(
                      veh?.iconData ?? Icons.local_shipping_rounded,
                      color: _accent,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          veh?.name ?? 'Parcel Vehicle',
                          style: const TextStyle(
                            fontSize: 14,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                        Text(
                          '$_packageType · ${_weightKg.toStringAsFixed(1)} kg${_isFragile ? ' · Fragile' : ''}',
                          style: const TextStyle(
                            fontSize: 11.5,
                            color: AppTheme.muted,
                          ),
                        ),
                      ],
                    ),
                  ),
                  if (_estimate != null)
                    Text(
                      AppTheme.formatMoney(_estimate!.total),
                      style: const TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w900,
                        color: _accent,
                      ),
                    ),
                ],
              ),
              const Divider(height: 20, color: Color(0xFFE2E8F0)),
              Text(
                'Pickup: ${_pickupCtrl.text}',
                style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
              ),
              const SizedBox(height: 6),
              Text(
                'Drop: ${_dropCtrl.text} (${_receiverNameCtrl.text} · ${_receiverPhoneCtrl.text})',
                style: const TextStyle(fontSize: 12, color: AppTheme.muted),
              ),
            ],
          ),
        ),
        const SizedBox(height: 12),

        // Promo Code
        _card(
          child: Row(
            children: [
              Expanded(
                child: _input(_couponCtrl, 'Promo code (optional)'),
              ),
              const SizedBox(width: 8),
              FilledButton(
                onPressed: _estimating ? null : _fetchEstimate,
                style: FilledButton.styleFrom(
                  backgroundColor: _accent,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(12),
                  ),
                ),
                child: const Text('Apply'),
              ),
            ],
          ),
        ),
        const SizedBox(height: 12),

        // Payment Method
        _card(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Payment Method',
                style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 8),
              for (final (key, title, sub, icon) in const [
                (
                  'cod',
                  'Cash on Delivery / Pickup',
                  'Pay cash directly to delivery partner',
                  Icons.payments_outlined,
                ),
                (
                  'wallet',
                  'YummyGo Wallet',
                  'Instant payment from your wallet balance',
                  Icons.account_balance_wallet_outlined,
                ),
                (
                  'razorpay',
                  'UPI / Cards / NetBanking',
                  'Secure online payment',
                  Icons.credit_card_rounded,
                ),
              ])
                RadioListTile<String>(
                  value: key,
                  groupValue: _paymentMethod,
                  activeColor: _accent,
                  contentPadding: EdgeInsets.zero,
                  secondary: Icon(icon, color: _accent),
                  title: Text(
                    title,
                    style: const TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  subtitle: Text(
                    sub,
                    style: const TextStyle(fontSize: 11, color: AppTheme.muted),
                  ),
                  onChanged: (v) {
                    if (v != null) setState(() => _paymentMethod = v);
                  },
                ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _card({required Widget child}) => Container(
        width: double.infinity,
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: const Color(0xFFE2E8F0)),
          boxShadow: [
            BoxShadow(
              color: AppTheme.ink.withValues(alpha: 0.045),
              blurRadius: 14,
              offset: const Offset(0, 5),
            ),
          ],
        ),
        child: child,
      );

  Widget _locationTile({
    required String label,
    required String value,
    required String hint,
    required Color color,
    required VoidCallback onTap,
  }) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Row(
        children: [
          Container(
            width: 10,
            height: 10,
            decoration: BoxDecoration(color: color, shape: BoxShape.circle),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  style: const TextStyle(
                    fontSize: 10.5,
                    fontWeight: FontWeight.w700,
                    color: AppTheme.muted,
                  ),
                ),
                Text(
                  value.isEmpty ? hint : value,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: value.isEmpty ? const Color(0xFF94A3B8) : AppTheme.ink,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 36),
        ],
      ),
    );
  }

  Widget _input(
    TextEditingController ctrl,
    String hint, {
    TextInputType? keyboard,
  }) {
    return TextField(
      controller: ctrl,
      keyboardType: keyboard,
      style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
      decoration: InputDecoration(
        hintText: hint,
        hintStyle: const TextStyle(fontSize: 12.5, color: Color(0xFF94A3B8)),
        filled: true,
        fillColor: const Color(0xFFF8FAFC),
        isDense: true,
        contentPadding: const EdgeInsets.symmetric(
          horizontal: 13,
          vertical: 12,
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: _accent, width: 1.5),
        ),
      ),
    );
  }

  Widget _fareRow(String label, double amount, {bool green = false}) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            label,
            style: TextStyle(
              fontSize: 12.5,
              color: green ? AppTheme.qcGreen : AppTheme.muted,
            ),
          ),
          Text(
            '${amount < 0 ? '-' : ''}${AppTheme.formatMoney(amount.abs())}',
            style: TextStyle(
              fontSize: 12.5,
              fontWeight: FontWeight.w700,
              color: green ? AppTheme.qcGreen : AppTheme.ink,
            ),
          ),
        ],
      ),
    );
  }
}

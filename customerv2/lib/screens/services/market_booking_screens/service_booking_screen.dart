part of '../market_booking_screens.dart';

/// Configure and book one service. [service] needs at least an `id` (a catalog card is enough).
class ServiceBookingScreen extends StatefulWidget {
  const ServiceBookingScreen({super.key, required this.service});
  final Map<String, dynamic> service;

  @override
  State<ServiceBookingScreen> createState() => _ServiceBookingScreenState();
}

class _ServiceBookingScreenState extends State<ServiceBookingScreen> {
  Map<String, dynamic>? _d; // the service detail
  List<Map<String, dynamic>> _providers = [];
  bool _loading = true;
  String? _error;

  int? _variantId;
  int? _packageId;
  double _hours = 1;
  final Map<int, int> _addons = {}; // add-on id -> quantity
  final Map<int, dynamic> _answers = {}; // question id -> answer
  AddressModel? _address; // a SAVED address: the booking needs its id
  int? _providerId; // null = any available professional
  bool _allowFallback = true;
  final _notes = TextEditingController();

  late final List<DateTime> _dates = List.generate(
    14,
    (i) => DateTime.now().add(Duration(days: i)),
  );
  DateTime _date = DateTime.now();
  List<Map<String, dynamic>> _slots = [];
  String? _slot; // ISO start, exactly as the server sent it
  bool _loadingSlots = false;
  bool _notServed = false; // the chosen address is outside every area we work in
  String? _slotError;

  Map<String, dynamic>? _quote;
  String _coupon =
      ''; // a discount code the server has accepted for this choice
  String? _quoteError;
  PaymentOptions _payOptions = const PaymentOptions();
  String _method = 'cod'; // cod | online (only what the server allows)

  bool _booking = false;
  String _key = _newKey();

  static String _newKey() => 'app-${DateTime.now().microsecondsSinceEpoch}';

  /// Anything that changes what is being booked starts a new idempotency key; a plain retry keeps the same one.
  void _touched() => _key = _newKey();

  int get _sid => (widget.service['id'] as num).toInt();
  String get _type => '${_d?['booking_type'] ?? 'fixed'}';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _start());
  }

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _start() async {
    // price and times are personal to the signed-in customer, so sign in first
    if (!await _ensureLoggedIn(context)) {
      if (mounted) Navigator.of(context).pop();
      return;
    }
    await _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await Future.wait([
        ApiClient.get('/v1/service/catalog/$_sid'),
        ApiClient.get(
          '/v1/service/catalog/$_sid/providers',
        ).catchError((_) => const <String, dynamic>{}),
      ]);
      final d = Map<String, dynamic>.from(res[0]['data'] as Map);
      await _pickAddress();
      final opts = await PaymentOptions.load();
      _payOptions = opts;
      _method = opts.cod ? 'cod' : 'online';
      if (!mounted) return;
      setState(() {
        _d = d;
        _providers = _maps(res[1]['data']);
        final variants = _maps(d['variants']);
        final packages = _maps(d['packages']);
        _variantId = variants.isEmpty
            ? null
            : (variants.first['id'] as num).toInt();
        _packageId = packages.isEmpty
            ? null
            : (packages.first['id'] as num).toInt();
        final h = (d['pricing'] as Map?)?['hourly'] as Map?;
        _hours = ((h?['min_hours'] as num?) ?? 1).toDouble();
        _date = DateTime.now();
      });
      await Future.wait([_refreshQuote(), _loadSlots()]);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = tr('Could not load this service.'));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// What the server needs to price and schedule this choice.
  Map<String, dynamic> _choice() => {
    'service_id': _sid,
    if (_providerId != null) 'provider_id': _providerId,
    if (_type == 'fixed' && _variantId != null) 'variant_id': _variantId,
    if (_type == 'package' && _packageId != null) 'package_id': _packageId,
    if (_type == 'hourly') 'hours': _hours,
    if (_coupon.isNotEmpty) 'coupon_code': _coupon,
    if (_addons.isNotEmpty)
      'addons': [
        for (final e in _addons.entries)
          {'addon_id': e.key, 'quantity': e.value},
      ],
  };

  Map<String, String> _choiceQuery() {
    final q = <String, String>{'service_id': '$_sid'};
    final c = _choice();
    for (final k in ['provider_id', 'variant_id', 'package_id', 'hours']) {
      if (c[k] != null) q[k] = '${c[k]}';
    }
    var i = 0;
    for (final e in _addons.entries) {
      q['addons[$i][addon_id]'] = '${e.key}';
      q['addons[$i][quantity]'] = '${e.value}';
      i++;
    }
    return q;
  }

  /// Tries a code against the server's price. Returns why it was refused, or null when it is now applied.
  Future<String?> _applyCoupon(String code) async {
    final before = _coupon;
    setState(() => _coupon = code);
    try {
      final res = await ApiClient.post(
        '/v1/service/pricing/quote',
        body: _choice(),
      );
      if (mounted) {
        setState(() {
          _quote = Map<String, dynamic>.from(res['data'] as Map);
          _quoteError = null;
          _touched(); // a new price is a new request: it must not reuse the old booking key
        });
      }
      return null;
    } on ApiException catch (e) {
      if (mounted) setState(() => _coupon = before);
      return e.message;
    } catch (_) {
      if (mounted) setState(() => _coupon = before);
      return tr('Could not check that code. Please try again.');
    }
  }

  void _removeCoupon() {
    setState(() => _coupon = '');
    _touched();
    _refreshQuote();
  }

  Future<void> _refreshQuote() async {
    try {
      final res = await ApiClient.post(
        '/v1/service/pricing/quote',
        body: _choice(),
      );
      if (mounted) {
        setState(() {
          _quote = Map<String, dynamic>.from(res['data'] as Map);
          _quoteError = null;
        });
      }
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _quote = null;
          _quoteError = e.message;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() => _quoteError = tr('Could not work out the price.'));
      }
    }
  }

  /// The location chosen in the shell is often just a map point; a booking needs a saved address.
  Future<void> _pickAddress() async {
    final shell = context.read<AppShellProvider>().selectedAddress;
    if (shell != null && shell.id > 0) {
      _address = shell;
      return;
    }
    try {
      final res = await ApiClient.get('/addresses');
      final list = (res['data'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => AddressModel.fromJson(Map<String, dynamic>.from(e)))
          .where((a) => a.id > 0)
          .toList();
      if (list.isNotEmpty) {
        _address = list.firstWhere(
          (a) => a.isDefault,
          orElse: () => list.first,
        );
      }
    } catch (_) {}
  }

  Future<void> _chooseAddress() async {
    await Navigator.of(
      context,
    ).push(MaterialPageRoute(builder: (_) => const AddressBookScreen()));
    if (!mounted) return;
    final picked = context.read<AppShellProvider>().selectedAddress;
    if (picked != null && picked.id > 0) setState(() => _address = picked);
    _changed();
  }

  Future<void> _loadSlots() async {
    final addr = _address;
    setState(() {
      _loadingSlots = true;
      _slotError = null;
      _slot = null;
    });
    try {
      final res = await ApiClient.get(
        '/v1/service/availability',
        query: {
          ..._choiceQuery(),
          'date': _ymd(_date),
          if (addr != null && addr.id > 0) 'address_id': '${addr.id}',
        },
      );
      final slots = _maps((res['data'] as Map?)?['slots']);
      final notServed = (res['data'] as Map?)?['reason'] == 'NOT_SERVICEABLE';
      if (mounted) {
        setState(() {
          _slots = slots;
          _notServed = notServed;
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _slotError = e.message);
    } catch (_) {
      if (mounted) setState(() => _slotError = tr('Could not load time slots.'));
    } finally {
      if (mounted) setState(() => _loadingSlots = false);
    }
  }

  /// The selection changed: re-price and re-check the times.
  void _changed() {
    _touched();
    _refreshQuote();
    _loadSlots();
  }

  List<Map<String, dynamic>> _answerRows() {
    final out = <Map<String, dynamic>>[];
    _answers.forEach((id, v) {
      if (v == null || v == '' || (v is List && v.isEmpty)) return;
      out.add({'question_id': id, 'answer': v});
    });
    return out;
  }

  Future<void> _confirm() async {
    final addr = _address;
    if (addr == null || addr.id <= 0) {
      _toast(context, tr('Choose a saved service address first.'));
      await _chooseAddress();
      return;
    }
    if (_slot == null) {
      _toast(context, tr('Pick a time slot.'));
      return;
    }
    for (final q in _maps(_d?['questions'])) {
      final a = _answers[(q['id'] as num).toInt()];
      final empty = a == null || a == '' || (a is List && a.isEmpty);
      if (q['required'] == true && empty && q['type'] != 'photo') {
        _toast(context, tr('Please answer: {0}', [q['question']]));
        return;
      }
    }
    setState(() => _booking = true);
    try {
      final res = await ApiClient.post(
        '/v1/service/bookings',
        body: {
          ..._choice(),
          'address_id': addr.id,
          'scheduled_at': _slot,
          'payment_method': _method,
          'allow_fallback': _allowFallback,
          if (_notes.text.trim().isNotEmpty) 'notes': _notes.text.trim(),
          if (_quote != null) 'expected_total': _quote!['total'],
          'answers': _answerRows(),
          'idempotency_key':
              _key, // a retry of this same request can never book twice
        },
      );
      if (!mounted) return;
      final id = ((res['data'] as Map)['id'] as num).toInt();
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(
          builder: (_) =>
              ServiceBookingDetailScreen(bookingId: id, justBooked: true),
        ),
      );
    } on ApiException catch (e) {
      if (!mounted) return;
      _toast(context, e.message);
      if (e.code == 'SLOT_UNAVAILABLE') _loadSlots();
      if (e.code == 'PRICE_CHANGED') _refreshQuote();
      if (e.code == 'COUPON_INVALID')
        _removeCoupon(); // it stopped being valid since it was applied
    } catch (_) {
      if (mounted) _toast(context, tr('Booking failed. Please try again.'));
    } finally {
      if (mounted) setState(() => _booking = false);
    }
  }

  // ------------------------------------------------------------------ build

  @override
  Widget build(BuildContext context) {
    final accent = resolveServiceAccent(context);
    final d = _d;
    final coverImg = '${d?['image'] ?? widget.service['image'] ?? ''}'.trim();

    if (_loading) {
      return Scaffold(
        backgroundColor: Colors.white,
        appBar: AppBar(
          backgroundColor: Colors.white,
          surfaceTintColor: Colors.white,
          title: Text(
            '${widget.service['name'] ?? 'Service'}',
            style: const TextStyle(fontWeight: FontWeight.w900, fontSize: 16),
          ),
        ),
        body: Center(child: CircularProgressIndicator(color: accent)),
      );
    }

    if (_error != null || d == null) {
      return Scaffold(
        backgroundColor: Colors.white,
        appBar: AppBar(
          backgroundColor: Colors.white,
          surfaceTintColor: Colors.white,
          title: Text('${widget.service['name'] ?? 'Service'}'),
        ),
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Container(
              padding: const EdgeInsets.all(20),
              decoration: _glassBox(accent: accent, radius: 20),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    _error ?? tr('Not available'),
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: AppTheme.muted),
                  ),
                  const SizedBox(height: 12),
                  FilledButton(
                    onPressed: _load,
                    style: FilledButton.styleFrom(backgroundColor: accent),
                    child: Text(tr('Retry')),
                  ),
                ],
              ),
            ),
          ),
        ),
      );
    }

    return Scaffold(
      backgroundColor: Colors.white,
      body: CustomScrollView(
        slivers: [
          // Editorial cover header matching HTML prototype
          SliverAppBar(
            expandedHeight: coverImg.isNotEmpty ? 210 : 120,
            pinned: true,
            backgroundColor: Colors.white,
            surfaceTintColor: Colors.white,
            elevation: 0,
            leading: Padding(
              padding: const EdgeInsets.all(8),
              child: GestureDetector(
                onTap: () => Navigator.of(context).pop(),
                child: Container(
                  decoration: BoxDecoration(
                    color: Colors.white,
                    shape: BoxShape.circle,
                    border: Border.all(color: const Color(0xFFE2E8F0)),
                    boxShadow: [
                      BoxShadow(
                        color: Colors.black.withValues(alpha: 0.10),
                        blurRadius: 10,
                        offset: const Offset(0, 3),
                      ),
                    ],
                  ),
                  child: const Icon(
                    Icons.arrow_back_rounded,
                    color: AppTheme.ink,
                    size: 20,
                  ),
                ),
              ),
            ),
            flexibleSpace: FlexibleSpaceBar(
              background: Stack(
                fit: StackFit.expand,
                children: [
                  if (coverImg.isNotEmpty)
                    Image.network(
                      coverImg,
                      fit: BoxFit.cover,
                      errorBuilder: (_, _, _) => _coverFallback(accent),
                    )
                  else
                    _coverFallback(accent),
                  Positioned(
                    left: 0,
                    right: 0,
                    bottom: 0,
                    height: 28,
                    child: Container(
                      decoration: const BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.vertical(
                          top: Radius.circular(26),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 36),
            sliver: SliverList(
              delegate: SliverChildListDelegate(_content(d, accent)),
            ),
          ),
        ],
      ),
      // Pinned frosted white glass CTA bar
      bottomNavigationBar: SafeArea(
        top: false,
        child: Container(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
          decoration: BoxDecoration(
            color: Colors.white,
            border: const Border(
              top: BorderSide(color: Color(0xFFE2E8F0), width: 1.2),
            ),
            boxShadow: [
              BoxShadow(
                color: const Color(0xFF0F172A).withValues(alpha: 0.06),
                blurRadius: 18,
                offset: const Offset(0, -6),
              ),
            ],
          ),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      _quote == null ? tr('Estimated total') : tr('Total payable'),
                      style: const TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w700,
                        color: AppTheme.muted,
                      ),
                    ),
                    Text(
                      _quote != null
                          ? _money((_quote!['total'] as num))
                          : (_quoteError != null ? '—' : tr('Calculating…')),
                      style: const TextStyle(
                        fontSize: 19,
                        fontWeight: FontWeight.w900,
                        color: AppTheme.ink,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                flex: 2,
                child: FilledButton(
                  onPressed: _booking || _quote == null ? null : _confirm,
                  style: FilledButton.styleFrom(
                    backgroundColor: accent,
                    disabledBackgroundColor: const Color(0xFFCBD5E1),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(16),
                    ),
                    padding: const EdgeInsets.symmetric(vertical: 15),
                    elevation: 0,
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
                          _quote == null
                              ? tr('Select options')
                              : tr('Confirm booking →'),
                          style: const TextStyle(
                            fontWeight: FontWeight.w900,
                            fontSize: 14.5,
                            color: Colors.white,
                          ),
                        ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _coverFallback(Color accent) => Container(
    decoration: BoxDecoration(
      gradient: LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [
          Color.alphaBlend(accent.withValues(alpha: 0.14), Colors.white),
          Color.alphaBlend(accent.withValues(alpha: 0.05), Colors.white),
        ],
      ),
    ),
    child: Center(
      child: Icon(
        Icons.home_repair_service_rounded,
        size: 52,
        color: accent.withValues(alpha: 0.55),
      ),
    ),
  );

  List<Widget> _content(Map<String, dynamic> d, Color accent) {
    final pricing = (d['pricing'] as Map?) ?? const {};
    final variants = _maps(d['variants']);
    final packages = _maps(d['packages']);
    final addons = _maps(d['addons']);
    final questions = _maps(
      d['questions'],
    ).where((q) => q['type'] != 'photo').toList();
    final inclusions = (d['inclusions'] as List? ?? const [])
        .map((e) => '$e')
        .where((e) => e.trim().isNotEmpty)
        .toList();
    final exclusions = (d['exclusions'] as List? ?? const [])
        .map((e) => '$e')
        .where((e) => e.trim().isNotEmpty)
        .toList();
    final wd = DateFormat('EEE');
    var step = 0;
    String n() => '${++step}. ';

    final rating = d['rating'] ?? widget.service['rating'];
    final duration = d['duration_minutes'] ?? widget.service['duration_mins'];
    final warranty = (d['warranty_days'] as num?) ?? 0;
    final softAccent = Color.alphaBlend(
      accent.withValues(alpha: 0.08),
      Colors.white,
    );

    return [
      // Title & Metrics strip
      Text(
        '${d['name']}',
        style: const TextStyle(
          fontWeight: FontWeight.w900,
          fontSize: 21,
          color: AppTheme.ink,
          letterSpacing: -0.4,
          height: 1.2,
        ),
      ),
      const SizedBox(height: 12),
      Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 11),
        decoration: BoxDecoration(
          color: const Color(0xFFF8FAFC),
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: const Color(0xFFE2E8F0)),
        ),
        child: Row(
          children: [
            if (rating != null && '$rating'.isNotEmpty) ...[
              Expanded(
                child: _MetricCell(
                  icon: Icons.star_rounded,
                  iconColor: const Color(0xFFF59E0B),
                  value: '$rating',
                  label: tr('Rating'),
                ),
              ),
              Container(width: 1, height: 26, color: const Color(0xFFE2E8F0)),
            ],
            Expanded(
              child: _MetricCell(
                icon: Icons.schedule_rounded,
                iconColor: accent,
                value: '${duration ?? 60} mins',
                label: tr('Duration'),
              ),
            ),
            if (warranty > 0) ...[
              Container(width: 1, height: 26, color: const Color(0xFFE2E8F0)),
              Expanded(
                child: _MetricCell(
                  icon: Icons.verified_user_rounded,
                  iconColor: _green,
                  value: '${warranty.toInt()} days',
                  label: tr('Warranty'),
                ),
              ),
            ],
          ],
        ),
      ),

      if ('${d['description'] ?? ''}'.trim().isNotEmpty) ...[
        const SizedBox(height: 12),
        Text(
          '${d['description']}',
          style: const TextStyle(
            fontSize: 13,
            color: Color(0xFF475569),
            height: 1.45,
          ),
        ),
      ],

      if (_type == 'quotation')
        Container(
          margin: const EdgeInsets.only(top: 12),
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            color: softAccent,
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: accent.withValues(alpha: 0.25)),
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(Icons.info_outline_rounded, size: 18, color: accent),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  tr('You book an inspection visit first. The professional then sends a quotation, and nothing extra happens until you approve it.'),
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                    color: accent,
                    height: 1.35,
                  ),
                ),
              ),
            ],
          ),
        ),

      // Inclusions & Exclusions glass card
      if (inclusions.isNotEmpty || exclusions.isNotEmpty) ...[
        const SizedBox(height: 14),
        Container(
          padding: const EdgeInsets.all(14),
          decoration: _glassBox(accent: accent, radius: 18),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (inclusions.isNotEmpty) ...[
                Text(
                  tr('What\'s included'),
                  style: TextStyle(
                    fontWeight: FontWeight.w900,
                    fontSize: 13.5,
                    color: AppTheme.ink,
                  ),
                ),
                const SizedBox(height: 8),
                for (final inc in inclusions)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 6),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Container(
                          margin: const EdgeInsets.only(top: 1),
                          width: 18,
                          height: 18,
                          decoration: const BoxDecoration(
                            color: Color(0xFFDCFCE7),
                            shape: BoxShape.circle,
                          ),
                          child: const Icon(
                            Icons.check_rounded,
                            size: 12,
                            color: _green,
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            inc,
                            style: const TextStyle(
                              fontSize: 12.5,
                              color: AppTheme.ink,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
              if (inclusions.isNotEmpty && exclusions.isNotEmpty)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 6),
                  child: Divider(height: 1, color: Color(0xFFE2E8F0)),
                ),
              if (exclusions.isNotEmpty) ...[
                Text(
                  tr('Not included'),
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    fontSize: 12.5,
                    color: AppTheme.muted,
                  ),
                ),
                const SizedBox(height: 6),
                for (final exc in exclusions)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 4),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Padding(
                          padding: EdgeInsets.only(top: 2),
                          child: Icon(
                            Icons.close_rounded,
                            size: 14,
                            color: AppTheme.muted,
                          ),
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            exc,
                            style: const TextStyle(
                              fontSize: 12,
                              color: AppTheme.muted,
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
      ],

      // what to book
      if (_type == 'fixed' && variants.isNotEmpty) ...[
        _section(tr('{0}Choose an option', [n()])),
        for (final v in variants)
          _OptionTile(
            title: '${v['name']}',
            subtitle: v['duration_minutes'] != null
                ? '${v['duration_minutes']} mins'
                : null,
            price: _money((v['price'] as num).toDouble()),
            selected: _variantId == (v['id'] as num).toInt(),
            accent: accent,
            onTap: () {
              setState(() => _variantId = (v['id'] as num).toInt());
              _changed();
            },
          ),
      ],
      if (_type == 'package') ...[
        _section(tr('{0}Choose a package', [n()])),
        for (final p in packages)
          _OptionTile(
            title: '${p['name']}',
            subtitle: [
              if ('${p['description'] ?? ''}'.isNotEmpty) '${p['description']}',
              (p['items'] as List? ?? const [])
                  .map((i) => '${(i as Map)['quantity']}× ${i['name']}')
                  .join(', '),
            ].where((e) => e.isNotEmpty).join('\n'),
            price: _money((p['price'] as num).toDouble()),
            selected: _packageId == (p['id'] as num).toInt(),
            accent: accent,
            onTap: () {
              setState(() => _packageId = (p['id'] as num).toInt());
              _changed();
            },
          ),
      ],
      if (_type == 'hourly') ..._hoursPicker(pricing, n(), accent),

      // add-ons
      if (addons.isNotEmpty && _type != 'quotation') ...[
        _section(tr('{0}Add-ons', [n()]), hint: tr('Optional extras')),
        for (final a in addons) _addonTile(a, accent),
      ],

      // questions
      if (questions.isNotEmpty) ...[
        _section(
          '${n()}A few questions',
          hint: tr('Helps the professional come prepared'),
        ),
        for (final q in questions) _question(q, accent),
      ],

      // who
      ..._providerSection(n(), accent),

      // when
      _section(tr('{0}Select date', [n()])),
      SizedBox(
        height: 68,
        child: ListView.separated(
          scrollDirection: Axis.horizontal,
          itemCount: _dates.length,
          separatorBuilder: (_, _) => const SizedBox(width: 8),
          itemBuilder: (_, i) {
            final dt = _dates[i];
            final sel = _ymd(dt) == _ymd(_date);
            return GestureDetector(
              onTap: () {
                setState(() => _date = dt);
                _touched();
                _loadSlots();
              },
              child: AnimatedContainer(
                duration: const Duration(milliseconds: 160),
                width: 60,
                decoration: BoxDecoration(
                  color: sel ? accent : Colors.white,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(
                    color: sel ? accent : const Color(0xFFE2E8F0),
                    width: sel ? 1.5 : 1.2,
                  ),
                  boxShadow: [
                    BoxShadow(
                      color: sel
                          ? accent.withValues(alpha: 0.28)
                          : const Color(0xFF0F172A).withValues(alpha: 0.04),
                      blurRadius: 12,
                      offset: const Offset(0, 4),
                    ),
                  ],
                ),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Text(
                      i == 0 ? tr('Today') : wd.format(dt),
                      style: TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w700,
                        color: sel ? Colors.white : AppTheme.muted,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      '${dt.day}',
                      style: TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.w900,
                        color: sel ? Colors.white : AppTheme.ink,
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        ),
      ),

      _section(tr('{0}Select time', [n()])),
      if (_loadingSlots)
        Padding(
          padding: const EdgeInsets.all(14),
          child: Center(child: CircularProgressIndicator(color: accent)),
        )
      else if (_slotError != null)
        Text(_slotError!, style: const TextStyle(color: _red, fontSize: 13))
      else if (_slots.isEmpty)
        Container(
          padding: const EdgeInsets.all(14),
          decoration: _glassBox(accent: accent, radius: 14),
          child: Text(
            _notServed
                ? tr('We do not serve this address yet. Choose another saved address, or pin your exact location on the map.')
                : tr('No times are available on this day. Try another date or let any available professional take it.'),
            style: TextStyle(
              color: _notServed ? _red : AppTheme.muted,
              fontSize: 12.5,
            ),
          ),
        )
      else
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            for (final s in _slots)
              Builder(
                builder: (_) {
                  final sel = _slot == s['start'];
                  return GestureDetector(
                    onTap: () => setState(() {
                      _slot = '${s['start']}';
                      _touched();
                    }),
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 140),
                      padding: const EdgeInsets.symmetric(
                        horizontal: 14,
                        vertical: 10,
                      ),
                      decoration: BoxDecoration(
                        color: sel ? accent : Colors.white,
                        borderRadius: BorderRadius.circular(13),
                        border: Border.all(
                          color: sel ? accent : const Color(0xFFE2E8F0),
                          width: 1.25,
                        ),
                        boxShadow: [
                          BoxShadow(
                            color: sel
                                ? accent.withValues(alpha: 0.24)
                                : const Color(
                                    0xFF0F172A,
                                  ).withValues(alpha: 0.03),
                            blurRadius: 10,
                            offset: const Offset(0, 3),
                          ),
                        ],
                      ),
                      child: Text(
                        _time(_wall(s['start'])!),
                        style: TextStyle(
                          fontSize: 12.5,
                          fontWeight: FontWeight.w800,
                          color: sel ? Colors.white : AppTheme.ink,
                        ),
                      ),
                    ),
                  );
                },
              ),
          ],
        ),

      // where
      _section(tr('{0}Service address', [n()])),
      GestureDetector(
        onTap: _chooseAddress,
        child: Container(
          padding: const EdgeInsets.all(14),
          decoration: _glassBox(
            accent: _address == null ? _red : accent,
            selected: _address == null,
            radius: 18,
          ),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: _address == null
                      ? const Color(0xFFFEE2E2)
                      : softAccent,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(
                  Icons.location_on_rounded,
                  color: _address == null ? _red : accent,
                  size: 20,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      _address?.label ?? tr('Choose a saved address'),
                      style: const TextStyle(
                        fontWeight: FontWeight.w900,
                        fontSize: 14,
                        color: AppTheme.ink,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      _address?.addressLine ??
                          tr('We need a saved address to send the professional to'),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppTheme.muted,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 10,
                  vertical: 6,
                ),
                decoration: BoxDecoration(
                  color: softAccent,
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Text(
                  _address == null ? tr('Select') : tr('Change'),
                  style: TextStyle(
                    fontSize: 11.5,
                    fontWeight: FontWeight.w800,
                    color: accent,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
      const SizedBox(height: 12),
      TextField(
        controller: _notes,
        maxLines: 2,
        onChanged: (_) => _touched(),
        decoration: _glassInput(
          tr('Instructions for the professional (optional)'),
          accent,
        ),
      ),

      // price
      _section(tr('Bill summary')),
      PaymentMethodPicker(
        options: _payOptions,
        method: _method,
        accent: accent,
        onChanged: (m) => setState(() {
          _method = m;
          _touched();
        }),
      ),
      CouponBox(
        accent: accent,
        appliedCode: _coupon,
        saving: (_quote?['coupon'] as Map?)?['discount'] as num?,
        onApply: _applyCoupon,
        onRemove: _removeCoupon,
      ),
      _summary(accent),
      const SizedBox(height: 10),
      Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        decoration: BoxDecoration(
          color: const Color(0xFFF8FAFC),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: const Color(0xFFE2E8F0)),
        ),
        child: Row(
          children: [
            Icon(Icons.payments_outlined, size: 18, color: accent),
            const SizedBox(width: 8),
            Expanded(
              child: Text(
                tr('Pay the professional after the service (cash)'),
                style: TextStyle(
                  fontSize: 12.5,
                  fontWeight: FontWeight.w700,
                  color: AppTheme.ink,
                ),
              ),
            ),
          ],
        ),
      ),
      if (_policyLine(d) != null)
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Text(
            _policyLine(d)!,
            style: const TextStyle(fontSize: 11.5, color: AppTheme.muted),
          ),
        ),
    ];
  }

  String? _policyLine(Map<String, dynamic> d) {
    final p = d['policy'] as Map?;
    if (p == null) return null;
    final free = p['free_cancel_hours'];
    final fee = num.tryParse('${p['late_cancel_fee_percent'] ?? 0}') ?? 0;
    return tr('Free cancellation until {0} hours before{1}.', [free, fee > 0 ? '; after that a ${fee.toStringAsFixed(fee % 1 == 0 ? 0 : 1)}% fee applies' : '']);
  }

  List<Widget> _hoursPicker(Map pricing, String number, Color accent) {
    final h = (pricing['hourly'] as Map?) ?? const {};
    final min = ((h['min_hours'] as num?) ?? 1).toDouble();
    final max = (h['max_hours'] as num?)?.toDouble();
    final inc = ((h['increment'] as num?) ?? 1).toDouble();
    final rate = ((pricing['base_price'] as num?) ?? 0).toDouble();
    return [
      _section(
        tr('{0}How many hours?', [number]),
        hint:
            '${_money(rate)} per hour · minimum ${min.toStringAsFixed(min % 1 == 0 ? 0 : 1)}',
      ),
      Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
        decoration: _glassBox(accent: accent),
        child: Row(
          children: [
            IconButton(
              icon: Icon(Icons.remove_circle_outline_rounded, color: accent),
              onPressed: _hours - inc < min - .0001
                  ? null
                  : () {
                      setState(() => _hours = _hours - inc);
                      _changed();
                    },
            ),
            Expanded(
              child: Center(
                child: Text(
                  tr('{0} hours', [_hours.toStringAsFixed(_hours % 1 == 0 ? 0 : 2)]),
                  style: const TextStyle(
                    fontWeight: FontWeight.w900,
                    fontSize: 16,
                    color: AppTheme.ink,
                  ),
                ),
              ),
            ),
            IconButton(
              icon: Icon(Icons.add_circle_outline_rounded, color: accent),
              onPressed: max != null && _hours + inc > max + .0001
                  ? null
                  : () {
                      setState(() => _hours = _hours + inc);
                      _changed();
                    },
            ),
          ],
        ),
      ),
      if ((h['advance_percent'] as num?) != null)
        Padding(
          padding: const EdgeInsets.only(top: 6),
          child: Text(
            tr('{0}% is paid in advance; the final amount follows the time actually worked.', [h['advance_percent']]),
            style: const TextStyle(fontSize: 11.5, color: AppTheme.muted),
          ),
        ),
    ];
  }

  Widget _addonTile(Map<String, dynamic> a, Color accent) {
    final id = (a['id'] as num).toInt();
    final qty = _addons[id] ?? 0;
    final max = (a['max_quantity'] as num?)?.toInt() ?? 1;
    final per = a['pricing_type'] == 'per_hour'
        ? ' / hour'
        : (a['pricing_type'] == 'per_unit' ? ' each' : '');
    final multi = a['pricing_type'] == 'per_unit' && max > 1;
    return Container(
      margin: const EdgeInsets.only(bottom: 9),
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
      decoration: _glassBox(selected: qty > 0, accent: accent, radius: 16),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${a['name']}',
                  style: const TextStyle(
                    fontWeight: FontWeight.w800,
                    fontSize: 13.5,
                    color: AppTheme.ink,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  '${_money((a['price'] as num).toDouble())}$per',
                  style: TextStyle(
                    color: qty > 0 ? accent : AppTheme.muted,
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ),
          if (multi)
            Row(
              children: [
                IconButton(
                  icon: Icon(
                    Icons.remove_circle_outline_rounded,
                    color: qty == 0 ? AppTheme.muted : accent,
                  ),
                  onPressed: qty == 0
                      ? null
                      : () {
                          setState(
                            () => qty == 1
                                ? _addons.remove(id)
                                : _addons[id] = qty - 1,
                          );
                          _changed();
                        },
                ),
                Text(
                  '$qty',
                  style: const TextStyle(
                    fontWeight: FontWeight.w900,
                    fontSize: 15,
                  ),
                ),
                IconButton(
                  icon: Icon(
                    Icons.add_circle_outline_rounded,
                    color: qty >= max ? AppTheme.muted : accent,
                  ),
                  onPressed: qty >= max
                      ? null
                      : () {
                          setState(() => _addons[id] = qty + 1);
                          _changed();
                        },
                ),
              ],
            )
          else
            Switch(
              value: qty > 0,
              activeThumbColor: accent,
              onChanged: (v) {
                setState(() => v ? _addons[id] = 1 : _addons.remove(id));
                _changed();
              },
            ),
        ],
      ),
    );
  }

  Widget _question(Map<String, dynamic> q, Color accent) {
    final id = (q['id'] as num).toInt();
    final label = '${q['question']}${q['required'] == true ? ' *' : ''}';
    final options = _maps(q['options']);
    switch ('${q['type']}') {
      case 'select':
        return Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: DropdownButtonFormField<String>(
            initialValue: _answers[id] as String?,
            decoration: _glassInput(label, accent),
            items: [
              for (final o in options)
                DropdownMenuItem(
                  value: '${o['value']}',
                  child: Text('${o['label']}'),
                ),
            ],
            onChanged: (v) => setState(() {
              _answers[id] = v;
              _touched();
            }),
          ),
        );
      case 'multiselect':
        final cur = ((_answers[id] as List?) ?? const [])
            .map((e) => '$e')
            .toList();
        return Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                label,
                style: const TextStyle(
                  fontWeight: FontWeight.w700,
                  fontSize: 13,
                ),
              ),
              const SizedBox(height: 6),
              Wrap(
                spacing: 8,
                runSpacing: 6,
                children: [
                  for (final o in options)
                    FilterChip(
                      label: Text('${o['label']}'),
                      selected: cur.contains('${o['value']}'),
                      selectedColor: Color.alphaBlend(
                        accent.withValues(alpha: 0.14),
                        Colors.white,
                      ),
                      checkmarkColor: accent,
                      backgroundColor: Colors.white,
                      side: BorderSide(
                        color: cur.contains('${o['value']}')
                            ? accent
                            : const Color(0xFFE2E8F0),
                      ),
                      onSelected: (on) => setState(() {
                        final next = [...cur];
                        on
                            ? next.add('${o['value']}')
                            : next.remove('${o['value']}');
                        _answers[id] = next;
                        _touched();
                      }),
                    ),
                ],
              ),
            ],
          ),
        );
      case 'boolean':
        return Container(
          margin: const EdgeInsets.only(bottom: 10),
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
          decoration: _glassBox(accent: accent, radius: 14),
          child: SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(
              label,
              style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
            ),
            value: _answers[id] == 'yes',
            activeThumbColor: accent,
            onChanged: (v) => setState(() {
              _answers[id] = v ? 'yes' : 'no';
              _touched();
            }),
          ),
        );
      case 'number':
        return Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: TextField(
            keyboardType: TextInputType.number,
            decoration: _glassInput(label, accent),
            onChanged: (v) {
              _answers[id] = v;
              _touched();
            },
          ),
        );
      default:
        return Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: TextField(
            maxLines: 2,
            decoration: _glassInput(label, accent),
            onChanged: (v) {
              _answers[id] = v;
              _touched();
            },
          ),
        );
    }
  }

  List<Widget> _providerSection(String number, Color accent) {
    if (_providers.isEmpty) return const [];

    return [
      _section(
        tr('{0}Who should come?', [number]),
        hint: tr('Choose a professional, or let the first available one take it'),
      ),
      _OptionTile(
        title: tr('Any available professional'),
        subtitle: tr('Fastest: offered to the best-matched professionals nearby'),
        selected: _providerId == null,
        accent: accent,
        onTap: () {
          setState(() => _providerId = null);
          _changed();
        },
      ),
      for (final p in _providers)
        _OptionTile(
          title: '${p['name']}',
          subtitle: [
            if (p['type'] == 'business') tr('Registered business'),
            if ('${p['city'] ?? ''}'.isNotEmpty) '${p['city']}',
            if (p['experience_years'] != null)
              '${p['experience_years']} yrs experience',
          ].join(' · '),
          price: p['price'] != null
              ? _money((p['price'] as num).toDouble())
              : null,
          selected: _providerId == (p['id'] as num).toInt(),
          accent: accent,
          onTap: () {
            setState(() => _providerId = (p['id'] as num).toInt());
            _changed();
          },
        ),
      if (_providerId != null)
        Container(
          margin: const EdgeInsets.only(top: 4),
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
          decoration: _glassBox(accent: accent, radius: 14),
          child: SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(
              tr('If they cannot make it, let another professional take the job'),
              style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
            ),
            value: _allowFallback,
            activeThumbColor: accent,
            onChanged: (v) => setState(() {
              _allowFallback = v;
              _touched();
            }),
          ),
        ),
    ];
  }

  Widget _summary(Color accent) {
    final q = _quote;
    if (q == null) {
      return Container(
        padding: const EdgeInsets.all(14),
        decoration: _glassBox(accent: accent),
        child: Text(
          _quoteError ?? tr('Working out the price…'),
          style: TextStyle(color: _quoteError == null ? AppTheme.muted : _red),
        ),
      );
    }
    Widget row(String l, String v, {bool bold = false, Color? color}) =>
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 4),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  l,
                  style: TextStyle(
                    fontWeight: bold ? FontWeight.w900 : FontWeight.w600,
                    fontSize: bold ? 15 : 13,
                    color: color ?? AppTheme.ink,
                  ),
                ),
              ),
              Text(
                v,
                style: TextStyle(
                  fontWeight: bold ? FontWeight.w900 : FontWeight.w700,
                  fontSize: bold ? 16.5 : 13,
                  color: color ?? AppTheme.ink,
                ),
              ),
            ],
          ),
        );
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: _glassBox(accent: accent, radius: 18),
      child: Column(
        children: [
          for (final l in _maps(q['lines']))
            row(
              '${l['name']}${(l['quantity'] as num) != 1 ? ' × ${(l['quantity'] as num) % 1 == 0 ? (l['quantity'] as num).toInt() : l['quantity']}' : ''}',
              _money((l['total'] as num)),
            ),
          if ((q['discount'] as num) > 0)
            row(
              tr('Discount'),
              '− ${_money((q['discount'] as num))}',
              color: _green,
            ),
          if ((q['tax'] as num) > 0)
            row(
              '${q['tax_inclusive'] == true ? 'Includes tax' : 'Tax'}${q['tax_rate'] is num ? ' (${(q['tax_rate'] as num) % 1 == 0 ? (q['tax_rate'] as num).toInt() : q['tax_rate']}%)' : ''}',
              _money((q['tax'] as num)),
            ),
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 6),
            child: Divider(height: 1, color: Color(0xFFE2E8F0)),
          ),
          row(tr('Total'), _money((q['total'] as num)), bold: true),
          if ((q['advance_amount'] as num) > 0)
            row(
              tr('Paid in advance'),
              _money((q['advance_amount'] as num)),
              color: accent,
            ),
        ],
      ),
    );
  }
}

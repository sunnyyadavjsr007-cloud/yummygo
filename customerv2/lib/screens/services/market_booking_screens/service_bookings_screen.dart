part of '../market_booking_screens.dart';

/// "Bookings" tab: the customer's marketplace bookings, active first.
class ServiceBookingsScreen extends StatefulWidget {
  const ServiceBookingsScreen({super.key});

  @override
  State<ServiceBookingsScreen> createState() => _ServiceBookingsScreenState();
}

class _ServiceBookingsScreenState extends State<ServiceBookingsScreen> {
  List<Map<String, dynamic>> _rows = [];
  bool _loading = true;
  String? _error;
  bool? _wasLoggedIn;
  String _scope = 'active';

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final loggedIn = context.watch<AuthProvider>().isLoggedIn;
    if (_wasLoggedIn != loggedIn) {
      _wasLoggedIn = loggedIn;
      if (loggedIn) {
        _load();
      } else {
        _rows = [];
        _loading = false;
      }
    }
  }

  Future<void> _load() async {
    if (!ApiClient.isAuthenticated) {
      setState(() => _loading = false);
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get(
        '/v1/service/bookings',
        query: {'scope': _scope},
      );
      if (mounted) setState(() => _rows = _maps(res['data']));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = tr('Could not load your bookings.'));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final accent = resolveServiceAccent(context);
    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        elevation: 0,
        title: Text(
          tr('My Bookings'),
          style: TextStyle(
            fontWeight: FontWeight.w900,
            fontSize: 18,
            color: AppTheme.ink,
          ),
        ),
        actions: [NotificationBell(accent: accent)],
      ),
      body: !ApiClient.isAuthenticated
          ? Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Container(
                  padding: const EdgeInsets.all(22),
                  decoration: _glassBox(accent: accent, radius: 22),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        Icons.calendar_month_rounded,
                        size: 38,
                        color: accent,
                      ),
                      const SizedBox(height: 10),
                      Text(
                        tr('Log in to view and manage your service bookings.'),
                        textAlign: TextAlign.center,
                        style: TextStyle(
                          color: AppTheme.muted,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      const SizedBox(height: 14),
                      FilledButton(
                        onPressed: () async {
                          if (await _ensureLoggedIn(context)) _load();
                        },
                        style: FilledButton.styleFrom(backgroundColor: accent),
                        child: Text(tr('Log in')),
                      ),
                    ],
                  ),
                ),
              ),
            )
          : Column(
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(14, 6, 14, 8),
                  child: Container(
                    padding: const EdgeInsets.all(4),
                    decoration: BoxDecoration(
                      color: const Color(0xFFF1F5F9),
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: Row(
                      children: [
                        for (final s in [
                          ('active', tr('Active')),
                          ('past', tr('Past')),
                        ])
                          Expanded(
                            child: GestureDetector(
                              onTap: () {
                                if (_scope == s.$1) return;
                                setState(() => _scope = s.$1);
                                _load();
                              },
                              child: AnimatedContainer(
                                duration: const Duration(milliseconds: 150),
                                padding: const EdgeInsets.symmetric(
                                  vertical: 9,
                                ),
                                decoration: BoxDecoration(
                                  color: _scope == s.$1
                                      ? Colors.white
                                      : Colors.transparent,
                                  borderRadius: BorderRadius.circular(11),
                                  boxShadow: _scope == s.$1
                                      ? [
                                          BoxShadow(
                                            color: Colors.black.withValues(
                                              alpha: 0.06,
                                            ),
                                            blurRadius: 8,
                                            offset: const Offset(0, 2),
                                          ),
                                        ]
                                      : null,
                                ),
                                child: Text(
                                  s.$2,
                                  textAlign: TextAlign.center,
                                  style: TextStyle(
                                    fontWeight: FontWeight.w800,
                                    fontSize: 13,
                                    color: _scope == s.$1
                                        ? accent
                                        : AppTheme.muted,
                                  ),
                                ),
                              ),
                            ),
                          ),
                      ],
                    ),
                  ),
                ),
                Expanded(child: _body(accent)),
              ],
            ),
    );
  }

  Widget _body(Color accent) {
    final softAccent = Color.alphaBlend(
      accent.withValues(alpha: 0.10),
      Colors.white,
    );
    if (_loading)
      return Center(child: CircularProgressIndicator(color: accent));
    if (_error != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Container(
            padding: const EdgeInsets.all(20),
            decoration: _glassBox(accent: accent, radius: 20),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(_error!, textAlign: TextAlign.center),
                const SizedBox(height: 10),
                FilledButton(
                  onPressed: _load,
                  style: FilledButton.styleFrom(backgroundColor: accent),
                  child: Text(tr('Retry')),
                ),
              ],
            ),
          ),
        ),
      );
    }
    if (_rows.isEmpty) {
      return Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 58,
              height: 58,
              decoration: BoxDecoration(
                color: softAccent,
                shape: BoxShape.circle,
              ),
              child: Icon(Icons.event_note_rounded, color: accent, size: 28),
            ),
            const SizedBox(height: 10),
            Text(
              _scope == 'active' ? tr('No active bookings.') : tr('No past bookings.'),
              style: const TextStyle(
                fontWeight: FontWeight.w700,
                color: AppTheme.muted,
              ),
            ),
          ],
        ),
      );
    }
    return RefreshIndicator(
      color: accent,
      onRefresh: _load,
      child: ListView.separated(
        padding: const EdgeInsets.fromLTRB(14, 6, 14, 24),
        itemCount: _rows.length,
        separatorBuilder: (_, _) => const SizedBox(height: 10),
        itemBuilder: (_, i) {
          final r = _rows[i];
          final start = _wall(r['scheduled_at']);
          final provider = r['provider'] as Map?;
          final svcImg = '${(r['service'] as Map?)?['image'] ?? ''}'.trim();
          return GestureDetector(
            onTap: () => Navigator.of(context)
                .push(
                  MaterialPageRoute(
                    builder: (_) => ServiceBookingDetailScreen(
                      bookingId: (r['id'] as num).toInt(),
                    ),
                  ),
                )
                .then((_) => _load()),
            child: Container(
              padding: const EdgeInsets.all(14),
              decoration: _glassBox(accent: accent, radius: 20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      _StatusChip('${r['status']}', accent: accent),
                      const SizedBox(width: 8),
                      if (r['booking_number'] != null)
                        // shrinks (and cuts with "…") before it can push the status chip off a narrow screen
                        Expanded(
                          child: Text(
                            '${r['booking_number']}',
                            textAlign: TextAlign.end,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontSize: 11.5,
                              fontWeight: FontWeight.w700,
                              color: AppTheme.muted,
                            ),
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Container(
                        width: 48,
                        height: 48,
                        clipBehavior: Clip.antiAlias,
                        decoration: BoxDecoration(
                          color: softAccent,
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: const Color(0xFFE2E8F0)),
                        ),
                        child: svcImg.isNotEmpty
                            ? Image.network(
                                svcImg,
                                fit: BoxFit.cover,
                                errorBuilder: (_, _, _) => Icon(
                                  Icons.home_repair_service_rounded,
                                  color: accent,
                                ),
                              )
                            : Icon(
                                Icons.home_repair_service_rounded,
                                color: accent,
                              ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              '${(r['service'] as Map?)?['name'] ?? 'Service'}',
                              style: const TextStyle(
                                fontWeight: FontWeight.w900,
                                fontSize: 14.5,
                                color: AppTheme.ink,
                              ),
                            ),
                            if (start != null)
                              Text(
                                '${_day(start)} · ${_time(start)}',
                                style: const TextStyle(
                                  color: AppTheme.muted,
                                  fontSize: 12,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            if (provider != null)
                              Text(
                                tr('Pro: {0}', [provider['name']]),
                                style: const TextStyle(
                                  color: AppTheme.muted,
                                  fontSize: 12,
                                ),
                              ),
                          ],
                        ),
                      ),
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.end,
                        children: [
                          Text(
                            _money((r['total'] as num)),
                            style: const TextStyle(
                              fontWeight: FontWeight.w900,
                              fontSize: 15.5,
                              color: AppTheme.ink,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            _scope == 'active' ? tr('Track →') : tr('View →'),
                            style: TextStyle(
                              fontSize: 11.5,
                              fontWeight: FontWeight.w800,
                              color: accent,
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

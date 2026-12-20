part of '../ride_screens.dart';

/// Destination search, like Rapido: pickup + drop fields, "Map" picker, saved places, recent drops and live suggestions.
class RideSearchScreen extends StatefulWidget {
  const RideSearchScreen({super.key, this.initialQuery = ''});
  final String initialQuery;

  @override
  State<RideSearchScreen> createState() => _RideSearchScreenState();
}

class _RideSearchScreenState extends State<RideSearchScreen> {
  late final TextEditingController _ctrl = TextEditingController(
    text: widget.initialQuery,
  );
  final FocusNode _focus = FocusNode();
  Timer? _debounce;
  List<RidePlace> _results = [];
  List<RidePlace> _saved = [];
  List<RidePlace> _recent = [];
  bool _searching = false;
  bool _searched = false;

  @override
  void initState() {
    super.initState();
    _loadLists();
    if (widget.initialQuery.trim().length >= 3) _run(widget.initialQuery);
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _ctrl.dispose();
    _focus.dispose();
    super.dispose();
  }

  LatLng? get _near {
    return context.read<AppShellProvider>().ridePickupPoint;
  }

  Future<void> _loadLists() async {
    final saved = await _SavedPlaces.load();
    final recent = <RidePlace>[];
    if (ApiClient.isAuthenticated) {
      try {
        final res = await ApiClient.get('/rides');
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
          final p = RidePlace.fromDisplayName(addr, lat, lng);
          if (recent.any((e) => e.sameAs(p))) continue;
          recent.add(p);
          if (recent.length >= 6) break;
        }
      } catch (_) {}
    }
    if (!mounted) return;
    setState(() {
      _saved = saved;
      _recent = recent;
    });
  }

  void _onChanged(String v) {
    _debounce?.cancel();
    if (v.trim().length < 3) {
      setState(() {
        _results = [];
        _searched = false;
      });
      return;
    }
    _debounce = Timer(const Duration(milliseconds: 650), () => _run(v));
  }

  Future<void> _run(String q) async {
    setState(() => _searching = true);
    try {
      final r = await _searchPlaces(q.trim(), _near);
      if (mounted && _ctrl.text.trim() == q.trim()) {
        setState(() {
          _results = r;
          _searched = true;
        });
      }
    } catch (_) {
      if (mounted) _toast(context, tr('Place search failed. Try again.'));
    } finally {
      if (mounted) setState(() => _searching = false);
    }
  }

  Future<void> _toggleSaved(RidePlace p) async {
    final list = await _SavedPlaces.toggle(p);
    if (mounted) setState(() => _saved = list);
  }

  Future<void> _pickOnMap() async {
    final near = _near ?? const LatLng(20.5937, 78.9629);
    final p = await Navigator.of(context).push<RidePlace>(
      MaterialPageRoute(builder: (_) => RideMapPickScreen(initial: near)),
    );
    if (p != null && mounted) Navigator.of(context).pop(p);
  }

  Widget _tile(RidePlace p, {required IconData icon}) {
    final near = _near;
    final km = near == null ? null : _kmBetween(near, p.point);
    final saved = _saved.any((e) => e.sameAs(p));
    return InkWell(
      onTap: () => Navigator.of(context).pop(p),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 10, 8, 10),
        child: Row(
          children: [
            SizedBox(
              width: 46,
              child: Column(
                children: [
                  Icon(icon, color: AppTheme.muted, size: 22),
                  if (km != null)
                    Text(
                      tr('{0} km', [km.toStringAsFixed(1)]),
                      style: const TextStyle(
                        fontSize: 10.5,
                        color: AppTheme.muted,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(width: 6),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    p.title,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontWeight: FontWeight.w800,
                      fontSize: 15,
                    ),
                  ),
                  if (p.address.isNotEmpty)
                    Text(
                      p.address,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: AppTheme.muted,
                        fontSize: 12.5,
                      ),
                    ),
                ],
              ),
            ),
            IconButton(
              onPressed: () => _toggleSaved(p),
              icon: Icon(
                saved ? Icons.favorite_rounded : Icons.favorite_border_rounded,
                color: saved ? const Color(0xFFDC2626) : AppTheme.muted,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _section(String title) => Padding(
    padding: const EdgeInsets.fromLTRB(16, 14, 16, 4),
    child: Text(
      title,
      style: const TextStyle(
        fontWeight: FontWeight.w900,
        fontSize: 13,
        color: AppTheme.muted,
        letterSpacing: 0.3,
      ),
    ),
  );

  @override
  Widget build(BuildContext context) {
    final shell = context.watch<AppShellProvider>();
    final q = _ctrl.text.trim();
    final showResults = q.length >= 3;
    return Scaffold(
      backgroundColor: Colors.white,
      body: SafeArea(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(4, 4, 12, 0),
              child: Row(
                children: [
                  IconButton(
                    onPressed: () => Navigator.of(context).pop(),
                    icon: const Icon(Icons.arrow_back_rounded),
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 0),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Padding(
                    padding: const EdgeInsets.only(top: 16, right: 12),
                    child: Column(
                      children: [
                        Container(
                          width: 14,
                          height: 14,
                          decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            border: Border.all(
                              color: const Color(0xFF16A34A),
                              width: 4,
                            ),
                          ),
                        ),
                        Container(width: 2, height: 34, color: AppTheme.border),
                        Container(
                          width: 22,
                          height: 22,
                          decoration: const BoxDecoration(
                            color: Color(0xFFEA580C),
                            shape: BoxShape.circle,
                          ),
                          child: const Icon(
                            Icons.arrow_downward_rounded,
                            color: Colors.white,
                            size: 14,
                          ),
                        ),
                      ],
                    ),
                  ),
                  Expanded(
                    child: Column(
                      children: [
                        GestureDetector(
                          onTap: () => Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => const AddressBookScreen(),
                            ),
                          ),
                          child: Container(
                            width: double.infinity,
                            padding: const EdgeInsets.symmetric(
                              horizontal: 14,
                              vertical: 14,
                            ),
                            decoration: BoxDecoration(
                              color: const Color(0xFFF1F5F9),
                              borderRadius: BorderRadius.circular(10),
                            ),
                            child: Text(
                              shell.ridePickupLine.isEmpty
                                  ? tr('Set pickup location')
                                  : shell.ridePickupLine,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontSize: 14.5,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(height: 8),
                        TextField(
                          controller: _ctrl,
                          focusNode: _focus,
                          autofocus: true,
                          textInputAction: TextInputAction.search,
                          onChanged: _onChanged,
                          onSubmitted: (v) =>
                              v.trim().length >= 3 ? _run(v) : null,
                          decoration: InputDecoration(
                            hintText: tr('Drop location'),
                            isDense: true,
                            contentPadding: const EdgeInsets.symmetric(
                              horizontal: 14,
                              vertical: 14,
                            ),
                            border: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(10),
                              borderSide: const BorderSide(
                                color: Color(0xFF1E3A8A),
                                width: 1.6,
                              ),
                            ),
                            enabledBorder: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(10),
                              borderSide: const BorderSide(
                                color: Color(0xFF1E3A8A),
                                width: 1.6,
                              ),
                            ),
                            focusedBorder: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(10),
                              borderSide: const BorderSide(
                                color: Color(0xFF1E3A8A),
                                width: 1.8,
                              ),
                            ),
                            suffixIcon: _searching
                                ? const Padding(
                                    padding: EdgeInsets.all(12),
                                    child: SizedBox(
                                      width: 16,
                                      height: 16,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2,
                                      ),
                                    ),
                                  )
                                : (_ctrl.text.isEmpty
                                      ? null
                                      : IconButton(
                                          icon: const Icon(
                                            Icons.cancel_rounded,
                                            color: Color(0xFF94A3B8),
                                          ),
                                          onPressed: () => setState(() {
                                            _ctrl.clear();
                                            _results = [];
                                            _searched = false;
                                          }),
                                        )),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(54, 12, 16, 10),
              child: OutlinedButton.icon(
                onPressed: _pickOnMap,
                icon: const Icon(Icons.location_on_rounded, size: 18),
                label: Text(
                  tr('Map'),
                  style: TextStyle(fontWeight: FontWeight.w800),
                ),
                style: OutlinedButton.styleFrom(
                  foregroundColor: _ink,
                  shape: const StadiumBorder(),
                  side: const BorderSide(color: AppTheme.border),
                ),
              ),
            ),
            const Divider(height: 1),
            Expanded(
              child: ListView(
                padding: EdgeInsets.zero,
                children: [
                  if (showResults) ...[
                    for (final p in _results)
                      _tile(p, icon: Icons.location_on_rounded),
                    if (_searched && _results.isEmpty && !_searching)
                      Padding(
                        padding: EdgeInsets.all(24),
                        child: Text(
                          tr('No places found. Try a landmark, area or city name, or pick it on the map.'),
                          style: TextStyle(color: AppTheme.muted),
                        ),
                      ),
                  ] else ...[
                    if (_saved.isNotEmpty) _section(tr('SAVED PLACES')),
                    for (final p in _saved)
                      _tile(p, icon: Icons.favorite_rounded),
                    if (_recent.isNotEmpty) _section('RECENT'),
                    for (final p in _recent)
                      _tile(p, icon: Icons.history_rounded),
                    if (_saved.isEmpty && _recent.isEmpty)
                      Padding(
                        padding: EdgeInsets.fromLTRB(24, 28, 24, 0),
                        child: Text(
                          tr('Search for a place, landmark or area — or tap Map to drop a pin. Tap the heart to save places for next time.'),
                          style: TextStyle(color: AppTheme.muted, height: 1.4),
                        ),
                      ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

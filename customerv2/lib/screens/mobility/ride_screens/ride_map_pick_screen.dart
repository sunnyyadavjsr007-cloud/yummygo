part of '../ride_screens.dart';

/// Choose a drop point by moving the map under a fixed pin.
class RideMapPickScreen extends StatefulWidget {
  const RideMapPickScreen({super.key, required this.initial});
  final LatLng initial;

  @override
  State<RideMapPickScreen> createState() => _RideMapPickScreenState();
}

class _RideMapPickScreenState extends State<RideMapPickScreen> {
  late LatLng _center = widget.initial;
  RidePlace? _place;
  bool _loading = true;
  Timer? _t;

  @override
  void initState() {
    super.initState();
    _resolve();
  }

  @override
  void dispose() {
    _t?.cancel();
    super.dispose();
  }

  void _onMove(LatLng c) {
    _center = c;
    _t?.cancel();
    setState(() => _loading = true);
    _t = Timer(const Duration(milliseconds: 600), _resolve);
  }

  Future<void> _resolve() async {
    final at = _center;
    final p = await _reverseGeocode(at);
    if (!mounted || _center != at) return;
    setState(() {
      _place =
          p ??
          RidePlace(
            title: tr('Dropped pin'),
            address:
                '${at.latitude.toStringAsFixed(5)}, ${at.longitude.toStringAsFixed(5)}',
            lat: at.latitude,
            lng: at.longitude,
          );
      _loading = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    final top = MediaQuery.of(context).padding.top;
    return Scaffold(
      body: Stack(
        children: [
          Positioned.fill(
            child: YgMap(
              initialCenter: widget.initial,
              initialZoom: 16,
              onUserMove: _onMove,
            ),
          ),
          const Center(
            child: Padding(
              padding: EdgeInsets.only(bottom: 44),
              child: Icon(
                Icons.location_on_rounded,
                size: 46,
                color: Color(0xFFDC2626),
              ),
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
          Align(
            alignment: Alignment.bottomCenter,
            child: Container(
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 20),
              decoration: const BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
              ),
              child: SafeArea(
                top: false,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      tr('Drop location'),
                      style: TextStyle(
                        fontWeight: FontWeight.w900,
                        fontSize: 13,
                        color: AppTheme.muted,
                      ),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      _loading ? tr('Finding address…') : (_place?.title ?? ''),
                      style: const TextStyle(
                        fontWeight: FontWeight.w900,
                        fontSize: 17,
                      ),
                    ),
                    if (!_loading && (_place?.address.isNotEmpty ?? false))
                      Padding(
                        padding: const EdgeInsets.only(top: 2),
                        child: Text(
                          _place!.address,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: AppTheme.muted),
                        ),
                      ),
                    const SizedBox(height: 14),
                    SizedBox(
                      width: double.infinity,
                      child: FilledButton(
                        onPressed: (_loading || _place == null)
                            ? null
                            : () => Navigator.of(context).pop(_place),
                        style: FilledButton.styleFrom(
                          backgroundColor: _rYellow,
                          foregroundColor: _ink,
                          padding: const EdgeInsets.symmetric(vertical: 15),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(14),
                          ),
                        ),
                        child: Text(
                          tr('Confirm drop location'),
                          style: TextStyle(
                            fontWeight: FontWeight.w900,
                            fontSize: 15,
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

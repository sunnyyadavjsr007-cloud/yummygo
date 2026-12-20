part of '../food_screens.dart';

/// Offer Detail Screen shown when tapping an offer card/tag on FoodDealsScreen
/// (matches Screenshot 4: "GET UP TO 60% OFF" scalloped hero + filters +
/// RECOMMENDED WITH DEALS 2-row grid + full restaurant offer cards).
class FoodOfferDetailScreen extends StatefulWidget {
  const FoodOfferDetailScreen({
    super.key,
    required this.source,
    required this.offerId,
    this.initialOffer,
  });

  final String source;
  final int offerId;
  final Map<String, dynamic>? initialOffer;

  @override
  State<FoodOfferDetailScreen> createState() => _FoodOfferDetailScreenState();
}

class _FoodOfferDetailScreenState extends State<FoodOfferDetailScreen> {
  Map<String, dynamic>? _offer;
  List<Map<String, dynamic>> _recommended = [];
  List<Map<String, dynamic>> _restaurants = [];
  bool _loading = true;

  bool _pureVeg = false;
  bool _rating4Plus = false;
  String _sortBy = 'default';

  @override
  void initState() {
    super.initState();
    _offer = widget.initialOffer;
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final shell = context.read<AppShellProvider>();
      final res = await ApiClient.get(
        '/v2/food-deals/offer/${widget.source}/${widget.offerId}',
        query: shell.locationQuery.isEmpty ? null : shell.locationQuery,
      );
      final data = res['data'];
      if (data is Map && mounted) {
        final d = Map<String, dynamic>.from(data);
        setState(() {
          if (d['offer'] is Map) {
            _offer = Map<String, dynamic>.from(d['offer'] as Map);
          }
          _recommended = (d['recommended_restaurants'] as List? ?? const [])
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList();
          _restaurants = (d['restaurants'] as List? ?? const [])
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

  List<Map<String, dynamic>> _applyFilters(List<Map<String, dynamic>> list) {
    var out = list.where((r) {
      if (_pureVeg && r['is_pure_veg'] != true) return false;
      final rating = (r['rating'] as num?)?.toDouble() ?? 0;
      if (_rating4Plus && rating < 4.0) return false;
      return true;
    }).toList();
    if (_sortBy == 'rating') {
      out.sort(
        (a, b) => ((b['rating'] as num?)?.toDouble() ?? 0)
            .compareTo((a['rating'] as num?)?.toDouble() ?? 0),
      );
    }
    return out;
  }

  void _openRestaurant(Map<String, dynamic> r) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => RestaurantMenuScreen(store: StoreModel.fromJson(r)),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final offer = _offer ?? const <String, dynamic>{};
    final kicker = (offer['kicker'] ?? 'GET UP TO').toString().toUpperCase();
    final headline = (offer['headline'] ?? offer['title'] ?? 'GREAT DEALS')
        .toString()
        .toUpperCase();
    final code = (offer['code'] ?? '').toString().trim();
    final rec = _applyFilters(_recommended);
    final all = _applyFilters(_restaurants);

    return Scaffold(
      backgroundColor: Colors.white,
      body: RefreshIndicator(
        onRefresh: _load,
        color: const Color(0xFFBE185D),
        child: ListView(
          padding: const EdgeInsets.only(bottom: 90),
          children: [
            // Scalloped Hero Banner (matches Screenshot 4)
            ClipPath(
              clipper: _ScallopBottomClipper(),
              child: Container(
                width: double.infinity,
                padding: EdgeInsets.fromLTRB(
                  16,
                  MediaQuery.of(context).padding.top + 10,
                  16,
                  34,
                ),
                decoration: const BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [
                      Color(0xFF881337),
                      Color(0xFFBE185D),
                      Color(0xFFF9A8D4),
                    ],
                  ),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    GestureDetector(
                      onTap: () => Navigator.of(context).maybePop(),
                      child: Container(
                        width: 38,
                        height: 38,
                        decoration: BoxDecoration(
                          color: Colors.black.withValues(alpha: 0.40),
                          shape: BoxShape.circle,
                        ),
                        child: const Icon(
                          Icons.arrow_back_rounded,
                          color: Colors.white,
                          size: 20,
                        ),
                      ),
                    ),
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                kicker,
                                style: const TextStyle(
                                  fontSize: 16,
                                  fontWeight: FontWeight.w900,
                                  color: Colors.white,
                                  letterSpacing: 0.6,
                                ),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                headline,
                                style: const TextStyle(
                                  fontSize: 38,
                                  fontWeight: FontWeight.w900,
                                  height: 0.98,
                                  color: Color(0xFFFFF1F2),
                                  shadows: [
                                    Shadow(
                                      color: Color(0x88000000),
                                      offset: Offset(0, 3),
                                      blurRadius: 6,
                                    ),
                                  ],
                                ),
                              ),
                              if (code.isNotEmpty) ...[
                                const SizedBox(height: 8),
                                Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 10,
                                    vertical: 4,
                                  ),
                                  decoration: BoxDecoration(
                                    color: Colors.white.withValues(alpha: 0.22),
                                    borderRadius: BorderRadius.circular(99),
                                    border: Border.all(
                                      color: Colors.white.withValues(alpha: 0.6),
                                    ),
                                  ),
                                  child: Text(
                                    tr('Use code: {0}', [code]),
                                    style: const TextStyle(
                                      fontSize: 11.5,
                                      fontWeight: FontWeight.w800,
                                      color: Colors.white,
                                    ),
                                  ),
                                ),
                              ],
                            ],
                          ),
                        ),
                        const SizedBox(width: 12),
                        Container(
                          width: 96,
                          height: 96,
                          decoration: BoxDecoration(
                            gradient: const LinearGradient(
                              colors: [Color(0xFFFEF08A), Color(0xFFF59E0B)],
                              begin: Alignment.topLeft,
                              end: Alignment.bottomRight,
                            ),
                            borderRadius: BorderRadius.circular(28),
                            border: Border.all(color: Colors.white, width: 3),
                            boxShadow: [
                              BoxShadow(
                                color: Colors.black.withValues(alpha: 0.22),
                                blurRadius: 14,
                                offset: const Offset(0, 6),
                              ),
                            ],
                          ),
                          alignment: Alignment.center,
                          child: const Text(
                            '%',
                            style: TextStyle(
                              fontSize: 52,
                              fontWeight: FontWeight.w900,
                              color: Colors.white,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),

            // Filter chips row
            SizedBox(
              height: 46,
              child: ListView(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                children: [
                  _chip(
                    _sortBy == 'rating' ? tr('Top Rated') : tr('Sort'),
                    _sortBy != 'default',
                    () => setState(
                      () => _sortBy = _sortBy == 'rating' ? 'default' : 'rating',
                    ),
                    icon: Icons.tune_rounded,
                  ),
                  _chip(
                    tr('Pure Veg'),
                    _pureVeg,
                    () => setState(() => _pureVeg = !_pureVeg),
                  ),
                  _chip(
                    tr('Rating 4.0+'),
                    _rating4Plus,
                    () => setState(() => _rating4Plus = !_rating4Plus),
                  ),
                ],
              ),
            ),

            if (_loading)
              const Padding(
                padding: EdgeInsets.all(40),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (all.isEmpty)
              Padding(
                padding: const EdgeInsets.all(32),
                child: Center(
                  child: Text(
                    tr('No restaurants available for this offer right now.'),
                    style: const TextStyle(color: AppTheme.muted),
                  ),
                ),
              )
            else ...[
              if (rec.isNotEmpty) ...[
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 14, 16, 10),
                  child: Text(
                    tr('RECOMMENDED WITH DEALS'),
                    style: const TextStyle(
                      fontSize: 12.5,
                      fontWeight: FontWeight.w800,
                      letterSpacing: 1.2,
                      color: Color(0xFF64748B),
                    ),
                  ),
                ),
                Builder(
                  builder: (_) {
                    final int topCount = rec.length <= 6
                        ? rec.length
                        : (rec.length <= 12 ? 6 : (rec.length / 2).ceil());
                    final topRow = rec.sublist(0, topCount);
                    final bottomRow = rec.sublist(topCount);
                    final hasSecondRow = bottomRow.isNotEmpty;
                    return SizedBox(
                      height: hasSecondRow ? 332 : 162,
                      child: SingleChildScrollView(
                        scrollDirection: Axis.horizontal,
                        padding: const EdgeInsets.symmetric(horizontal: 16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                for (int i = 0; i < topRow.length; i++) ...[
                                  if (i > 0) const SizedBox(width: 12),
                                  _compactCard(topRow[i]),
                                ],
                              ],
                            ),
                            if (hasSecondRow) ...[
                              const SizedBox(height: 12),
                              Row(
                                children: [
                                  for (int i = 0; i < bottomRow.length; i++) ...[
                                    if (i > 0) const SizedBox(width: 12),
                                    _compactCard(bottomRow[i]),
                                  ],
                                ],
                              ),
                            ],
                          ],
                        ),
                      ),
                    );
                  },
                ),
              ],
              const SizedBox(height: 12),
              ...all.map(_fullCard),
            ],
          ],
        ),
      ),
    );
  }

  Widget _chip(String label, bool active, VoidCallback onTap, {IconData? icon}) {
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: GestureDetector(
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
          decoration: BoxDecoration(
            color: active ? const Color(0xFF0F172A) : Colors.white,
            borderRadius: BorderRadius.circular(10),
            border: Border.all(
              color: active ? const Color(0xFF0F172A) : const Color(0xFFE2E8F0),
            ),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (icon != null) ...[
                Icon(icon, size: 14, color: active ? Colors.white : AppTheme.ink),
                const SizedBox(width: 4),
              ],
              Text(
                label,
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: active ? Colors.white : AppTheme.ink,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _compactCard(Map<String, dynamic> r) {
    final img = ApiConfig.resolveMedia(r['image'] ?? r['cover_image'] ?? r['logo']);
    final offerLabel = (r['offer_label'] ?? '').toString().trim();
    final rating = double.tryParse('${r['rating'] ?? ''}');
    final hasRating = rating != null && rating > 0;
    return GestureDetector(
      onTap: () => _openRestaurant(r),
      child: SizedBox(
        width: 122,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SizedBox(
              width: 122,
              height: 102,
              child: Stack(
                clipBehavior: Clip.none,
                children: [
                  Positioned.fill(
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(14),
                      child: img != null
                          ? CachedNetworkImage(imageUrl: img, fit: BoxFit.cover)
                          : Container(color: const Color(0xFFF1F5F9)),
                    ),
                  ),
                  if (offerLabel.isNotEmpty)
                    Positioned(
                      top: 6,
                      left: 0,
                      right: 6,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2.5),
                        decoration: BoxDecoration(
                          color: Colors.black.withValues(alpha: 0.74),
                          borderRadius: const BorderRadius.horizontal(
                            right: Radius.circular(6),
                          ),
                        ),
                        child: Text(
                          offerLabel,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 9.5,
                            fontWeight: FontWeight.w800,
                            color: Colors.white,
                          ),
                        ),
                      ),
                    ),
                  Positioned(
                    left: 6,
                    bottom: -8,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                      decoration: BoxDecoration(
                        color: const Color(0xFF15803D),
                        borderRadius: BorderRadius.circular(99),
                        border: Border.all(color: Colors.white, width: 1.5),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(Icons.star_rounded, size: 10, color: Colors.white),
                          const SizedBox(width: 2),
                          Text(
                            hasRating ? rating.toStringAsFixed(1) : tr('New'),
                            style: const TextStyle(
                              fontSize: 10,
                              fontWeight: FontWeight.w800,
                              color: Colors.white,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 10),
            Text(
              (r['name'] ?? '').toString(),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w800,
                color: AppTheme.ink,
              ),
            ),
            Text(
              (r['delivery_time'] ?? '25-30 mins').toString(),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontSize: 11,
                fontWeight: FontWeight.w600,
                color: Color(0xFF64748B),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _fullCard(Map<String, dynamic> r) {
    final img = ApiConfig.resolveMedia(r['image'] ?? r['cover_image'] ?? r['logo']);
    final tagImg = ApiConfig.resolveMedia(
      r['tag_image'] ?? (r['tag'] is Map ? (r['tag'] as Map)['image'] : null),
    );
    final rating = double.tryParse('${r['rating'] ?? ''}');
    final hasRating = rating != null && rating > 0;
    final offerLabel = (r['offer_label'] ?? '').toString().trim();

    return GestureDetector(
      onTap: () => _openRestaurant(r),
      child: Container(
        margin: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: const Color(0xFFE2E8F0)),
        ),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              SizedBox(
                height: 180,
                width: double.infinity,
                child: Stack(
                  children: [
                    Positioned.fill(
                      child: img != null
                          ? CachedNetworkImage(imageUrl: img, fit: BoxFit.cover)
                          : Container(color: const Color(0xFFF1F5F9)),
                    ),
                    if (tagImg != null)
                      Positioned(
                        top: 8,
                        right: 8,
                        child: SizedBox(
                          width: 58,
                          height: 58,
                          child: CachedNetworkImage(
                            imageUrl: tagImg,
                            fit: BoxFit.contain,
                          ),
                        ),
                      ),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            (r['name'] ?? '').toString(),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontSize: 16.5,
                              fontWeight: FontWeight.w900,
                              color: AppTheme.ink,
                            ),
                          ),
                        ),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                          decoration: BoxDecoration(
                            color: const Color(0xFF15803D),
                            borderRadius: BorderRadius.circular(8),
                          ),
                          child: Text(
                            hasRating ? '★ ${rating.toStringAsFixed(1)}' : tr('New'),
                            style: const TextStyle(
                              fontSize: 11.5,
                              fontWeight: FontWeight.w800,
                              color: Colors.white,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 4),
                    Text(
                      (r['delivery_time'] ?? '25-30 mins').toString(),
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: Color(0xFF64748B),
                      ),
                    ),
                    if (offerLabel.isNotEmpty) ...[
                      const SizedBox(height: 6),
                      Row(
                        children: [
                          const Icon(Icons.verified_rounded, size: 15, color: Color(0xFF2563EB)),
                          const SizedBox(width: 6),
                          Text(
                            offerLabel,
                            style: const TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w800,
                              color: Color(0xFF1E40AF),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ScallopBottomClipper extends CustomClipper<Path> {
  @override
  Path getClip(Size size) {
    final path = Path()..lineTo(0, size.height - 10);
    const scallops = 14;
    final step = size.width / scallops;
    for (int i = 0; i < scallops; i++) {
      final x1 = i * step + step / 2;
      final x2 = (i + 1) * step;
      path.quadraticBezierTo(x1, size.height + 6, x2, size.height - 10);
    }
    path.lineTo(size.width, 0);
    path.close();
    return path;
  }

  @override
  bool shouldReclip(covariant CustomClipper<Path> oldClipper) => false;
}

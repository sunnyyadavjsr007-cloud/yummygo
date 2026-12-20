part of '../food_screens.dart';

/// Admin-configurable Restaurant Deals Screen ("GREAT OFFERS") powered by
/// GET /v2/home-layout?service=food_deals. Renders sections in the exact order
/// and Auto/Manual configuration chosen in Admin Panel -> Home Layouts.
class FoodDealsScreen extends StatefulWidget {
  const FoodDealsScreen({super.key});

  @override
  State<FoodDealsScreen> createState() => _FoodDealsScreenState();
}

class _FoodDealsScreenState extends State<FoodDealsScreen> {
  final ScrollController _scrollCtrl = ScrollController();
  List<Map<String, dynamic>> _sections = [];
  bool _loading = true;
  bool _showStickyBar = false;

  // Interactive filters for "ALL RESTAURANTS WITH OFFERS"
  String _selectedCuisine = 'All';
  String _priceBand = 'all'; // all | under200 | 200to400
  bool _rating4Plus = false;
  bool _pureVeg = false;
  String _sortBy = 'default'; // default | rating | fast

  @override
  void initState() {
    super.initState();
    _scrollCtrl.addListener(_onScroll);
    _load();
  }

  @override
  void dispose() {
    _scrollCtrl.removeListener(_onScroll);
    _scrollCtrl.dispose();
    super.dispose();
  }

  void _onScroll() {
    final sticky = _scrollCtrl.hasClients && _scrollCtrl.offset > 135;
    if (sticky != _showStickyBar && mounted) {
      setState(() => _showStickyBar = sticky);
    }
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final shell = context.read<AppShellProvider>();
      final q = <String, String>{
        'service': 'food_deals',
        'platform': 'app',
        ...shell.locationQuery,
      };
      final res = await ApiClient.get('/v2/home-layout', query: q);
      final raw = res['sections'] as List? ?? const [];
      if (mounted) {
        setState(() {
          _sections = raw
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

  void _openRestaurant(Map<String, dynamic> r) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => RestaurantMenuScreen(store: StoreModel.fromJson(r)),
      ),
    );
  }

  void _openOfferDetail(Map<String, dynamic> offer) {
    final id = (offer['id'] as num?)?.toInt();
    final source = (offer['source'] ?? 'promotion').toString();
    if (id == null || id <= 0) return;
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => FoodOfferDetailScreen(
          source: source,
          offerId: id,
          initialOffer: offer,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.dark,
      child: Scaffold(
      backgroundColor: Colors.white,
      body: Stack(
        children: [
          RefreshIndicator(
            onRefresh: _load,
            color: const Color(0xFF2563EB),
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _sections.isEmpty
                ? Center(
                    child: Text(
                      tr('No active deals right now.'),
                      style: const TextStyle(color: AppTheme.muted),
                    ),
                  )
                : ListView.builder(
                    controller: _scrollCtrl,
                    padding: EdgeInsets.only(
                      bottom: 112 + MediaQuery.paddingOf(context).bottom,
                    ),
                    itemCount: _sections.length,
                    itemBuilder: (_, i) => _buildSection(_sections[i]),
                  ),
          ),

          // Sticky top bar when scrolled past hero (matches Screenshot 2 & 3)
          if (_showStickyBar)
            Positioned(
              top: 0,
              left: 0,
              right: 0,
              child: Container(
                padding: EdgeInsets.fromLTRB(
                  8,
                  MediaQuery.of(context).padding.top + 6,
                  14,
                  10,
                ),
                decoration: BoxDecoration(
                  color: Colors.white,
                  boxShadow: [
                    BoxShadow(
                      color: Colors.black.withValues(alpha: 0.06),
                      blurRadius: 8,
                      offset: const Offset(0, 2),
                    ),
                  ],
                ),
                child: Row(
                  children: [
                    if (Navigator.of(context).canPop()) ...[
                      IconButton(
                        icon: const Icon(Icons.arrow_back_rounded, color: AppTheme.ink),
                        onPressed: () => Navigator.of(context).maybePop(),
                      ),
                      const SizedBox(width: 4),
                    ] else
                      const SizedBox(width: 10),
                    Text(
                      tr('Great offers'),
                      style: const TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                        color: AppTheme.ink,
                      ),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
      ),
    );
  }

  Widget _buildSection(Map<String, dynamic> sec) {
    final type = (sec['type'] ?? '').toString();
    final title = (sec['title'] ?? '').toString();
    final items = (sec['items'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final cfg = sec['config'] is Map
        ? Map<String, dynamic>.from(sec['config'] as Map)
        : <String, dynamic>{};

    switch (type) {
      case 'deals_hero':
        return _buildHero(items.isNotEmpty ? items.first : cfg, title);
      case 'deals_try_new':
        if (items.isEmpty) return const SizedBox.shrink();
        return _buildTryNewDeals(title, items, cfg['show_view_all'] != false);
      case 'deals_daily':
        if (items.isEmpty) return const SizedBox.shrink();
        return _buildDailyDeals(title, items);
      case 'deals_best_for_you':
        if (items.isEmpty) return const SizedBox.shrink();
        return _buildBestOffersGrid(title, items);
      case 'deals_offer_tags':
        if (items.isEmpty) return const SizedBox.shrink();
        return _buildHangingOfferTags(title, items);
      case 'deals_all_restaurants':
        final block = items.isNotEmpty ? items.first : <String, dynamic>{};
        return _buildAllRestaurantsWithOffers(title, block);
      default:
        return const SizedBox.shrink();
    }
  }

  Color _parseHex(String? raw, Color fallback) {
    if (raw == null || raw.isEmpty) return fallback;
    final clean = raw.replaceAll('#', '');
    if (clean.length == 6) {
      final v = int.tryParse('FF$clean', radix: 16);
      if (v != null) return Color(v);
    }
    return fallback;
  }

  Widget _buildHero(Map<String, dynamic> h, String fallbackTitle) {
    final topColor = _parseHex(h['bg_color']?.toString(), const Color(0xFFBFDBFE));
    final bottomColor = _parseHex(h['bg_color2']?.toString(), Colors.white);
    final accent = _parseHex(h['accent_color']?.toString(), const Color(0xFF2563EB));
    final bannerImg = ApiConfig.resolveMedia(h['banner_image']);
    final title = (h['title'] ?? fallbackTitle).toString().trim();
    final subtitle = (h['subtitle'] ?? '').toString().trim();

    return Container(
      width: double.infinity,
      padding: EdgeInsets.fromLTRB(
        16,
        MediaQuery.of(context).padding.top + 10,
        16,
        24,
      ),
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [topColor, topColor.withValues(alpha: 0.35), bottomColor],
        ),
        borderRadius: const BorderRadius.vertical(bottom: Radius.circular(28)),
      ),
      child: Column(
        children: [
          if (Navigator.of(context).canPop())
            Align(
              alignment: Alignment.centerLeft,
              child: GestureDetector(
                onTap: () => Navigator.of(context).maybePop(),
                child: Container(
                  width: 38,
                  height: 38,
                  decoration: BoxDecoration(
                    color: Colors.black.withValues(alpha: 0.45),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(
                    Icons.arrow_back_rounded,
                    color: Colors.white,
                    size: 20,
                  ),
                ),
              ),
            )
          else
            const SizedBox(height: 12),
          const SizedBox(height: 8),
          if (bannerImg != null)
            ClipRRect(
              borderRadius: BorderRadius.circular(18),
              child: CachedNetworkImage(
                imageUrl: bannerImg,
                height: 112,
                fit: BoxFit.contain,
              ),
            )
          else
            Column(
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Icon(
                      Icons.auto_awesome,
                      size: 16,
                      color: accent.withValues(alpha: 0.70),
                    ),
                    const SizedBox(width: 6),
                    Text(
                      title.toUpperCase().contains('GREAT') ? 'GREAT' : title.toUpperCase(),
                      style: TextStyle(
                        fontSize: 36,
                        fontWeight: FontWeight.w900,
                        letterSpacing: 1.0,
                        height: 0.95,
                        color: accent.withValues(alpha: 0.88),
                      ),
                    ),
                    const SizedBox(width: 22),
                  ],
                ),
                const SizedBox(height: 2),
                Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Transform.rotate(
                      angle: -0.14,
                      child: Container(
                        width: 46,
                        height: 46,
                        decoration: BoxDecoration(
                          gradient: LinearGradient(
                            begin: Alignment.topLeft,
                            end: Alignment.bottomRight,
                            colors: [
                              accent.withValues(alpha: 0.75),
                              accent,
                            ],
                          ),
                          borderRadius: BorderRadius.circular(15),
                          border: Border.all(
                            color: Colors.white.withValues(alpha: 0.7),
                            width: 2,
                          ),
                          boxShadow: [
                            BoxShadow(
                              color: accent.withValues(alpha: 0.32),
                              blurRadius: 10,
                              offset: const Offset(0, 4),
                            ),
                          ],
                        ),
                        alignment: Alignment.center,
                        child: const Text(
                          '%',
                          style: TextStyle(
                            fontSize: 25,
                            fontWeight: FontWeight.w900,
                            color: Colors.white,
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(width: 6),
                    Text(
                      'FFERS',
                      style: TextStyle(
                        fontSize: 40,
                        fontWeight: FontWeight.w900,
                        letterSpacing: 0.5,
                        height: 0.95,
                        color: accent,
                      ),
                    ),
                    const SizedBox(width: 4),
                    Icon(
                      Icons.auto_awesome,
                      size: 16,
                      color: accent.withValues(alpha: 0.75),
                    ),
                  ],
                ),
              ],
            ),
          if (subtitle.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(
              subtitle,
              textAlign: TextAlign.center,
              style: const TextStyle(
                fontSize: 12.5,
                fontWeight: FontWeight.w600,
                color: Color(0xFF475569),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _wingedHeading(String title) {
    if (title.trim().isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 20, 16, 14),
      child: Row(
        children: [
          Expanded(
            child: Container(
              height: 1,
              decoration: const BoxDecoration(
                gradient: LinearGradient(
                  colors: [Colors.transparent, Color(0xFFCBD5E1)],
                ),
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12),
            child: Text(
              title.toUpperCase(),
              style: const TextStyle(
                fontSize: 14.5,
                fontWeight: FontWeight.w900,
                fontStyle: FontStyle.italic,
                letterSpacing: 0.8,
                color: Color(0xFF1E293B),
              ),
            ),
          ),
          Expanded(
            child: Container(
              height: 1,
              decoration: const BoxDecoration(
                gradient: LinearGradient(
                  colors: [Color(0xFFCBD5E1), Colors.transparent],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildTryNewDeals(
    String title,
    List<Map<String, dynamic>> items,
    bool showViewAll,
  ) {
    return Column(
      children: [
        _wingedHeading(title.isEmpty ? 'TRY NEW DEALS' : title),
        SizedBox(
          height: 205,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            itemCount: items.length,
            separatorBuilder: (_, _) => const SizedBox(width: 12),
            itemBuilder: (_, i) => _dealThumbCard(items[i], width: 158, imgHeight: 136),
          ),
        ),
        if (showViewAll) ...[
          const SizedBox(height: 10),
          OutlinedButton(
            onPressed: () {
              _scrollCtrl.animateTo(
                _scrollCtrl.position.maxScrollExtent * 0.7,
                duration: const Duration(milliseconds: 450),
                curve: Curves.easeOut,
              );
            },
            style: OutlinedButton.styleFrom(
              foregroundColor: const Color(0xFF15803D),
              side: const BorderSide(color: Color(0xFFE2E8F0)),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(10),
              ),
              padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 8),
            ),
            child: Text(
              tr('View all >'),
              style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700),
            ),
          ),
        ],
      ],
    );
  }

  Widget _buildDailyDeals(String title, List<Map<String, dynamic>> items) {
    return Column(
      children: [
        _wingedHeading(title.isEmpty ? 'DAILY DEALS' : title),
        SizedBox(
          height: 244,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            itemCount: items.length,
            separatorBuilder: (_, _) => const SizedBox(width: 14),
            itemBuilder: (_, i) {
              final r = items[i];
              final img = ApiConfig.resolveMedia(r['image'] ?? r['cover_image']);
              final logo = ApiConfig.resolveMedia(r['logo']);
              final name = (r['name'] ?? '').toString();
              final headline = (r['offer_headline'] ?? r['offer_label'] ?? tr('Special Deal')).toString();

              return GestureDetector(
                onTap: () => _openRestaurant(r),
                child: Container(
                  width: 176,
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(20),
                    border: Border.all(color: const Color(0xFFE2E8F0)),
                    boxShadow: [
                      BoxShadow(
                        color: Colors.black.withValues(alpha: 0.05),
                        blurRadius: 12,
                        offset: const Offset(0, 4),
                      ),
                    ],
                  ),
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(20),
                    child: Column(
                      children: [
                        SizedBox(
                          height: 134,
                          width: double.infinity,
                          child: Stack(
                            clipBehavior: Clip.none,
                            children: [
                              Positioned.fill(
                                bottom: 18,
                                child: img != null
                                    ? CachedNetworkImage(
                                        imageUrl: img,
                                        fit: BoxFit.cover,
                                      )
                                    : Container(color: const Color(0xFFF1F5F9)),
                              ),
                              Positioned(
                                bottom: 0,
                                left: 0,
                                right: 0,
                                child: Center(
                                  child: Container(
                                    width: 44,
                                    height: 44,
                                    decoration: BoxDecoration(
                                      color: Colors.white,
                                      shape: BoxShape.circle,
                                      border: Border.all(
                                        color: const Color(0xFFE2E8F0),
                                        width: 1.5,
                                      ),
                                      boxShadow: [
                                        BoxShadow(
                                          color: Colors.black.withValues(alpha: 0.08),
                                          blurRadius: 6,
                                        ),
                                      ],
                                    ),
                                    child: ClipOval(
                                      child: logo != null
                                          ? CachedNetworkImage(
                                              imageUrl: logo,
                                              fit: BoxFit.cover,
                                            )
                                          : Center(
                                              child: Text(
                                                name.isNotEmpty ? name[0].toUpperCase() : 'R',
                                                style: const TextStyle(
                                                  fontWeight: FontWeight.w900,
                                                  color: AppTheme.foodCoral,
                                                ),
                                              ),
                                            ),
                                    ),
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                        Padding(
                          padding: const EdgeInsets.fromLTRB(10, 6, 10, 10),
                          child: Column(
                            children: [
                              Text(
                                name,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 12.5,
                                  fontWeight: FontWeight.w600,
                                  color: Color(0xFF475569),
                                ),
                              ),
                              const SizedBox(height: 4),
                              Text(
                                headline,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                textAlign: TextAlign.center,
                                style: const TextStyle(
                                  fontSize: 14.5,
                                  fontWeight: FontWeight.w900,
                                  color: AppTheme.ink,
                                ),
                              ),
                              const SizedBox(height: 8),
                              Row(
                                mainAxisAlignment: MainAxisAlignment.center,
                                children: [
                                  Text(
                                    tr('Order now'),
                                    style: const TextStyle(
                                      fontSize: 11.5,
                                      fontWeight: FontWeight.w700,
                                      color: AppTheme.ink,
                                    ),
                                  ),
                                  const SizedBox(width: 4),
                                  Container(
                                    width: 16,
                                    height: 16,
                                    decoration: const BoxDecoration(
                                      color: Color(0xFF1E293B),
                                      shape: BoxShape.circle,
                                    ),
                                    child: const Icon(
                                      Icons.arrow_forward_rounded,
                                      size: 11,
                                      color: Colors.white,
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              );
            },
          ),
        ),
      ],
    );
  }

  Widget _buildBestOffersGrid(String title, List<Map<String, dynamic>> items) {
    final int topCount = items.length <= 6
        ? items.length
        : (items.length <= 12 ? 6 : (items.length / 2).ceil());
    final topRow = items.sublist(0, topCount);
    final bottomRow = items.sublist(topCount);
    final hasSecondRow = bottomRow.isNotEmpty;

    return Column(
      children: [
        _wingedHeading(title.isEmpty ? 'BEST OFFERS FOR YOU' : title),
        SizedBox(
          height: hasSecondRow ? 336 : 164,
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
                      _dealThumbCard(topRow[i], width: 122, imgHeight: 102),
                    ],
                  ],
                ),
                if (hasSecondRow) ...[
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      for (int i = 0; i < bottomRow.length; i++) ...[
                        if (i > 0) const SizedBox(width: 12),
                        _dealThumbCard(bottomRow[i], width: 122, imgHeight: 102),
                      ],
                    ],
                  ),
                ],
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _dealThumbCard(
    Map<String, dynamic> r, {
    required double width,
    required double imgHeight,
  }) {
    final img = ApiConfig.resolveMedia(r['image'] ?? r['cover_image'] ?? r['logo']);
    final offerLabel = (r['offer_label'] ?? '').toString().trim();
    final rating = double.tryParse('${r['rating'] ?? ''}');
    final hasRating = rating != null && rating > 0;
    final name = (r['name'] ?? '').toString();
    final eta = (r['delivery_time'] ?? '25-30 mins').toString();

    return GestureDetector(
      onTap: () => _openRestaurant(r),
      child: SizedBox(
        width: width,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SizedBox(
              width: width,
              height: imgHeight,
              child: Stack(
                clipBehavior: Clip.none,
                children: [
                  Positioned.fill(
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(16),
                      child: img != null
                          ? CachedNetworkImage(imageUrl: img, fit: BoxFit.cover)
                          : Container(
                              color: const Color(0xFFF1F5F9),
                              child: const Icon(Icons.restaurant, color: AppTheme.muted),
                            ),
                    ),
                  ),
                  if (offerLabel.isNotEmpty)
                    Positioned(
                      top: 8,
                      left: 0,
                      right: 8,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
                        decoration: BoxDecoration(
                          color: Colors.black.withValues(alpha: 0.72),
                          borderRadius: const BorderRadius.horizontal(
                            right: Radius.circular(6),
                          ),
                        ),
                        child: Text(
                          offerLabel,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 10,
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
                      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                      decoration: BoxDecoration(
                        color: const Color(0xFF15803D),
                        borderRadius: BorderRadius.circular(99),
                        border: Border.all(color: Colors.white, width: 1.5),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(Icons.star_rounded, size: 11, color: Colors.white),
                          const SizedBox(width: 2),
                          Text(
                            hasRating ? rating.toStringAsFixed(1) : tr('New'),
                            style: const TextStyle(
                              fontSize: 10.5,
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
            const SizedBox(height: 11),
            Text(
              name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontSize: 13.5,
                fontWeight: FontWeight.w800,
                color: AppTheme.ink,
              ),
            ),
            const SizedBox(height: 2),
            Row(
              children: [
                const Icon(Icons.bolt_rounded, size: 13, color: Color(0xFF15803D)),
                const SizedBox(width: 2),
                Expanded(
                  child: Text(
                    eta,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w600,
                      color: Color(0xFF475569),
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildHangingOfferTags(String title, List<Map<String, dynamic>> offers) {
    const palettes = {
      'blue': (Color(0xFFDBEAFE), Color(0xFF1D4ED8)),
      'blush': (Color(0xFFFCE7F3), Color(0xFFB91C1C)),
      'pink': (Color(0xFFFBCFE8), Color(0xFF9D174D)),
      'peach': (Color(0xFFFED7AA), Color(0xFF7C2D12)),
      'purple': (Color(0xFFEDE9FE), Color(0xFF5B21B6)),
    };

    return Column(
      children: [
        _wingedHeading(title.isEmpty ? 'MORE OFFERS' : title),
        SizedBox(
          height: 144,
          child: Stack(
            children: [
              // Horizontal clothesline wire at top
              Positioned(
                top: 4,
                left: 0,
                right: 0,
                child: Container(
                  height: 1,
                  color: const Color(0xFFE2E8F0),
                ),
              ),
              ListView.separated(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
                itemCount: offers.length,
                separatorBuilder: (_, _) => const SizedBox(width: 14),
                itemBuilder: (_, i) {
                  final o = offers[i];
                  final pal = palettes[(o['theme'] ?? 'blue').toString()] ??
                      palettes['blue']!;
                  final bg = _parseHex(o['bg_color']?.toString(), pal.$1);
                  final fg = _parseHex(o['text_color']?.toString(), pal.$2);
                  final kicker = (o['kicker'] ?? 'offer').toString();
                  final headline = (o['headline'] ?? o['title'] ?? '').toString();

                  return _AnimatedHangingOfferTag(
                    index: i,
                    bgColor: bg,
                    textColor: fg,
                    kicker: kicker,
                    headline: headline,
                    onTap: () => _openOfferDetail(o),
                  );
                },
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildAllRestaurantsWithOffers(
    String title,
    Map<String, dynamic> block,
  ) {
    final cuisines = (block['cuisines'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final allRests = (block['restaurants'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();

    var filtered = allRests.where((r) {
      if (_selectedCuisine != 'All') {
        final names = (r['cuisine_names'] as List? ?? const [])
            .map((e) => e.toString().toLowerCase())
            .toList();
        final text = (r['cuisines'] ?? '').toString().toLowerCase();
        final needle = _selectedCuisine.toLowerCase();
        if (!names.any((n) => n.contains(needle)) && !text.contains(needle)) {
          return false;
        }
      }
      final minP = (r['min_price'] as num?)?.toDouble();
      if (_priceBand == 'under200' && (minP == null || minP >= 200)) return false;
      if (_priceBand == '200to400' && (minP == null || minP < 200 || minP > 400)) {
        return false;
      }
      final rating = (r['rating'] as num?)?.toDouble() ?? 0;
      if (_rating4Plus && rating < 4.0) return false;
      if (_pureVeg && r['is_pure_veg'] != true) return false;
      return true;
    }).toList();

    if (_sortBy == 'rating') {
      filtered.sort(
        (a, b) => ((b['rating'] as num?)?.toDouble() ?? 0)
            .compareTo((a['rating'] as num?)?.toDouble() ?? 0),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _wingedHeading(title.isEmpty ? 'ALL RESTAURANTS WITH OFFERS' : title),

        // Cuisine strip (All + configured cuisines)
        SizedBox(
          height: 86,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            children: [
              _cuisineChip('All', null, isAll: true),
              ...cuisines.map(
                (c) => _cuisineChip(
                  (c['name'] ?? '').toString(),
                  ApiConfig.resolveMedia(c['image']),
                ),
              ),
            ],
          ),
        ),

        // Filter pills row
        SizedBox(
          height: 44,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
            children: [
              _filterPill(
                _sortBy == 'rating' ? tr('Top Rated') : tr('Sort'),
                _sortBy != 'default',
                () => setState(
                  () => _sortBy = _sortBy == 'rating' ? 'default' : 'rating',
                ),
                icon: Icons.tune_rounded,
              ),
              _filterPill(
                tr('Under {0}200', [AppCurrency.symbol]),
                _priceBand == 'under200',
                () => setState(
                  () => _priceBand = _priceBand == 'under200' ? 'all' : 'under200',
                ),
              ),
              _filterPill(
                '${AppCurrency.symbol}200 - ${AppCurrency.symbol}400',
                _priceBand == '200to400',
                () => setState(
                  () => _priceBand = _priceBand == '200to400' ? 'all' : '200to400',
                ),
              ),
              _filterPill(
                tr('Rating 4.0+'),
                _rating4Plus,
                () => setState(() => _rating4Plus = !_rating4Plus),
              ),
              _filterPill(
                tr('Pure Veg'),
                _pureVeg,
                () => setState(() => _pureVeg = !_pureVeg),
              ),
            ],
          ),
        ),
        const SizedBox(height: 10),

        if (filtered.isEmpty)
          Padding(
            padding: const EdgeInsets.all(24),
            child: Center(
              child: Text(
                tr('No restaurants match the selected filters.'),
                style: const TextStyle(color: AppTheme.muted),
              ),
            ),
          )
        else
          ...filtered.map(_fullOfferRestaurantCard),
      ],
    );
  }

  Widget _cuisineChip(String name, String? imgUrl, {bool isAll = false}) {
    final active = _selectedCuisine == name;
    return GestureDetector(
      onTap: () => setState(() => _selectedCuisine = name),
      child: Container(
        width: 72,
        margin: const EdgeInsets.only(right: 8),
        decoration: BoxDecoration(
          border: Border(
            bottom: BorderSide(
              color: active ? const Color(0xFF15803D) : Colors.transparent,
              width: 2.5,
            ),
          ),
        ),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            SizedBox(
              width: 52,
              height: 52,
              child: isAll
                  ? Image.asset(
                      'assets/images/food_all_category.png',
                      fit: BoxFit.contain,
                    )
                  : imgUrl != null
                  ? ClipOval(
                      child: CachedNetworkImage(
                        imageUrl: imgUrl,
                        fit: BoxFit.cover,
                      ),
                    )
                  : const CircleAvatar(
                      backgroundColor: Color(0xFFF1F5F9),
                      child: Icon(Icons.restaurant, size: 22, color: AppTheme.muted),
                    ),
            ),
            const SizedBox(height: 4),
            Text(
              name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                fontSize: 11.5,
                fontWeight: active ? FontWeight.w800 : FontWeight.w600,
                color: active ? AppTheme.ink : const Color(0xFF475569),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _filterPill(
    String label,
    bool active,
    VoidCallback onTap, {
    IconData? icon,
  }) {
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
                Icon(
                  icon,
                  size: 14,
                  color: active ? Colors.white : AppTheme.ink,
                ),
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

  Widget _fullOfferRestaurantCard(Map<String, dynamic> r) {
    final img = ApiConfig.resolveMedia(r['image'] ?? r['cover_image'] ?? r['logo']);
    final dish = r['featured_dish'] is Map
        ? Map<String, dynamic>.from(r['featured_dish'] as Map)
        : null;
    final tagImg = ApiConfig.resolveMedia(
      r['tag_image'] ?? (r['tag'] is Map ? (r['tag'] as Map)['image'] : null),
    );
    final name = (r['name'] ?? '').toString();
    final rating = double.tryParse('${r['rating'] ?? ''}');
    final hasRating = rating != null && rating > 0;
    final eta = (r['delivery_time'] ?? '25-30 mins').toString();
    final km = double.tryParse('${r['distance_km'] ?? ''}');
    final offerLabel = (r['offer_label'] ?? '').toString().trim();

    return GestureDetector(
      onTap: () => _openRestaurant(r),
      child: Container(
        margin: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: const Color(0xFFE2E8F0)),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withValues(alpha: 0.05),
              blurRadius: 12,
              offset: const Offset(0, 4),
            ),
          ],
        ),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              SizedBox(
                height: 192,
                width: double.infinity,
                child: Stack(
                  children: [
                    Positioned.fill(
                      child: img != null
                          ? CachedNetworkImage(imageUrl: img, fit: BoxFit.cover)
                          : Container(color: const Color(0xFFF1F5F9)),
                    ),
                    if (dish != null && (dish['name'] ?? '').toString().isNotEmpty)
                      Positioned(
                        top: 12,
                        left: 12,
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 8,
                            vertical: 4,
                          ),
                          decoration: BoxDecoration(
                            color: Colors.black.withValues(alpha: 0.72),
                            borderRadius: BorderRadius.circular(8),
                          ),
                          child: Text(
                            '${dish['name']} · ${AppTheme.formatMoney((dish['price'] as num?)?.toDouble() ?? 0)}',
                            style: const TextStyle(
                              fontSize: 11,
                              fontWeight: FontWeight.w700,
                              color: Colors.white,
                            ),
                          ),
                        ),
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
                padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            name,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontSize: 17,
                              fontWeight: FontWeight.w900,
                              color: AppTheme.ink,
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 8,
                            vertical: 3,
                          ),
                          decoration: BoxDecoration(
                            color: const Color(0xFF15803D),
                            borderRadius: BorderRadius.circular(8),
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              const Icon(
                                Icons.star_rounded,
                                size: 12,
                                color: Colors.white,
                              ),
                              const SizedBox(width: 2),
                              Text(
                                hasRating ? rating.toStringAsFixed(1) : tr('New'),
                                style: const TextStyle(
                                  fontSize: 11.5,
                                  fontWeight: FontWeight.w800,
                                  color: Colors.white,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 4),
                    Text(
                      [
                        eta,
                        if (km != null) tr('{0} km', [km.toStringAsFixed(1)]),
                      ].join('  ·  '),
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: Color(0xFF64748B),
                      ),
                    ),
                    if (offerLabel.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Row(
                        children: [
                          const Icon(
                            Icons.verified_rounded,
                            size: 16,
                            color: Color(0xFF2563EB),
                          ),
                          const SizedBox(width: 6),
                          Expanded(
                            child: Text(
                              offerLabel,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontSize: 12.5,
                                fontWeight: FontWeight.w800,
                                color: Color(0xFF1E40AF),
                              ),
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

class _AnimatedHangingOfferTag extends StatefulWidget {
  const _AnimatedHangingOfferTag({
    required this.index,
    required this.bgColor,
    required this.textColor,
    required this.kicker,
    required this.headline,
    required this.onTap,
  });

  final int index;
  final Color bgColor;
  final Color textColor;
  final String kicker;
  final String headline;
  final VoidCallback onTap;

  @override
  State<_AnimatedHangingOfferTag> createState() =>
      _AnimatedHangingOfferTagState();
}

class _AnimatedHangingOfferTagState extends State<_AnimatedHangingOfferTag>
    with SingleTickerProviderStateMixin {
  late final AnimationController _ctrl;

  @override
  void initState() {
    super.initState();
    _ctrl = AnimationController(
      vsync: this,
      duration: Duration(milliseconds: 2800 + (widget.index % 3) * 320),
    )..repeat();
  }

  @override
  void dispose() {
    _ctrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final phase = widget.index * 0.85;
    return AnimatedBuilder(
      animation: _ctrl,
      builder: (_, child) {
        final angle = math.sin(_ctrl.value * 2 * math.pi + phase) * 0.068;
        return Transform.rotate(
          alignment: Alignment.topCenter,
          angle: angle,
          child: child,
        );
      },
      child: GestureDetector(
        onTap: widget.onTap,
        child: SizedBox(
          width: 102,
          height: 124,
          child: Stack(
            alignment: Alignment.topCenter,
            clipBehavior: Clip.none,
            children: [
              // Tag body positioned below string
              Positioned(
                top: 13,
                child: CustomPaint(
                  painter: _StitchedTagPainter(
                    bgColor: widget.bgColor,
                    stitchColor: widget.textColor.withValues(alpha: 0.35),
                    shadowColor: widget.textColor.withValues(alpha: 0.18),
                  ),
                  child: SizedBox(
                    width: 100,
                    height: 108,
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(9, 26, 9, 10),
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Text(
                            widget.kicker,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              fontSize: 10.5,
                              fontWeight: FontWeight.w700,
                              color: widget.textColor.withValues(alpha: 0.88),
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            widget.headline,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              fontSize: 16.5,
                              fontWeight: FontWeight.w900,
                              height: 1.05,
                              color: widget.textColor,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
              // Blue hanging thread from top wire into eyelet hole
              Positioned(
                top: 0,
                child: Container(
                  width: 1.8,
                  height: 24,
                  decoration: BoxDecoration(
                    color: const Color(0xFF3B82F6),
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _StitchedTagPainter extends CustomPainter {
  const _StitchedTagPainter({
    required this.bgColor,
    required this.stitchColor,
    required this.shadowColor,
  });

  final Color bgColor;
  final Color stitchColor;
  final Color shadowColor;

  Path _tagPath(Size s, double inset) {
    final l = inset;
    final t = inset;
    final r = s.width - inset;
    final b = s.height - inset;
    final cx = s.width / 2;
    const peak = 18.0;
    const rad = 11.0;

    return Path()
      ..moveTo(cx, t)
      ..lineTo(r - rad, t + peak)
      ..quadraticBezierTo(r, t + peak + 3, r, t + peak + rad)
      ..lineTo(r, b - rad)
      ..quadraticBezierTo(r, b, r - rad, b)
      ..lineTo(l + rad, b)
      ..quadraticBezierTo(l, b, l, b - rad)
      ..lineTo(l, t + peak + rad)
      ..quadraticBezierTo(l, t + peak + 3, l + rad, t + peak)
      ..close();
  }

  @override
  void paint(Canvas canvas, Size size) {
    final outer = _tagPath(size, 0);

    // Soft drop shadow
    canvas.drawShadow(outer, shadowColor, 8, false);

    // 3D beveled gradient fill
    final lightTop = Color.lerp(bgColor, Colors.white, 0.35)!;
    final darkBottom = Color.lerp(bgColor, Colors.black, 0.06)!;
    final fillPaint = Paint()
      ..shader = LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [lightTop, bgColor, darkBottom],
      ).createShader(Rect.fromLTWH(0, 0, size.width, size.height));
    canvas.drawPath(outer, fillPaint);

    // Subtle outer bevel highlight
    final borderPaint = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.2
      ..color = Colors.white.withValues(alpha: 0.7);
    canvas.drawPath(outer, borderPaint);

    // Inner stitched dashed pentagon border
    final inner = _tagPath(size, 4.5);
    final dashPaint = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.1
      ..color = stitchColor;
    for (final metric in inner.computeMetrics()) {
      double dist = 0;
      const dashLen = 3.2;
      const gapLen = 2.6;
      while (dist < metric.length) {
        final end = math.min(dist + dashLen, metric.length);
        canvas.drawPath(metric.extractPath(dist, end), dashPaint);
        dist += dashLen + gapLen;
      }
    }

    // Eyelet punch hole at top center
    final holeCenter = Offset(size.width / 2, 12.5);
    canvas.drawCircle(
      holeCenter,
      4.2,
      Paint()..color = Colors.white,
    );
    canvas.drawCircle(
      holeCenter,
      4.2,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.2
        ..color = stitchColor,
    );
  }

  @override
  bool shouldRepaint(covariant _StitchedTagPainter oldDelegate) =>
      oldDelegate.bgColor != bgColor || oldDelegate.stitchColor != stitchColor;
}

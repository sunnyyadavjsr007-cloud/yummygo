part of '../food_screens.dart';

/// Sample-matched Restaurant Detail & Menu Screen with slidable hero, pinned search +
/// Veg/Non-Veg toggles, real free-delivery ribbon (hidden if none), 2-column dish grid,
/// floating black MENU button, and green bottom cart bar.
class RestaurantMenuScreen extends StatefulWidget {
  const RestaurantMenuScreen({super.key, required this.store});

  final StoreModel store;

  @override
  State<RestaurantMenuScreen> createState() => _RestaurantMenuScreenState();
}

class _RestaurantMenuScreenState extends State<RestaurantMenuScreen> {
  final ScrollController _scrollCtrl = ScrollController();
  final TextEditingController _searchCtrl = TextEditingController();
  final Map<String, GlobalKey> _sectionKeys = {};

  List<ProductItem> _items = [];
  final Map<int, String> _category = {};
  final Set<String> _collapsedSections = {};

  /// null = All, 'veg' = Veg only, 'non_veg' = Non-Veg only
  String? _dietFilter;
  bool _rating4Plus = false;
  bool _popularOnly = false;
  String _query = '';
  bool _loading = true;
  bool _isCollapsed = false;
  String? _error;

  // Enriched restaurant metadata fetched from live API
  String? _bannerImage;
  String? _tagImage;
  double? _rating;
  String? _deliveryTime;
  String? _locality;
  double? _freeDeliveryThreshold;

  @override
  void initState() {
    super.initState();
    _bannerImage = widget.store.image;
    _tagImage = widget.store.tagImage;
    _rating = widget.store.rating > 0 ? widget.store.rating : null;
    _deliveryTime = widget.store.deliveryTime;
    _locality = _extractLocality(widget.store.city, widget.store.address);
    _freeDeliveryThreshold = widget.store.freeDeliveryThreshold;
    _scrollCtrl.addListener(_onScroll);
    _load();
  }

  @override
  void dispose() {
    _scrollCtrl.removeListener(_onScroll);
    _scrollCtrl.dispose();
    _searchCtrl.dispose();
    super.dispose();
  }

  void _onScroll() {
    final collapsed = _scrollCtrl.hasClients && _scrollCtrl.offset > 130;
    if (collapsed != _isCollapsed && mounted) {
      setState(() => _isCollapsed = collapsed);
    }
  }

  String? _extractLocality(String? city, String? address) {
    final c = (city ?? '').trim();
    if (c.isNotEmpty) return c;
    final a = (address ?? '').trim();
    if (a.isEmpty) return null;
    final parts = a
        .split(',')
        .map((e) => e.trim())
        .where((e) => e.isNotEmpty)
        .toList();
    if (parts.isEmpty) return null;
    return parts.first.length > 22
        ? '${parts.first.substring(0, 20)}…'
        : parts.first;
  }

  double? _parsePositiveDouble(dynamic value) {
    if (value == null) return null;
    final parsed = value is num
        ? value.toDouble()
        : double.tryParse(value.toString());
    if (parsed == null || parsed <= 0) return null;
    return parsed;
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final shell = context.read<AppShellProvider>();
      final locQuery = shell.locationQuery;
      final res = await ApiClient.get(
        '/restaurants/${widget.store.id}/menu',
        query: locQuery.isEmpty ? null : locQuery,
      );
      final data = res['data'];
      final restMap = data is Map && data['restaurant'] is Map
          ? Map<String, dynamic>.from(data['restaurant'] as Map)
          : null;

      final List raw = data is Map
          ? (data['menu_items'] ?? data['items'] ?? const []) as List
          : (data is List
                ? data
                : (res['menu_items'] ?? res['items'] ?? const []) as List);
      final items = <ProductItem>[];
      final cats = <int, String>{};
      for (final e in raw.whereType<Map>()) {
        final m = Map<String, dynamic>.from(e);
        final item = ProductItem.fromJson(m);
        items.add(item);
        final c = '${m['category_name'] ?? ''}'.trim();
        if (c.isNotEmpty) cats[item.id] = c;
      }

      double? freeThreshold = _parsePositiveDouble(
        restMap?['free_delivery_threshold'] ??
            (data is Map ? data['free_delivery_threshold'] : null) ??
            widget.store.freeDeliveryThreshold,
      );
      String? banner = ApiConfig.resolveMedia(
        restMap?['banner_image'] ??
            restMap?['logo_image'] ??
            widget.store.image,
      );
      String? tagImage = ApiConfig.resolveMedia(
        restMap?['tag_image'] ??
            (restMap?['tag'] is Map ? (restMap?['tag'] as Map)['image'] : null) ??
            widget.store.tagImage,
      );
      double? rating = _parsePositiveDouble(restMap?['rating']) ?? _rating;
      String? deliveryTime = (restMap?['delivery_time'] ?? '')
          .toString()
          .trim();
      if (deliveryTime.isEmpty) deliveryTime = _deliveryTime;
      String? locality =
          _extractLocality(
            restMap?['city']?.toString(),
            restMap?['address']?.toString(),
          ) ??
          _locality;

      // If /menu did not include full restaurant details, free_delivery_threshold, or tag_image,
      // fetch GET /restaurants/{id} so real metadata loads.
      if (restMap == null ||
          !restMap.containsKey('free_delivery_threshold') ||
          !restMap.containsKey('tag_image')) {
        try {
          final detailRes = await ApiClient.get(
            '/restaurants/${widget.store.id}',
            query: locQuery.isEmpty ? null : locQuery,
          );
          final detailData = detailRes['data'];
          if (detailData is Map) {
            final d = Map<String, dynamic>.from(detailData);
            freeThreshold = _parsePositiveDouble(
              d['free_delivery_threshold'] ??
                  d['free_delivery_above'] ??
                  freeThreshold,
            );
            banner ??= ApiConfig.resolveMedia(
              d['banner_image'] ?? d['logo_image'],
            );
            tagImage = ApiConfig.resolveMedia(
              d['tag_image'] ??
                  (d['tag'] is Map ? (d['tag'] as Map)['image'] : null),
            ) ?? tagImage;
            rating ??= _parsePositiveDouble(d['rating']);
            if ((deliveryTime ?? '').isEmpty) {
              deliveryTime = (d['delivery_time'] ?? '').toString().trim();
            }
            locality ??= _extractLocality(
              d['city']?.toString(),
              d['address']?.toString(),
            );
          }
        } catch (_) {}
      }

      if (mounted) {
        setState(() {
          _items = items;
          _category
            ..clear()
            ..addAll(cats);
          _bannerImage = banner;
          _tagImage = tagImage;
          _rating = rating;
          _deliveryTime = deliveryTime;
          _locality = locality;
          _freeDeliveryThreshold = freeThreshold;
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) {
        setState(
          () => _error =
              tr('Could not load the menu. Check your connection and try again.'),
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  List<ProductItem> _filteredItems() {
    final q = _query.trim().toLowerCase();
    return _items.where((i) {
      if (_dietFilter == 'veg' && !i.isVeg) return false;
      if (_dietFilter == 'non_veg' && i.isVeg) return false;
      if (_rating4Plus && (i.rating ?? 0) < 4.0) return false;
      if (_popularOnly && !i.isBestseller && !i.isRecommended) return false;
      if (q.isNotEmpty) {
        final inName = i.name.toLowerCase().contains(q);
        final inCat = (_category[i.id] ?? '').toLowerCase().contains(q);
        if (!inName && !inCat) return false;
      }
      return true;
    }).toList();
  }

  List<MapEntry<String, List<ProductItem>>> _groupedSections(
    List<ProductItem> visible,
  ) {
    final map = <String, List<ProductItem>>{};
    for (final item in visible) {
      final cat = _category[item.id] ?? tr('Recommended');
      map.putIfAbsent(cat, () => []).add(item);
    }
    return map.entries.toList();
  }

  void _openMenuSheet(List<MapEntry<String, List<ProductItem>>> sections) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(18, 14, 18, 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 38,
                  height: 4,
                  decoration: BoxDecoration(
                    color: const Color(0xFFE2E8F0),
                    borderRadius: BorderRadius.circular(99),
                  ),
                ),
              ),
              const SizedBox(height: 14),
              Text(
                tr('Menu Categories'),
                style: TextStyle(
                  fontSize: 17,
                  fontWeight: FontWeight.w800,
                  color: Color(0xFF0F172A),
                ),
              ),
              const SizedBox(height: 10),
              Flexible(
                child: ListView.separated(
                  shrinkWrap: true,
                  itemCount: sections.length,
                  separatorBuilder: (_, _) =>
                      const Divider(height: 1, color: Color(0xFFF1F5F9)),
                  itemBuilder: (_, idx) {
                    final entry = sections[idx];
                    return ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(
                        entry.key,
                        style: const TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 14,
                          color: Color(0xFF0F172A),
                        ),
                      ),
                      trailing: Text(
                        '${entry.value.length}',
                        style: const TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 13,
                          color: Color(0xFF64748B),
                        ),
                      ),
                      onTap: () {
                        Navigator.of(ctx).pop();
                        setState(() => _collapsedSections.remove(entry.key));
                        final key = _sectionKeys[entry.key];
                        if (key?.currentContext != null) {
                          Scrollable.ensureVisible(
                            key!.currentContext!,
                            duration: const Duration(milliseconds: 350),
                            curve: Curves.easeOutCubic,
                            alignment: 0.12,
                          );
                        }
                      },
                    );
                  },
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    final visible = _filteredItems();
    final sections = _groupedSections(visible);
    final firstSectionLabel = sections.isNotEmpty
        ? '${sections.first.key} (${sections.first.value.length})'
        : '';
    final topPad = MediaQuery.paddingOf(context).top;
    final hasCart = cart.itemCount > 0;

    return Scaffold(
      backgroundColor: Colors.white,
      body: Stack(
        children: [
          CustomScrollView(
            controller: _scrollCtrl,
            slivers: [
              // 1. Slidable Hero Cover Image + Overlapping Rounded Restaurant Info Header
              SliverToBoxAdapter(
                child: _buildSlidableHeroHeader(context, topPad),
              ),

              // 2. Sticky Pinned Header: Search Bar + Veg/Non-Veg Toggles + Filter Pills
              SliverPersistentHeader(
                pinned: true,
                delegate: _RestaurantStickyFilterDelegate(
                  topInset: topPad,
                  isCollapsed: _isCollapsed,
                  restaurantName: widget.store.name,
                  searchController: _searchCtrl,
                  onSearchChanged: (v) => setState(() => _query = v),
                  onBack: () => Navigator.of(context).maybePop(),
                  dietFilter: _dietFilter,
                  onToggleVeg: () => setState(
                    () => _dietFilter = _dietFilter == 'veg' ? null : 'veg',
                  ),
                  onToggleNonVeg: () => setState(
                    () => _dietFilter = _dietFilter == 'non_veg'
                        ? null
                        : 'non_veg',
                  ),
                  rating4Plus: _rating4Plus,
                  onToggleRating: () =>
                      setState(() => _rating4Plus = !_rating4Plus),
                  popularOnly: _popularOnly,
                  onTogglePopular: () =>
                      setState(() => _popularOnly = !_popularOnly),
                  activeSectionLabel: _isCollapsed ? firstSectionLabel : '',
                ),
              ),

              // 3. Real Free Delivery Banner (shown ONLY if real threshold > 0)
              if (_freeDeliveryThreshold != null && _freeDeliveryThreshold! > 0)
                SliverToBoxAdapter(
                  child: _FreeDeliveryRibbonBanner(
                    threshold: _freeDeliveryThreshold!,
                  ),
                ),

              // 4. Menu Body: Loading / Error / Empty / 2-Column Collapsible Sections
              if (_loading)
                const SliverFillRemaining(
                  hasScrollBody: false,
                  child: Center(
                    child: CircularProgressIndicator(color: Color(0xFFE0008C)),
                  ),
                )
              else if (_error != null)
                SliverFillRemaining(
                  hasScrollBody: false,
                  child: Padding(
                    padding: const EdgeInsets.all(32),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Text(
                          _error!,
                          textAlign: TextAlign.center,
                          style: const TextStyle(color: AppTheme.muted),
                        ),
                        const SizedBox(height: 12),
                        OutlinedButton(
                          onPressed: _load,
                          child: Text(tr('Retry')),
                        ),
                      ],
                    ),
                  ),
                )
              else if (_items.isEmpty)
                SliverFillRemaining(
                  hasScrollBody: false,
                  child: Padding(
                    padding: EdgeInsets.all(32),
                    child: Center(
                      child: Text(
                        tr('This restaurant hasn\'t added its menu yet.\nPlease check back soon.'),
                        textAlign: TextAlign.center,
                        style: TextStyle(color: AppTheme.muted, height: 1.4),
                      ),
                    ),
                  ),
                )
              else if (visible.isEmpty)
                SliverFillRemaining(
                  hasScrollBody: false,
                  child: Padding(
                    padding: const EdgeInsets.all(32),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Text(
                          tr('No dishes match your active filters.'),
                          style: TextStyle(
                            color: AppTheme.muted,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        const SizedBox(height: 10),
                        TextButton(
                          onPressed: () {
                            _searchCtrl.clear();
                            setState(() {
                              _dietFilter = null;
                              _rating4Plus = false;
                              _popularOnly = false;
                              _query = '';
                            });
                          },
                          child: Text(
                            tr('Clear filters'),
                            style: TextStyle(
                              color: Color(0xFFE0008C),
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                )
              else
                for (final entry in sections) ...[
                  SliverToBoxAdapter(
                    child: Builder(
                      builder: (_) {
                        final secKey = _sectionKeys.putIfAbsent(
                          entry.key,
                          () => GlobalKey(),
                        );
                        final isSectionCollapsed = _collapsedSections.contains(
                          entry.key,
                        );
                        return InkWell(
                          key: secKey,
                          onTap: () => setState(() {
                            if (isSectionCollapsed) {
                              _collapsedSections.remove(entry.key);
                            } else {
                              _collapsedSections.add(entry.key);
                            }
                          }),
                          child: Padding(
                            padding: const EdgeInsets.fromLTRB(14, 10, 12, 8),
                            child: Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    '${entry.key} (${entry.value.length})',
                                    style: const TextStyle(
                                      fontSize: 14.5,
                                      fontWeight: FontWeight.w800,
                                      color: Color(0xFF0F172A),
                                      letterSpacing: -0.25,
                                    ),
                                  ),
                                ),
                                Icon(
                                  isSectionCollapsed
                                      ? Icons.keyboard_arrow_down_rounded
                                      : Icons.keyboard_arrow_up_rounded,
                                  color: const Color(0xFF475569),
                                  size: 20,
                                ),
                              ],
                            ),
                          ),
                        );
                      },
                    ),
                  ),
                  if (!_collapsedSections.contains(entry.key))
                    SliverPadding(
                      padding: const EdgeInsets.fromLTRB(14, 0, 14, 6),
                      sliver: SliverList(
                        delegate: SliverChildBuilderDelegate((_, rowIdx) {
                          final leftIdx = rowIdx * 2;
                          final rightIdx = leftIdx + 1;
                          final leftItem = entry.value[leftIdx];
                          final rightItem = rightIdx < entry.value.length
                              ? entry.value[rightIdx]
                              : null;
                          return Padding(
                            padding: const EdgeInsets.only(bottom: 14),
                            child: Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Expanded(
                                  child: _RestaurantGridDishCard(
                                    item: leftItem,
                                    qty: cart.quantityOf(leftItem.id),
                                    onTap: () =>
                                        showToingDishSheet(context, leftItem),
                                    onSetQty: (q) => cart.setQuantity(
                                      leftItem,
                                      q,
                                      serviceType: 'food',
                                    ),
                                  ),
                                ),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: rightItem != null
                                      ? _RestaurantGridDishCard(
                                          item: rightItem,
                                          qty: cart.quantityOf(rightItem.id),
                                          onTap: () => showToingDishSheet(
                                            context,
                                            rightItem,
                                          ),
                                          onSetQty: (q) => cart.setQuantity(
                                            rightItem,
                                            q,
                                            serviceType: 'food',
                                          ),
                                        )
                                      : const SizedBox.shrink(),
                                ),
                              ],
                            ),
                          );
                        }, childCount: (entry.value.length + 1) ~/ 2),
                      ),
                    ),
                ],

              SliverToBoxAdapter(child: SizedBox(height: hasCart ? 116 : 82)),
            ],
          ),

          // 5. Floating Black Circular MENU Button (bottom-right)
          if (sections.isNotEmpty)
            Positioned(
              right: 14,
              bottom:
                  (hasCart ? 74 : 18) + MediaQuery.paddingOf(context).bottom,
              child: GestureDetector(
                onTap: () => _openMenuSheet(sections),
                child: Container(
                  width: 50,
                  height: 50,
                  decoration: BoxDecoration(
                    color: const Color(0xFF0F172A),
                    shape: BoxShape.circle,
                    boxShadow: [
                      BoxShadow(
                        color: Colors.black.withValues(alpha: 0.24),
                        blurRadius: 10,
                        offset: const Offset(0, 4),
                      ),
                    ],
                  ),
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Icon(
                        Icons.menu_book_rounded,
                        color: Colors.white,
                        size: 17,
                      ),
                      SizedBox(height: 1),
                      Text(
                        tr('MENU'),
                        style: TextStyle(
                          color: Colors.white,
                          fontSize: 8.5,
                          fontWeight: FontWeight.w800,
                          letterSpacing: 0.5,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),

          // 6. Floating Green Bottom Cart Bar (matching sample screenshots)
          if (hasCart)
            Positioned(
              left: 14,
              right: 14,
              bottom: 12 + MediaQuery.paddingOf(context).bottom,
              child: GestureDetector(
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const CartCheckoutScreen()),
                ),
                child: Container(
                  height: 54,
                  padding: const EdgeInsets.symmetric(horizontal: 18),
                  decoration: BoxDecoration(
                    color: const Color(0xFF0A872E),
                    borderRadius: BorderRadius.circular(28),
                    boxShadow: [
                      BoxShadow(
                        color: const Color(0xFF0A872E).withValues(alpha: 0.32),
                        blurRadius: 16,
                        offset: const Offset(0, 6),
                      ),
                    ],
                  ),
                  child: Row(
                    children: [
                      Text(
                        tr('{0} item{1} added', [cart.itemCount, cart.itemCount == 1 ? '' : 's']),
                        style: const TextStyle(
                          color: Colors.white,
                          fontSize: 13.5,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      const Spacer(),
                      Text(
                        tr('CART'),
                        style: TextStyle(
                          color: Colors.white,
                          fontSize: 13.5,
                          fontWeight: FontWeight.w800,
                          letterSpacing: 0.4,
                        ),
                      ),
                      const SizedBox(width: 8),
                      Stack(
                        clipBehavior: Clip.none,
                        children: [
                          const Icon(
                            Icons.shopping_cart_rounded,
                            color: Colors.white,
                            size: 20,
                          ),
                          Positioned(
                            top: -6,
                            right: -7,
                            child: Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 5,
                                vertical: 1,
                              ),
                              decoration: BoxDecoration(
                                color: const Color(0xFFFACC15),
                                borderRadius: BorderRadius.circular(99),
                              ),
                              child: Text(
                                '${cart.itemCount}',
                                style: const TextStyle(
                                  color: Color(0xFF0F172A),
                                  fontSize: 10,
                                  fontWeight: FontWeight.w900,
                                ),
                              ),
                            ),
                          ),
                        ],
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

  Widget _buildSlidableHeroHeader(BuildContext context, double topPad) {
    final eta = (_deliveryTime ?? '').trim().isNotEmpty
        ? _deliveryTime!.trim()
        : '30-40 mins';
    final loc = (_locality ?? '').trim();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        // Cover photo + Back & Share circular buttons
        Stack(
          clipBehavior: Clip.none,
          children: [
            SizedBox(
              height: topPad + 92,
              width: double.infinity,
              child: _bannerImage != null
                  ? CachedNetworkImage(
                      imageUrl: _bannerImage!,
                      fit: BoxFit.cover,
                      errorWidget: (_, _, _) => _heroPlaceholder(),
                    )
                  : _heroPlaceholder(),
            ),
            // Subtle top gradient for status bar readability
            Container(
              height: topPad + 54,
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [
                    Colors.black.withValues(alpha: 0.40),
                    Colors.transparent,
                  ],
                ),
              ),
            ),
            // Top Left Back button
            Positioned(
              top: topPad + 6,
              left: 12,
              child: GestureDetector(
                onTap: () => Navigator.of(context).maybePop(),
                child: Container(
                  width: 32,
                  height: 32,
                  decoration: BoxDecoration(
                    color: Colors.black.withValues(alpha: 0.44),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(
                    Icons.arrow_back_rounded,
                    color: Colors.white,
                    size: 18,
                  ),
                ),
              ),
            ),
            // Top Right Share button
            Positioned(
              top: topPad + 6,
              right: 12,
              child: GestureDetector(
                onTap: () {
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(
                      content: Text(tr('Sharing {0}', [widget.store.name])),
                      duration: const Duration(seconds: 1),
                    ),
                  );
                },
                child: Container(
                  width: 32,
                  height: 32,
                  decoration: BoxDecoration(
                    color: Colors.black.withValues(alpha: 0.44),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(
                    Icons.ios_share_rounded,
                    color: Colors.white,
                    size: 16,
                  ),
                ),
              ),
            ),
            // White rounded overlap sheet at bottom of hero image
            Positioned(
              left: 0,
              right: 0,
              bottom: -1,
              child: Container(
                height: 18,
                decoration: const BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
                ),
              ),
            ),
          ],
        ),

        // Restaurant Name + Rating/ETA/Locality + Subtle Stamp
        Container(
          color: Colors.white,
          padding: const EdgeInsets.fromLTRB(14, 0, 14, 6),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      widget.store.name,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.w800,
                        color: Color(0xFF0F172A),
                        letterSpacing: -0.35,
                        height: 1.15,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Wrap(
                      crossAxisAlignment: WrapCrossAlignment.center,
                      spacing: 5,
                      children: [
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            const Icon(
                              Icons.star_rounded,
                              size: 14,
                              color: Color(0xFF15803D),
                            ),
                            const SizedBox(width: 2),
                            Text(
                              (_rating != null && _rating! > 0)
                                  ? _rating!.toStringAsFixed(1)
                                  : tr('New'),
                              style: const TextStyle(
                                fontSize: 11.5,
                                fontWeight: FontWeight.w800,
                                color: Color(0xFF15803D),
                              ),
                            ),
                          ],
                        ),
                        const Text(
                          '|',
                          style: TextStyle(
                            color: Color(0xFFCBD5E1),
                            fontSize: 11,
                          ),
                        ),
                        Text(
                          eta,
                          style: const TextStyle(
                            fontSize: 11.5,
                            fontWeight: FontWeight.w600,
                            color: Color(0xFF64748B),
                          ),
                        ),
                        if (loc.isNotEmpty) ...[
                          const Text(
                            '|',
                            style: TextStyle(
                              color: Color(0xFFCBD5E1),
                              fontSize: 11,
                            ),
                          ),
                          Text(
                            loc,
                            style: const TextStyle(
                              fontSize: 11.5,
                              fontWeight: FontWeight.w600,
                              color: Color(0xFF64748B),
                            ),
                          ),
                        ],
                      ],
                    ),
                  ],
                ),
              ),
              if (_tagImage != null && _tagImage!.isNotEmpty) ...[
                const SizedBox(width: 8),
                SizedBox(
                  width: 68,
                  height: 68,
                  child: CachedNetworkImage(
                    imageUrl: _tagImage!,
                    fit: BoxFit.contain,
                    errorWidget: (_, _, _) => const SizedBox.shrink(),
                  ),
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }

  Widget _heroPlaceholder() {
    return Container(
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0xFF334155), Color(0xFF0F172A)],
        ),
      ),
      alignment: Alignment.center,
      child: const Icon(
        Icons.restaurant_rounded,
        color: Colors.white38,
        size: 46,
      ),
    );
  }
}

part of '../home_layout_renderer.dart';

/// 1:1 Mirror of HyperCom's QcTabbedShelf:
/// Overlapping curved folder tabs with left squircle icon + title, connected
/// tinted rounded shelf container, horizontal product rail, and full-width "See All" button.
class _HypercomTabbedShelf extends StatefulWidget {
  const _HypercomTabbedShelf({
    required this.sec,
    required this.accent,
    required this.shelfBg,
    required this.service,
    required this.isFoodStyle,
    required this.catLookup,
    required this.onOpenProduct,
    required this.onOpenCategory,
    required this.onSeeAllSection,
  });

  final HomeLayoutSection sec;
  final Color accent;
  final Color shelfBg;
  final String service;
  final bool isFoodStyle;
  final Map<int, CategoryItem> catLookup;
  final ValueChanged<ProductItem> onOpenProduct;
  final ValueChanged<CategoryItem> onOpenCategory;
  final VoidCallback onSeeAllSection;

  @override
  State<_HypercomTabbedShelf> createState() => _HypercomTabbedShelfState();
}

class _HypercomTabbedShelfState extends State<_HypercomTabbedShelf> {
  int _selected = 0;
  final ScrollController _tabScrollCtrl = ScrollController();

  @override
  void dispose() {
    _tabScrollCtrl.dispose();
    super.dispose();
  }

  List<_ShelfTabData> _buildTabs() {
    final rawTabs = widget.sec.config['tabs'];
    if (rawTabs is List && rawTabs.isNotEmpty) {
      final out = <_ShelfTabData>[];
      for (final t in rawTabs) {
        if (t is! Map) continue;
        final label = (t['label'] ?? t['title'] ?? t['name'] ?? '')
            .toString()
            .trim();
        if (label.isEmpty) continue;
        final catId = int.tryParse('${t['category_id'] ?? ''}');
        final rawProds = (t['products'] ?? t['items']) as List? ?? const [];
        var prods = rawProds
            .whereType<Map>()
            .map((e) => ProductItem.fromJson(Map<String, dynamic>.from(e)))
            .toList();
        if (prods.isEmpty && catId != null) {
          prods = widget.sec.items
              .where((m) => int.tryParse('${m['category_id'] ?? ''}') == catId)
              .map(ProductItem.fromJson)
              .toList();
        }
        if (prods.isEmpty) {
          prods = widget.sec.items.map(ProductItem.fromJson).toList();
        }
        final catMeta = catId != null ? widget.catLookup[catId] : null;
        out.add(
          _ShelfTabData(
            label: label,
            products: prods,
            categoryId: catId,
            icon:
                ApiConfig.resolveMedia(t['icon'] ?? t['image']) ??
                catMeta?.image,
            tag: (t['tag'] ?? t['subtitle'] ?? '').toString().trim(),
          ),
        );
      }
      if (out.isNotEmpty) return out;
    }

    // Group section items by category_id so real categories become folder tabs automatically
    final allProducts = widget.sec.items.map(ProductItem.fromJson).toList();
    if (allProducts.isEmpty) return const [];

    final grouped = <int, List<ProductItem>>{};
    for (final raw in widget.sec.items) {
      final cid = int.tryParse('${raw['category_id'] ?? ''}');
      if (cid != null) {
        grouped.putIfAbsent(cid, () => []).add(ProductItem.fromJson(raw));
      }
    }

    final tabs = <_ShelfTabData>[
      _ShelfTabData(
        label: widget.sec.title.isNotEmpty ? 'All' : tr('Featured'),
        products: allProducts,
        icon: allProducts.first.image,
      ),
    ];

    for (final entry in grouped.entries) {
      final meta = widget.catLookup[entry.key];
      final label =
          meta?.name ??
          (entry.value.first.restaurantName?.isNotEmpty == true
              ? entry.value.first.restaurantName!
              : tr('Aisle {0}', [tabs.length]));
      tabs.add(
        _ShelfTabData(
          label: label,
          products: entry.value,
          categoryId: entry.key,
          icon: meta?.image ?? entry.value.first.image,
        ),
      );
    }

    return tabs;
  }

  void _onTabSelect(int index) {
    if (_selected == index) return;
    setState(() => _selected = index);
    const tabWidth = 148.0;
    final screenW = MediaQuery.sizeOf(context).width;
    final offset = (index * (tabWidth - 6.0)) - (screenW - tabWidth) / 2;
    if (_tabScrollCtrl.hasClients) {
      _tabScrollCtrl.animateTo(
        offset.clamp(0.0, _tabScrollCtrl.position.maxScrollExtent),
        duration: const Duration(milliseconds: 240),
        curve: Curves.easeOutCubic,
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    final tabs = _buildTabs();
    if (tabs.isEmpty) return const SizedBox.shrink();
    final safeIdx = _selected.clamp(0, tabs.length - 1);
    final tab = tabs[safeIdx];

    const double hActive = 48.0;
    const double hInactive = 44.0;
    const double cardWidth = 148.0;
    final cardHeight = HypercomProductCard.railHeight(
      width: cardWidth,
      designConfig: widget.sec.productCardDesign,
      isFoodStyle: widget.isFoodStyle,
    );

    return Padding(
      padding: const EdgeInsets.only(top: 6, bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Curved Folder Tabs Strip (1:1 HyperCom QcTabbedShelf)
          SizedBox(
            height: hActive + 8,
            child: ListView.builder(
              controller: _tabScrollCtrl,
              scrollDirection: Axis.horizontal,
              clipBehavior: Clip.none,
              padding: const EdgeInsets.only(top: 8, left: 10, right: 10),
              itemCount: tabs.length,
              itemBuilder: (_, i) {
                final t = tabs[i];
                final on = i == safeIdx;
                final double tabWidth = on
                    ? 142.0
                    : (t.label.length > 15 ? 140.0 : 126.0);
                final double tabHeight = on ? hActive : hInactive;

                return Transform.translate(
                  offset: Offset(i == 0 ? 0 : -6.0 * i, on ? 0 : 4.0),
                  child: GestureDetector(
                    behavior: HitTestBehavior.opaque,
                    onTap: () => _onTabSelect(i),
                    child: SizedBox(
                      width: tabWidth,
                      height: tabHeight,
                      child: Stack(
                        clipBehavior: Clip.none,
                        children: [
                          Positioned.fill(
                            child: CustomPaint(
                              painter: _ShelfTabPainter(
                                selected: on,
                                isFirst: i == 0,
                                color: widget.shelfBg,
                              ),
                            ),
                          ),
                          Padding(
                            padding: EdgeInsets.only(
                              left: on ? 14.0 : 11.0,
                              right: on ? 14.0 : 12.0,
                            ),
                            child: Row(
                              children: [
                                Container(
                                  width: on ? 28.0 : 25.0,
                                  height: on ? 28.0 : 25.0,
                                  decoration: BoxDecoration(
                                    color: on
                                        ? Colors.white.withValues(alpha: 0.94)
                                        : Colors.white.withValues(alpha: 0.74),
                                    borderRadius: BorderRadius.circular(
                                      on ? 10.0 : 9.0,
                                    ),
                                    border: Border.all(
                                      color: Colors.white.withValues(
                                        alpha: on ? 0.90 : 0.65,
                                      ),
                                      width: 1.0,
                                    ),
                                    boxShadow: [
                                      BoxShadow(
                                        color: Colors.black.withValues(
                                          alpha: 0.04,
                                        ),
                                        blurRadius: 4,
                                        offset: const Offset(0, 1),
                                      ),
                                    ],
                                  ),
                                  clipBehavior: Clip.antiAlias,
                                  child: (t.icon != null && t.icon!.isNotEmpty)
                                      ? Padding(
                                          padding: const EdgeInsets.all(3.5),
                                          child: CachedNetworkImage(
                                            imageUrl: t.icon!,
                                            fit: BoxFit.contain,
                                            errorWidget: (_, _, _) => Icon(
                                              Icons.local_mall_outlined,
                                              size: on ? 15 : 13,
                                              color: const Color(0xFF475569),
                                            ),
                                          ),
                                        )
                                      : Icon(
                                          Icons.local_mall_outlined,
                                          size: on ? 15 : 13,
                                          color: on
                                              ? (widget.accent
                                                            .computeLuminance() >
                                                        0.8
                                                    ? AppTheme.qcGreen
                                                    : widget.accent)
                                              : const Color(0xFF475569),
                                        ),
                                ),
                                const SizedBox(width: 7.0),
                                Expanded(
                                  child: Column(
                                    mainAxisAlignment: MainAxisAlignment.center,
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        t.label,
                                        maxLines: 2,
                                        overflow: TextOverflow.ellipsis,
                                        style: TextStyle(
                                          fontSize: on ? 11.5 : 10.5,
                                          height: 1.12,
                                          fontWeight: on
                                              ? FontWeight.w800
                                              : FontWeight.w600,
                                          color: on
                                              ? const Color(0xFF0F172A)
                                              : const Color(0xFF334155),
                                        ),
                                      ),
                                      if (t.tag != null && t.tag!.isNotEmpty)
                                        Padding(
                                          padding: const EdgeInsets.only(
                                            top: 1.0,
                                          ),
                                          child: Text(
                                            t.tag!,
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: const TextStyle(
                                              fontSize: 9.0,
                                              height: 1.1,
                                              fontWeight: FontWeight.w500,
                                              color: Color(0xFF64748B),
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
                    ),
                  ),
                );
              },
            ),
          ),

          // Connected Shelf Container (1:1 HyperCom)
          Container(
            margin: const EdgeInsets.symmetric(horizontal: 4),
            decoration: BoxDecoration(
              color: widget.shelfBg,
              borderRadius: BorderRadius.only(
                topLeft: safeIdx == 0 ? Radius.zero : const Radius.circular(24),
                topRight: const Radius.circular(24),
                bottomLeft: const Radius.circular(24),
                bottomRight: const Radius.circular(24),
              ),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: 0.05),
                  blurRadius: 18,
                  offset: const Offset(0, 6),
                ),
              ],
            ),
            padding: const EdgeInsets.symmetric(vertical: 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                AnimatedSwitcher(
                  duration: const Duration(milliseconds: 200),
                  child: KeyedSubtree(
                    key: ValueKey(safeIdx),
                    child: SizedBox(
                      height: cardHeight,
                      child: ListView.separated(
                        padding: const EdgeInsets.symmetric(horizontal: 10),
                        scrollDirection: Axis.horizontal,
                        itemCount: tab.products.length,
                        separatorBuilder: (_, _) => const SizedBox(width: 10),
                        itemBuilder: (_, i) {
                          final p = tab.products[i];
                          return SizedBox(
                            width: cardWidth,
                            child: HypercomProductCard(
                              product: p,
                              designConfig: widget.sec.productCardDesign,
                              isFoodStyle: widget.isFoodStyle,
                              quantity: cart.quantityOf(p.id),
                              onQuantityChanged: (q) => cart.setQuantity(
                                p,
                                q,
                                serviceType: widget.service,
                              ),
                              onTap: () => widget.onOpenProduct(p),
                            ),
                          );
                        },
                      ),
                    ),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(10, 10, 10, 2),
                  child: Material(
                    color: Colors.white.withValues(alpha: 0.92),
                    borderRadius: BorderRadius.circular(14),
                    elevation: 0,
                    child: InkWell(
                      borderRadius: BorderRadius.circular(14),
                      onTap: () {
                        if (tab.categoryId != null) {
                          final meta = widget.catLookup[tab.categoryId!];
                          widget.onOpenCategory(
                            meta ??
                                CategoryItem(
                                  id: tab.categoryId,
                                  name: tab.label,
                                  image: tab.icon,
                                ),
                          );
                        } else {
                          widget.onSeeAllSection();
                        }
                      },
                      child: Container(
                        height: 42,
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(
                            color: Colors.white.withValues(alpha: 0.85),
                            width: 1.0,
                          ),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Flexible(
                              child: Text(
                                tab.categoryId != null
                                    ? tr('See All {0}', [tab.label])
                                    : tr('See All {0}', [widget.sec.title.isNotEmpty ? widget.sec.title : 'Products']),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                textAlign: TextAlign.center,
                                style: const TextStyle(
                                  fontSize: 13,
                                  fontWeight: FontWeight.w700,
                                  color: Color(0xFF1E293B),
                                ),
                              ),
                            ),
                            const SizedBox(width: 4),
                            const Icon(
                              Icons.arrow_forward_ios_rounded,
                              size: 13,
                              color: Color(0xFF0284C7),
                            ),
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

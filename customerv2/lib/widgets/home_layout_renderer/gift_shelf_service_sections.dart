part of '../home_layout_renderer.dart';

extension _GiftShelfServiceSections on HomeLayoutRenderer {
  /// HyperCom Glassmorphism Tiered Gift Offer Rail (gift_tiers) wired to live CartProvider.subtotal
  Widget _giftTiers(BuildContext context, HomeLayoutSection sec, Color accent) {
    // New-style tiers carry products at an offer price; old slabs (threshold/label/reward) keep the progress card.
    if (sec.items.isNotEmpty && sec.items.first['products'] is List) {
      return _GiftTiersView(
        sec: sec,
        service: layout.service,
        onOpenProduct: onOpenProduct,
      );
    }
    return _giftTiersLegacy(context, sec, accent);
  }

  /// HyperCom Tabbed Product Shelf (product_tabs / tabbed_shelf)
  Widget _tabbedProductShelf(
    BuildContext context,
    HomeLayoutSection sec,
    Color accent,
  ) {
    final isFood = layout.service == 'food' || layout.service == 'dining';
    // Build category metadata lookup from other layout sections so grouped tabs
    // automatically show the real category name + thumbnail icon.
    final catLookup = <int, CategoryItem>{};
    for (final s in layout.sections) {
      if (s.type == 'category_grid' ||
          s.type == 'explore_aisles' ||
          s.type == 'category_group' ||
          s.type == 'cuisine_grid' ||
          s.type == 'subcategories') {
        for (final raw in s.items) {
          final c = CategoryItem.fromJson(raw);
          if (c.id != null) catLookup[c.id!] = c;
          final children = raw['children'];
          if (children is List) {
            for (final ch in children) {
              if (ch is Map) {
                final sub = CategoryItem.fromJson(
                  Map<String, dynamic>.from(ch),
                );
                if (sub.id != null) catLookup[sub.id!] = sub;
              }
            }
          }
        }
      }
    }

    final shelfBg = HomeLayoutRenderer._hex(
      sec.style['bg_color'] ?? sec.config['background_color'],
      const Color(0xFFE6F3FD),
    );

    return _HypercomTabbedShelf(
      sec: sec,
      accent: accent,
      shelfBg: shelfBg,
      service: layout.service,
      isFoodStyle: isFood,
      catLookup: catLookup,
      onOpenProduct: onOpenProduct,
      onOpenCategory: onOpenCategory,
      onSeeAllSection: onSeeAllSection != null
          ? () => onSeeAllSection!(sec)
          : onSeeAllCatalog,
    );
  }

  /// Glassmorphism "Book Now" Service Card Section (replaces Product Card on Service Booking)
  Widget _serviceBookNowSection(HomeLayoutSection sec, Color accent) {
    final services = sec.items.map(ProductItem.fromJson).toList();
    if (services.isEmpty) return const SizedBox.shrink();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionHeader(
          sec.title,
          subtitle: sec.subtitle,
          accent: accent,
          onSeeAll: onSeeAllCategories ?? onSeeAllCatalog,
        ),
        SizedBox(
          height: 204,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            itemCount: services.length,
            separatorBuilder: (_, _) => const SizedBox(width: 12),
            itemBuilder: (_, i) {
              final s = services[i];
              return GestureDetector(
                onTap: () => onOpenProduct(s),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(22),
                  child: BackdropFilter(
                    filter: ImageFilter.blur(sigmaX: 16, sigmaY: 16),
                    child: Container(
                      width: 248,
                      padding: const EdgeInsets.all(14),
                      decoration: BoxDecoration(
                        gradient: LinearGradient(
                          begin: Alignment.topLeft,
                          end: Alignment.bottomRight,
                          colors: [
                            accent.withValues(alpha: 0.14),
                            Colors.white.withValues(alpha: 0.90),
                            accent.withValues(alpha: 0.06),
                          ],
                        ),
                        borderRadius: BorderRadius.circular(22),
                        border: Border.all(
                          color: accent.withValues(alpha: 0.24),
                          width: 1.5,
                        ),
                        boxShadow: [
                          BoxShadow(
                            color: accent.withValues(alpha: 0.10),
                            blurRadius: 16,
                            offset: const Offset(0, 6),
                          ),
                        ],
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 8,
                                  vertical: 3,
                                ),
                                decoration: BoxDecoration(
                                  color: Colors.white.withValues(alpha: 0.88),
                                  borderRadius: BorderRadius.circular(99),
                                  border: Border.all(
                                    color: accent.withValues(alpha: 0.18),
                                  ),
                                ),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Icon(
                                      Icons.star_rounded,
                                      size: 13,
                                      color: accent,
                                    ),
                                    const SizedBox(width: 3),
                                    Text(
                                      ((s.rating ?? 0) > 0 ? s.rating! : 4.9)
                                          .toStringAsFixed(1),
                                      style: TextStyle(
                                        fontSize: 10.5,
                                        fontWeight: FontWeight.w900,
                                        color: accent,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              const SizedBox(width: 6),
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 8,
                                  vertical: 3,
                                ),
                                decoration: BoxDecoration(
                                  color: Colors.white.withValues(alpha: 0.85),
                                  borderRadius: BorderRadius.circular(99),
                                ),
                                child: Text(
                                  s.eta ?? tr('45 mins'),
                                  style: const TextStyle(
                                    fontSize: 10,
                                    fontWeight: FontWeight.w700,
                                    color: AppTheme.muted,
                                  ),
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 10),
                          Text(
                            s.name,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontSize: 14.5,
                              fontWeight: FontWeight.w900,
                              color: AppTheme.ink,
                              height: 1.2,
                            ),
                          ),
                          if (s.description?.isNotEmpty == true) ...[
                            const SizedBox(height: 4),
                            Text(
                              s.description!,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontSize: 11,
                                color: AppTheme.muted,
                              ),
                            ),
                          ],
                          const Spacer(),
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            crossAxisAlignment: CrossAxisAlignment.end,
                            children: [
                              Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  if (s.mrp > s.price)
                                    Text(
                                      AppTheme.formatMoney(s.mrp),
                                      style: const TextStyle(
                                        fontSize: 11,
                                        color: AppTheme.muted,
                                        decoration: TextDecoration.lineThrough,
                                      ),
                                    ),
                                  Text(
                                    AppTheme.formatMoney(s.price),
                                    style: const TextStyle(
                                      fontSize: 17,
                                      fontWeight: FontWeight.w900,
                                      color: AppTheme.ink,
                                    ),
                                  ),
                                ],
                              ),
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 14,
                                  vertical: 9,
                                ),
                                decoration: BoxDecoration(
                                  color: accent,
                                  borderRadius: BorderRadius.circular(99),
                                  boxShadow: [
                                    BoxShadow(
                                      color: accent.withValues(alpha: 0.32),
                                      blurRadius: 10,
                                      offset: const Offset(0, 4),
                                    ),
                                  ],
                                ),
                                child: Text(
                                  tr('Book Now →'),
                                  style: TextStyle(
                                    color: Colors.white,
                                    fontSize: 12,
                                    fontWeight: FontWeight.w900,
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
              );
            },
          ),
        ),
      ],
    );
  }
}

part of '../home_layout_renderer.dart';

/// Dynamically renders sections returned by GET /api/v2/home-layout.
/// Zero hardcoded products, categories, brands, or banners — 100% driven by real API data.
class HomeLayoutRenderer extends StatelessWidget {
  const HomeLayoutRenderer({
    super.key,
    required this.layout,
    required this.onOpenCategory,
    required this.onOpenBrand,
    required this.onOpenStore,
    required this.onOpenProduct,
    required this.onSeeAllCatalog,
    this.onSeeAllCategories,
    this.onSeeAllBrands,
    this.onSeeAllSection,
    this.stripFirstHeroTopMargin = true,
  });

  final HomeLayoutResponse layout;
  final ValueChanged<CategoryItem> onOpenCategory;
  final ValueChanged<CategoryItem> onOpenBrand;
  final ValueChanged<StoreModel> onOpenStore;
  final ValueChanged<ProductItem> onOpenProduct;
  final VoidCallback onSeeAllCatalog;
  final VoidCallback? onSeeAllCategories;
  final VoidCallback? onSeeAllBrands;
  final ValueChanged<HomeLayoutSection>? onSeeAllSection;
  final bool stripFirstHeroTopMargin;

  static const _pastels = [
    Color(0xFFFEFCE8),
    Color(0xFFEFF6FF),
    Color(0xFFECFDF5),
    Color(0xFFFDF2F8),
  ];

  @override
  Widget build(BuildContext context) {
    if (layout.notServed) return NotServiceableView(noStore: layout.noStoreInArea);
    if (layout.sections.isEmpty) {
      return Padding(
        padding: EdgeInsets.all(24),
        child: Center(
          child: Text(
            tr('Nothing to show here yet.\nPlease check back soon.'),
            textAlign: TextAlign.center,
            style: TextStyle(color: AppTheme.muted, fontSize: 13),
          ),
        ),
      );
    }

    final visible = [
      for (final sec in layout.sections)
        if (sec.items.isNotEmpty ||
            // a hero picture with no cards on it still shows (the picture is the content)
            (sec.type == 'hero_cards' &&
                (sec.config['background_image'] ?? '').toString().isNotEmpty))
          sec,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (var i = 0; i < visible.length; i++)
          _buildSection(
            context,
            visible[i],
            isFirst: stripFirstHeroTopMargin && i == 0,
          ),
      ],
    );
  }

  /// Every section is wrapped in the look set for it in the builder: background colour / gradient / picture,
  /// spacing, corner radius and text colour. Nothing about a section's background is fixed in code.
  Widget _buildSection(
    BuildContext context,
    HomeLayoutSection sec, {
    bool isFirst = false,
  }) {
    final st = sec.style;
    double num_(String k) => double.tryParse('${st[k] ?? ''}') ?? 0;
    final type = (st['bg_type'] ?? '').toString();
    final c1 = AppTheme.parseColor(st['bg_color'], Colors.transparent);
    final c2 = AppTheme.parseColor(st['bg_color2'], c1);
    final img = ApiConfig.resolveMedia(st['bg_image']);
    final radius = num_('radius');
    Gradient? gradient;
    DecorationImage? image;
    Color? color;
    if (type == 'color') {
      color = c1;
    } else if (type == 'gradient') {
      final dir = (st['bg_gradient'] ?? 'vertical').toString();
      gradient = LinearGradient(
        colors: [c1, c2],
        begin: dir == 'horizontal' ? Alignment.centerLeft : Alignment.topCenter,
        end: dir == 'horizontal'
            ? Alignment.centerRight
            : (dir == 'diagonal'
                  ? Alignment.bottomRight
                  : Alignment.bottomCenter),
      );
    } else if (type == 'image' && img != null && img.isNotEmpty) {
      color = (st['bg_color'] ?? '').toString().isEmpty ? null : c1;
      final overlay = AppTheme.parseColor(st['bg_overlay'], Colors.transparent);
      final op = (num_('bg_overlay_opacity') / 100).clamp(0.0, 1.0);
      final fit = (st['bg_fit'] ?? 'cover').toString();
      image = DecorationImage(
        image: CachedNetworkImageProvider(img),
        fit: fit == 'contain'
            ? BoxFit.contain
            : (fit == 'fill' ? BoxFit.fill : BoxFit.cover),
        repeat: fit == 'repeat' ? ImageRepeat.repeat : ImageRepeat.noRepeat,
        colorFilter: op > 0
            ? ColorFilter.mode(overlay.withValues(alpha: op), BlendMode.srcOver)
            : null,
      );
    }
    Widget child = _buildSectionBody(context, sec);
    final textColor = (st['text_color'] ?? '').toString();
    if (textColor.isNotEmpty) {
      child = DefaultTextStyle.merge(
        style: TextStyle(color: AppTheme.parseColor(textColor, AppTheme.ink)),
        child: child,
      );
    }
    final isTabbedShelf =
        sec.type == 'product_tabs' || sec.type == 'tabbed_shelf';
    final styled =
        !isTabbedShelf && (color != null || gradient != null || image != null);
    final pv = num_('padding_v');
    final ph = num_('padding_h');
    final marginTop =
        (isFirst && (sec.type == 'hero_cards' || sec.type == 'hero_canvas'))
        ? 0.0
        : num_('margin_top');
    if (!styled &&
        radius == 0 &&
        pv == 0 &&
        ph == 0 &&
        marginTop == 0 &&
        num_('margin_bottom') == 0 &&
        num_('margin_h') == 0) {
      return child;
    }
    return Container(
      margin: EdgeInsets.fromLTRB(
        num_('margin_h'),
        marginTop,
        num_('margin_h'),
        num_('margin_bottom'),
      ),
      padding: EdgeInsets.symmetric(vertical: pv, horizontal: ph),
      clipBehavior: radius > 0 ? Clip.antiAlias : Clip.none,
      decoration: BoxDecoration(
        color: color,
        gradient: gradient,
        image: image,
        borderRadius: radius > 0 ? BorderRadius.circular(radius) : null,
      ),
      child: child,
    );
  }

  Widget _buildSectionBody(BuildContext context, HomeLayoutSection sec) {
    final accent = layout.headerBg;
    return switch (sec.type) {
      'hero_carousel' || 'offers_banner' => _heroCarousel(context, sec),
      'bento_collage' => _bentoCollage(sec, accent),
      'info_strip' => _infoStrip(sec, accent),
      'tile_grid' => _tileGrid(sec, accent),
      'explore_aisles' => _exploreAisles(sec, accent),
      'subcategories' => _subcategoriesSection(sec, accent),
      'category_group' => _categoryGroup(sec, accent),
      'category_grid' || 'cuisine_grid' => _categoryGrid(sec, accent),
      'brands_row' => _brandsRow(sec, accent),
      'brand_hero' => _brandHero(sec, accent),
      'deals_hero' => _dealsHeroSection(sec, accent),
      'deals_offer_tags' => _dealsOfferTagsSection(context, sec),
      'gift_tiers' => _giftTiers(context, sec, accent),
      'hero_cards' => VisiblePlay(
        id: sec.id,
        builder: (play) => _heroCards(context, sec, accent, play),
      ),
      'hero_canvas' => HeroCanvasView(
        sec: sec,
        accent: accent,
        onTap: _openRedirect,
      ),
      'product_tabs' ||
      'tabbed_shelf' => _tabbedProductShelf(context, sec, accent),
      'restaurant_rail' ||
      'restaurant_grid' ||
      'nearby_stores' => _restaurantSection(sec, accent),
      'vehicle_tiers' => _vehicleTiers(sec, accent),
      'service_packages' => _serviceBookNowSection(sec, accent),
      _ =>
        layout.service == 'services'
            ? _serviceBookNowSection(sec, accent)
            : _productSection(context, sec, accent),
    };
  }

  Widget _brandHero(HomeLayoutSection sec, Color accent) {
    if (sec.items.isEmpty) return const SizedBox.shrink();
    final b = sec.items.first;
    final name = (b['name'] ?? sec.title).toString();
    final desc = (b['description'] ?? '').toString().trim();
    final count = (b['product_count'] as num?)?.toInt() ?? 0;
    final logo = ApiConfig.resolveMedia(b['logo']);
    final banner = ApiConfig.resolveMedia(b['banner_image']);
    final bg = _hex(b['bg_color'], accent);
    final fg = _hex(b['text_color'], Colors.white);

    return Container(
      margin: const EdgeInsets.fromLTRB(12, 8, 12, 6),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(20),
        image: banner != null
            ? DecorationImage(
                image: CachedNetworkImageProvider(banner),
                fit: BoxFit.cover,
                colorFilter: ColorFilter.mode(
                  bg.withValues(alpha: 0.55),
                  BlendMode.srcOver,
                ),
              )
            : null,
      ),
      padding: const EdgeInsets.all(16),
      child: Row(
        children: [
          Container(
            width: 58,
            height: 58,
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(16),
            ),
            padding: const EdgeInsets.all(6),
            child: logo != null
                ? CachedNetworkImage(imageUrl: logo, fit: BoxFit.contain)
                : Icon(Icons.storefront_rounded, color: bg, size: 28),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 18,
                    fontWeight: FontWeight.w900,
                    color: fg,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  desc.isNotEmpty
                      ? desc
                      : tr('{0} products available', ['$count']),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: fg.withValues(alpha: 0.88),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _dealsHeroSection(HomeLayoutSection sec, Color accent) {
    final h = sec.items.isNotEmpty ? sec.items.first : sec.config;
    final topColor = _hex(h['bg_color'], const Color(0xFFBFDBFE));
    final bottomColor = _hex(h['bg_color2'], Colors.white);
    final accentCol = _hex(h['accent_color'], accent);
    final bannerImg = ApiConfig.resolveMedia(h['banner_image']);
    final title = (h['title'] ?? sec.title).toString().trim();
    final subtitle = (h['subtitle'] ?? '').toString().trim();

    return Container(
      margin: const EdgeInsets.fromLTRB(12, 8, 12, 6),
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 18),
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [topColor, bottomColor],
        ),
        borderRadius: BorderRadius.circular(22),
      ),
      child: Column(
        children: [
          if (bannerImg != null)
            CachedNetworkImage(imageUrl: bannerImg, height: 96, fit: BoxFit.contain)
          else
            Text(
              title.isEmpty ? 'GREAT OFFERS' : title.toUpperCase(),
              textAlign: TextAlign.center,
              style: TextStyle(
                fontSize: 26,
                fontWeight: FontWeight.w900,
                color: accentCol,
                letterSpacing: 0.6,
              ),
            ),
          if (subtitle.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              subtitle,
              textAlign: TextAlign.center,
              style: const TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: Color(0xFF475569),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _dealsOfferTagsSection(BuildContext context, HomeLayoutSection sec) {
    if (sec.items.isEmpty) return const SizedBox.shrink();
    const fallbackBg = [
      Color(0xFFDBEAFE),
      Color(0xFFFCE7F3),
      Color(0xFFFBCFE8),
      Color(0xFFFED7AA),
      Color(0xFFEDE9FE),
    ];
    const fallbackFg = [
      Color(0xFF1D4ED8),
      Color(0xFFB91C1C),
      Color(0xFF9D174D),
      Color(0xFF7C2D12),
      Color(0xFF5B21B6),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (sec.title.trim().isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 12, 14, 8),
            child: Text(
              sec.title.toUpperCase(),
              style: const TextStyle(
                fontSize: 13.5,
                fontWeight: FontWeight.w900,
                fontStyle: FontStyle.italic,
                letterSpacing: 0.6,
                color: Color(0xFF1E293B),
              ),
            ),
          ),
        SizedBox(
          height: 126,
          child: Stack(
            children: [
              Positioned(
                top: 4,
                left: 0,
                right: 0,
                child: Container(height: 1, color: const Color(0xFFE2E8F0)),
              ),
              ListView.separated(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.fromLTRB(14, 4, 14, 8),
                itemCount: sec.items.length,
                separatorBuilder: (_, _) => const SizedBox(width: 12),
                itemBuilder: (_, i) {
                  final o = sec.items[i];
                  final bg = _hex(o['bg_color'], fallbackBg[i % fallbackBg.length]);
                  final fg = _hex(o['text_color'], fallbackFg[i % fallbackFg.length]);
                  final kicker = (o['kicker'] ?? 'offer').toString();
                  final headline = (o['headline'] ?? o['title'] ?? '').toString();
                  return Column(
                    children: [
                      Container(width: 1.8, height: 12, color: const Color(0xFF3B82F6)),
                      Container(
                        width: 96,
                        height: 98,
                        decoration: BoxDecoration(
                          color: bg,
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: fg.withValues(alpha: 0.35), width: 1.2),
                        ),
                        padding: const EdgeInsets.all(8),
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Text(
                              kicker,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontSize: 10,
                                fontWeight: FontWeight.w700,
                                color: fg.withValues(alpha: 0.85),
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              headline,
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                fontSize: 15,
                                fontWeight: FontWeight.w900,
                                height: 1.05,
                                color: fg,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  );
                },
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _sectionHeader(
    String title, {
    String? subtitle,
    Color? accent,
    VoidCallback? onSeeAll,
  }) {
    if (title.trim().isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 14, 14, 8),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: const TextStyle(
                    fontSize: 16,
                    fontWeight: FontWeight.w900,
                    letterSpacing: -0.25,
                  ),
                ),
                if (subtitle != null && subtitle.trim().isNotEmpty)
                  Text(
                    subtitle,
                    style: const TextStyle(
                      fontSize: 11,
                      color: AppTheme.muted,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
              ],
            ),
          ),
          if (onSeeAll != null)
            GestureDetector(
              onTap: onSeeAll,
              child: Text(
                tr('See All ›'),
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w800,
                  color: accent ?? AppTheme.qcGreen,
                ),
              ),
            ),
        ],
      ),
    );
  }

  /// Opens whatever a picture was pointed at in the builder (category, product, store, web link).
  void _openRedirect(Map<String, dynamic> item) {
    final id =
        (item['redirect_id'] as num?)?.toInt() ??
        int.tryParse('${item['redirect_id'] ?? ''}');
    final name = (item['redirect_name'] ?? item['title'] ?? '').toString();
    switch (item['redirect_type']) {
      case 'category':
        if (id != null) {
          onOpenCategory(CategoryItem(id: id, name: name));
          return;
        }
      case 'store':
        if (id != null) {
          onOpenStore(
            StoreModel(id: id, name: name, serviceType: layout.service),
          );
          return;
        }
      case 'product':
        if (item['product'] is Map) {
          onOpenProduct(
            ProductItem.fromJson(
              Map<String, dynamic>.from(item['product'] as Map),
            ),
          );
          return;
        }
      case 'link':
        final url = Uri.tryParse((item['link'] ?? '').toString());
        if (url != null && url.hasScheme) {
          launchUrl(url, mode: LaunchMode.externalApplication);
          return;
        }
    }
    if ((item['redirect_type'] ?? 'none') == 'none') return;
    onSeeAllCatalog();
  }

  Widget _bentoTile(
    Map<String, dynamic> item, {
    required double height,
    required Color accent,
  }) {
    final img = ApiConfig.resolveMedia(item['image']);
    final dark = Color.lerp(accent, Colors.black, 0.35)!;
    return GestureDetector(
      onTap: () => _openRedirect(item),
      child: Container(
        height: height,
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(16),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withValues(alpha: 0.12),
              blurRadius: 12,
              offset: const Offset(0, 4),
            ),
          ],
        ),
        clipBehavior: Clip.antiAlias,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(6, 7, 6, 3),
              child: Text(
                (item['title'] ?? '').toString(),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w900,
                  color: dark,
                ),
              ),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(6, 2, 6, 6),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(10),
                  child: img != null
                      ? CachedNetworkImage(
                          imageUrl: img,
                          fit: BoxFit.cover,
                          width: double.infinity,
                          errorWidget: (_, _, _) => const Icon(
                            Icons.local_offer_outlined,
                            color: AppTheme.muted,
                          ),
                        )
                      : const Icon(
                          Icons.local_offer_outlined,
                          color: AppTheme.muted,
                        ),
                ),
              ),
            ),
            Container(
              width: double.infinity,
              color: dark,
              padding: const EdgeInsets.symmetric(vertical: 4, horizontal: 6),
              child: Text(
                (item['cta_text'] ?? item['subtitle'] ?? tr('Explore'))
                        .toString()
                        .isNotEmpty
                    ? (item['cta_text'] ?? item['subtitle']).toString()
                    : tr('Explore'),
                maxLines: 1,
                textAlign: TextAlign.center,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  color: Colors.white,
                  fontSize: 10.5,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _productSection(
    BuildContext context,
    HomeLayoutSection sec,
    Color accent,
  ) {
    final cart = context.watch<CartProvider>();
    final products = sec.items.map(ProductItem.fromJson).toList();
    final isGrid = sec.type == 'product_grid';
    final isFood = layout.service == 'food' || layout.service == 'dining';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionHeader(
          sec.title,
          subtitle: sec.subtitle,
          accent: accent,
          onSeeAll: onSeeAllSection != null
              ? () => onSeeAllSection!(sec)
              : onSeeAllCatalog,
        ),
        if (isGrid)
          LayoutBuilder(
            builder: (ctx, box) {
              final cols = HypercomProductCard.responsiveColumns(
                box.maxWidth,
                minCardWidth: 162,
              );
              return GridView.builder(
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                padding: const EdgeInsets.symmetric(horizontal: 12),
                gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                  crossAxisCount: cols,
                  mainAxisSpacing: 10,
                  crossAxisSpacing: 10,
                  childAspectRatio: HypercomProductCard.gridAspectRatio(
                    availableWidth: box.maxWidth,
                    columns: cols,
                    horizontalPadding: 12,
                    spacing: 10,
                    designConfig: sec.productCardDesign,
                    isFoodStyle: isFood,
                  ),
                ),
                itemCount: products.length,
                itemBuilder: (_, i) {
                  final p = products[i];
                  return HypercomProductCard(
                    product: p,
                    designConfig: sec.productCardDesign,
                    isFoodStyle: isFood,
                    quantity: cart.quantityOf(p.id),
                    onQuantityChanged: (q) =>
                        cart.setQuantity(p, q, serviceType: layout.service),
                    onTap: () => onOpenProduct(p),
                  );
                },
              );
            },
          )
        else
          SizedBox(
            height: HypercomProductCard.railHeight(
              width: 148,
              designConfig: sec.productCardDesign,
              isFoodStyle: isFood,
            ),
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.fromLTRB(14, 0, 14, 6),
              itemCount: products.length,
              separatorBuilder: (_, _) => const SizedBox(width: 10),
              itemBuilder: (_, i) {
                final p = products[i];
                return SizedBox(
                  width: 148,
                  child: HypercomProductCard(
                    product: p,
                    designConfig: sec.productCardDesign,
                    isFoodStyle: isFood,
                    quantity: cart.quantityOf(p.id),
                    onQuantityChanged: (q) =>
                        cart.setQuantity(p, q, serviceType: layout.service),
                    onTap: () => onOpenProduct(p),
                  ),
                );
              },
            ),
          ),
      ],
    );
  }

  Widget _giftTiersLegacy(
    BuildContext context,
    HomeLayoutSection sec,
    Color accent,
  ) {
    final subtotal = context.watch<CartProvider>().subtotal;
    final tiers = sec.items;
    final maxTarget = tiers
        .map((t) => double.tryParse('${t['threshold'] ?? 499}') ?? 499.0)
        .fold<double>(499.0, (a, b) => b > a ? b : a);
    final progress = (subtotal / maxTarget).clamp(0.0, 1.0);
    final remaining = (maxTarget - subtotal).clamp(0.0, maxTarget);

    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 4),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(20),
        child: BackdropFilter(
          filter: ImageFilter.blur(sigmaX: 14, sigmaY: 14),
          child: Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              gradient: LinearGradient(
                colors: [
                  accent.withValues(alpha: 0.16),
                  Colors.white.withValues(alpha: 0.85),
                ],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: Colors.white, width: 1.4),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Icon(Icons.card_giftcard_rounded, color: accent, size: 20),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        remaining <= 0
                            ? tr('All Tiered Gifts Unlocked!')
                            : tr('Add {0} more to unlock free gifts', [AppTheme.formatMoney(remaining)]),
                        style: const TextStyle(
                          fontSize: 13,
                          fontWeight: FontWeight.w900,
                          color: AppTheme.ink,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                ClipRRect(
                  borderRadius: BorderRadius.circular(99),
                  child: LinearProgressIndicator(
                    value: progress,
                    minHeight: 7,
                    backgroundColor: Colors.white,
                    valueColor: AlwaysStoppedAnimation<Color>(accent),
                  ),
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    for (final t in tiers)
                      Expanded(
                        child: Container(
                          margin: const EdgeInsets.only(right: 6),
                          padding: const EdgeInsets.symmetric(
                            horizontal: 8,
                            vertical: 6,
                          ),
                          decoration: BoxDecoration(
                            color: Colors.white.withValues(alpha: 0.85),
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                '${AppCurrency.symbol}${t['threshold'] ?? 499}',
                                style: TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w900,
                                  color: accent,
                                ),
                              ),
                              Text(
                                (t['label'] ?? tr('Reward')).toString(),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 10.5,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ],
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
  }

  static Color _hex(dynamic v, Color fallback) {
    final t = (v ?? '').toString().replaceAll('#', '').trim();
    if (t.length != 6 && t.length != 8) return fallback;
    final n = int.tryParse(t, radix: 16);
    if (n == null) return fallback;
    return Color(t.length == 6 ? 0xFF000000 | n : n);
  }

}

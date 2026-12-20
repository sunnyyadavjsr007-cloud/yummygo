part of '../home_layout_renderer.dart';

/// Exact 1:1 mirror of HyperCom's _GiftTiers:
/// 3D outlined "GIFT AT" header + silver/gold coin + wings, 3 frosted pastel glassmorphism
/// tier cards with 3D blue gift box & active bottom glow liner, and Eligible Gifts product rail.
class _GiftTiersView extends StatefulWidget {
  const _GiftTiersView({
    required this.sec,
    required this.service,
    required this.onOpenProduct,
  });

  final HomeLayoutSection sec;
  final String service;
  final ValueChanged<ProductItem> onOpenProduct;

  @override
  State<_GiftTiersView> createState() => _GiftTiersViewState();
}

class _GiftTiersViewState extends State<_GiftTiersView> {
  int _selected = 0;

  static String _rangeLabel(double min, double? max) {
    final minStr = '${AppCurrency.symbol}${min.round()}';
    if (max == null || max <= 0) return '$minStr+';
    return '$minStr–${AppCurrency.symbol}${max.round()}';
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    final tiers = widget.sec.items;
    if (tiers.isEmpty) return const SizedBox.shrink();

    final idx = _selected.clamp(0, tiers.length - 1);
    final activeTier = tiers[idx];
    final subtotal = cart.subtotal;

    final cfg = widget.sec.config;
    final headerTitle = (cfg['header_title'] ?? 'GIFT AT').toString();
    final iconType = (cfg['header_icon_type'] ?? 'silver_coin').toString();
    final badgeText = (cfg['header_badge_text'] ?? '${AppCurrency.symbol}1')
        .toString();
    final headlineStyle = (cfg['header_headline_style'] ?? '3d_outlined')
        .toString();
    final customIcon = ApiConfig.resolveMedia(cfg['header_custom_icon']);
    final showWings = cfg['show_wings'] != false;
    final showRail = cfg['show_rail'] != false;
    final bgColor = HomeLayoutRenderer._hex(
      cfg['background_color'],
      Colors.white,
    );

    final activeMin = double.tryParse('${activeTier['min_amount'] ?? 0}') ?? 0;
    final activeMax = double.tryParse('${activeTier['max_amount'] ?? ''}');
    final activeOffer =
        double.tryParse('${activeTier['offer_price'] ?? 1}') ?? 1;
    final activeRange = _rangeLabel(activeMin, activeMax);
    final activeUnlocked = subtotal >= activeMin;

    final rawProducts = (activeTier['products'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();

    final giftProducts = rawProducts.map((p) {
      final base = ProductItem.fromJson(p);
      final offer =
          double.tryParse('${p['gift_offer_price'] ?? activeOffer}') ??
          activeOffer;
      final orig =
          double.tryParse('${p['original_price'] ?? base.mrp}') ?? base.mrp;
      return ProductItem(
        id: base.id,
        restaurantId: base.restaurantId,
        restaurantName: base.restaurantName,
        name: base.name,
        price: offer,
        mrp: orig > offer ? orig : base.mrp,
        unit: base.unit,
        description: base.description,
        image: base.image,
        rating: base.rating,
        isVeg: base.isVeg,
        inStock: base.inStock,
        eta: base.eta,
      );
    }).toList();

    return Container(
      color: bgColor,
      padding: const EdgeInsets.only(top: 12, bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // 1. Dynamic 3D Outlined Header ("GIFT AT" + ₹1 coin + wings)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 14),
            child: _HypercomGiftHeader(
              title: headerTitle,
              iconType: iconType,
              badgeText: badgeText,
              headlineStyle: headlineStyle,
              customIcon: customIcon,
              showWings: showWings,
            ),
          ),

          // 2. Pastel Glassmorphism Tier Cards (up to 3 across)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12),
            child: Row(
              children: [
                for (var i = 0; i < tiers.length && i < 3; i++) ...[
                  if (i > 0) const SizedBox(width: 8),
                  Expanded(
                    child: _HypercomGiftTierCard(
                      theme:
                          (tiers[i]['theme'] ??
                                  const ['yellow', 'pink', 'green'][i % 3])
                              .toString(),
                      minAmount:
                          double.tryParse('${tiers[i]['min_amount'] ?? 0}') ??
                          0,
                      maxAmount: double.tryParse(
                        '${tiers[i]['max_amount'] ?? ''}',
                      ),
                      offerPrice:
                          double.tryParse('${tiers[i]['offer_price'] ?? 1}') ??
                          1,
                      selected: i == idx,
                      unlocked:
                          subtotal >=
                          (double.tryParse('${tiers[i]['min_amount'] ?? 0}') ??
                              0),
                      onTap: () => setState(() => _selected = i),
                    ),
                  ),
                ],
              ],
            ),
          ),

          // 3. Eligible Gifts Product Rail
          if (showRail) ...[
            const SizedBox(height: 14),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          tr('Eligible Gifts • {0}', [activeRange]),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 13.5,
                            fontWeight: FontWeight.w800,
                            color: Color(0xFF0F172A),
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          activeUnlocked
                              ? tr('Unlocked! Pick your gift at {0}{1}', [AppCurrency.symbol, activeOffer.round()])
                              : tr('Shop {0}{1} more to unlock at {2}{3}', [AppCurrency.symbol, (activeMin - subtotal).ceil(), AppCurrency.symbol, activeOffer.round()]),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            fontSize: 11.5,
                            fontWeight: FontWeight.w600,
                            color: activeUnlocked
                                ? const Color(0xFF047857)
                                : const Color(0xFFB45309),
                          ),
                        ),
                      ],
                    ),
                  ),
                  if (giftProducts.isNotEmpty)
                    InkWell(
                      borderRadius: BorderRadius.circular(20),
                      onTap: () => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => _GiftTiersViewAllScreen(
                            sec: widget.sec,
                            initialIndex: idx,
                            service: widget.service,
                            onOpenProduct: widget.onOpenProduct,
                          ),
                        ),
                      ),
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 10,
                          vertical: 5,
                        ),
                        decoration: BoxDecoration(
                          color: const Color(0xFFD1FAE5),
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              tr('View all'),
                              style: TextStyle(
                                fontSize: 11.5,
                                fontWeight: FontWeight.w800,
                                color: Color(0xFF047857),
                              ),
                            ),
                            SizedBox(width: 2),
                            Icon(
                              Icons.chevron_right_rounded,
                              size: 16,
                              color: Color(0xFF047857),
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(height: 8),
            if (giftProducts.isNotEmpty)
              SizedBox(
                height: HypercomProductCard.railHeight(
                  width: 148,
                  designConfig: widget.sec.productCardDesign,
                ),
                child: ListView.separated(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                  itemCount: giftProducts.length,
                  separatorBuilder: (_, _) => const SizedBox(width: 10),
                  itemBuilder: (_, i) {
                    final gp = giftProducts[i];
                    return SizedBox(
                      width: 148,
                      child: HypercomProductCard(
                        product: gp,
                        designConfig: widget.sec.productCardDesign,
                        quantity: cart.quantityOf(gp.id),
                        onQuantityChanged: (q) {
                          if (!activeUnlocked && q > cart.quantityOf(gp.id)) {
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(
                                content: Text(
                                  tr('Shop {0}{1} more to unlock this gift at {2}{3}', [AppCurrency.symbol, (activeMin - subtotal).ceil(), AppCurrency.symbol, activeOffer.round()]),
                                ),
                                duration: const Duration(seconds: 2),
                              ),
                            );
                            return;
                          }
                          cart.setQuantity(gp, q, serviceType: widget.service);
                        },
                        onTap: () => widget.onOpenProduct(gp),
                      ),
                    );
                  },
                ),
              )
            else
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 12,
                  ),
                  decoration: BoxDecoration(
                    color: const Color(0xFFF8FAFC),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: const Color(0xFFE2E8F0)),
                  ),
                  child: Text(
                    tr('No eligible gift products configured for {0} yet.', [activeRange]),
                    style: const TextStyle(
                      fontSize: 12,
                      color: Color(0xFF64748B),
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ),
              ),
          ],
        ],
      ),
    );
  }
}

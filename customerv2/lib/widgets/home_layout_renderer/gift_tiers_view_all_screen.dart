part of '../home_layout_renderer.dart';

class _GiftTiersViewAllScreen extends StatefulWidget {
  const _GiftTiersViewAllScreen({
    required this.sec,
    required this.initialIndex,
    required this.service,
    required this.onOpenProduct,
  });

  final HomeLayoutSection sec;
  final int initialIndex;
  final String service;
  final ValueChanged<ProductItem> onOpenProduct;

  @override
  State<_GiftTiersViewAllScreen> createState() =>
      _GiftTiersViewAllScreenState();
}

class _GiftTiersViewAllScreenState extends State<_GiftTiersViewAllScreen> {
  late int _selected = widget.initialIndex;

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    final tiers = widget.sec.items;
    if (tiers.isEmpty) {
      return Scaffold(
        appBar: AppBar(title: Text(tr('Eligible Gifts'))),
        body: Center(child: Text(tr('No gift offers available.'))),
      );
    }
    final idx = _selected.clamp(0, tiers.length - 1);
    final active = tiers[idx];
    final min = double.tryParse('${active['min_amount'] ?? 0}') ?? 0;
    final offer = double.tryParse('${active['offer_price'] ?? 1}') ?? 1;
    final unlocked = cart.subtotal >= min;
    final rawProducts = (active['products'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final giftProducts = rawProducts.map((p) {
      final base = ProductItem.fromJson(p);
      final gp = double.tryParse('${p['gift_offer_price'] ?? offer}') ?? offer;
      final orig =
          double.tryParse('${p['original_price'] ?? base.mrp}') ?? base.mrp;
      return ProductItem(
        id: base.id,
        restaurantId: base.restaurantId,
        restaurantName: base.restaurantName,
        name: base.name,
        price: gp,
        mrp: orig > gp ? orig : base.mrp,
        unit: base.unit,
        description: base.description,
        image: base.image,
        rating: base.rating,
        isVeg: base.isVeg,
        inStock: base.inStock,
        eta: base.eta,
      );
    }).toList();

    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        title: Text(
          tr('Eligible Gifts'),
          style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16),
        ),
      ),
      body: Column(
        children: [
          SizedBox(
            height: 44,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
              itemCount: tiers.length,
              separatorBuilder: (_, _) => const SizedBox(width: 8),
              itemBuilder: (_, i) {
                final t = tiers[i];
                final tMin = double.tryParse('${t['min_amount'] ?? 0}') ?? 0;
                final tMax = double.tryParse('${t['max_amount'] ?? ''}');
                final label = tMax == null || tMax <= 0
                    ? '${AppCurrency.symbol}${tMin.round()}+'
                    : '${AppCurrency.symbol}${tMin.round()}–${AppCurrency.symbol}${tMax.round()}';
                final on = i == idx;
                return GestureDetector(
                  onTap: () => setState(() => _selected = i),
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 14),
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      color: on ? AppTheme.qcGreen : const Color(0xFFF1F5F9),
                      borderRadius: BorderRadius.circular(99),
                    ),
                    child: Text(
                      label,
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w800,
                        color: on ? Colors.white : const Color(0xFF334155),
                      ),
                    ),
                  ),
                );
              },
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 6, 14, 8),
            child: Align(
              alignment: Alignment.centerLeft,
              child: Text(
                unlocked
                    ? tr('Unlocked! Pick your gift at {0}{1}', [AppCurrency.symbol, offer.round()])
                    : tr('Shop {0}{1} more to unlock at {2}{3}', [AppCurrency.symbol, (min - cart.subtotal).ceil(), AppCurrency.symbol, offer.round()]),
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: unlocked
                      ? const Color(0xFF047857)
                      : const Color(0xFFB45309),
                ),
              ),
            ),
          ),
          Expanded(
            child: LayoutBuilder(
              builder: (ctx, box) {
                final cols = HypercomProductCard.responsiveColumns(
                  box.maxWidth,
                  minCardWidth: 162,
                );
                return GridView.builder(
                  padding: const EdgeInsets.fromLTRB(14, 4, 14, 24),
                  gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: cols,
                    mainAxisSpacing: 10,
                    crossAxisSpacing: 10,
                    childAspectRatio: HypercomProductCard.gridAspectRatio(
                      availableWidth: box.maxWidth,
                      columns: cols,
                      horizontalPadding: 14,
                      spacing: 10,
                      designConfig: widget.sec.productCardDesign,
                    ),
                  ),
                  itemCount: giftProducts.length,
                  itemBuilder: (_, i) {
                    final gp = giftProducts[i];
                    return HypercomProductCard(
                      product: gp,
                      designConfig: widget.sec.productCardDesign,
                      quantity: cart.quantityOf(gp.id),
                      onQuantityChanged: (q) {
                        if (!unlocked && q > cart.quantityOf(gp.id)) {
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(
                              content: Text(
                                tr('Shop {0}{1} more to unlock this gift at {2}{3}', [AppCurrency.symbol, (min - cart.subtotal).ceil(), AppCurrency.symbol, offer.round()]),
                              ),
                              duration: const Duration(seconds: 2),
                            ),
                          );
                          return;
                        }
                        cart.setQuantity(gp, q, serviceType: widget.service);
                      },
                      onTap: () => widget.onOpenProduct(gp),
                    );
                  },
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

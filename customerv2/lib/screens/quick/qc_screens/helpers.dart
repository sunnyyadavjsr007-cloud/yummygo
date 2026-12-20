part of '../qc_screens.dart';

const Map<String, dynamic> _biggestDiscountCardDesignFallback = {
  'layout_mode': 'auto',
  'container': {
    'radius': 16,
    'background': '#FFFFFF',
    'border_color': '#F59E0B',
    'border_width': 1.5,
    'padding': 9,
    'shadow': 'sm',
  },
  'image': {
    'aspect': 'square',
    'badge_bg': '#DC2626',
    'badge_style': 'subtle',
    'show_eta': true,
    'eta_bg': '#FEF3C7',
    'eta_color': '#B45309',
  },
  'typography': {
    'title_color': '#0F172A',
    'price_color': '#DC2626',
    'title_lines': 2,
    'show_pack': true,
  },
  'button': {
    'type': 'full',
    'label': 'BUY NOW',
    'bg': '#2563EB',
    'text_color': '#FFFFFF',
    'radius': 10,
    'height': 30,
  },
};

Map<String, dynamic>? _extractBiggestDiscountDesign(HomeLayoutResponse layout) {
  for (final s in layout.sections) {
    if (s.title.toLowerCase().contains('discount') &&
        s.productCardDesign.isNotEmpty) {
      return s.productCardDesign;
    }
  }
  return null;
}

/// Exact HyperCom Full-Screen Swipeable Product Sheet (PageView.builder across shelf/grid products).
Future<void> showQcProductDetailSheet(
  BuildContext context,
  List<ProductItem> products,
  int initialIndex, {
  String serviceSlug = 'grocery',
}) {
  if (products.isEmpty) return Future.value();
  final safeIdx = initialIndex.clamp(0, products.length - 1);
  final pageCtrl = PageController(initialPage: safeIdx);

  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    isDismissible: true,
    enableDrag: true,
    backgroundColor: Colors.transparent,
    builder: (ctx) => Consumer<CartProvider>(
      builder: (context, cart, _) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.80,
        maxChildSize: 0.94,
        minChildSize: 0.45,
        builder: (_, scrollCtrl) => Container(
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
          ),
          child: PageView.builder(
            controller: pageCtrl,
            itemCount: products.length,
            itemBuilder: (_, idx) {
              final product = products[idx];
              final qty = cart.quantityOf(product.id);
              return Column(
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 10, 12, 4),
                    child: Stack(
                      alignment: Alignment.center,
                      children: [
                        Container(
                          width: 40,
                          height: 4,
                          decoration: BoxDecoration(
                            color: Colors.black.withValues(alpha: 0.14),
                            borderRadius: BorderRadius.circular(99),
                          ),
                        ),
                        Align(
                          alignment: Alignment.centerRight,
                          child: GestureDetector(
                            behavior: HitTestBehavior.opaque,
                            onTap: () => Navigator.of(ctx).pop(),
                            child: Container(
                              width: 32,
                              height: 32,
                              decoration: BoxDecoration(
                                color: const Color(0xFFF1F5F9),
                                shape: BoxShape.circle,
                                border: Border.all(
                                  color: const Color(0xFFE2E8F0),
                                ),
                              ),
                              child: const Icon(
                                Icons.close_rounded,
                                size: 17,
                                color: Color(0xFF475569),
                              ),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                  Expanded(
                    child: ListView(
                      controller: scrollCtrl,
                      padding: const EdgeInsets.fromLTRB(16, 8, 16, 20),
                      children: [
                        Container(
                          height: 230,
                          decoration: BoxDecoration(
                            color: const Color(0xFFF8FAFC),
                            borderRadius: BorderRadius.circular(18),
                          ),
                          child: Stack(
                            children: [
                              Center(child: _ProductGallery(product: product)),
                              if (product.discountPercent > 0)
                                Positioned(
                                  top: 12,
                                  left: 12,
                                  child: Container(
                                    padding: const EdgeInsets.symmetric(
                                      horizontal: 9,
                                      vertical: 4,
                                    ),
                                    decoration: BoxDecoration(
                                      color: AppTheme.qcGreen,
                                      borderRadius: BorderRadius.circular(8),
                                    ),
                                    child: Text(
                                      tr('{0}% OFF', [product.discountPercent]),
                                      style: const TextStyle(
                                        color: Colors.white,
                                        fontSize: 11,
                                        fontWeight: FontWeight.w900,
                                      ),
                                    ),
                                  ),
                                ),
                              if (products.length > 1)
                                Positioned(
                                  bottom: 10,
                                  right: 12,
                                  child: Container(
                                    padding: const EdgeInsets.symmetric(
                                      horizontal: 8,
                                      vertical: 3,
                                    ),
                                    decoration: BoxDecoration(
                                      color: Colors.black.withValues(
                                        alpha: 0.55,
                                      ),
                                      borderRadius: BorderRadius.circular(99),
                                    ),
                                    child: Text(
                                      '${idx + 1} / ${products.length}',
                                      style: const TextStyle(
                                        color: Colors.white,
                                        fontSize: 10.5,
                                        fontWeight: FontWeight.w800,
                                      ),
                                    ),
                                  ),
                                ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 14),
                        Row(
                          children: [
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 8,
                                vertical: 4,
                              ),
                              decoration: BoxDecoration(
                                color: const Color(0xFFEAF7EF),
                                borderRadius: BorderRadius.circular(8),
                              ),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  const Icon(
                                    Icons.bolt_rounded,
                                    size: 14,
                                    color: AppTheme.qcGreen,
                                  ),
                                  const SizedBox(width: 2),
                                  Text(
                                    product.eta ?? tr('10-15 mins'),
                                    style: const TextStyle(
                                      color: AppTheme.qcGreen,
                                      fontSize: 11.5,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            if (product.unit?.isNotEmpty == true) ...[
                              const SizedBox(width: 8),
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 9,
                                  vertical: 4,
                                ),
                                decoration: BoxDecoration(
                                  color: const Color(0xFFF1F5F9),
                                  borderRadius: BorderRadius.circular(8),
                                ),
                                child: Text(
                                  product.unit!,
                                  style: const TextStyle(
                                    fontSize: 11.5,
                                    fontWeight: FontWeight.w700,
                                    color: AppTheme.ink,
                                  ),
                                ),
                              ),
                            ],
                          ],
                        ),
                        const SizedBox(height: 10),
                        Text(
                          product.name,
                          style: const TextStyle(
                            fontSize: 19,
                            fontWeight: FontWeight.w900,
                            color: AppTheme.ink,
                          ),
                        ),
                        const SizedBox(height: 8),
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.baseline,
                          textBaseline: TextBaseline.alphabetic,
                          children: [
                            Text(
                              AppTheme.formatMoney(product.price),
                              style: const TextStyle(
                                fontSize: 20,
                                fontWeight: FontWeight.w900,
                                color: AppTheme.ink,
                              ),
                            ),
                            if (product.mrp > product.price) ...[
                              const SizedBox(width: 8),
                              Text(
                                tr('MRP {0}', [AppTheme.formatMoney(product.mrp)]),
                                style: const TextStyle(
                                  fontSize: 13.5,
                                  color: AppTheme.muted,
                                  decoration: TextDecoration.lineThrough,
                                ),
                              ),
                            ],
                          ],
                        ),
                        if (product.description?.isNotEmpty == true) ...[
                          const SizedBox(height: 14),
                          Text(
                            tr('Product Details'),
                            style: TextStyle(
                              fontSize: 14,
                              fontWeight: FontWeight.w900,
                            ),
                          ),
                          const SizedBox(height: 6),
                          Text(
                            product.description!,
                            style: const TextStyle(
                              fontSize: 13,
                              color: AppTheme.muted,
                              height: 1.5,
                            ),
                          ),
                        ],
                        if (product.specs.isNotEmpty) ...[
                          const SizedBox(height: 16),
                          Text(
                            tr('Product details'),
                            key: const Key('productSpecsTitle'),
                            style: const TextStyle(
                              fontSize: 14,
                              fontWeight: FontWeight.w900,
                              color: AppTheme.ink,
                            ),
                          ),
                          const SizedBox(height: 6),
                          for (final s in product.specs)
                            Padding(
                              padding: const EdgeInsets.symmetric(vertical: 5),
                              child: Row(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Expanded(
                                    flex: 4,
                                    child: Text(
                                      s.$1,
                                      style: const TextStyle(fontSize: 12.5, color: AppTheme.muted),
                                    ),
                                  ),
                                  Expanded(
                                    flex: 6,
                                    child: Text(
                                      s.$2,
                                      textAlign: TextAlign.end,
                                      style: const TextStyle(
                                        fontSize: 12.5,
                                        fontWeight: FontWeight.w700,
                                        color: AppTheme.ink,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                        ],
                      ],
                    ),
                  ),
                  SafeArea(
                    top: false,
                    child: Container(
                      padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                      decoration: const BoxDecoration(
                        color: Colors.white,
                        border: Border(top: BorderSide(color: AppTheme.border)),
                      ),
                      child: Row(
                        children: [
                          Column(
                            mainAxisSize: MainAxisSize.min,
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                AppTheme.formatMoney(product.price),
                                style: const TextStyle(
                                  fontSize: 17,
                                  fontWeight: FontWeight.w900,
                                ),
                              ),
                              if (product.unit?.isNotEmpty == true)
                                Text(
                                  product.unit!,
                                  style: const TextStyle(
                                    fontSize: 11,
                                    color: AppTheme.muted,
                                  ),
                                ),
                            ],
                          ),
                          const SizedBox(width: 16),
                          Expanded(
                            child: qty == 0
                                ? FilledButton(
                                    onPressed: () => cart.setQuantity(
                                      product,
                                      1,
                                      serviceType: serviceSlug,
                                    ),
                                    style: FilledButton.styleFrom(
                                      backgroundColor: AppTheme.qcGreen,
                                      padding: const EdgeInsets.symmetric(
                                        vertical: 14,
                                      ),
                                      shape: RoundedRectangleBorder(
                                        borderRadius: BorderRadius.circular(14),
                                      ),
                                    ),
                                    child: Text(
                                      tr('Add to Bag'),
                                      style: TextStyle(
                                        fontSize: 15,
                                        fontWeight: FontWeight.w900,
                                      ),
                                    ),
                                  )
                                : Container(
                                    height: 48,
                                    decoration: BoxDecoration(
                                      color: AppTheme.qcGreen,
                                      borderRadius: BorderRadius.circular(14),
                                    ),
                                    child: Row(
                                      mainAxisAlignment:
                                          MainAxisAlignment.spaceEvenly,
                                      children: [
                                        IconButton(
                                          icon: const Icon(
                                            Icons.remove,
                                            color: Colors.white,
                                          ),
                                          onPressed: () => cart.setQuantity(
                                            product,
                                            qty - 1,
                                            serviceType: serviceSlug,
                                          ),
                                        ),
                                        Text(
                                          tr('{0} in bag', [qty]),
                                          style: const TextStyle(
                                            color: Colors.white,
                                            fontWeight: FontWeight.w900,
                                            fontSize: 15,
                                          ),
                                        ),
                                        IconButton(
                                          icon: const Icon(
                                            Icons.add,
                                            color: Colors.white,
                                          ),
                                          onPressed: () => cart.setQuantity(
                                            product,
                                            qty + 1,
                                            serviceType: serviceSlug,
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              );
            },
          ),
        ),
      ),
    ),
  );
}


/// The product's pictures, swipeable with dots when there are several; falls back to the main picture or an icon.
class _ProductGallery extends StatefulWidget {
  const _ProductGallery({required this.product});

  final ProductItem product;

  @override
  State<_ProductGallery> createState() => _ProductGalleryState();
}

class _ProductGalleryState extends State<_ProductGallery> {
  int _at = 0;

  @override
  Widget build(BuildContext context) {
    final p = widget.product;
    final pics = p.images.isNotEmpty ? p.images : [if (p.image != null) p.image!];
    Widget one(String url) => CachedNetworkImage(
      imageUrl: url,
      height: 200,
      fit: BoxFit.contain,
      errorWidget: (_, _, _) => const Icon(Icons.inventory_2_outlined, size: 48, color: AppTheme.muted),
    );
    if (pics.isEmpty) {
      return const Icon(Icons.inventory_2_outlined, size: 48, color: AppTheme.muted);
    }
    if (pics.length == 1) return one(pics.first);
    return Column(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        SizedBox(
          height: 200,
          child: PageView.builder(
            key: const Key('productGallery'),
            itemCount: pics.length,
            onPageChanged: (i) => setState(() => _at = i),
            itemBuilder: (_, i) => Center(child: one(pics[i])),
          ),
        ),
        const SizedBox(height: 4),
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            for (var i = 0; i < pics.length; i++)
              Container(
                width: i == _at ? 14 : 6,
                height: 6,
                margin: const EdgeInsets.symmetric(horizontal: 2),
                decoration: BoxDecoration(
                  color: i == _at ? AppTheme.qcGreen : const Color(0xFFCBD5E1),
                  borderRadius: BorderRadius.circular(99),
                ),
              ),
          ],
        ),
      ],
    );
  }
}

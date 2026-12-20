part of '../food_screens.dart';

/// Exact Swiggy Toing Dish Detail Bottom Sheet (floating dark × close button + full-bleed photo + ADD pill).
Future<void> showToingDishSheet(BuildContext context, ProductItem dish) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (ctx) => Consumer<CartProvider>(
      builder: (context, cart, _) {
        final qty = cart.quantityOf(dish.id);
        const pink = Color(0xFFD81B60);
        return Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            // Centered floating dark × close button
            GestureDetector(
              onTap: () => Navigator.of(ctx).pop(),
              child: Container(
                width: 40,
                height: 40,
                margin: const EdgeInsets.only(bottom: 10),
                decoration: BoxDecoration(
                  color: Colors.black.withValues(alpha: 0.72),
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.close_rounded,
                  color: Colors.white,
                  size: 22,
                ),
              ),
            ),
            Container(
              decoration: const BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
              ),
              clipBehavior: Clip.antiAlias,
              child: SafeArea(
                top: false,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    if (dish.image != null)
                      CachedNetworkImage(
                        imageUrl: dish.image!,
                        width: double.infinity,
                        height: 230,
                        fit: BoxFit.cover,
                        errorWidget: (_, _, _) => const SizedBox.shrink(),
                      ),
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 16, 16, 20),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    _VegSquareBadge(isVeg: dish.isVeg),
                                    const SizedBox(height: 6),
                                    Text(
                                      dish.name,
                                      style: const TextStyle(
                                        fontSize: 18,
                                        fontWeight: FontWeight.w900,
                                        color: AppTheme.ink,
                                      ),
                                    ),
                                    const SizedBox(height: 6),
                                    Row(
                                      children: [
                                        if (dish.mrp > dish.price) ...[
                                          Text(
                                            AppTheme.formatMoney(dish.mrp),
                                            style: const TextStyle(
                                              fontSize: 13.5,
                                              color: AppTheme.muted,
                                              decoration:
                                                  TextDecoration.lineThrough,
                                            ),
                                          ),
                                          const SizedBox(width: 6),
                                        ],
                                        Container(
                                          padding: const EdgeInsets.symmetric(
                                            horizontal: 8,
                                            vertical: 3,
                                          ),
                                          decoration: BoxDecoration(
                                            color: pink.withValues(alpha: 0.12),
                                            borderRadius: BorderRadius.circular(
                                              8,
                                            ),
                                          ),
                                          child: Text(
                                            AppTheme.formatMoney(dish.price),
                                            style: const TextStyle(
                                              fontSize: 15,
                                              fontWeight: FontWeight.w900,
                                              color: pink,
                                            ),
                                          ),
                                        ),
                                      ],
                                    ),
                                  ],
                                ),
                              ),
                              const SizedBox(width: 12),
                              qty == 0
                                  ? OutlinedButton(
                                      onPressed: () => cart.setQuantity(
                                        dish,
                                        1,
                                        serviceType: 'food',
                                      ),
                                      style: OutlinedButton.styleFrom(
                                        foregroundColor: pink,
                                        side: const BorderSide(
                                          color: pink,
                                          width: 1.5,
                                        ),
                                        shape: const StadiumBorder(),
                                        padding: const EdgeInsets.symmetric(
                                          horizontal: 26,
                                          vertical: 10,
                                        ),
                                      ),
                                      child: Text(
                                        tr('ADD'),
                                        style: TextStyle(
                                          fontWeight: FontWeight.w900,
                                          fontSize: 14,
                                        ),
                                      ),
                                    )
                                  : Container(
                                      decoration: BoxDecoration(
                                        color: pink,
                                        borderRadius: BorderRadius.circular(99),
                                      ),
                                      child: Row(
                                        mainAxisSize: MainAxisSize.min,
                                        children: [
                                          IconButton(
                                            icon: const Icon(
                                              Icons.remove,
                                              color: Colors.white,
                                              size: 18,
                                            ),
                                            onPressed: () => cart.setQuantity(
                                              dish,
                                              qty - 1,
                                              serviceType: 'food',
                                            ),
                                          ),
                                          Text(
                                            '$qty',
                                            style: const TextStyle(
                                              color: Colors.white,
                                              fontWeight: FontWeight.w900,
                                              fontSize: 14,
                                            ),
                                          ),
                                          IconButton(
                                            icon: const Icon(
                                              Icons.add,
                                              color: Colors.white,
                                              size: 18,
                                            ),
                                            onPressed: () => cart.setQuantity(
                                              dish,
                                              qty + 1,
                                              serviceType: 'food',
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                            ],
                          ),
                          const SizedBox(height: 8),
                          Row(
                            children: [
                              const Icon(
                                Icons.star_rounded,
                                size: 15,
                                color: Color(0xFF16A34A),
                              ),
                              const SizedBox(width: 4),
                              Text(
                                ((dish.rating ?? 0) > 0 ? dish.rating! : 4.5)
                                    .toStringAsFixed(1),
                                style: const TextStyle(
                                  fontWeight: FontWeight.w900,
                                  color: Color(0xFF16A34A),
                                  fontSize: 13,
                                ),
                              ),
                            ],
                          ),
                          if (dish.description?.isNotEmpty == true) ...[
                            const SizedBox(height: 10),
                            Text(
                              dish.description!,
                              style: const TextStyle(
                                fontSize: 13,
                                color: AppTheme.muted,
                                height: 1.45,
                              ),
                            ),
                          ],
                        ],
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
  );
}

part of '../food_screens.dart';

/// Sample-matched 2-column Restaurant Dish Card:
/// Square rounded photo, optional Popular pill, bottom-left rating badge,
/// bottom-right circular pink '+' button (turns into stepper when qty > 0),
/// inline Veg/Non-Veg icon + dish name, strikethrough MRP + pink price pill,
/// and 'Our app: X% lower' when real discount > 0.
class _RestaurantGridDishCard extends StatelessWidget {
  const _RestaurantGridDishCard({
    required this.item,
    required this.qty,
    required this.onTap,
    required this.onSetQty,
  });

  final ProductItem item;
  final int qty;
  final VoidCallback onTap;
  final ValueChanged<int> onSetQty;

  @override
  Widget build(BuildContext context) {
    const pink = Color(0xFFE0008C);
    final ratingVal = item.rating ?? 0;
    final hasRating = ratingVal > 0;
    final ratingColor = ratingVal >= 3.5
        ? const Color(0xFF15803D)
        : const Color(0xFFD97706);

    return GestureDetector(
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Square-ish Dish Image with Badges + '+' Button
          AspectRatio(
            aspectRatio: 1.15,
            child: Stack(
              children: [
                Positioned.fill(
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(14),
                    child: item.image != null
                        ? CachedNetworkImage(
                            imageUrl: item.image!,
                            fit: BoxFit.cover,
                            errorWidget: (_, _, _) => _dishPlaceholder(),
                          )
                        : _dishPlaceholder(),
                  ),
                ),

                // Top-left "Popular" pill if bestseller/recommended
                if (item.isBestseller || item.isRecommended)
                  Positioned(
                    top: 6,
                    left: 6,
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 7,
                        vertical: 2,
                      ),
                      decoration: BoxDecoration(
                        color: Colors.white.withValues(alpha: 0.94),
                        borderRadius: BorderRadius.circular(99),
                        boxShadow: [
                          BoxShadow(
                            color: Colors.black.withValues(alpha: 0.08),
                            blurRadius: 5,
                          ),
                        ],
                      ),
                      child: Text(
                        tr('Popular'),
                        style: TextStyle(
                          fontSize: 9.5,
                          fontWeight: FontWeight.w700,
                          color: Color(0xFF15803D),
                        ),
                      ),
                    ),
                  ),

                // Bottom-left Rating Badge
                if (hasRating)
                  Positioned(
                    left: 0,
                    bottom: 0,
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 5,
                        vertical: 2,
                      ),
                      decoration: BoxDecoration(
                        color: Colors.white.withValues(alpha: 0.95),
                        borderRadius: const BorderRadius.only(
                          topRight: Radius.circular(8),
                          bottomLeft: Radius.circular(13),
                        ),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(
                            Icons.star_rounded,
                            size: 11,
                            color: ratingColor,
                          ),
                          const SizedBox(width: 2),
                          Text(
                            ratingVal.toStringAsFixed(1),
                            style: TextStyle(
                              fontSize: 10,
                              fontWeight: FontWeight.w800,
                              color: ratingColor,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),

                // Bottom-right Circular '+' Button OR Compact Qty Stepper
                Positioned(
                  right: 6,
                  bottom: 6,
                  child: qty == 0
                      ? GestureDetector(
                          onTap: () => onSetQty(1),
                          child: Container(
                            width: 30,
                            height: 30,
                            decoration: BoxDecoration(
                              color: Colors.white,
                              shape: BoxShape.circle,
                              border: Border.all(
                                color: const Color(0xFFF472B6),
                                width: 1.4,
                              ),
                              boxShadow: [
                                BoxShadow(
                                  color: Colors.black.withValues(alpha: 0.14),
                                  blurRadius: 6,
                                  offset: const Offset(0, 2),
                                ),
                              ],
                            ),
                            child: const Icon(
                              Icons.add_rounded,
                              color: pink,
                              size: 18,
                            ),
                          ),
                        )
                      : Container(
                          height: 28,
                          decoration: BoxDecoration(
                            color: pink,
                            borderRadius: BorderRadius.circular(99),
                            boxShadow: [
                              BoxShadow(
                                color: pink.withValues(alpha: 0.28),
                                blurRadius: 6,
                                offset: const Offset(0, 2),
                              ),
                            ],
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              InkWell(
                                onTap: () => onSetQty(qty - 1),
                                child: const Padding(
                                  padding: EdgeInsets.symmetric(
                                    horizontal: 6,
                                    vertical: 3,
                                  ),
                                  child: Icon(
                                    Icons.remove_rounded,
                                    color: Colors.white,
                                    size: 14,
                                  ),
                                ),
                              ),
                              Text(
                                '$qty',
                                style: const TextStyle(
                                  color: Colors.white,
                                  fontWeight: FontWeight.w800,
                                  fontSize: 11.5,
                                ),
                              ),
                              InkWell(
                                onTap: () => onSetQty(qty + 1),
                                child: const Padding(
                                  padding: EdgeInsets.symmetric(
                                    horizontal: 6,
                                    vertical: 3,
                                  ),
                                  child: Icon(
                                    Icons.add_rounded,
                                    color: Colors.white,
                                    size: 14,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                ),
              ],
            ),
          ),

          const SizedBox(height: 5),

          // Veg/Non-Veg Square Badge + Dish Name
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Padding(
                padding: const EdgeInsets.only(top: 1.5),
                child: _VegSquareBadge(isVeg: item.isVeg, size: 12),
              ),
              const SizedBox(width: 4),
              Expanded(
                child: Text(
                  item.name,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                    color: Color(0xFF0F172A),
                    height: 1.18,
                  ),
                ),
              ),
            ],
          ),

          const SizedBox(height: 4),

          // Price Row: Strikethrough MRP + Soft Pink Price Pill
          Row(
            children: [
              if (item.mrp > item.price) ...[
                Text(
                  AppTheme.formatMoney(item.mrp),
                  style: const TextStyle(
                    fontSize: 10.5,
                    color: Color(0xFF94A3B8),
                    fontWeight: FontWeight.w500,
                    decoration: TextDecoration.lineThrough,
                  ),
                ),
                const SizedBox(width: 4),
              ],
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 6,
                  vertical: 1.5,
                ),
                decoration: BoxDecoration(
                  color: const Color(0xFFFCE7F3),
                  borderRadius: BorderRadius.circular(99),
                ),
                child: Text(
                  AppTheme.formatMoney(item.price),
                  style: const TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w800,
                    color: Color(0xFFD9007B),
                  ),
                ),
              ),
            ],
          ),

          if (item.discountPercent > 0) ...[
            const SizedBox(height: 2.5),
            Text(
              tr('Our app: {0}% lower', [item.discountPercent]),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontSize: 9.8,
                fontWeight: FontWeight.w700,
                color: Color(0xFFD9007B),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _dishPlaceholder() {
    return Container(
      color: const Color(0xFFFFF1F2),
      alignment: Alignment.center,
      child: const Icon(
        Icons.fastfood_rounded,
        color: Color(0xFFE0008C),
        size: 32,
      ),
    );
  }
}

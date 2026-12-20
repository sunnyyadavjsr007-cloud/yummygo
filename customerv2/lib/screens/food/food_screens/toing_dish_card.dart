part of '../food_screens.dart';

class _ToingDishCard extends StatelessWidget {
  const _ToingDishCard({
    required this.dish,
    required this.quantity,
    required this.onTap,
    required this.onChangeQty,
  });

  final ProductItem dish;
  final int quantity;
  final VoidCallback onTap;
  final ValueChanged<int> onChangeQty;

  static const _toingPink = Color(0xFFD81B60);

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: SizedBox(
        width: 138,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // Square rounded dish photo with ★ rating badge & circular + button
            SizedBox(
              width: 138,
              height: 138,
              child: Stack(
                children: [
                  Positioned.fill(
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(18),
                      child: dish.image != null
                          ? CachedNetworkImage(
                              imageUrl: dish.image!,
                              fit: BoxFit.cover,
                              errorWidget: (_, _, _) => _dishPlaceholder(),
                            )
                          : _dishPlaceholder(),
                    ),
                  ),
                  // Top-left green rating pill
                  Positioned(
                    top: 8,
                    left: 8,
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 7,
                        vertical: 3,
                      ),
                      decoration: BoxDecoration(
                        color: Colors.white.withValues(alpha: 0.94),
                        borderRadius: BorderRadius.circular(99),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(
                            Icons.star_rounded,
                            size: 13,
                            color: Color(0xFF16A34A),
                          ),
                          const SizedBox(width: 2),
                          Text(
                            ((dish.rating ?? 0) > 0 ? dish.rating! : 4.4)
                                .toStringAsFixed(1),
                            style: const TextStyle(
                              fontSize: 11,
                              fontWeight: FontWeight.w900,
                              color: Color(0xFF16A34A),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                  // Bottom-right circular + or stepper
                  Positioned(
                    right: 8,
                    bottom: 8,
                    child: quantity == 0
                        ? GestureDetector(
                            onTap: () => onChangeQty(1),
                            child: Container(
                              width: 34,
                              height: 34,
                              decoration: BoxDecoration(
                                color: Colors.white,
                                shape: BoxShape.circle,
                                border: Border.all(
                                  color: _toingPink.withValues(alpha: 0.55),
                                  width: 1.5,
                                ),
                                boxShadow: [
                                  BoxShadow(
                                    color: Colors.black.withValues(alpha: 0.14),
                                    blurRadius: 6,
                                  ),
                                ],
                              ),
                              child: const Icon(
                                Icons.add_rounded,
                                color: _toingPink,
                                size: 22,
                              ),
                            ),
                          )
                        : Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 6,
                              vertical: 4,
                            ),
                            decoration: BoxDecoration(
                              color: _toingPink,
                              borderRadius: BorderRadius.circular(99),
                            ),
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                GestureDetector(
                                  onTap: () => onChangeQty(quantity - 1),
                                  child: const Icon(
                                    Icons.remove,
                                    color: Colors.white,
                                    size: 15,
                                  ),
                                ),
                                Padding(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 6,
                                  ),
                                  child: Text(
                                    '$quantity',
                                    style: const TextStyle(
                                      color: Colors.white,
                                      fontWeight: FontWeight.w900,
                                      fontSize: 12,
                                    ),
                                  ),
                                ),
                                GestureDetector(
                                  onTap: () => onChangeQty(quantity + 1),
                                  child: const Icon(
                                    Icons.add,
                                    color: Colors.white,
                                    size: 15,
                                  ),
                                ),
                              ],
                            ),
                          ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 6),
            Text(
              AppTheme.formatMoney(dish.price),
              style: const TextStyle(
                fontSize: 14.5,
                fontWeight: FontWeight.w900,
                color: AppTheme.ink,
              ),
            ),
            const SizedBox(height: 2),
            Row(
              children: [
                _VegSquareBadge(isVeg: dish.isVeg),
                const SizedBox(width: 4),
                Expanded(
                  child: Text(
                    dish.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 12.5,
                      fontWeight: FontWeight.w800,
                      color: AppTheme.ink,
                    ),
                  ),
                ),
              ],
            ),
            if (dish.restaurantName?.isNotEmpty == true)
              Text(
                dish.restaurantName!,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 11,
                  color: AppTheme.muted,
                  fontWeight: FontWeight.w500,
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _dishPlaceholder() => Container(
    color: const Color(0xFFFFF1EE),
    child: const Icon(
      Icons.fastfood_rounded,
      color: AppTheme.foodCoral,
      size: 38,
    ),
  );
}

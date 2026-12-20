part of '../food_screens.dart';

class _ToingRestaurantCard extends StatelessWidget {
  const _ToingRestaurantCard({
    required this.data,
    required this.accent,
    required this.onOpenRestaurant,
    required this.onOpenDish,
  });

  final Map<String, dynamic> data;
  final Color accent;
  final VoidCallback onOpenRestaurant;
  final ValueChanged<ProductItem> onOpenDish;

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    final name = (data['name'] ?? tr('Restaurant')).toString();
    final rating = double.tryParse('${data['rating'] ?? ''}');
    final hasRating = rating != null && rating > 0;
    var eta = '${data['delivery_time'] ?? ''}'.trim();
    if (RegExp(r'^\d+$').hasMatch(eta)) eta = tr('{0} mins', [eta]);
    final km = double.tryParse('${data['distance_km'] ?? ''}');
    var cuisines = '${data['cuisines'] ?? data['cuisine_type'] ?? ''}'.trim();
    // Older API builds returned cuisine IDs ("4, 6, 10"); never show those.
    if (RegExp(r'^[\d,\s]*$').hasMatch(cuisines)) cuisines = '';
    final minPrice = data['min_price'];
    final rawDishes = data['top_dishes'] as List? ?? const [];
    final dishes = rawDishes
        .whereType<Map>()
        .map((e) => ProductItem.fromJson(Map<String, dynamic>.from(e)))
        .toList();
    final img = ApiConfig.resolveMedia(data['image'] ?? data['logo']);
    final rawTag = data['tag'];
    final tagImg = ApiConfig.resolveMedia(
      data['tag_image'] ?? (rawTag is Map ? rawTag['image'] : null),
    );

    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 0, 14, 14),
      child: Stack(
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(20),
            child: BackdropFilter(
              filter: ImageFilter.blur(sigmaX: 12, sigmaY: 12),
              child: Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(20),
                  border: Border.all(color: const Color(0xFFE5E7EB), width: 1.8),
                  boxShadow: [
                    BoxShadow(
                      color: Colors.black.withValues(alpha: 0.04),
                      blurRadius: 12,
                      offset: const Offset(0, 4),
                    ),
                  ],
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    GestureDetector(
                      onTap: onOpenRestaurant,
                      child: Padding(
                        padding: EdgeInsets.only(right: tagImg != null ? 54 : 0),
                        child: Row(
                    children: [
                      // Every card has the same 64px thumbnail slot, with a branded fallback.
                      ClipRRect(
                        borderRadius: BorderRadius.circular(14),
                        child: SizedBox(
                          width: 64,
                          height: 64,
                          child: img == null
                              ? _RestaurantThumbFallback(
                                  name: name,
                                  accent: accent,
                                )
                              : CachedNetworkImage(
                                  imageUrl: img,
                                  fit: BoxFit.cover,
                                  placeholder: (_, _) =>
                                      _RestaurantThumbFallback(
                                        name: name,
                                        accent: accent,
                                      ),
                                  errorWidget: (_, _, _) =>
                                      _RestaurantThumbFallback(
                                        name: name,
                                        accent: accent,
                                      ),
                                ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontSize: 16.5,
                                fontWeight: FontWeight.w900,
                                color: AppTheme.ink,
                              ),
                            ),
                            const SizedBox(height: 3),
                            Row(
                              children: [
                                Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 6,
                                    vertical: 2,
                                  ),
                                  decoration: BoxDecoration(
                                    color: hasRating
                                        ? const Color(0xFF16A34A)
                                        : const Color(0xFFE0F2FE),
                                    borderRadius: BorderRadius.circular(6),
                                  ),
                                  child: Row(
                                    mainAxisSize: MainAxisSize.min,
                                    children: [
                                      if (hasRating) ...[
                                        const Icon(
                                          Icons.star_rounded,
                                          size: 12,
                                          color: Colors.white,
                                        ),
                                        const SizedBox(width: 2),
                                      ],
                                      Text(
                                        hasRating
                                            ? rating.toStringAsFixed(1)
                                            : tr('New'),
                                        style: TextStyle(
                                          fontSize: 11,
                                          fontWeight: FontWeight.w900,
                                          color: hasRating
                                              ? Colors.white
                                              : const Color(0xFF0369A1),
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: Text(
                                    [
                                      if (eta.isNotEmpty) eta,
                                      if (km != null)
                                        tr('{0} km', [km.toStringAsFixed(1)]),
                                    ].join(' · '),
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      fontSize: 12,
                                      fontWeight: FontWeight.w700,
                                      color: AppTheme.ink,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                            if (cuisines.isNotEmpty) ...[
                              const SizedBox(height: 3),
                              Text(
                                cuisines,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 11.5,
                                  color: AppTheme.muted,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            ],
                            if (minPrice != null) ...[
                              const SizedBox(height: 4),
                              Row(
                                children: [
                                  const Icon(
                                    Icons.local_offer_rounded,
                                    size: 13,
                                    color: Color(0xFF16A34A),
                                  ),
                                  const SizedBox(width: 4),
                                  Text(
                                    tr('Items Starting At {0}{1}', [AppCurrency.symbol, minPrice]),
                                    style: const TextStyle(
                                      fontSize: 11.5,
                                      fontWeight: FontWeight.w800,
                                      color: Color(0xFF16A34A),
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ],
                        ),
                      ),
                      if (tagImg == null)
                        const Icon(
                          Icons.chevron_right_rounded,
                          color: AppTheme.muted,
                        ),
                    ],
                  ),
                  ),
                ),

                // Inline Toing Dish Carousel right inside the restaurant card
                if (dishes.isNotEmpty) ...[
                  const SizedBox(height: 12),
                  SizedBox(
                    height: 152,
                    child: ListView.separated(
                      scrollDirection: Axis.horizontal,
                      itemCount: dishes.length,
                      separatorBuilder: (_, _) => const SizedBox(width: 10),
                      itemBuilder: (_, i) {
                        final d = dishes[i];
                        final qty = cart.quantityOf(d.id);
                        return GestureDetector(
                          onTap: () => onOpenDish(d),
                          child: SizedBox(
                            width: 112,
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                SizedBox(
                                  width: 112,
                                  height: 108,
                                  child: Stack(
                                    children: [
                                      Positioned.fill(
                                        child: ClipRRect(
                                          borderRadius: BorderRadius.circular(
                                            14,
                                          ),
                                          child: d.image != null
                                              ? CachedNetworkImage(
                                                  imageUrl: d.image!,
                                                  fit: BoxFit.cover,
                                                  errorWidget: (_, _, _) =>
                                                      Container(
                                                        color: const Color(
                                                          0xFFFFF1EE,
                                                        ),
                                                        child: Icon(
                                                          Icons.fastfood,
                                                          color: accent,
                                                        ),
                                                      ),
                                                )
                                              : Container(
                                                  color: const Color(
                                                    0xFFFFF1EE,
                                                  ),
                                                  child: Icon(
                                                    Icons.fastfood,
                                                    color: accent,
                                                  ),
                                                ),
                                        ),
                                      ),
                                      Positioned(
                                        right: 6,
                                        bottom: 6,
                                        child: qty == 0
                                            ? GestureDetector(
                                                onTap: () => cart.setQuantity(
                                                  d,
                                                  1,
                                                  serviceType: 'food',
                                                ),
                                                child: Container(
                                                  width: 28,
                                                  height: 28,
                                                  decoration: BoxDecoration(
                                                    color: Colors.white,
                                                    shape: BoxShape.circle,
                                                    border: Border.all(
                                                      color: const Color(
                                                        0xFFD81B60,
                                                      ),
                                                      width: 1.4,
                                                    ),
                                                  ),
                                                  alignment: Alignment.center,
                                                  child: const Icon(
                                                    Icons.add,
                                                    size: 17,
                                                    color: Color(0xFFD81B60),
                                                  ),
                                                ),
                                              )
                                            : Container(
                                                height: 28,
                                                decoration: BoxDecoration(
                                                  color: const Color(
                                                    0xFFD81B60,
                                                  ),
                                                  borderRadius:
                                                      BorderRadius.circular(
                                                        14,
                                                      ),
                                                ),
                                                child: Row(
                                                  mainAxisSize:
                                                      MainAxisSize.min,
                                                  children: [
                                                    GestureDetector(
                                                      behavior: HitTestBehavior
                                                          .opaque,
                                                      onTap: () =>
                                                          cart.setQuantity(
                                                            d,
                                                            qty - 1,
                                                            serviceType: 'food',
                                                          ),
                                                      child: const Padding(
                                                        padding:
                                                            EdgeInsets.symmetric(
                                                              horizontal: 6,
                                                            ),
                                                        child: Icon(
                                                          Icons.remove,
                                                          size: 16,
                                                          color: Colors.white,
                                                        ),
                                                      ),
                                                    ),
                                                    Text(
                                                      '$qty',
                                                      style: const TextStyle(
                                                        fontSize: 12,
                                                        fontWeight:
                                                            FontWeight.w900,
                                                        color: Colors.white,
                                                      ),
                                                    ),
                                                    GestureDetector(
                                                      behavior: HitTestBehavior
                                                          .opaque,
                                                      onTap: () =>
                                                          cart.setQuantity(
                                                            d,
                                                            qty + 1,
                                                            serviceType: 'food',
                                                          ),
                                                      child: const Padding(
                                                        padding:
                                                            EdgeInsets.symmetric(
                                                              horizontal: 6,
                                                            ),
                                                        child: Icon(
                                                          Icons.add,
                                                          size: 16,
                                                          color: Colors.white,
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
                                const SizedBox(height: 4),
                                Text(
                                  d.name,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    fontSize: 11.5,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                                Text(
                                  AppTheme.formatMoney(d.price),
                                  style: const TextStyle(
                                    fontSize: 11.5,
                                    fontWeight: FontWeight.w900,
                                    color: AppTheme.ink,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        );
                      },
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
          if (tagImg != null)
            Positioned(
              top: 6,
              right: 6,
              child: IgnorePointer(
                child: SizedBox(
                  width: 58,
                  height: 58,
                  child: CachedNetworkImage(
                    imageUrl: tagImg,
                    fit: BoxFit.contain,
                    errorWidget: (_, _, _) => const SizedBox.shrink(),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

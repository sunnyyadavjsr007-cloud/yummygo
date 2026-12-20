part of '../home_layout_renderer.dart';

extension _VehicleAndTileSections on HomeLayoutRenderer {
  Widget _vehicleTiers(HomeLayoutSection sec, Color accent) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionHeader(sec.title, accent: accent),
        for (final raw in sec.items)
          Container(
            margin: const EdgeInsets.fromLTRB(14, 0, 14, 8),
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: AppTheme.border),
            ),
            child: Row(
              children: [
                Icon(Icons.local_shipping_outlined, color: accent),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        (raw['name'] ?? '').toString(),
                        style: const TextStyle(
                          fontWeight: FontWeight.w800,
                          fontSize: 13.5,
                        ),
                      ),
                      Text(
                        tr('Up to {0} kg · {1}/km', [raw['max_weight_kg'] ?? 0, AppTheme.formatMoney(num.tryParse('${raw['per_km_rate'] ?? 0}') ?? 0)]),
                        style: const TextStyle(
                          fontSize: 11,
                          color: AppTheme.muted,
                        ),
                      ),
                    ],
                  ),
                ),
                Text(
                  AppTheme.formatMoney(
                    num.tryParse('${raw['base_fare'] ?? 0}') ?? 0,
                  ),
                  style: const TextStyle(
                    fontWeight: FontWeight.w900,
                    fontSize: 14,
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }

  /// HyperCom Promise / Trust Info Strip (info_strip)
  Widget _infoStrip(HomeLayoutSection sec, Color accent) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 6, 14, 6),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
        decoration: BoxDecoration(
          color: const Color(0xFFF8FAFC),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: const Color(0xFFE2E8F0)),
        ),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.spaceAround,
          children: [
            for (final item in sec.items.take(3))
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    switch ((item['icon'] ?? '').toString()) {
                      'bolt' => Icons.bolt_rounded,
                      'verified' => Icons.verified_outlined,
                      _ => Icons.local_offer_outlined,
                    },
                    size: 13.5,
                    color: accent,
                  ),
                  const SizedBox(width: 4),
                  Text(
                    (item['label'] ?? '').toString(),
                    style: const TextStyle(
                      fontSize: 10.2,
                      fontWeight: FontWeight.w800,
                      color: AppTheme.ink,
                    ),
                  ),
                ],
              ),
          ],
        ),
      ),
    );
  }

  /// HyperCom Promo Tile Grid with red-orange gradient offer pills (tile_grid)
  Widget _tileGrid(HomeLayoutSection sec, Color accent) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionHeader(sec.title, subtitle: sec.subtitle, accent: accent),
        GridView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          padding: const EdgeInsets.symmetric(horizontal: 14),
          itemCount: sec.items.length,
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 3,
            mainAxisSpacing: 14,
            crossAxisSpacing: 10,
            childAspectRatio: 0.78,
          ),
          itemBuilder: (_, i) {
            final item = sec.items[i];
            final img = ApiConfig.resolveMedia(item['image']);
            final tag = (item['tag'] ?? item['subtitle'] ?? '')
                .toString()
                .trim();
            final pastel = HomeLayoutRenderer._pastels[i % HomeLayoutRenderer._pastels.length];
            return GestureDetector(
              onTap: () => _openRedirect(item),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Expanded(
                    child: Stack(
                      clipBehavior: Clip.none,
                      fit: StackFit.expand,
                      children: [
                        Container(
                          decoration: BoxDecoration(
                            color: pastel,
                            borderRadius: BorderRadius.circular(16),
                            border: Border.all(color: Colors.white, width: 1.2),
                          ),
                          padding: const EdgeInsets.fromLTRB(6, 6, 6, 12),
                          child: img != null
                              ? CachedNetworkImage(
                                  imageUrl: img,
                                  fit: BoxFit.contain,
                                  errorWidget: (_, _, _) => Icon(
                                    Icons.local_offer_outlined,
                                    color: accent,
                                  ),
                                )
                              : Icon(Icons.local_offer_outlined, color: accent),
                        ),
                        if (tag.isNotEmpty)
                          Positioned(
                            left: 6,
                            right: 6,
                            bottom: -7,
                            child: Center(
                              child: Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 7,
                                  vertical: 2,
                                ),
                                decoration: BoxDecoration(
                                  gradient: const LinearGradient(
                                    colors: [
                                      Color(0xFFE11D48),
                                      Color(0xFFF97316),
                                    ],
                                  ),
                                  borderRadius: BorderRadius.circular(7),
                                  border: Border.all(
                                    color: Colors.white,
                                    width: 1.3,
                                  ),
                                ),
                                child: Text(
                                  tag,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontSize: 9,
                                    fontWeight: FontWeight.w900,
                                  ),
                                ),
                              ),
                            ),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 11),
                  Text(
                    (item['title'] ?? '').toString(),
                    maxLines: 2,
                    textAlign: TextAlign.center,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w800,
                      height: 1.15,
                    ),
                  ),
                ],
              ),
            );
          },
        ),
      ],
    );
  }
}

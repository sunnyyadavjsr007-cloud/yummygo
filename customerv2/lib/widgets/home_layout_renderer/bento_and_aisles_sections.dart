part of '../home_layout_renderer.dart';

extension _BentoAndAisleSections on HomeLayoutRenderer {
  Widget _bentoCollage(HomeLayoutSection sec, Color accent) {
    final items = sec.items.take(3).toList();
    if (items.isEmpty) return const SizedBox.shrink();
    return Container(
      margin: const EdgeInsets.fromLTRB(12, 4, 12, 10),
      padding: const EdgeInsets.all(10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            flex: 10,
            child: _bentoTile(items[0], height: 204, accent: accent),
          ),
          if (items.length > 1) ...[
            const SizedBox(width: 8),
            Expanded(
              flex: 12,
              child: Column(
                children: [
                  _bentoTile(items[1], height: 98, accent: accent),
                  if (items.length > 2) ...[
                    const SizedBox(height: 8),
                    _bentoTile(items[2], height: 98, accent: accent),
                  ],
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _exploreAisles(HomeLayoutSection sec, Color accent) {
    if (sec.items.isEmpty) return const SizedBox.shrink();

    const themes = [
      (
        Color(0xFFFFF9E6),
        Color(0xFFD97706),
        Icons.auto_awesome_rounded,
      ), // cream
      (
        Color(0xFFEFF6FF),
        Color(0xFF2563EB),
        Icons.bubble_chart_rounded,
      ), // blue
      (Color(0xFFFFF1F2), Color(0xFFE11D48), Icons.favorite_rounded), // pink
      (Color(0xFFECFDF5), Color(0xFF059669), Icons.eco_rounded), // mint
      (Color(0xFFFFF7ED), Color(0xFFEA580C), Icons.star_rounded), // peach
      (
        Color(0xFFFAF5FF),
        Color(0xFF9333EA),
        Icons.card_giftcard_rounded,
      ), // purple
    ];

    final iconColor = HomeLayoutRenderer._hex(
      sec.config['header_icon_bg'],
      const Color(0xFF3B82F6),
    );
    final headingColor = HomeLayoutRenderer._hex(sec.style['text_color'], const Color(0xFF1E293B));
    final cardRadius =
        (double.tryParse('${sec.config['card_radius'] ?? 20}') ?? 20.0).clamp(
          8.0,
          40.0,
        );
    final isGrid = (sec.config['layout'] ?? '').toString() == 'grid';

    Widget cardWidget(int i) {
      final raw = sec.items[i];
      final cat = CategoryItem.fromJson(raw);
      final theme = themes[i % themes.length];
      final baseBg = HomeLayoutRenderer._hex(raw['bg_color'], theme.$1);
      final cardAccent = HomeLayoutRenderer._hex(raw['accent_color'], theme.$2);
      final doodle = theme.$3;
      final subtitle = (raw['subtitle'] ?? raw['description'] ?? '')
          .toString()
          .trim();
      final ctaText = (raw['cta_text'] ?? '').toString().trim().isNotEmpty
          ? raw['cta_text'].toString().trim()
          : tr('Explore');

      return GestureDetector(
        onTap: () {
          final mappedBrandId = (raw['brand_id'] as num?)?.toInt();
          if (raw['redirect_type'] == 'brand' &&
              mappedBrandId != null &&
              mappedBrandId > 0) {
            onOpenBrand(
              CategoryItem(
                id: mappedBrandId,
                name: (raw['brand_name'] ?? cat.name).toString(),
                image: ApiConfig.resolveMedia(raw['brand_logo'] ?? raw['image']),
              ),
            );
            return;
          }
          onOpenCategory(cat);
        },
        child: Container(
          width: isGrid ? double.infinity : 180,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(cardRadius),
            gradient: LinearGradient(
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
              colors: [
                Colors.white.withValues(alpha: 0.94),
                baseBg.withValues(alpha: 0.72),
                baseBg,
              ],
            ),
            border: Border.all(
              color: Colors.white.withValues(alpha: 0.85),
              width: 1.5,
            ),
            boxShadow: [
              BoxShadow(
                color: cardAccent.withValues(alpha: 0.12),
                blurRadius: 18,
                offset: const Offset(0, 8),
              ),
              BoxShadow(
                color: Colors.black.withValues(alpha: 0.03),
                blurRadius: 6,
                offset: const Offset(0, 2),
              ),
            ],
          ),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(cardRadius),
            child: Stack(
              children: [
                Positioned(
                  top: 10,
                  right: 12,
                  child: Icon(
                    doodle,
                    size: 18,
                    color: cardAccent.withValues(alpha: 0.45),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(12, 14, 12, 14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      SizedBox(
                        height: 114,
                        width: double.infinity,
                        child: cat.image != null && cat.image!.isNotEmpty
                            ? CachedNetworkImage(
                                imageUrl: cat.image!,
                                fit: BoxFit.contain,
                                errorWidget: (_, _, _) => Icon(
                                  Icons.category_rounded,
                                  size: 48,
                                  color: cardAccent.withValues(alpha: 0.4),
                                ),
                              )
                            : Icon(
                                Icons.category_rounded,
                                size: 48,
                                color: cardAccent.withValues(alpha: 0.4),
                              ),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        cat.name,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                          fontSize: 14.5,
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.2,
                          color: Color(0xFF1E293B),
                          height: 1.2,
                        ),
                      ),
                      if (subtitle.isNotEmpty) ...[
                        const SizedBox(height: 3),
                        Text(
                          subtitle,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            fontSize: 11.0,
                            fontWeight: FontWeight.w500,
                            color: Color(0xFF64748B),
                            height: 1.15,
                          ),
                        ),
                      ],
                      const Spacer(),
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.symmetric(
                          horizontal: 14,
                          vertical: 7,
                        ),
                        decoration: BoxDecoration(
                          color: Colors.white.withValues(alpha: 0.90),
                          borderRadius: BorderRadius.circular(20),
                          border: Border.all(
                            color: cardAccent.withValues(alpha: 0.35),
                            width: 1,
                          ),
                          boxShadow: [
                            BoxShadow(
                              color: cardAccent.withValues(alpha: 0.08),
                              blurRadius: 6,
                              offset: const Offset(0, 2),
                            ),
                          ],
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Text(
                              ctaText,
                              style: TextStyle(
                                fontSize: 12.0,
                                fontWeight: FontWeight.w700,
                                color: cardAccent,
                              ),
                            ),
                            const SizedBox(width: 4),
                            Icon(
                              Icons.arrow_forward_rounded,
                              size: 13,
                              color: cardAccent,
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (sec.title.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 10),
            child: Row(
              children: [
                Container(
                  width: 34,
                  height: 34,
                  decoration: BoxDecoration(
                    color: iconColor,
                    borderRadius: BorderRadius.circular(10),
                    boxShadow: [
                      BoxShadow(
                        color: iconColor.withValues(alpha: 0.35),
                        blurRadius: 8,
                        offset: const Offset(0, 3),
                      ),
                    ],
                  ),
                  child: const Icon(
                    Icons.storefront_rounded,
                    size: 18,
                    color: Colors.white,
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        sec.title,
                        style: TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.3,
                          color: headingColor,
                        ),
                      ),
                      if (sec.subtitle != null &&
                          sec.subtitle!.trim().isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(top: 1),
                          child: Text(
                            sec.subtitle!,
                            style: const TextStyle(
                              fontSize: 11.5,
                              color: Color(0xFF64748B),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
                InkWell(
                  borderRadius: BorderRadius.circular(12),
                  onTap: onSeeAllCategories ?? onSeeAllCatalog,
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: 4, vertical: 4),
                    child: Row(
                      children: [
                        Text(
                          tr('See All'),
                          style: TextStyle(
                            fontSize: 12.5,
                            fontWeight: FontWeight.w600,
                            color: Color(0xFF3B82F6),
                          ),
                        ),
                        SizedBox(width: 2),
                        Icon(
                          Icons.chevron_right_rounded,
                          size: 16,
                          color: Color(0xFF3B82F6),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
        if (isGrid)
          GridView.builder(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
            gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
              crossAxisCount: 2,
              mainAxisSpacing: 14,
              crossAxisSpacing: 14,
              childAspectRatio: 0.66,
            ),
            itemCount: sec.items.length,
            itemBuilder: (_, i) => cardWidget(i),
          )
        else
          SizedBox(
            height: 275,
            child: ListView.separated(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
              scrollDirection: Axis.horizontal,
              physics: const BouncingScrollPhysics(),
              itemCount: sec.items.length,
              separatorBuilder: (_, _) => const SizedBox(width: 14),
              itemBuilder: (_, i) => cardWidget(i),
            ),
          ),
      ],
    );
  }
}

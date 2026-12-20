part of '../home_layout_renderer.dart';

extension _HeroSections on HomeLayoutRenderer {
  Widget _carouselItem(Map<String, dynamic> b, {bool fullWidth = false}) {
    final img = ApiConfig.resolveMedia(b['image']);
    final cta = (b['cta_text'] ?? '').toString();
    final pill = (b['tag'] ?? '').toString();
    return GestureDetector(
      onTap: () => _openRedirect(b),
      child: Padding(
        padding: fullWidth
            ? EdgeInsets.zero
            : const EdgeInsets.fromLTRB(4, 8, 4, 6),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(fullWidth ? 0 : 16),
          child: Stack(
            fit: StackFit.expand,
            children: [
              img != null
                  ? CachedNetworkImage(
                      imageUrl: img,
                      fit: BoxFit.cover,
                      errorWidget: (_, _, _) => _bannerFallback(b),
                    )
                  : _bannerFallback(b),
              if (pill.isNotEmpty)
                Positioned(
                  left: 10,
                  top: 10,
                  child: Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 9,
                      vertical: 3,
                    ),
                    decoration: BoxDecoration(
                      color: const Color(0xFFE11D48),
                      borderRadius: BorderRadius.circular(99),
                    ),
                    child: Text(
                      pill,
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 10,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                  ),
                ),
              if (cta.isNotEmpty)
                Positioned(
                  left: 10,
                  bottom: 10,
                  child: Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 6,
                    ),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(99),
                    ),
                    child: Text(
                      cta,
                      style: TextStyle(
                        color: layout.headerBg,
                        fontSize: 12,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _heroCarousel(BuildContext context, HomeLayoutSection sec) {
    final screenW = MediaQuery.sizeOf(context).width;
    final style = (sec.config['carousel_style'] ?? 'peek').toString();
    final isFullWidth = style == 'full_width';
    final sizeKey = (sec.config['banner_size'] ?? 'auto').toString();
    final customH = double.tryParse('${sec.config['banner_height'] ?? ''}');
    final double bannerH = switch (sizeKey) {
      'compact' => (screenW / 3.0).clamp(108.0, 165.0),
      'medium' => (screenW / 2.0).clamp(150.0, 240.0),
      'large' => (screenW * 9 / 16).clamp(175.0, 270.0),
      'tall' => (screenW * 3 / 4).clamp(220.0, 340.0),
      'custom' => (customH ?? 160.0).clamp(80.0, 420.0),
      _ => (screenW * 7 / 16).clamp(142.0, 220.0),
    };

    final fraction = switch (style) {
      'full_width' => 1.0,
      'card' => 0.92,
      'spotlight' => 0.8,
      _ => isFullWidth ? 1.0 : 0.88,
    };
    final auto = sec.config['auto_scroll'] != false;
    // The form allows any number; anything faster than 1.5 s is unreadable, so it is held to that.
    final intervalMs =
        (double.tryParse('${sec.config['speed_ms'] ?? ''}') ?? 3500)
            .clamp(1500.0, 15000.0)
            .toInt();

    if (style == '360') {
      // 360° style: the pictures turn on a cylinder (a little taller so the 3D turn has room).
      return SizedBox(
        height: bannerH + 26,
        child: Carousel360(
          key: ValueKey('carousel360-${sec.id}-${sec.items.length}'),
          count: sec.items.length,
          autoplay: auto && sec.items.length > 1,
          interval: Duration(milliseconds: intervalMs),
          dotColor: layout.headerBg,
          itemBuilder: (_, i) => _carouselItem(sec.items[i]),
        ),
      );
    }

    return SizedBox(
      height: bannerH,
      child: AutoCarousel(
        key: ValueKey('carousel-${sec.id}-${sec.items.length}'),
        count: sec.items.length,
        fraction: fraction,
        autoplay: auto && sec.items.length > 1,
        interval: Duration(milliseconds: intervalMs),
        spotlight: style == 'spotlight',
        dotColor: layout.headerBg,
        itemBuilder: (_, i) =>
            _carouselItem(sec.items[i], fullWidth: style == 'full_width'),
      ),
    );
  }

  Widget _bannerFallback(Map<String, dynamic> b) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        gradient: LinearGradient(
          colors: [layout.headerBg, layout.headerBg.withValues(alpha: 0.78)],
        ),
      ),
      alignment: Alignment.centerLeft,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            (b['title'] ?? '').toString(),
            maxLines: 2,
            style: const TextStyle(
              color: Colors.white,
              fontSize: 17,
              fontWeight: FontWeight.w900,
            ),
          ),
          if ((b['subtitle'] ?? '').toString().isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              b['subtitle'].toString(),
              maxLines: 2,
              style: TextStyle(
                color: Colors.white.withValues(alpha: 0.88),
                fontSize: 12,
              ),
            ),
          ],
        ],
      ),
    );
  }

  /// Exact 1:1 mirror of HyperCom's _HeroCards:
  /// Full-bleed hero background with cards overlaid at cards_top% (freeform or horizontal rail),
  /// title on top, contained image in middle, and full-width gradient pill ribbon at bottom.
  Widget _heroCards(
    BuildContext context,
    HomeLayoutSection sec,
    Color accent, [
    bool play = true,
  ]) {
    final c = sec.config;
    final cards = sec.items;
    final art = ApiConfig.resolveMedia(c['background_image']);
    if (cards.isEmpty && (art == null || art.isEmpty)) {
      return const SizedBox.shrink();
    }

    final width = MediaQuery.sizeOf(context).width;
    final aspectStr = (c['image_aspect'] ?? '').toString().trim();
    final fitToScreen = const {'fit_screen', '16:9'}.contains(aspectStr);
    double ratio = 63 / 47;
    if (fitToScreen) {
      ratio = 16 / 9;
    } else {
      final parts = aspectStr.split(':');
      if (parts.length == 2) {
        final aw = double.tryParse(parts[0]);
        final ah = double.tryParse(parts[1]);
        if (aw != null && ah != null && ah > 0) ratio = aw / ah;
      }
    }
    final fallbackHeight = width / ratio;
    final perView =
        (c['cards_per_view'] is num
                ? (c['cards_per_view'] as num).toDouble()
                : double.tryParse('${c['cards_per_view'] ?? ''}') ?? 2.7)
            .clamp(1.5, 4.0);
    const gap = 10.0;
    final cardW = (width - 16 - gap * perView.floor()) / perView;
    final bg = HomeLayoutRenderer._hex(c['card_bg'], const Color(0xFFFFF5E8));
    final border = HomeLayoutRenderer._hex(c['card_border'], const Color(0xFF9B1B1B));
    final titleInk = HomeLayoutRenderer._hex(c['card_title_color'], const Color(0xFF8A1C1C));
    final pillBg = HomeLayoutRenderer._hex(c['pill_bg'], const Color(0xFF7A1010));
    final pillInk = HomeLayoutRenderer._hex(c['pill_text_color'], Colors.white);
    final radius = double.tryParse('${c['card_radius'] ?? 14}') ?? 14.0;
    final cardsTopPct = (int.tryParse('${c['cards_top'] ?? 38}') ?? 38).clamp(
      5,
      80,
    );
    final backgroundColor = HomeLayoutRenderer._hex(c['background_color'], accent);

    double? numOrNull(dynamic v) =>
        v is num ? v.toDouble() : double.tryParse('${v ?? ''}');

    final hasFreeform =
        cards.isNotEmpty &&
        cards.every(
          (card) =>
              numOrNull(card['x_percent']) != null &&
              numOrNull(card['y_percent']) != null &&
              numOrNull(card['width_percent']) != null &&
              numOrNull(card['height_percent']) != null,
        );

    Widget cardBody(Map<String, dynamic> card) {
      final cardImg = ApiConfig.resolveMedia(card['image']);
      final pill = (card['pill'] ?? '').toString().trim();
      final title = (card['title'] ?? '').toString();
      final effectiveBg = HomeLayoutRenderer._hex(
        card['bg_color'] ?? card['background_color'],
        bg,
      );
      return GestureDetector(
        onTap: () => _openRedirect(card),
        child: Container(
          decoration: BoxDecoration(
            color: effectiveBg,
            borderRadius: BorderRadius.circular(radius),
            border: Border.all(
              color: border == const Color(0xFF9B1B1B)
                  ? Colors.white.withValues(alpha: 0.85)
                  : border.withValues(alpha: 0.45),
              width: 1.2,
            ),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withValues(alpha: 0.10),
                blurRadius: 10,
                offset: const Offset(0, 4),
              ),
            ],
          ),
          clipBehavior: Clip.antiAlias,
          child: Column(
            children: [
              Container(
                width: double.infinity,
                color: effectiveBg,
                padding: const EdgeInsets.fromLTRB(6, 6, 6, 3),
                child: Text(
                  title,
                  maxLines: 1,
                  textAlign: TextAlign.center,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 11.5,
                    fontWeight: FontWeight.w800,
                    letterSpacing: -0.2,
                    color: titleInk,
                  ),
                ),
              ),
              Expanded(
                child: Container(
                  width: double.infinity,
                  color: effectiveBg,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 4,
                    vertical: 2,
                  ),
                  child: (cardImg != null && cardImg.isNotEmpty)
                      ? CachedNetworkImage(
                          imageUrl: cardImg,
                          fit: BoxFit.contain,
                          color: effectiveBg,
                          colorBlendMode: BlendMode.multiply,
                          width: double.infinity,
                          height: double.infinity,
                          errorWidget: (_, _, _) => const Icon(
                            Icons.local_offer_outlined,
                            color: Color(0xFF94A3B8),
                          ),
                        )
                      : const Icon(
                          Icons.local_offer_outlined,
                          color: Color(0xFF94A3B8),
                        ),
                ),
              ),
              if (pill.isNotEmpty)
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(
                    vertical: 3.5,
                    horizontal: 4,
                  ),
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      colors: [pillBg, Color.lerp(pillBg, Colors.black, 0.22)!],
                      begin: Alignment.topCenter,
                      end: Alignment.bottomCenter,
                    ),
                  ),
                  child: Text(
                    pill,
                    maxLines: 1,
                    textAlign: TextAlign.center,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontSize: 10.5,
                      fontWeight: FontWeight.w800,
                      letterSpacing: 0.2,
                      color: pillInk,
                    ),
                  ),
                ),
            ],
          ),
        ),
      );
    }

    Widget cardWidget(Map<String, dynamic> card) => AnimatedLayer(
      key: ValueKey(
        '${card['id']}-${card['anim_in']}-${card['anim_loop']}-${card['anim_delay_ms']}',
      ),
      layer: card,
      play: play,
      child: cardBody(card),
    );

    Widget cardsLayer(double canvasHeight) {
      final top = (cardsTopPct / 100) * canvasHeight;
      final rowHeight = (canvasHeight - top - 12).clamp(96.0, canvasHeight);
      final maxHeightScale = ((canvasHeight - 12) / rowHeight)
          .clamp(1.0, 3.0)
          .toDouble();
      final rowTop = (canvasHeight - 12 - rowHeight * maxHeightScale)
          .clamp(0.0, top)
          .toDouble();

      return Stack(
        fit: StackFit.expand,
        children: [
          if (!hasFreeform &&
              (art == null || art.isEmpty) &&
              sec.title.trim().isNotEmpty)
            Positioned(
              left: 14,
              right: 14,
              top: 12,
              child: Text(
                sec.title,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  color: Colors.white,
                  fontSize: 18,
                  fontWeight: FontWeight.w900,
                  letterSpacing: -0.2,
                  shadows: [Shadow(blurRadius: 6, color: Colors.black38)],
                ),
              ),
            ),
          if (hasFreeform)
            ...cards.map((card) {
              return Positioned(
                left: width * numOrNull(card['x_percent'])! / 100,
                top: canvasHeight * numOrNull(card['y_percent'])! / 100,
                width: width * numOrNull(card['width_percent'])! / 100,
                height: canvasHeight * numOrNull(card['height_percent'])! / 100,
                child: cardWidget(card),
              );
            })
          else if (cards.isNotEmpty)
            Positioned(
              left: 0,
              right: 0,
              top: rowTop,
              bottom: 12,
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 8),
                itemCount: cards.length,
                separatorBuilder: (_, _) => const SizedBox(width: gap),
                itemBuilder: (_, i) {
                  final card = cards[i];
                  final widthScale = (numOrNull(card['width_scale']) ?? 1.0)
                      .clamp(0.4, 3.0)
                      .toDouble();
                  final heightScale = (numOrNull(card['height_scale']) ?? 1.0)
                      .clamp(0.4, maxHeightScale)
                      .toDouble();
                  return Align(
                    alignment: Alignment.bottomCenter,
                    child: SizedBox(
                      width: cardW * widthScale,
                      height: rowHeight * heightScale,
                      child: cardWidget(card),
                    ),
                  );
                },
              ),
            ),
        ],
      );
    }

    if (fitToScreen && art != null && art.isNotEmpty) {
      return Padding(
        padding: const EdgeInsets.only(bottom: 6),
        child: SizedBox(
          width: double.infinity,
          child: Stack(
            fit: StackFit.loose,
            children: [
              ColoredBox(
                color: backgroundColor,
                child: CachedNetworkImage(
                  imageUrl: art,
                  width: width,
                  fit: BoxFit.fitWidth,
                  placeholder: (_, _) =>
                      SizedBox(width: width, height: fallbackHeight),
                  errorWidget: (_, _, _) =>
                      SizedBox(width: width, height: fallbackHeight),
                ),
              ),
              Positioned.fill(
                child: LayoutBuilder(
                  builder: (_, constraints) =>
                      cardsLayer(constraints.maxHeight),
                ),
              ),
            ],
          ),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: SizedBox(
        height: fallbackHeight,
        width: double.infinity,
        child: Stack(
          fit: StackFit.expand,
          children: [
            ColoredBox(color: backgroundColor),
            if (art != null && art.isNotEmpty)
              CachedNetworkImage(
                imageUrl: art,
                fit: BoxFit.cover,
                errorWidget: (_, _, _) => ColoredBox(color: backgroundColor),
              ),
            cardsLayer(fallbackHeight),
          ],
        ),
      ),
    );
  }
}

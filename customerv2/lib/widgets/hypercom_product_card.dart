import 'dart:math' as math;
import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import '../core/app_theme.dart';
import '../models/catalog_models.dart';
import '../l10n/tr.dart';

/// Exact mirror of HyperCom's QcProductCard:
/// Supports both Studio Auto-Layout (all 4 accordions) AND Free-Style Drag & Draw layers.
class HypercomProductCard extends StatelessWidget {
  const HypercomProductCard({
    super.key,
    required this.product,
    required this.quantity,
    required this.onQuantityChanged,
    required this.onTap,
    this.designConfig,
    this.isFoodStyle = false,
  });

  final ProductItem product;
  final int quantity;
  final ValueChanged<int> onQuantityChanged;
  final VoidCallback onTap;
  final Map<String, dynamic>? designConfig;
  final bool isFoodStyle;

  static double railHeight({
    required double width,
    Map<String, dynamic>? designConfig,
    bool isFoodStyle = false,
  }) {
    final freeDraw = designConfig?['free_draw'];
    if (designConfig?['layout_mode'] == 'freedraw' &&
        freeDraw is Map &&
        freeDraw['card'] is Map) {
      final cw = (freeDraw['card']['width'] as num?)?.toDouble() ?? 180.0;
      final ch = (freeDraw['card']['height'] as num?)?.toDouble() ?? 270.0;
      if (cw > 0 && ch > 0) return (width * (ch / cw)).clamp(190.0, 320.0);
    }

    final container = designConfig?['container'] as Map<String, dynamic>?;
    final imageMap = designConfig?['image'] as Map<String, dynamic>?;
    final btnMap = designConfig?['button'] as Map<String, dynamic>?;
    final borderW = (container?['border_width'] as num?)?.toDouble() ?? 1.2;
    final aspect = imageMap?['aspect'] as String? ?? 'square';
    final imageH = aspect == 'compact'
        ? (width * 0.70).clamp(96.0, 122.0)
        : (aspect == 'tall'
              ? (width * 0.88).clamp(118.0, 146.0)
              : (width * 0.78).clamp(108.0, 134.0));
    final buttonType = btnMap?['type'] as String? ?? 'pill';
    final btnH = ((btnMap?['height'] as num?)?.toDouble() ?? 30.0).clamp(
      24.0,
      40.0,
    );
    final detailsH = isFoodStyle
        ? (buttonType == 'full' ? (106.0 + btnH) : 96.0)
        : (buttonType == 'full' ? (116.0 + btnH) : 108.0);
    return imageH + detailsH + (borderW * 2);
  }

  static int responsiveColumns(
    double availableWidth, {
    double minCardWidth = 158.0,
    int minCols = 2,
    int maxCols = 6,
  }) => (availableWidth / minCardWidth).floor().clamp(minCols, maxCols);

  static double gridAspectRatio({
    required double availableWidth,
    required int columns,
    double horizontalPadding = 10,
    double spacing = 10,
    Map<String, dynamic>? designConfig,
    bool isFoodStyle = false,
  }) {
    final cardWidth =
        ((availableWidth -
                    (horizontalPadding * 2) -
                    (spacing * (columns - 1))) /
                columns)
            .clamp(120.0, 260.0);
    return cardWidth /
        railHeight(
          width: cardWidth,
          designConfig: designConfig,
          isFoodStyle: isFoodStyle,
        );
  }

  @override
  Widget build(BuildContext context) {
    final cfg = designConfig ?? const <String, dynamic>{};
    final freeDraw = cfg['free_draw'];
    if (cfg['layout_mode'] == 'freedraw' &&
        freeDraw is Map &&
        freeDraw['card'] is Map &&
        freeDraw['elements'] is Map) {
      return _buildFreeDrawCard(
        Map<String, dynamic>.from(freeDraw['card'] as Map),
        Map<String, dynamic>.from(freeDraw['elements'] as Map),
      );
    }

    final container = cfg['container'] as Map<String, dynamic>?;
    final imageMap = cfg['image'] as Map<String, dynamic>?;
    final typo = cfg['typography'] as Map<String, dynamic>?;
    final btn = cfg['button'] as Map<String, dynamic>?;

    final radius = (container?['radius'] as num?)?.toDouble() ?? 16.0;
    final bg = AppTheme.parseColor(container?['background'], Colors.white);
    final borderColor = AppTheme.parseColor(
      container?['border_color'],
      const Color(0xFFE5E7EB),
    );
    final borderWidth = (container?['border_width'] as num?)?.toDouble() ?? 1.2;
    final padding = ((container?['padding'] as num?)?.toDouble() ?? 10.0).clamp(
      6.0,
      16.0,
    );
    final shadow = container?['shadow']?.toString() ?? 'sm';

    final badgeBg = AppTheme.parseColor(
      imageMap?['badge_bg'],
      AppTheme.qcGreen,
    );
    final badgeStyle = imageMap?['badge_style']?.toString() ?? 'pill';
    final showEta = imageMap?['show_eta'] != false;
    final etaBg = AppTheme.parseColor(
      imageMap?['eta_bg'],
      const Color(0xFFEAF7EF),
    );
    final etaColor = AppTheme.parseColor(
      imageMap?['eta_color'],
      AppTheme.qcGreen,
    );

    final titleColor = AppTheme.parseColor(typo?['title_color'], AppTheme.ink);
    final priceColor = AppTheme.parseColor(typo?['price_color'], AppTheme.ink);
    final titleLines = ((typo?['title_lines'] as num?)?.toInt() ?? 2).clamp(
      1,
      3,
    );
    final showPack = typo?['show_pack'] != false;
    final showRating = typo?['show_rating'] != false;

    final btnType = btn?['type']?.toString() ?? 'pill';
    final btnBg = AppTheme.parseColor(btn?['bg'], AppTheme.qcGreen);
    final btnBorder = AppTheme.parseColor(btn?['border'], btnBg);
    final counterBg = AppTheme.parseColor(btn?['counter_bg'], btnBg);
    final btnRadius = (btn?['radius'] as num?)?.toDouble() ?? 10.0;
    final btnHeight = ((btn?['height'] as num?)?.toDouble() ?? 30.0).clamp(
      24.0,
      40.0,
    );
    final btnTextColor = AppTheme.parseColor(
      btn?['text_color'],
      (btnType == 'outline' || btnType == 'soft') ? btnBg : Colors.white,
    );
    final btnLabel = (btn?['label']?.toString().trim().isNotEmpty == true)
        ? btn!['label'].toString().trim()
        : 'ADD';

    return LayoutBuilder(
      builder: (context, constraints) {
        final w = constraints.maxWidth.isFinite ? constraints.maxWidth : 156.0;
        final aspect = imageMap?['aspect']?.toString() ?? 'square';
        final imageH = aspect == 'compact'
            ? (w * 0.70).clamp(96.0, 122.0)
            : (aspect == 'tall'
                  ? (w * 0.88).clamp(118.0, 146.0)
                  : (w * 0.78).clamp(108.0, 134.0));
        final innerRadius = math.max(0.0, radius - borderWidth);

        final boxShadows = switch (shadow) {
          'none' => const <BoxShadow>[],
          'xs' => [
            BoxShadow(
              color: const Color(0xFF0F172A).withValues(alpha: 0.04),
              blurRadius: 4,
              offset: const Offset(0, 1),
            ),
          ],
          'md' => [
            BoxShadow(
              color: const Color(0xFF0F172A).withValues(alpha: 0.10),
              blurRadius: 18,
              offset: const Offset(0, 6),
            ),
          ],
          'glow' => [
            BoxShadow(
              color: btnBg.withValues(alpha: 0.22),
              blurRadius: 18,
              offset: const Offset(0, 6),
            ),
          ],
          _ => [
            BoxShadow(
              color: const Color(0xFF0F172A).withValues(alpha: 0.06),
              blurRadius: 12,
              offset: const Offset(0, 4),
            ),
          ],
        };

        return Container(
          decoration: BoxDecoration(
            color: bg,
            borderRadius: BorderRadius.circular(radius),
            border: borderWidth > 0
                ? Border.all(color: borderColor, width: borderWidth)
                : null,
            boxShadow: boxShadows,
          ),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(innerRadius),
            child: InkWell(
              onTap: onTap,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    height: imageH,
                    width: double.infinity,
                    child: Stack(
                      fit: StackFit.expand,
                      children: [
                        if (isFoodStyle)
                          Container(
                            margin: imageMap?['container'] == 'bleed'
                                ? EdgeInsets.zero
                                : const EdgeInsets.fromLTRB(6, 6, 6, 2),
                            clipBehavior: Clip.antiAlias,
                            decoration: BoxDecoration(
                              borderRadius: imageMap?['container'] == 'bleed'
                                  ? BorderRadius.zero
                                  : BorderRadius.circular(
                                      math.max(8.0, innerRadius - 4),
                                    ),
                              gradient: imageMap?['container'] == 'floating'
                                  ? null
                                  : LinearGradient(
                                      begin: Alignment.topLeft,
                                      end: Alignment.bottomRight,
                                      colors: [
                                        const Color(0xFFF8FAFC),
                                        etaBg.withValues(alpha: 0.45),
                                      ],
                                    ),
                            ),
                            child:
                                product.image != null &&
                                    product.image!.trim().isNotEmpty
                                ? Padding(
                                    padding: imageMap?['container'] == 'bleed'
                                        ? EdgeInsets.zero
                                        : const EdgeInsets.all(6),
                                    child: CachedNetworkImage(
                                      imageUrl: product.image!,
                                      fit: imageMap?['container'] == 'bleed'
                                          ? BoxFit.cover
                                          : BoxFit.contain,
                                      errorWidget: (_, _, _) =>
                                          _buildFoodPlaceholder(
                                            accent: btnBg,
                                            tint: etaBg,
                                          ),
                                    ),
                                  )
                                : _buildFoodPlaceholder(
                                    accent: btnBg,
                                    tint: etaBg,
                                  ),
                          )
                        else
                          Container(
                            color: imageMap?['container'] == 'floating'
                                ? Colors.transparent
                                : Colors.white,
                            padding: imageMap?['container'] == 'bleed'
                                ? EdgeInsets.zero
                                : const EdgeInsets.all(6),
                            child: product.image != null
                                ? CachedNetworkImage(
                                    imageUrl: product.image!,
                                    fit: imageMap?['container'] == 'bleed'
                                        ? BoxFit.cover
                                        : BoxFit.contain,
                                    errorWidget: (_, _, _) => const Icon(
                                      Icons.inventory_2_outlined,
                                      color: AppTheme.muted,
                                      size: 32,
                                    ),
                                  )
                                : const Icon(
                                    Icons.inventory_2_outlined,
                                    color: AppTheme.muted,
                                    size: 32,
                                  ),
                          ),
                        if (product.discountPercent > 0 &&
                            badgeStyle != 'hidden')
                          PositionedDirectional(
                            top: isFoodStyle ? 10 : 7,
                            start: isFoodStyle ? 10 : 7,
                            child: Container(
                              padding: EdgeInsets.symmetric(
                                horizontal: badgeStyle == 'ribbon' ? 6 : 7,
                                vertical: isFoodStyle ? 3 : 2.5,
                              ),
                              decoration: BoxDecoration(
                                color: badgeBg,
                                borderRadius: BorderRadius.circular(
                                  badgeStyle == 'ribbon'
                                      ? 2.0
                                      : (badgeStyle == 'subtle' ? 6.0 : 20.0),
                                ),
                              ),
                              child: Text(
                                isFoodStyle
                                    ? tr('{0}% OFF', [product.discountPercent])
                                    : tr('SAVE {0}%', [product.discountPercent]),
                                style: const TextStyle(
                                  color: Colors.white,
                                  fontWeight: FontWeight.w800,
                                  fontSize: 9.0,
                                ),
                              ),
                            ),
                          ),
                        if (isFoodStyle)
                          PositionedDirectional(
                            top: 10,
                            end: 10,
                            child: _vegBadge(product.isVeg),
                          ),
                        if (btnType != 'full')
                          PositionedDirectional(
                            end: isFoodStyle ? 10 : 7,
                            bottom: isFoodStyle ? 8 : 7,
                            child: _actionControl(
                              btnType: btnType,
                              btnBg: btnBg,
                              btnTextColor: btnTextColor,
                              btnBorder: btnBorder,
                              counterBg: counterBg,
                              btnRadius: btnRadius,
                              btnHeight: btnHeight,
                              btnLabel: btnLabel,
                            ),
                          ),
                      ],
                    ),
                  ),
                  if (!isFoodStyle)
                    Container(height: 1, color: const Color(0xFFF1F5F9)),
                  Expanded(
                    child: Padding(
                      padding: EdgeInsets.fromLTRB(
                        padding,
                        isFoodStyle ? 6 : 7,
                        padding,
                        8,
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          if (showEta ||
                              (showRating && (product.rating ?? 0) > 0)) ...[
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                if (showEta)
                                  Container(
                                    padding: const EdgeInsets.symmetric(
                                      horizontal: 5,
                                      vertical: 2,
                                    ),
                                    decoration: BoxDecoration(
                                      color: etaBg,
                                      borderRadius: BorderRadius.circular(5),
                                    ),
                                    child: Row(
                                      mainAxisSize: MainAxisSize.min,
                                      children: [
                                        Icon(
                                          Icons.bolt_rounded,
                                          size: 10.5,
                                          color: etaColor,
                                        ),
                                        const SizedBox(width: 1.5),
                                        Text(
                                          _formatEta(product.eta),
                                          style: TextStyle(
                                            fontSize: 8.6,
                                            fontWeight: FontWeight.w900,
                                            color: etaColor,
                                          ),
                                        ),
                                      ],
                                    ),
                                  )
                                else
                                  const SizedBox.shrink(),
                                if (showRating && (product.rating ?? 0) > 0)
                                  isFoodStyle
                                      ? Container(
                                          padding: const EdgeInsets.symmetric(
                                            horizontal: 5,
                                            vertical: 1.5,
                                          ),
                                          decoration: BoxDecoration(
                                            color: const Color(0xFFFEF3C7),
                                            borderRadius: BorderRadius.circular(
                                              6,
                                            ),
                                          ),
                                          child: Row(
                                            mainAxisSize: MainAxisSize.min,
                                            children: [
                                              const Icon(
                                                Icons.star_rounded,
                                                size: 11,
                                                color: Color(0xFFD97706),
                                              ),
                                              const SizedBox(width: 1.5),
                                              Text(
                                                product.rating!.toStringAsFixed(
                                                  1,
                                                ),
                                                style: const TextStyle(
                                                  fontSize: 9.8,
                                                  fontWeight: FontWeight.w900,
                                                  color: Color(0xFF92400E),
                                                ),
                                              ),
                                            ],
                                          ),
                                        )
                                      : Row(
                                          mainAxisSize: MainAxisSize.min,
                                          children: [
                                            const Icon(
                                              Icons.star_rounded,
                                              size: 12,
                                              color: AppTheme.ratingStar,
                                            ),
                                            const SizedBox(width: 1.5),
                                            Text(
                                              product.rating!.toStringAsFixed(
                                                1,
                                              ),
                                              style: const TextStyle(
                                                fontSize: 10.5,
                                                fontWeight: FontWeight.w800,
                                                color: Color(0xFF334155),
                                              ),
                                            ),
                                          ],
                                        ),
                              ],
                            ),
                            const SizedBox(height: 4),
                          ],
                          Text(
                            product.name,
                            maxLines: titleLines,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              color: titleColor,
                              fontSize: isFoodStyle ? 12.5 : 12.2,
                              fontWeight: isFoodStyle
                                  ? FontWeight.w800
                                  : FontWeight.w700,
                              height: 1.22,
                            ),
                          ),
                          if (showPack &&
                              ((product.unit != null &&
                                      product.unit!.trim().isNotEmpty) ||
                                  (isFoodStyle &&
                                      product.restaurantName != null &&
                                      product.restaurantName!
                                          .trim()
                                          .isNotEmpty)))
                            Padding(
                              padding: const EdgeInsets.only(top: 2),
                              child: Text(
                                (product.unit != null &&
                                        product.unit!.trim().isNotEmpty)
                                    ? product.unit!
                                    : product.restaurantName!,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 10.5,
                                  color: AppTheme.muted,
                                ),
                              ),
                            ),
                          const Spacer(),
                          Row(
                            crossAxisAlignment: CrossAxisAlignment.baseline,
                            textBaseline: TextBaseline.alphabetic,
                            children: [
                              Text(
                                AppTheme.formatMoney(product.price),
                                style: TextStyle(
                                  color: priceColor,
                                  fontSize: 14.5,
                                  fontWeight: FontWeight.w900,
                                  letterSpacing: -0.2,
                                ),
                              ),
                              if (product.mrp > product.price) ...[
                                const SizedBox(width: 5),
                                Flexible(
                                  child: Text(
                                    AppTheme.formatMoney(product.mrp),
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      fontSize: 10.5,
                                      color: AppTheme.muted,
                                      decoration: TextDecoration.lineThrough,
                                    ),
                                  ),
                                ),
                              ],
                            ],
                          ),
                          if (btnType == 'full') ...[
                            const SizedBox(height: 6),
                            SizedBox(
                              width: double.infinity,
                              child: _actionControl(
                                btnType: btnType,
                                btnBg: btnBg,
                                btnTextColor: btnTextColor,
                                btnBorder: btnBorder,
                                counterBg: counterBg,
                                btnRadius: btnRadius,
                                btnHeight: btnHeight,
                                btnLabel: btnLabel,
                              ),
                            ),
                          ],
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }

  static String _formatEta(String? raw) {
    final t = (raw ?? '').trim();
    if (t.isEmpty) return '10 MINS';
    if (RegExp(r'^\d+(\s*-\s*\d+)?$').hasMatch(t)) return '$t MINS';
    return t.toUpperCase();
  }

  Widget _buildFoodPlaceholder({required Color accent, required Color tint}) {
    return Container(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [
            tint.withValues(alpha: 0.72),
            accent.withValues(alpha: 0.14),
          ],
        ),
      ),
      child: Stack(
        children: [
          Positioned(
            right: -14,
            top: -14,
            child: Container(
              width: 56,
              height: 56,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: Colors.white.withValues(alpha: 0.35),
              ),
            ),
          ),
          Positioned(
            left: -10,
            bottom: -14,
            child: Container(
              width: 44,
              height: 44,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: accent.withValues(alpha: 0.10),
              ),
            ),
          ),
          Center(
            child: Container(
              width: 48,
              height: 48,
              decoration: BoxDecoration(
                color: Colors.white.withValues(alpha: 0.92),
                shape: BoxShape.circle,
                boxShadow: [
                  BoxShadow(
                    color: accent.withValues(alpha: 0.16),
                    blurRadius: 10,
                    offset: const Offset(0, 4),
                  ),
                ],
              ),
              child: Icon(Icons.restaurant_rounded, color: accent, size: 23),
            ),
          ),
        ],
      ),
    );
  }

  Widget _vegBadge(bool isVeg) {
    final color = isVeg ? const Color(0xFF15803D) : const Color(0xFFDC2626);
    return Container(
      width: 16,
      height: 16,
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: 0.94),
        borderRadius: BorderRadius.circular(4),
        border: Border.all(color: color, width: 1.4),
      ),
      alignment: Alignment.center,
      child: Container(
        width: 7,
        height: 7,
        decoration: BoxDecoration(color: color, shape: BoxShape.circle),
      ),
    );
  }

  Widget _actionControl({
    required String btnType,
    required Color btnBg,
    required Color btnTextColor,
    required Color btnBorder,
    required Color counterBg,
    required double btnRadius,
    required double btnHeight,
    required String btnLabel,
  }) {
    if (quantity > 0) {
      return Container(
        height: btnHeight,
        decoration: BoxDecoration(
          color: counterBg,
          borderRadius: BorderRadius.circular(btnRadius),
          boxShadow: [
            BoxShadow(
              color: counterBg.withValues(alpha: 0.28),
              blurRadius: 8,
              offset: const Offset(0, 3),
            ),
          ],
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            InkWell(
              onTap: () => onQuantityChanged(quantity - 1),
              child: const Padding(
                padding: EdgeInsets.symmetric(horizontal: 7, vertical: 4),
                child: Icon(Icons.remove, size: 14, color: Colors.white),
              ),
            ),
            Text(
              '$quantity',
              style: const TextStyle(
                color: Colors.white,
                fontWeight: FontWeight.w900,
                fontSize: 12,
              ),
            ),
            InkWell(
              onTap: () => onQuantityChanged(quantity + 1),
              child: const Padding(
                padding: EdgeInsets.symmetric(horizontal: 7, vertical: 4),
                child: Icon(Icons.add, size: 14, color: Colors.white),
              ),
            ),
          ],
        ),
      );
    }

    final fill = btnType == 'outline'
        ? Colors.white
        : (btnType == 'soft' ? btnBg.withValues(alpha: 0.14) : btnBg);
    final fg = (btnType == 'outline' || btnType == 'soft')
        ? btnBg
        : btnTextColor;

    return Container(
      height: btnHeight,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(
          btnType == 'floating_icon' ? 99 : btnRadius,
        ),
        boxShadow: [
          BoxShadow(
            color: (btnType == 'outline' ? Colors.black : btnBg).withValues(
              alpha: btnType == 'outline' ? 0.10 : 0.24,
            ),
            blurRadius: 8,
            offset: const Offset(0, 3),
          ),
        ],
      ),
      child: Material(
        color: fill,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(
            btnType == 'floating_icon' ? 99 : btnRadius,
          ),
          side: BorderSide(color: btnBorder, width: 1.2),
        ),
        child: InkWell(
          borderRadius: BorderRadius.circular(btnRadius),
          onTap: () => onQuantityChanged(1),
          child: Padding(
            padding: EdgeInsets.symmetric(
              horizontal: btnType == 'floating_icon' ? 8 : 10,
            ),
            child: Center(
              child: Text(
                btnType == 'floating_icon'
                    ? '+'
                    : (btnType == 'full' ? btnLabel : '$btnLabel +'),
                style: TextStyle(
                  color: fg,
                  fontWeight: FontWeight.w900,
                  fontSize: btnType == 'floating_icon' ? 15 : 11,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildFreeDrawCard(
    Map<String, dynamic> card,
    Map<String, dynamic> elements,
  ) {
    final cw = ((card['width'] as num?)?.toDouble() ?? 180.0).clamp(
      80.0,
      600.0,
    );
    final ch = ((card['height'] as num?)?.toDouble() ?? 270.0).clamp(
      100.0,
      800.0,
    );
    final radius = (card['radius'] as num?)?.toDouble() ?? 16.0;
    final bg = AppTheme.parseColor(card['bg'], Colors.white);
    final borderColor = AppTheme.parseColor(
      card['borderColor'],
      const Color(0xFFE5E7EB),
    );
    final borderWidth = (card['borderWidth'] as num?)?.toDouble() ?? 1.0;

    return LayoutBuilder(
      builder: (context, constraints) {
        final w = constraints.maxWidth.isFinite ? constraints.maxWidth : cw;
        final h = constraints.maxHeight.isFinite
            ? constraints.maxHeight
            : w * ch / cw;
        final sx = w / cw;
        final sy = h / ch;

        return Container(
          width: w,
          height: h,
          decoration: BoxDecoration(
            color: bg,
            borderRadius: BorderRadius.circular(radius),
            border: Border.all(color: borderColor, width: borderWidth),
          ),
          clipBehavior: Clip.antiAlias,
          child: Stack(
            children: [
              Positioned.fill(
                child: GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTap: onTap,
                ),
              ),
              for (final entry in elements.entries)
                if (entry.value is Map)
                  _freeDrawLayer(
                    entry.key,
                    Map<String, dynamic>.from(entry.value as Map),
                    sx,
                    sy,
                  ),
            ],
          ),
        );
      },
    );
  }

  Widget _freeDrawLayer(
    String key,
    Map<String, dynamic> layer,
    double sx,
    double sy,
  ) {
    final x = ((layer['x'] as num?)?.toDouble() ?? 0) * sx;
    final y = ((layer['y'] as num?)?.toDouble() ?? 0) * sy;
    final w = ((layer['w'] as num?)?.toDouble() ?? 40) * sx;
    final h = ((layer['h'] as num?)?.toDouble() ?? 20) * sy;
    final kind = layer['type']?.toString() ?? '';
    final fg = AppTheme.parseColor(layer['color'], AppTheme.ink);
    final bg = layer['bg']?.toString() == 'transparent'
        ? Colors.transparent
        : AppTheme.parseColor(layer['bg'], Colors.transparent);
    final radius = (layer['radius'] as num?)?.toDouble() ?? 0;
    final fs = ((layer['fontSize'] as num?)?.toDouble() ?? 11).clamp(7.0, 26.0);
    final label = layer['text']?.toString() ?? '';

    Widget child;
    if (kind == 'image') {
      child = product.image != null
          ? CachedNetworkImage(imageUrl: product.image!, fit: BoxFit.contain)
          : const Icon(Icons.inventory_2_outlined, color: AppTheme.muted);
    } else if (kind == 'price') {
      child = Text(
        AppTheme.formatMoney(product.price),
        style: TextStyle(color: fg, fontSize: fs, fontWeight: FontWeight.w900),
      );
    } else if (kind == 'badge') {
      child = Text(
        product.discountPercent > 0
            ? tr('SAVE {0}%', [product.discountPercent])
            : label,
        style: TextStyle(color: fg, fontSize: fs, fontWeight: FontWeight.w800),
      );
    } else if (kind == 'button') {
      child = GestureDetector(
        onTap: () => onQuantityChanged(quantity + 1),
        child: Center(
          child: Text(
            quantity > 0 ? '$quantity' : (label.isNotEmpty ? label : tr('ADD +')),
            style: TextStyle(
              color: fg,
              fontSize: fs,
              fontWeight: FontWeight.w900,
            ),
          ),
        ),
      );
    } else {
      final text = key == 'title'
          ? product.name
          : (key == 'pack' ? (product.unit ?? label) : label);
      child = Text(
        text,
        maxLines: 2,
        overflow: TextOverflow.ellipsis,
        style: TextStyle(color: fg, fontSize: fs, fontWeight: FontWeight.w700),
      );
    }

    return Positioned(
      left: x,
      top: y,
      width: w,
      height: h,
      child: Container(
        decoration: BoxDecoration(
          color: bg,
          borderRadius: BorderRadius.circular(radius),
        ),
        alignment: Alignment.center,
        child: child,
      ),
    );
  }
}

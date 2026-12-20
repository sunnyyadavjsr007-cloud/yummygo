part of '../hero_canvas.dart';

class _LayerBody extends StatelessWidget {
  const _LayerBody({required this.layer});
  final Map<String, dynamic> layer;

  @override
  Widget build(BuildContext context) {
    final l = layer;
    final type = (l['type'] ?? 'image').toString();
    final fit = switch ((l['fit'] ?? 'contain').toString()) {
      'cover' => BoxFit.cover,
      'fill' => BoxFit.fill,
      _ => BoxFit.contain,
    };
    final media = ApiConfig.resolveMedia(l['media']);
    switch (type) {
      case 'text':
        return _StyledText(layer: l);
      case 'shape':
        final shape = (l['shape'] ?? 'rect').toString();
        final bw = HeroCanvasView._n(l['border_width'], 0);
        final bc = (l['border_color'] ?? '').toString();
        return DecoratedBox(
          decoration: BoxDecoration(
            color: HeroCanvasView._color(l['fill'], Colors.white),
            shape: shape == 'circle' ? BoxShape.circle : BoxShape.rectangle,
            borderRadius: shape == 'circle'
                ? null
                : BorderRadius.circular(
                    shape == 'pill' ? 999 : HeroCanvasView._n(l['radius'], 12),
                  ),
            border: bw > 0 && bc.isNotEmpty
                ? Border.all(
                    color: HeroCanvasView._color(bc, Colors.white),
                    width: bw,
                  )
                : null,
          ),
        );
      case 'card':
        final ink = HeroCanvasView._color(l['color'], const Color(0xFF8A1C1C));
        final fill = HeroCanvasView._color(l['fill'], Colors.white);
        final pill = (l['pill'] ?? '').toString();
        final band = HeroCanvasView._color(
          l['border_color'],
          const Color(0xFF7A1010),
        );
        return Container(
          decoration: BoxDecoration(
            color: fill,
            borderRadius: BorderRadius.circular(
              HeroCanvasView._n(l['radius'], 14),
            ),
            boxShadow: const [
              BoxShadow(
                color: Color(0x22000000),
                blurRadius: 10,
                offset: Offset(0, 4),
              ),
            ],
          ),
          clipBehavior: Clip.antiAlias,
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(6, 6, 6, 2),
                child: Text(
                  (l['title'] ?? '').toString(),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 11.5,
                    fontWeight: FontWeight.w800,
                    color: ink,
                  ),
                ),
              ),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 6,
                    vertical: 2,
                  ),
                  child: (media != null && media.isNotEmpty)
                      ? CachedNetworkImage(
                          imageUrl: media,
                          fit: BoxFit.contain,
                          width: double.infinity,
                          height: double.infinity,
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
                  padding: const EdgeInsets.symmetric(vertical: 3.5),
                  color: band,
                  child: Text(
                    pill,
                    maxLines: 1,
                    textAlign: TextAlign.center,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 10.5,
                      fontWeight: FontWeight.w800,
                      color: Colors.white,
                    ),
                  ),
                ),
            ],
          ),
        );
      case 'lottie':
        if (media == null || media.isEmpty) return const SizedBox.shrink();
        return Lottie.network(
          media,
          fit: fit,
          repeat: true,
          errorBuilder: (_, _, _) => const SizedBox.shrink(),
        );
      default: // image, GIF, animated WebP
        if (media == null || media.isEmpty) return const SizedBox.shrink();
        return CachedNetworkImage(
          imageUrl: media,
          fit: fit,
          width: double.infinity,
          height: double.infinity,
          errorWidget: (_, _, _) => const SizedBox.shrink(),
        );
    }
  }
}

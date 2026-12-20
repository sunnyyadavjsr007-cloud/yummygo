part of '../hero_canvas.dart';

/// Free-style hero: layers (picture / GIF / WebP / Lottie, text, shape, card) placed by percent of the canvas,
/// each with rotation, opacity, an optional tap target and an optional entrance + looping animation.
/// Everything comes from the layer form in the Home Layout Builder.
class HeroCanvasView extends StatefulWidget {
  const HeroCanvasView({
    super.key,
    required this.sec,
    required this.accent,
    required this.onTap,
  });

  final HomeLayoutSection sec;
  final Color accent;
  final void Function(Map<String, dynamic> layer) onTap;

  static Color _color(dynamic v, Color fallback) =>
      AppTheme.parseColor(v is String ? v : null, fallback);

  static double _n(dynamic v, double d) =>
      v is num ? v.toDouble() : (double.tryParse('${v ?? ''}') ?? d);

  @override
  State<HeroCanvasView> createState() => _HeroCanvasViewState();
}

class _HeroCanvasViewState extends State<HeroCanvasView> {
  /// Animations start when the hero first scrolls into view (not while it is still off-screen).
  bool _seen = false;

  HomeLayoutSection get sec => widget.sec;
  Color get accent => widget.accent;
  void Function(Map<String, dynamic> layer) get onTap => widget.onTap;
  static Color _color(dynamic v, Color fallback) =>
      HeroCanvasView._color(v, fallback);
  static double _n(dynamic v, double d) => HeroCanvasView._n(v, d);

  @override
  Widget build(BuildContext context) {
    final layers = sec.items;
    if (layers.isEmpty) return const SizedBox.shrink();
    final c = sec.config;
    final parts = (c['aspect'] ?? '16:9').toString().split(':');
    final aw = double.tryParse(parts.first) ?? 16;
    final ah = double.tryParse(parts.length > 1 ? parts[1] : '9') ?? 9;
    final bg = _color(c['background_color'], accent);
    final radius = _n(c['radius'], 18);

    return VisibilityDetector(
      key: Key('hero-canvas-${sec.id}'),
      onVisibilityChanged: (info) {
        if (!_seen && info.visibleFraction > 0.35 && mounted) {
          setState(() => _seen = true);
        }
      },
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 6),
        child: AspectRatio(
          aspectRatio: aw / ah,
          child: ClipRRect(
            borderRadius: BorderRadius.circular(radius),
            child: LayoutBuilder(
              builder: (context, box) {
                final w = box.maxWidth;
                final h = box.maxHeight;
                return ColoredBox(
                  color: bg,
                  child: Stack(
                    clipBehavior: Clip.hardEdge,
                    children: [
                      for (final l in layers)
                        Positioned(
                          left: w * _n(l['x_percent'], 0) / 100,
                          top: h * _n(l['y_percent'], 0) / 100,
                          width: w * _n(l['width_percent'], 30) / 100,
                          height: h * _n(l['height_percent'], 30) / 100,
                          child: AnimatedLayer(
                            key: ValueKey(
                              '${l['id']}-${l['anim_in']}-${l['anim_loop']}',
                            ),
                            layer: l,
                            play: _seen,
                            onTap: (l['redirect_type'] ?? 'none') == 'none'
                                ? null
                                : () => onTap(l),
                            child: _LayerFx(
                              layer: l,
                              child: _LayerBody(layer: l),
                            ),
                          ),
                        ),
                    ],
                  ),
                );
              },
            ),
          ),
        ),
      ),
    );
  }
}

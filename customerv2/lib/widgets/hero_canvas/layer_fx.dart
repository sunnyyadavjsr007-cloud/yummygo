part of '../hero_canvas.dart';

/// Layer effects for any layer type: drop shadow, glow and blur (a tinted, blurred copy drawn behind the layer).
class _LayerFx extends StatelessWidget {
  const _LayerFx({required this.layer, required this.child});
  final Map<String, dynamic> layer;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final l = layer;
    double n(String k) => HeroCanvasView._n(l[k], 0);
    Widget out = child;
    final blur = n('fx_blur');
    if (blur > 0) {
      out = ImageFiltered(
        imageFilter: ImageFilter.blur(sigmaX: blur, sigmaY: blur),
        child: out,
      );
    }
    final glow = n('fx_glow_blur');
    final shadow =
        n('fx_shadow_blur') > 0 ||
        n('fx_shadow_x') != 0 ||
        n('fx_shadow_y') != 0;
    if (!shadow && glow <= 0) return out;
    Widget tinted(Color c, double sigma, Offset off) => Transform.translate(
      offset: off,
      child: ImageFiltered(
        imageFilter: ImageFilter.blur(
          sigmaX: sigma,
          sigmaY: sigma,
          tileMode: TileMode.decal,
        ),
        child: ColorFiltered(
          colorFilter: ColorFilter.mode(c, BlendMode.srcIn),
          child: child,
        ),
      ),
    );
    return Stack(
      clipBehavior: Clip.none,
      fit: StackFit.expand,
      children: [
        if (glow > 0)
          tinted(
            _hexOrNull(l['fx_glow_color'], Colors.white),
            glow,
            Offset.zero,
          ),
        if (shadow)
          tinted(
            _hexOrNull(l['fx_shadow_color'], const Color(0x88000000)),
            math.max(0.1, n('fx_shadow_blur') / 2),
            Offset(n('fx_shadow_x'), n('fx_shadow_y')),
          ),
        out,
      ],
    );
  }
}

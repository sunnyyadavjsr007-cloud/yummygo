part of '../hero_canvas.dart';

/// Text layer: colour, weight, spacing, outline, shadow, glow, gradient fill and a highlight box,
/// all from the pre-made styles / fields in the designer.
class _StyledText extends StatelessWidget {
  const _StyledText({required this.layer});
  final Map<String, dynamic> layer;

  @override
  Widget build(BuildContext context) {
    final l = layer;
    double n(String k, double d) => HeroCanvasView._n(l[k], d);
    final align = switch ((l['align'] ?? 'center').toString()) {
      'left' => TextAlign.left,
      'right' => TextAlign.right,
      _ => TextAlign.center,
    };
    var text = (l['text'] ?? '').toString();
    if (l['uppercase'] == true) text = text.toUpperCase();
    final weight =
        FontWeight.values[((n('font_weight', 800) ~/ 100) - 1).clamp(0, 8)];
    final size = n('font_size', 18);
    final color = _hexOrNull(l['color'], Colors.white);
    final shadows = <Shadow>[
      if (n('shadow_blur', 0) > 0 ||
          n('shadow_x', 0) != 0 ||
          n('shadow_y', 0) != 0)
        Shadow(
          color: _hexOrNull(l['shadow_color'], const Color(0x66000000)),
          blurRadius: n('shadow_blur', 0),
          offset: Offset(n('shadow_x', 0), n('shadow_y', 0)),
        ),
      if (n('glow_blur', 0) > 0) ...[
        Shadow(
          color: _hexOrNull(l['glow_color'], Colors.white),
          blurRadius: n('glow_blur', 0),
        ),
        Shadow(
          color: _hexOrNull(l['glow_color'], Colors.white),
          blurRadius: n('glow_blur', 0) * 2,
        ),
      ],
    ];
    TextStyle base({Paint? foreground, Color? c}) => TextStyle(
      color: foreground == null ? (c ?? color) : null,
      foreground: foreground,
      fontSize: size,
      fontWeight: weight,
      fontStyle: l['italic'] == true ? FontStyle.italic : FontStyle.normal,
      letterSpacing: n('letter_spacing', 0),
      height: 1.15,
    );

    final hasGrad =
        (l['grad_from'] ?? '').toString().isNotEmpty &&
        (l['grad_to'] ?? '').toString().isNotEmpty;
    final strokeW = n('stroke_width', 0);
    Widget fill = Text(
      text,
      textAlign: align,
      style: base(
        c: hasGrad ? Colors.white : color,
      ).copyWith(shadows: strokeW > 0 ? null : shadows),
    );
    if (hasGrad) {
      final g1 = _hexOrNull(l['grad_from'], color);
      final g2 = _hexOrNull(l['grad_to'], color);
      fill = ShaderMask(
        blendMode: BlendMode.srcIn,
        shaderCallback: (r) => LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [g1, g2],
        ).createShader(r),
        child: fill,
      );
    }
    Widget content = fill;
    if (strokeW > 0) {
      final stroke = Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = strokeW * 2
        ..strokeJoin = StrokeJoin.round
        ..color = _hexOrNull(l['stroke_color'], Colors.black);
      content = Stack(
        children: [
          Text(
            text,
            textAlign: align,
            style: base(foreground: stroke).copyWith(shadows: shadows),
          ),
          fill,
        ],
      );
    }
    final bg = (l['text_bg'] ?? '').toString();
    if (bg.isNotEmpty) {
      content = Container(
        padding: EdgeInsets.symmetric(
          horizontal: size * 0.7,
          vertical: size * 0.25,
        ),
        decoration: BoxDecoration(
          color: _hexOrNull(bg, Colors.transparent),
          borderRadius: BorderRadius.circular(n('text_bg_radius', 0)),
        ),
        child: content,
      );
    }
    return Align(
      alignment: align == TextAlign.left
          ? Alignment.centerLeft
          : (align == TextAlign.right
                ? Alignment.centerRight
                : Alignment.center),
      child: FittedBox(fit: BoxFit.scaleDown, child: content),
    );
  }
}

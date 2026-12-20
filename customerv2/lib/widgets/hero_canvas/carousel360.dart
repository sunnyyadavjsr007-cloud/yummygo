part of '../hero_canvas.dart';

/// 360° banner carousel: the pictures sit on an upright cylinder that turns, front picture tappable.
/// Drag to spin it; it also turns by itself at the interval set in the builder.
class Carousel360 extends StatefulWidget {
  const Carousel360({
    super.key,
    required this.count,
    required this.itemBuilder,
    this.autoplay = true,
    this.interval = const Duration(milliseconds: 3500),
    this.dotColor = Colors.white,
  });

  final int count;
  final IndexedWidgetBuilder itemBuilder;
  final bool autoplay;
  final Duration interval;
  final Color dotColor;

  @override
  State<Carousel360> createState() => _Carousel360State();
}

class _Carousel360State extends State<Carousel360>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 750),
  );
  double _pos = 0;
  double _from = 0;
  double _to = 0;
  Timer? _timer;
  bool _dragging = false;

  @override
  void initState() {
    super.initState();
    _c.addListener(() {
      final t = Curves.easeInOutCubic.transform(_c.value);
      setState(() => _pos = _from + (_to - _from) * t);
    });
    if (widget.autoplay && widget.count > 1) {
      _timer = Timer.periodic(widget.interval, (_) {
        if (!mounted || _dragging) return;
        _spinTo(_pos.round() + 1.0);
      });
    }
  }

  void _spinTo(double target) {
    _from = _pos;
    _to = target;
    _c.forward(from: 0);
  }

  @override
  void dispose() {
    _timer?.cancel();
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final n = widget.count;
    if (n == 0) return const SizedBox.shrink();
    // The ring always has at least 6 faces (pictures repeat around it), so the 360° turn is visible
    // even with two or three banners.
    final slots = n >= 6 ? n : n * (6 / n).ceil();
    return LayoutBuilder(
      builder: (context, box) {
        final w = box.maxWidth;
        final h = box.maxHeight - 18;
        final itemW = math.min(w * 0.62, h * 2.4);
        // Radius so that neighbouring faces just touch; a small cylinder for few pictures.
        final r = itemW / (2 * math.tan(math.pi / slots)) * 1.15;

        final faces = <_Face>[];
        for (var i = 0; i < slots; i++) {
          var d = (i - _pos) % slots;
          if (d > slots / 2) d -= slots;
          if (d < -slots / 2) d += slots;
          final ang = d * 2 * math.pi / slots;
          faces.add(_Face(i % n, ang, math.cos(ang)));
        }
        faces.sort((a, b) => a.depth.compareTo(b.depth)); // back to front

        return GestureDetector(
          behavior: HitTestBehavior.opaque,
          onHorizontalDragStart: (_) {
            _dragging = true;
            _c.stop();
          },
          onHorizontalDragUpdate: (d) =>
              setState(() => _pos -= d.delta.dx / (itemW * 0.9)),
          onHorizontalDragEnd: (d) {
            _dragging = false;
            final fling = -(d.primaryVelocity ?? 0) / 1800;
            _spinTo((_pos + fling).roundToDouble());
          },
          child: Column(
            children: [
              SizedBox(
                height: h,
                width: w,
                child: Transform(
                  alignment: Alignment.center,
                  transform: Matrix4.identity()..setEntry(3, 2, 0.0011),
                  child: Stack(
                    clipBehavior: Clip.none,
                    alignment: Alignment.center,
                    children: [
                      for (final f in faces)
                        if (f.depth > -0.35)
                          Transform(
                            alignment: Alignment.center,
                            transform: Matrix4.identity()
                              ..translateByDouble(
                                r * math.sin(f.angle),
                                0.0,
                                r * math.cos(f.angle) - r,
                                1.0,
                              )
                              ..rotateY(f.angle),
                            child: IgnorePointer(
                              ignoring: f.depth < 0.9,
                              child: Opacity(
                                opacity: (0.35 + 0.65 * ((f.depth + 1) / 2))
                                    .clamp(0.0, 1.0),
                                child: SizedBox(
                                  width: itemW,
                                  height: h,
                                  child: widget.itemBuilder(context, f.index),
                                ),
                              ),
                            ),
                          ),
                    ],
                  ),
                ),
              ),
              SizedBox(
                height: 18,
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    for (var i = 0; i < n; i++)
                      AnimatedContainer(
                        duration: const Duration(milliseconds: 250),
                        margin: const EdgeInsets.symmetric(horizontal: 2.5),
                        width: i == (_pos.round() % n) ? 16 : 6,
                        height: 6,
                        decoration: BoxDecoration(
                          color: i == (_pos.round() % n)
                              ? widget.dotColor
                              : widget.dotColor.withValues(alpha: 0.3),
                          borderRadius: BorderRadius.circular(99),
                        ),
                      ),
                  ],
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}

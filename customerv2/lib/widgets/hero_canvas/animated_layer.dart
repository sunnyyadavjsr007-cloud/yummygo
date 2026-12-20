part of '../hero_canvas.dart';

/// One layer with its rotation, opacity, tap target, entrance animation (plays once) and loop animation.
class AnimatedLayer extends StatefulWidget {
  const AnimatedLayer({
    super.key,
    required this.layer,
    required this.child,
    this.play = true,
    this.onTap,
  });

  /// Reads anim_in / anim_in_ms / anim_delay_ms / anim_loop / anim_loop_ms / easing / rotation / opacity from [layer].
  final Map<String, dynamic> layer;
  final Widget child;
  final bool play;
  final VoidCallback? onTap;

  @override
  State<AnimatedLayer> createState() => _AnimatedLayerState();
}

class _AnimatedLayerState extends State<AnimatedLayer>
    with TickerProviderStateMixin {
  AnimationController? _in;
  AnimationController? _loop;
  bool _started = false;

  String get _animIn => (widget.layer['anim_in'] ?? 'none').toString();
  String get _animLoop => (widget.layer['anim_loop'] ?? 'none').toString();

  Curve get _curve => switch ((widget.layer['easing'] ?? 'smooth').toString()) {
    'bounce' => Curves.elasticOut,
    'linear' => Curves.linear,
    _ => Curves.easeOutCubic,
  };

  bool _begun = false;

  @override
  void initState() {
    super.initState();
    if (widget.play) _begin();
  }

  @override
  void didUpdateWidget(covariant AnimatedLayer old) {
    super.didUpdateWidget(old);
    if (!old.play && widget.play) _begin();
  }

  void _begin() {
    if (_begun) return;
    _begun = true;
    final inMs = HeroCanvasView._n(widget.layer['anim_in_ms'], 600).toInt();
    final delay = HeroCanvasView._n(widget.layer['anim_delay_ms'], 0).toInt();
    if (_animIn != 'none') {
      _in = AnimationController(
        vsync: this,
        duration: Duration(milliseconds: inMs),
      );
      Future.delayed(Duration(milliseconds: delay), () {
        if (mounted) {
          setState(() => _started = true);
          _in?.forward();
          _startLoop();
        }
      });
    } else {
      _started = true;
      _startLoop();
    }
  }

  void _startLoop() {
    if (_animLoop == 'none' || _loop != null) return;
    final ms = HeroCanvasView._n(widget.layer['anim_loop_ms'], 2200).toInt();
    _loop = AnimationController(
      vsync: this,
      duration: Duration(milliseconds: ms),
    )..repeat(reverse: _animLoop != 'spin' && _animLoop != 'shimmer');
    if (mounted) setState(() {});
  }

  @override
  void dispose() {
    _in?.dispose();
    _loop?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = widget.layer;
    final rotation = HeroCanvasView._n(l['rotation'], 0) * math.pi / 180;
    final opacity = (HeroCanvasView._n(l['opacity'], 100) / 100).clamp(
      0.0,
      1.0,
    );

    Widget child = widget.child;
    if (_animLoop != 'none' && _loop != null) {
      final ctrl = _loop!;
      child = AnimatedBuilder(
        animation: ctrl,
        child: child,
        builder: (_, c) {
          final t = Curves.easeInOut.transform(ctrl.value);
          final s = (t - 0.5) * 2; // -1..1
          switch (_animLoop) {
            case 'float':
              return FractionalTranslation(
                translation: Offset(0, s * 0.05),
                child: c,
              );
            case 'pulse':
              return Transform.scale(scale: 1 + s * 0.06, child: c);
            case 'bounce':
              return FractionalTranslation(
                translation: Offset(0, -t.abs() * 0.12),
                child: c,
              );
            case 'heartbeat':
              final beat = math.max(
                math.sin(ctrl.value * math.pi * 4).clamp(0.0, 1.0),
                0.0,
              );
              return Transform.scale(scale: 1 + beat * 0.14, child: c);
            case 'tada':
              return Transform.scale(
                scale: 1 + (s.abs()) * 0.08,
                child: Transform.rotate(
                  angle: math.sin(ctrl.value * math.pi * 6) * 0.07,
                  child: c,
                ),
              );
            case 'blink':
              return Opacity(opacity: ctrl.value > 0.5 ? 1.0 : 0.25, child: c);
            case 'glow':
              return ColorFiltered(
                colorFilter: ColorFilter.matrix(<double>[
                  1 + t * 0.35,
                  0,
                  0,
                  0,
                  t * 28,
                  0,
                  1 + t * 0.35,
                  0,
                  0,
                  t * 28,
                  0,
                  0,
                  1 + t * 0.35,
                  0,
                  t * 28,
                  0,
                  0,
                  0,
                  1,
                  0,
                ]),
                child: c,
              );
            case 'rubber':
              return Transform.scale(
                scaleX: 1 + s * 0.07,
                scaleY: 1 - s * 0.07,
                child: c,
              );
            case 'wiggle':
              return Transform.rotate(angle: s * 0.08, child: c);
            case 'sway':
              return Transform.rotate(angle: s * 0.05, child: c);
            case 'spin':
              return Transform.rotate(
                angle: ctrl.value * 2 * math.pi,
                child: c,
              );
            case 'shimmer':
              return ShaderMask(
                blendMode: BlendMode.srcATop,
                shaderCallback: (r) => LinearGradient(
                  begin: Alignment(-1.6 + ctrl.value * 3.2, -0.4),
                  end: Alignment(-0.6 + ctrl.value * 3.2, 0.4),
                  colors: const [
                    Color(0x00FFFFFF),
                    Color(0x88FFFFFF),
                    Color(0x00FFFFFF),
                  ],
                  stops: const [0.0, 0.5, 1.0],
                ).createShader(r),
                child: c,
              );
          }
          return c!;
        },
      );
    }

    if (_in != null) {
      final ctrl = _in!;
      final inner = child;
      child = AnimatedBuilder(
        animation: ctrl,
        child: inner,
        builder: (_, c) {
          if (!_started && ctrl.value == 0) {
            return Opacity(opacity: 0, child: c);
          }
          final t = _curve.transform(ctrl.value);
          final plain = ctrl.value.clamp(0.0, 1.0);
          switch (_animIn) {
            case 'fade':
              return Opacity(opacity: plain, child: c);
            case 'flip':
              return Opacity(
                opacity: plain,
                child: Transform(
                  alignment: Alignment.center,
                  transform: Matrix4.identity()
                    ..setEntry(3, 2, 0.002)
                    ..rotateY((1 - t) * math.pi / 2),
                  child: c,
                ),
              );
            case 'drop':
              return Opacity(
                opacity: plain,
                child: FractionalTranslation(
                  translation: Offset(0, -(1 - t) * 1.1),
                  child: c,
                ),
              );
            case 'blur_in':
              return Opacity(
                opacity: plain,
                child: ImageFiltered(
                  imageFilter: ImageFilter.blur(
                    sigmaX: (1 - plain) * 14,
                    sigmaY: (1 - plain) * 14,
                  ),
                  child: c,
                ),
              );
            case 'swing':
              return Opacity(
                opacity: plain,
                child: Transform.rotate(
                  alignment: Alignment.topCenter,
                  angle: (1 - t) * 0.9 * math.cos(ctrl.value * math.pi * 3),
                  child: c,
                ),
              );
            case 'wipe':
              return ClipRect(
                child: Align(
                  alignment: Alignment.centerLeft,
                  widthFactor: t.clamp(0.001, 1.0),
                  child: c,
                ),
              );
            case 'slide_left':
              return Opacity(
                opacity: plain,
                child: FractionalTranslation(
                  translation: Offset(-(1 - t) * 0.6, 0),
                  child: c,
                ),
              );
            case 'slide_right':
              return Opacity(
                opacity: plain,
                child: FractionalTranslation(
                  translation: Offset((1 - t) * 0.6, 0),
                  child: c,
                ),
              );
            case 'slide_up':
              return Opacity(
                opacity: plain,
                child: FractionalTranslation(
                  translation: Offset(0, (1 - t) * 0.6),
                  child: c,
                ),
              );
            case 'slide_down':
              return Opacity(
                opacity: plain,
                child: FractionalTranslation(
                  translation: Offset(0, -(1 - t) * 0.6),
                  child: c,
                ),
              );
            case 'zoom':
              return Opacity(
                opacity: plain,
                child: Transform.scale(scale: 0.5 + 0.5 * t, child: c),
              );
            case 'bounce':
              return Opacity(
                opacity: plain.clamp(0.0, 1.0),
                child: Transform.scale(scale: math.max(0.0, t), child: c),
              );
            case 'rotate':
              return Opacity(
                opacity: plain,
                child: Transform.rotate(
                  angle: (1 - t) * -math.pi / 2,
                  child: c,
                ),
              );
          }
          return c!;
        },
      );
    }

    child = Opacity(opacity: opacity, child: child);
    if (rotation != 0) child = Transform.rotate(angle: rotation, child: child);
    if (widget.onTap != null) {
      child = GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: widget.onTap,
        child: child,
      );
    }
    return child;
  }
}

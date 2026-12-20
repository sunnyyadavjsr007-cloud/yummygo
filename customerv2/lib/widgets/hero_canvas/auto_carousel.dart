part of '../hero_canvas.dart';

/// Auto-sliding pager with page dots: banner carousels. [fraction] < 1 shows the neighbours peeking in;
/// [spotlight] enlarges the centre page. Dragging pauses the slide for a few seconds.
class AutoCarousel extends StatefulWidget {
  const AutoCarousel({
    super.key,
    required this.count,
    required this.itemBuilder,
    this.fraction = 1.0,
    this.autoplay = true,
    this.interval = const Duration(milliseconds: 3500),
    this.spotlight = false,
    this.dotColor = Colors.white,
  });

  final int count;
  final IndexedWidgetBuilder itemBuilder;
  final double fraction;
  final bool autoplay;
  final Duration interval;
  final bool spotlight;
  final Color dotColor;

  @override
  State<AutoCarousel> createState() => _AutoCarouselState();
}

class _AutoCarouselState extends State<AutoCarousel> {
  late final PageController _pc = PageController(
    viewportFraction: widget.fraction,
  );
  Timer? _timer;
  int _page = 0;
  bool _touching = false;

  @override
  void initState() {
    super.initState();
    _schedule();
  }

  void _schedule() {
    _timer?.cancel();
    if (!widget.autoplay || widget.count < 2) return;
    _timer = Timer.periodic(widget.interval, (_) {
      if (!mounted || _touching || !_pc.hasClients) return;
      final next = (_page + 1) % widget.count;
      _pc.animateToPage(
        next,
        duration: const Duration(milliseconds: 450),
        curve: Curves.easeOutCubic,
      );
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _pc.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Stack(
      children: [
        Listener(
          onPointerDown: (_) => _touching = true,
          onPointerUp: (_) => Future.delayed(
            const Duration(seconds: 3),
            () => _touching = false,
          ),
          onPointerCancel: (_) => _touching = false,
          child: PageView.builder(
            controller: _pc,
            itemCount: widget.count,
            onPageChanged: (i) => setState(() => _page = i),
            itemBuilder: (context, i) {
              final child = widget.itemBuilder(context, i);
              if (!widget.spotlight) return child;
              return AnimatedBuilder(
                animation: _pc,
                child: child,
                builder: (_, c) {
                  var d = 1.0;
                  if (_pc.position.haveDimensions) {
                    d = ((_pc.page ?? _page.toDouble()) - i).abs().clamp(
                      0.0,
                      1.0,
                    );
                  }
                  return Transform.scale(
                    scale: 1 - d * 0.1,
                    child: Opacity(opacity: 1 - d * 0.25, child: c),
                  );
                },
              );
            },
          ),
        ),
        if (widget.count > 1)
          Positioned(
            left: 0,
            right: 0,
            bottom: 12,
            child: IgnorePointer(
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  for (var i = 0; i < widget.count; i++)
                    AnimatedContainer(
                      duration: const Duration(milliseconds: 250),
                      margin: const EdgeInsets.symmetric(horizontal: 2.5),
                      width: i == _page ? 16 : 6,
                      height: 6,
                      decoration: BoxDecoration(
                        color: i == _page
                            ? Colors.white
                            : Colors.white.withValues(alpha: 0.55),
                        borderRadius: BorderRadius.circular(99),
                        boxShadow: const [
                          BoxShadow(color: Color(0x55000000), blurRadius: 3),
                        ],
                      ),
                    ),
                ],
              ),
            ),
          ),
      ],
    );
  }
}

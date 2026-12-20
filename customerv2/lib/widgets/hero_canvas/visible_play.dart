part of '../hero_canvas.dart';

/// Builds [builder] with `play == false` until the widget first scrolls into view, then `true` (so entrance
/// animations start when people actually see them, not while the section is still off-screen).
class VisiblePlay extends StatefulWidget {
  const VisiblePlay({super.key, required this.id, required this.builder});

  final String id;
  final Widget Function(bool play) builder;

  @override
  State<VisiblePlay> createState() => _VisiblePlayState();
}

class _VisiblePlayState extends State<VisiblePlay> {
  bool _seen = false;

  @override
  Widget build(BuildContext context) {
    return VisibilityDetector(
      key: Key('visible-play-${widget.id}'),
      onVisibilityChanged: (info) {
        if (!_seen && info.visibleFraction > 0.35 && mounted) {
          setState(() => _seen = true);
        }
      },
      child: widget.builder(_seen),
    );
  }
}

part of '../auth_screens.dart';

/// Slow up-and-down float for the logo badge.
class _Float extends StatefulWidget {
  const _Float({required this.child});
  final Widget child;
  @override
  State<_Float> createState() => _FloatState();
}

class _FloatState extends State<_Float> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 2400),
  )..repeat(reverse: true);

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final t = CurvedAnimation(parent: _c, curve: Curves.easeInOut);
    return AnimatedBuilder(
      animation: t,
      child: widget.child,
      builder: (_, child) =>
          Transform.translate(offset: Offset(0, -6 * t.value), child: child),
    );
  }
}

part of '../food_screens.dart';

class _VegSquareBadge extends StatelessWidget {
  const _VegSquareBadge({required this.isVeg, this.size = 14});
  final bool isVeg;
  final double size;

  @override
  Widget build(BuildContext context) {
    final c = isVeg ? const Color(0xFF15803D) : const Color(0xFFDC2626);
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: Colors.white,
        border: Border.all(color: c, width: 1.4),
        borderRadius: BorderRadius.circular(3.5),
      ),
      alignment: Alignment.center,
      child: isVeg
          ? Container(
              width: size * 0.48,
              height: size * 0.48,
              decoration: BoxDecoration(color: c, shape: BoxShape.circle),
            )
          : CustomPaint(
              size: Size(size * 0.56, size * 0.52),
              painter: _NonVegTrianglePainter(color: c),
            ),
    );
  }
}

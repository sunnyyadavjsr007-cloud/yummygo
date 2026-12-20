part of '../food_screens.dart';

class _NonVegTrianglePainter extends CustomPainter {
  const _NonVegTrianglePainter({required this.color});
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final path = Path()
      ..moveTo(size.width / 2, 0)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();
    canvas.drawPath(path, Paint()..color = color);
  }

  @override
  bool shouldRepaint(covariant _NonVegTrianglePainter old) =>
      old.color != color;
}

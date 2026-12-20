part of '../home_layout_renderer.dart';

class _ShelfTabPainter extends CustomPainter {
  const _ShelfTabPainter({
    required this.selected,
    required this.isFirst,
    required this.color,
  });

  final bool selected;
  final bool isFirst;
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width;
    final h = size.height;
    final path = Path();
    final strokePath = Path();

    if (selected) {
      if (isFirst) {
        path.moveTo(0, h);
        path.quadraticBezierTo(11, h, 11, h - 8);
        path.lineTo(11, 14);
        path.quadraticBezierTo(11, 0, 25, 0);
        path.lineTo(w - 28, 0);
        path.quadraticBezierTo(w - 16, 0, w - 13, 10);
        path.lineTo(w - 6, h - 10);
        path.quadraticBezierTo(w - 4, h, w + 8, h);
        path.lineTo(0, h);
        path.close();

        strokePath.moveTo(0, h);
        strokePath.quadraticBezierTo(11, h, 11, h - 8);
        strokePath.lineTo(11, 14);
        strokePath.quadraticBezierTo(11, 0, 25, 0);
        strokePath.lineTo(w - 28, 0);
        strokePath.quadraticBezierTo(w - 16, 0, w - 13, 10);
        strokePath.lineTo(w - 6, h - 10);
        strokePath.quadraticBezierTo(w - 4, h, w + 8, h);
      } else {
        path.moveTo(0, h);
        path.lineTo(3, 14);
        path.quadraticBezierTo(3, 0, 17, 0);
        path.lineTo(w - 28, 0);
        path.quadraticBezierTo(w - 16, 0, w - 13, 10);
        path.lineTo(w - 6, h - 10);
        path.quadraticBezierTo(w - 4, h, w + 8, h);
        path.lineTo(0, h);
        path.close();

        strokePath.moveTo(0, h);
        strokePath.lineTo(3, 14);
        strokePath.quadraticBezierTo(3, 0, 17, 0);
        strokePath.lineTo(w - 28, 0);
        strokePath.quadraticBezierTo(w - 16, 0, w - 13, 10);
        strokePath.lineTo(w - 6, h - 10);
        strokePath.quadraticBezierTo(w - 4, h, w + 8, h);
      }

      final fillPaint = Paint()
        ..style = PaintingStyle.fill
        ..shader = LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [
            Colors.white.withValues(alpha: 0.95),
            color.withValues(alpha: 0.98),
            color,
          ],
          stops: const [0.0, 0.18, 1.0],
        ).createShader(Rect.fromLTWH(0, 0, w, h));
      canvas.drawPath(path, fillPaint);

      final strokePaint = Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2.0
        ..strokeCap = StrokeCap.round
        ..color = Colors.white.withValues(alpha: 0.95);
      canvas.drawPath(strokePath, strokePaint);
    } else {
      path.moveTo(3, h);
      path.lineTo(3, 14);
      path.quadraticBezierTo(3, 0, 17, 0);
      path.lineTo(w - 28, 0);
      path.quadraticBezierTo(w - 16, 0, w - 13, 10);
      path.lineTo(w - 7, h - 8);
      path.quadraticBezierTo(w - 5, h, w + 6, h);
      path.lineTo(3, h);
      path.close();

      strokePath.moveTo(3, h);
      strokePath.lineTo(3, 14);
      strokePath.quadraticBezierTo(3, 0, 17, 0);
      strokePath.lineTo(w - 28, 0);
      strokePath.quadraticBezierTo(w - 16, 0, w - 13, 10);
      strokePath.lineTo(w - 7, h - 8);
      strokePath.quadraticBezierTo(w - 5, h, w + 6, h);

      final fillPaint = Paint()
        ..style = PaintingStyle.fill
        ..shader = LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [
            Colors.white.withValues(alpha: 0.95),
            const Color(0xFFF8FAFC).withValues(alpha: 0.9),
          ],
          stops: const [0.0, 1.0],
        ).createShader(Rect.fromLTWH(0, 0, w, h));
      canvas.drawPath(path, fillPaint);

      final strokePaint = Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.5
        ..strokeCap = StrokeCap.round
        ..color = Colors.white.withValues(alpha: 0.85);
      canvas.drawPath(strokePath, strokePaint);
    }
  }

  @override
  bool shouldRepaint(covariant _ShelfTabPainter oldDelegate) =>
      oldDelegate.selected != selected ||
      oldDelegate.isFirst != isFirst ||
      oldDelegate.color != color;
}

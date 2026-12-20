part of '../hypercom_home_header.dart';

/// Exact HyperCom sloped-shoulder curved folder tab for top service switcher.
class _ServiceFolderTabPainter extends CustomPainter {
  const _ServiceFolderTabPainter({
    required this.isSelected,
    required this.color,
    this.isLast = false,
  });

  final bool isSelected;
  final Color color;
  final bool isLast;

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width;
    final h = size.height;
    final yTop = isSelected ? 0.0 : 3.5;

    final path = Path()
      ..moveTo(0, h)
      ..lineTo(0, yTop + 13)
      ..quadraticBezierTo(0, yTop, 14, yTop);

    if (isLast) {
      path
        ..lineTo(w - 14, yTop)
        ..quadraticBezierTo(w, yTop, w, yTop + 13)
        ..lineTo(w, h)
        ..lineTo(0, h)
        ..close();
    } else {
      path
        ..lineTo(w - 22, yTop)
        ..quadraticBezierTo(w - 9, yTop, w - 5, yTop + 10)
        ..lineTo(w - 1, h - 6)
        ..quadraticBezierTo(w + 1, h, w + 9, h)
        ..lineTo(0, h)
        ..close();
    }

    if (!isSelected) {
      canvas.drawShadow(path, Colors.black.withValues(alpha: 0.08), 3, false);
    }

    final fill = Paint()..style = PaintingStyle.fill;
    if (isSelected) {
      fill.color = color;
    } else {
      fill.shader = LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [
          Colors.white.withValues(alpha: 0.88),
          Colors.white.withValues(alpha: 0.72),
        ],
      ).createShader(Rect.fromLTWH(0, 0, w, h));
    }
    canvas.drawPath(path, fill);

    final stroke = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.3
      ..shader = LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [
          Colors.white.withValues(alpha: isSelected ? 0.75 : 0.90),
          Colors.white.withValues(alpha: 0.25),
        ],
      ).createShader(Rect.fromLTWH(0, 0, w, h));
    canvas.drawPath(path, stroke);
  }

  @override
  bool shouldRepaint(covariant _ServiceFolderTabPainter old) =>
      old.isSelected != isSelected ||
      old.color != color ||
      old.isLast != isLast;
}

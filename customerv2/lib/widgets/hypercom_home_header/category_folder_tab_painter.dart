part of '../hypercom_home_header.dart';

/// Exact HyperCom HeaderCategoryTabPainter with slanted shoulder + 3-layer glowing glass liner.
class _CategoryFolderTabPainter extends CustomPainter {
  const _CategoryFolderTabPainter({
    required this.selected,
    required this.isLast,
    required this.activeColor,
  });

  final bool selected;
  final bool isLast;
  final Color activeColor;

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width;
    final h = size.height;
    final path = Path();

    if (isLast) {
      path
        ..moveTo(2, h)
        ..lineTo(2, 12)
        ..quadraticBezierTo(2, 0, 14, 0)
        ..lineTo(w - 14, 0)
        ..quadraticBezierTo(w, 0, w, 12)
        ..lineTo(w, h)
        ..close();
    } else {
      path
        ..moveTo(2, h)
        ..lineTo(2, 12)
        ..quadraticBezierTo(2, 0, 14, 0)
        ..lineTo(w - 22, 0)
        ..quadraticBezierTo(w - 12, 0, w - 9, 9)
        ..lineTo(w - 4, h - 7)
        ..quadraticBezierTo(w - 2, h, w + 6, h)
        ..lineTo(2, h)
        ..close();
    }

    canvas.drawShadow(path, Colors.black.withValues(alpha: 0.06), 2.5, false);

    final fill = Paint()
      ..style = PaintingStyle.fill
      ..shader = LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: selected
            ? [Colors.white.withValues(alpha: 0.96), Colors.white]
            : [
                Colors.white.withValues(alpha: 0.84),
                Colors.white.withValues(alpha: 0.68),
              ],
      ).createShader(Rect.fromLTWH(0, 0, w, h));
    canvas.drawPath(path, fill);

    final border = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.2
      ..color = Colors.white.withValues(alpha: 0.90);
    canvas.drawPath(path, border);

    if (selected) {
      final linerY = h - 3.0;
      final linerStart = 12.0;
      final linerEnd = w - 20.0;

      // 1. Ambient glow
      canvas.drawLine(
        Offset(linerStart, linerY),
        Offset(linerEnd, linerY),
        Paint()
          ..color = activeColor.withValues(alpha: 0.45)
          ..strokeWidth = 5.5
          ..strokeCap = StrokeCap.round
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 4.0),
      );
      // 2. Core vibrant liner
      canvas.drawLine(
        Offset(linerStart, linerY),
        Offset(linerEnd, linerY),
        Paint()
          ..color = activeColor
          ..strokeWidth = 3.0
          ..strokeCap = StrokeCap.round,
      );
      // 3. Specular white highlight
      canvas.drawLine(
        Offset(linerStart + 4, linerY - 1),
        Offset(linerEnd - 4, linerY - 1),
        Paint()
          ..color = Colors.white.withValues(alpha: 0.80)
          ..strokeWidth = 1.1
          ..strokeCap = StrokeCap.round,
      );
    }
  }

  @override
  bool shouldRepaint(covariant _CategoryFolderTabPainter old) =>
      old.selected != selected ||
      old.isLast != isLast ||
      old.activeColor != activeColor;
}

part of '../home_layout_renderer.dart';

class _HypercomBlueGiftBoxPainter extends CustomPainter {
  const _HypercomBlueGiftBoxPainter();

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width;
    final h = size.height;

    final bowPaint = Paint()
      ..shader = const LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [Colors.white, Color(0xFFE2E8F0), Color(0xFFCBD5E1)],
      ).createShader(Rect.fromLTWH(0, 0, w, h * 0.45));

    final leftLoop = Path()
      ..moveTo(w * 0.48, h * 0.34)
      ..cubicTo(w * 0.28, h * 0.02, w * 0.10, h * 0.12, w * 0.18, h * 0.31)
      ..cubicTo(w * 0.24, h * 0.41, w * 0.38, h * 0.38, w * 0.48, h * 0.36)
      ..close();
    final rightLoop = Path()
      ..moveTo(w * 0.52, h * 0.34)
      ..cubicTo(w * 0.72, h * 0.02, w * 0.90, h * 0.12, w * 0.82, h * 0.31)
      ..cubicTo(w * 0.76, h * 0.41, w * 0.62, h * 0.38, w * 0.52, h * 0.36)
      ..close();
    canvas.drawPath(leftLoop, bowPaint);
    canvas.drawPath(rightLoop, bowPaint);

    canvas.drawOval(
      Rect.fromCenter(
        center: Offset(w * 0.50, h * 0.34),
        width: w * 0.14,
        height: h * 0.12,
      ),
      Paint()..color = Colors.white,
    );

    final lidRect = RRect.fromRectAndRadius(
      Rect.fromLTWH(w * 0.10, h * 0.36, w * 0.80, h * 0.18),
      const Radius.circular(3.5),
    );
    canvas.drawRRect(
      lidRect,
      Paint()
        ..shader = const LinearGradient(
          colors: [
            Color(0xFF0B5CFF),
            Color(0xFF2575FF),
            Color(0xFF0044DD),
            Color(0xFF0031A8),
          ],
        ).createShader(lidRect.outerRect),
    );

    final bodyRect = Rect.fromLTWH(w * 0.14, h * 0.54, w * 0.72, h * 0.46);
    canvas.drawRect(
      bodyRect,
      Paint()
        ..shader = const LinearGradient(
          colors: [
            Color(0xFF0048E8),
            Color(0xFF1D68FF),
            Color(0xFF0041D6),
            Color(0xFF00258C),
          ],
        ).createShader(bodyRect),
    );

    canvas.drawRect(
      Rect.fromLTWH(w * 0.14, h * 0.54, w * 0.72, h * 0.05),
      Paint()..color = const Color(0x66001A66),
    );

    final ribRect = Rect.fromLTWH(w * 0.42, h * 0.36, w * 0.16, h * 0.64);
    canvas.drawRect(
      ribRect,
      Paint()
        ..shader = const LinearGradient(
          colors: [
            Color(0xFFCBD5E1),
            Colors.white,
            Color(0xFFF1F5F9),
            Color(0xFF94A3B8),
          ],
        ).createShader(ribRect),
    );
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

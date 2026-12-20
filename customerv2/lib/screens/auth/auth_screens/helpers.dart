part of '../auth_screens.dart';

// App-Shell-matched palette (pure chunky white canvas, slate ink, dynamic service accent)
const kAuthInk = Color(0xFF0F172A);

const kAuthSub = Color(0xFF64748B);

const kAuthIndigo = AppTheme.qcGreen;

const kAuthField = Color(0xFFF8FAFC);

const kAuthLine = Color(0xFFE2E8F0);

/// Resolves the active App Shell accent color (falls back to qcGreen when header is white/light).
Color resolveAppShellAccent(BuildContext context) {
  try {
    final c = context.watch<AppShellProvider>().activeService.headerColor;
    if (c.computeLuminance() <= 0.80) return c;
  } catch (_) {}
  return AppTheme.qcGreen;
}

String _mask(String phone) {
  final p = phone.replaceAll(RegExp(r'\s'), '');
  if (p.length <= 5) return p;
  return '${p.substring(0, 3)}****${p.substring(p.length - 2)}';
}

/// Cross-fades + slides between two steps of a flow (e.g. details → 6-digit code).
Widget authStepSwitcher(Widget child) => AnimatedSwitcher(
  duration: const Duration(milliseconds: 380),
  switchInCurve: Curves.easeOutCubic,
  switchOutCurve: Curves.easeIn,
  transitionBuilder: (c, a) => FadeTransition(
    opacity: a,
    child: SlideTransition(
      position: Tween(begin: const Offset(.06, 0), end: Offset.zero).animate(a),
      child: c,
    ),
  ),
  child: child,
);

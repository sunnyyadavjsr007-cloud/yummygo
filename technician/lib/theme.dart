import 'package:flutter/material.dart';

/// Shared design tokens for the YummyGo Technician (Pro) app.
/// Solid frosted white glassmorphism theme (no transparent/see-through surfaces).
class Brand {
  static const Color primary = Color(0xFF7C3AED);
  static const Color primarySoft = Color(0xFFF3EEFF);
  static const Color primaryBorder = Color(0xFFDDD6FE);
  static const Color ink = Color(0xFF0F172A);
  static const Color muted = Color(0xFF64748B);
  static const Color border = Color(0xFFE2E8F0);
  static const Color surface = Color(0xFFF8FAFC);
  static const Color green = Color(0xFF16A34A);
  static const Color greenSoft = Color(0xFFECFDF5);
  static const Color greenBorder = Color(0xFFBBF7D0);
  static const Color amber = Color(0xFFD97706);
  static const Color amberSoft = Color(0xFFFFFBEB);
  static const Color amberBorder = Color(0xFFFDE68A);
  static const Color red = Color(0xFFDC2626);
  static const Color redSoft = Color(0xFFFEF2F2);
  static const Color redBorder = Color(0xFFFECACA);
}

/// Solid opaque frosted white glass card with crisp hairline border and soft elevation.
BoxDecoration glassCard({
  double radius = 20,
  Color? borderColor,
  Color? tint,
  bool elevated = true,
}) {
  final top = tint != null
      ? Color.alphaBlend(tint.withValues(alpha: 0.06), Colors.white)
      : Colors.white;
  return BoxDecoration(
    gradient: LinearGradient(
      begin: Alignment.topLeft,
      end: Alignment.bottomRight,
      colors: [top, const Color(0xFFFAFBFD)],
    ),
    borderRadius: BorderRadius.circular(radius),
    border: Border.all(color: borderColor ?? Brand.border, width: 1.25),
    boxShadow: elevated
        ? [
            BoxShadow(
              color: Brand.ink.withValues(alpha: 0.05),
              blurRadius: 16,
              offset: const Offset(0, 6),
            ),
          ]
        : null,
  );
}

InputDecoration fieldDecoration(String label, {Widget? suffix}) =>
    InputDecoration(
      labelText: label,
      suffixIcon: suffix,
      filled: true,
      fillColor: Brand.surface,
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: const BorderSide(color: Brand.border),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: const BorderSide(color: Brand.border),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: const BorderSide(color: Brand.primary, width: 1.6),
      ),
    );

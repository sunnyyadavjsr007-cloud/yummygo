part of '../hero_canvas.dart';

Color _hexOrNull(dynamic v, Color fallback) {
  final t = (v ?? '').toString();
  return t.isEmpty ? fallback : AppTheme.parseColor(t, fallback);
}

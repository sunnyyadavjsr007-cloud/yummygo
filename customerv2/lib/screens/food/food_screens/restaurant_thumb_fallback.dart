part of '../food_screens.dart';

/// Branded placeholder for a restaurant with no (or a broken) photo: its initial on a soft tint.
class _RestaurantThumbFallback extends StatelessWidget {
  const _RestaurantThumbFallback({required this.name, required this.accent});
  final String name;
  final Color accent;

  @override
  Widget build(BuildContext context) {
    final initial = name.trim().isEmpty ? '?' : name.trim()[0].toUpperCase();
    return Container(
      color: accent.withValues(alpha: 0.12),
      alignment: Alignment.center,
      child: Text(
        initial,
        style: TextStyle(
          fontSize: 26,
          fontWeight: FontWeight.w900,
          color: accent,
        ),
      ),
    );
  }
}

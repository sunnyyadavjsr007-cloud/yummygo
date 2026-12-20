part of '../food_screens.dart';

/// Sample-matched sliding Veg / Non-Veg toggle pill switch.
class _DietSwitchPill extends StatelessWidget {
  const _DietSwitchPill({
    required this.isVeg,
    required this.active,
    required this.onTap,
  });

  final bool isVeg;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final activeColor = isVeg
        ? const Color(0xFF15803D)
        : const Color(0xFFDC2626);
    return GestureDetector(
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 180),
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
        decoration: BoxDecoration(
          color: active ? activeColor.withValues(alpha: 0.08) : Colors.white,
          borderRadius: BorderRadius.circular(15),
          border: Border.all(
            color: active ? activeColor : const Color(0xFFE2E8F0),
            width: active ? 1.2 : 1,
          ),
        ),
        child: SizedBox(
          width: 30,
          height: 16,
          child: Stack(
            alignment: Alignment.center,
            children: [
              // Track bar
              Container(
                width: 28,
                height: 8,
                decoration: BoxDecoration(
                  color: active
                      ? activeColor.withValues(alpha: 0.30)
                      : const Color(0xFFE2E8F0),
                  borderRadius: BorderRadius.circular(99),
                ),
              ),
              // Sliding Veg/Non-Veg thumb
              AnimatedAlign(
                duration: const Duration(milliseconds: 180),
                curve: Curves.easeOutCubic,
                alignment: active
                    ? Alignment.centerRight
                    : Alignment.centerLeft,
                child: _VegSquareBadge(isVeg: isVeg, size: 14),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

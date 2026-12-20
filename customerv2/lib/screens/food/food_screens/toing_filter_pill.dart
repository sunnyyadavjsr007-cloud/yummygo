part of '../food_screens.dart';

class _ToingFilterPill extends StatelessWidget {
  const _ToingFilterPill({
    required this.label,
    required this.selected,
    required this.activeColor,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final Color activeColor;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 8),
        decoration: BoxDecoration(
          color: selected ? activeColor.withValues(alpha: 0.12) : Colors.white,
          borderRadius: BorderRadius.circular(99),
          border: Border.all(
            color: selected ? activeColor : const Color(0xFFE5E7EB),
            width: 1.6,
          ),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 12.5,
            fontWeight: FontWeight.w800,
            color: selected ? activeColor : AppTheme.ink,
          ),
        ),
      ),
    );
  }
}

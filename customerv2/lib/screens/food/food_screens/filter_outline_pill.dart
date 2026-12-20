part of '../food_screens.dart';

class _FilterOutlinePill extends StatelessWidget {
  const _FilterOutlinePill({
    required this.label,
    required this.active,
    required this.onTap,
  });

  final String label;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 160),
        padding: const EdgeInsets.symmetric(horizontal: 11),
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: active ? const Color(0xFFFDF2F8) : Colors.white,
          borderRadius: BorderRadius.circular(15),
          border: Border.all(
            color: active ? const Color(0xFFE0008C) : const Color(0xFFE2E8F0),
            width: active ? 1.2 : 1,
          ),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 11.2,
            fontWeight: active ? FontWeight.w700 : FontWeight.w600,
            color: active ? const Color(0xFFE0008C) : const Color(0xFF334155),
          ),
        ),
      ),
    );
  }
}

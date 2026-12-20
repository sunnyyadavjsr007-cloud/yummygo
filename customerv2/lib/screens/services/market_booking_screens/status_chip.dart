part of '../market_booking_screens.dart';

class _StatusChip extends StatelessWidget {
  const _StatusChip(this.status, {required this.accent});
  final String status;
  final Color accent;

  @override
  Widget build(BuildContext context) {
    final st = _statusStyle(status, accent);
    final bg = Color.alphaBlend(st.color.withValues(alpha: 0.11), Colors.white);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: st.color.withValues(alpha: 0.24)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 6,
            height: 6,
            decoration: BoxDecoration(color: st.color, shape: BoxShape.circle),
          ),
          const SizedBox(width: 5),
          Text(
            st.label,
            style: TextStyle(
              color: st.color,
              fontWeight: FontWeight.w800,
              fontSize: 11,
            ),
          ),
        ],
      ),
    );
  }
}

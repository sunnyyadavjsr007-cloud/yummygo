import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'theme.dart';

/// Admin-configured currency symbol (updated from /app/branding in Session).
class AppCurrency {
  static String symbol = '₹';
  static int decimals = 2;
}

/// The wall-clock time written in an ISO string, ignoring the phone's time zone: jobs happen in the business's local
/// time (the offset the server sends), so 10:00 stays 10:00 wherever the phone is.
DateTime? wallTime(dynamic iso) {
  final m = RegExp(
    r'^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})',
  ).firstMatch('$iso');
  if (m == null) return DateTime.tryParse('$iso')?.toLocal();
  return DateTime(
    int.parse(m[1]!),
    int.parse(m[2]!),
    int.parse(m[3]!),
    int.parse(m[4]!),
    int.parse(m[5]!),
  );
}

String dayLabel(DateTime d) {
  final now = DateTime.now();
  final today = DateTime(now.year, now.month, now.day);
  final diff = DateTime(d.year, d.month, d.day).difference(today).inDays;
  if (diff == 0) return 'Today';
  if (diff == 1) return 'Tomorrow';
  return DateFormat('EEE, d MMM').format(d);
}

String timeLabel(DateTime d) => DateFormat('h:mm a').format(d);

String money(num amount) => amount == amount.roundToDouble()
    ? '${AppCurrency.symbol}${amount.round()}'
    : '${AppCurrency.symbol}${amount.toStringAsFixed(AppCurrency.decimals)}';

({String label, Color color}) statusStyle(String s) => switch (s) {
  'accepted' => (label: 'Ready to start', color: Brand.primary),
  'on_the_way' => (label: 'On the way', color: Brand.green),
  'arrived' => (label: 'Arrived', color: Brand.green),
  'in_progress' => (label: 'In progress', color: Brand.green),
  'awaiting_customer_confirmation' => (
    label: 'Waiting for customer',
    color: Brand.amber,
  ),
  'completed' => (label: 'Completed', color: Brand.green),
  'closed' => (label: 'Closed', color: Brand.muted),
  'cancelled' => (label: 'Cancelled', color: Brand.red),
  'no_show' => (label: 'No show', color: Brand.red),
  'disputed' => (label: 'Under review', color: Brand.amber),
  _ => (label: s.replaceAll('_', ' '), color: Brand.muted),
};

class StatusChip extends StatelessWidget {
  const StatusChip(this.status, {super.key});
  final String status;

  @override
  Widget build(BuildContext context) {
    final st = statusStyle(status);
    final bg = Color.alphaBlend(st.color.withValues(alpha: 0.10), Colors.white);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: st.color.withValues(alpha: 0.25)),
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

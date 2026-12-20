part of '../market_booking_screens.dart';

const _red = Color(0xFFDC2626);

const _green = Color(0xFF16A34A);

String _money(num v) =>
    '${AppCurrency.symbol}${v.toStringAsFixed(AppCurrency.decimals)}';

String _ymd(DateTime d) => DateFormat('yyyy-MM-dd').format(d);

String _day(DateTime d) => DateFormat('EEE, d MMM').format(d);

String _time(DateTime d) => DateFormat('h:mm a').format(d);

/// The wall-clock time written in an ISO string, ignoring the phone's time zone: bookings happen in the business's local
/// time (the offset the server sends), so 10:00 stays 10:00 wherever the phone is.
DateTime? _wall(dynamic iso) {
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

void _toast(BuildContext context, String msg) =>
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));

Future<bool> _ensureLoggedIn(BuildContext context) async {
  if (ApiClient.isAuthenticated) return true;
  final ok = await Navigator.of(
    context,
  ).push<bool>(MaterialPageRoute(builder: (_) => const LoginScreen()));
  return ok == true && ApiClient.isAuthenticated;
}

List<Map<String, dynamic>> _maps(dynamic v) => (v as List? ?? const [])
    .whereType<Map>()
    .map((e) => Map<String, dynamic>.from(e))
    .toList();

/// One label + colour per booking status, so every screen speaks the same language.
({String label, Color color}) _statusStyle(String s, Color accent) =>
    switch (s) {
      'pending_confirmation' => (
        label: tr('Awaiting confirmation'),
        color: const Color(0xFFD97706),
      ),
      'confirmed' => (label: tr('Finding a professional'), color: accent),
      'provider_assigned' => (label: tr('Professional assigned'), color: accent),
      'accepted' => (label: tr('Professional confirmed'), color: _green),
      'on_the_way' => (label: tr('On the way'), color: _green),
      'arrived' => (label: tr('Arrived'), color: _green),
      'in_progress' => (label: tr('In progress'), color: _green),
      'awaiting_customer_confirmation' => (
        label: tr('Please confirm completion'),
        color: const Color(0xFFD97706),
      ),
      'completed' => (label: tr('Completed'), color: _green),
      'closed' => (label: tr('Closed'), color: AppTheme.muted),
      'cancelled' => (label: tr('Cancelled'), color: _red),
      'rejected' => (label: tr('Not accepted'), color: _red),
      'expired' => (label: tr('Expired'), color: _red),
      'failed' => (label: tr('Failed'), color: _red),
      'no_show' => (label: tr('No show'), color: _red),
      'disputed' => (label: tr('Under review'), color: const Color(0xFFD97706)),
      _ => (label: s.replaceAll('_', ' '), color: AppTheme.muted),
    };

Widget _section(String title, {String? hint}) => Padding(
  padding: const EdgeInsets.only(top: 20, bottom: 10),
  child: Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(
        title,
        style: const TextStyle(
          fontWeight: FontWeight.w900,
          fontSize: 15.5,
          color: AppTheme.ink,
          letterSpacing: -0.2,
        ),
      ),
      if (hint != null) ...[
        const SizedBox(height: 2),
        Text(
          hint,
          style: const TextStyle(
            color: AppTheme.muted,
            fontSize: 12,
            fontWeight: FontWeight.w500,
          ),
        ),
      ],
    ],
  ),
);

/// Solid frosted glassmorphism card (opaque white surface with subtle sheen
/// and hairline border — never transparent/see-through).
BoxDecoration _glassBox({
  bool selected = false,
  Color? accent,
  double radius = 18,
}) {
  final a = accent ?? AppTheme.servicesViolet;
  final topColor = selected
      ? Color.alphaBlend(a.withValues(alpha: 0.06), Colors.white)
      : Colors.white;
  final bottomColor = selected
      ? Color.alphaBlend(a.withValues(alpha: 0.03), Colors.white)
      : const Color(0xFFFAFBFD);
  return BoxDecoration(
    gradient: LinearGradient(
      begin: Alignment.topLeft,
      end: Alignment.bottomRight,
      colors: [topColor, bottomColor],
    ),
    borderRadius: BorderRadius.circular(radius),
    border: Border.all(
      color: selected ? a : const Color(0xFFE2E8F0),
      width: selected ? 1.6 : 1.2,
    ),
    boxShadow: [
      BoxShadow(
        color: selected
            ? a.withValues(alpha: 0.10)
            : const Color(0xFF0F172A).withValues(alpha: 0.045),
        blurRadius: 16,
        offset: const Offset(0, 6),
      ),
    ],
  );
}

InputDecoration _glassInput(String label, Color accent) => InputDecoration(
  labelText: label,
  labelStyle: const TextStyle(
    color: AppTheme.muted,
    fontSize: 13,
    fontWeight: FontWeight.w600,
  ),
  filled: true,
  fillColor: const Color(0xFFF8FAFC),
  contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
  enabledBorder: OutlineInputBorder(
    borderRadius: BorderRadius.circular(14),
    borderSide: const BorderSide(color: Color(0xFFE2E8F0), width: 1.2),
  ),
  focusedBorder: OutlineInputBorder(
    borderRadius: BorderRadius.circular(14),
    borderSide: BorderSide(color: accent, width: 1.5),
  ),
  border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)),
);

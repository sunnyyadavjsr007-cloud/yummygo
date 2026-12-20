part of '../service_booking_screens.dart';

const _fallbackAccent = AppTheme.servicesViolet;

/// Resolves the admin-configured accent color for the Services tab, avoiding
/// near-white colors that would lose contrast on solid white glass surfaces.
Color resolveServiceAccent(BuildContext context, {Color? override}) {
  if (override != null && override.computeLuminance() <= 0.82) {
    return override;
  }
  try {
    final shell = context.read<AppShellProvider>();
    for (final s in shell.services) {
      if (s.slug == 'services' && s.headerColor.computeLuminance() <= 0.82) {
        return s.headerColor;
      }
    }
    final active = shell.activeService.headerColor;
    if (active.computeLuminance() <= 0.82) return active;
  } catch (_) {}
  return _fallbackAccent;
}

/// Solid frosted glassmorphism surface (opaque white with soft luminous sheen
/// and hairline border — never transparent/see-through).
BoxDecoration _glassCard({
  double radius = 20,
  Color? borderColor,
  Color? tint,
}) {
  final base = tint != null
      ? Color.alphaBlend(tint.withValues(alpha: 0.05), Colors.white)
      : Colors.white;
  return BoxDecoration(
    gradient: LinearGradient(
      begin: Alignment.topLeft,
      end: Alignment.bottomRight,
      colors: [base, const Color(0xFFFAFBFD)],
    ),
    borderRadius: BorderRadius.circular(radius),
    border: Border.all(
      color: borderColor ?? const Color(0xFFE2E8F0),
      width: 1.25,
    ),
    boxShadow: [
      BoxShadow(
        color: const Color(0xFF0F172A).withValues(alpha: 0.05),
        blurRadius: 16,
        offset: const Offset(0, 6),
      ),
    ],
  );
}

String _money(num v) =>
    '${AppCurrency.symbol}${v.toStringAsFixed(AppCurrency.decimals)}';

IconData _categoryIcon(String? key, String name) {
  switch ((key ?? '').toLowerCase()) {
    case 'ac_unit':
      return Icons.ac_unit_rounded;
    case 'cleaning_services':
      return Icons.cleaning_services_rounded;
    case 'content_cut':
      return Icons.content_cut_rounded;
    case 'spa':
      return Icons.spa_rounded;
    case 'electrical_services':
    case 'bolt':
      return Icons.bolt_rounded;
    case 'plumbing':
      return Icons.plumbing_rounded;
    case 'format_paint':
      return Icons.format_paint_rounded;
    case 'pest_control':
      return Icons.pest_control_rounded;
  }
  final n = name.toLowerCase();
  if (n.contains('clean')) return Icons.cleaning_services_rounded;
  if (n.contains('salon') || n.contains('groom')) {
    return Icons.content_cut_rounded;
  }
  if (n.contains('plumb')) return Icons.plumbing_rounded;
  if (n.contains('electr')) return Icons.bolt_rounded;
  if (n.contains('ac')) return Icons.ac_unit_rounded;
  return Icons.home_repair_service_rounded;
}

/// "300 / hr", "Visit 149", "From 2499": what the price means depends on how the service is booked.
String _priceLabel(Map<String, dynamic> s, num price) =>
    switch ('${s['booking_type']}') {
      'hourly' => '${_money(price)} / hr',
      'quotation' => price > 0 ? tr('Visit {0}', [_money(price)]) : tr('Free visit'),
      'package' => tr('From {0}', [_money(price)]),
      _ => _money(price),
    };

Color _hex(String? hex, Color fallback) {
  if (hex == null || !hex.startsWith('#') || hex.length < 7) return fallback;
  final v = int.tryParse(hex.substring(1, 7), radix: 16);
  return v == null ? fallback : Color(0xFF000000 | v);
}

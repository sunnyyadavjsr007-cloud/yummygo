import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';

import '../../providers/access_provider.dart';
import '../../services/driver_access_service.dart';
import '../../theme/foodflow_theme.dart';
import '../ride/ride_shell.dart';
import 'driver_access_screen.dart';
import 'driver_dashboard.dart';
import 'my_vehicle_screen.dart';

/// Where a signed-in driver lands. Uses the exact Customer v2 HyperCom
/// sloped-shoulder curved folder tab service selector at the top when the
/// driver has access to both Delivery and Ride & Parcel.
class DriverShell extends StatefulWidget {
  const DriverShell({super.key, this.delivery, this.ride, this.access, this.vehicle});

  /// Replace the real screens (tests only).
  final Widget? delivery;
  final Widget? ride;
  final Widget? access;
  final Widget? vehicle;

  @override
  State<DriverShell> createState() => _DriverShellState();
}

class _DriverShellState extends State<DriverShell> {
  bool _hideNote = false;

  @override
  void initState() {
    super.initState();
    final p = context.read<AccessProvider>();
    p.reset();
    p.restoreChoice().then((_) => p.load());
  }

  void _openAccess() => Navigator.of(context)
      .push(MaterialPageRoute(
        builder: (_) => const DriverAccessScreen(canClose: true),
      ))
      .then((_) {
        if (mounted) context.read<AccessProvider>().load();
      });

  @override
  Widget build(BuildContext context) {
    final p = context.watch<AccessProvider>();
    final shell = p.shell;
    final Widget body = switch (shell) {
      AccessProvider.askForAccess => widget.access ?? const DriverAccessScreen(),
      AccessProvider.needsVehicle => widget.vehicle ?? MyVehicleScreen(blockedMessage: p.summary?.vehicleMessage, canClose: false),
      DriverProduct.rideParcel => widget.ride ?? const RideShell(),
      _ => widget.delivery ?? const DriverDashboard(),
    };
    if (shell == AccessProvider.askForAccess || shell == AccessProvider.needsVehicle) return body;

    final showSwitch = p.open.length > 1;
    final missing = p.summary?.firstMissing;
    final vehicleMessage = p.summary?.vehicleMessage;
    final note = _hideNote ? null : (vehicleMessage != null ? _vehicleNote(vehicleMessage) : (missing != null ? _note(missing) : null));
    if (!showSwitch && note == null) return body;

    final activeProduct = p.open.contains(shell) ? shell : p.open.first;
    final accent = foodflow.orange;

    return Scaffold(
      backgroundColor: foodflow.canvas,
      body: Column(
        children: [
          Container(
            width: double.infinity,
            decoration: BoxDecoration(
              color: foodflow.isDark
                  ? foodflow.elevatedSurface
                  : accent.withOpacity(0.08),
              border: Border(
                bottom: BorderSide(
                  color: accent.withOpacity(0.14),
                  width: 1,
                ),
              ),
            ),
            child: SafeArea(
              bottom: false,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (showSwitch)
                    Padding(
                      key: const Key('productSwitch'),
                      padding: const EdgeInsets.fromLTRB(12, 8, 12, 0),
                      child: SizedBox(
                        height: 40,
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: [
                            for (var i = 0; i < p.open.length; i++)
                              Expanded(
                                child: _DriverServiceFolderTab(
                                  label: DriverProduct.label(p.open[i]),
                                  active: activeProduct == p.open[i],
                                  isLast: i == p.open.length - 1,
                                  accent: accent,
                                  onTap: () => p.choose(p.open[i]),
                                ),
                              ),
                          ],
                        ),
                      ),
                    ),
                  if (note != null)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(12, 4, 12, 6),
                      child: note,
                    ),
                ],
              ),
            ),
          ),
          Expanded(
            child: MediaQuery.removePadding(
              context: context,
              removeTop: true,
              child: body,
            ),
          ),
        ],
      ),
    );
  }

  /// A thin note when part of the driver's work is closed because of their vehicle (a Cab cannot deliver).
  Widget _vehicleNote(String message) => InkWell(
    key: const Key('vehicleNote'),
    onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const MyVehicleScreen())).then((_) {
      if (mounted) context.read<AccessProvider>().load();
    }),
    borderRadius: BorderRadius.circular(12),
    child: Container(
      width: double.infinity,
      margin: const EdgeInsets.only(top: 4),
      padding: const EdgeInsets.only(left: 12, top: 6, bottom: 6, right: 2),
      decoration: BoxDecoration(color: foodflow.muted.withValues(alpha: .12), borderRadius: BorderRadius.circular(12)),
      child: Row(children: [
        Icon(Icons.info_outline, size: 16, color: foodflow.muted),
        const SizedBox(width: 8),
        Expanded(child: Text(message, style: GoogleFonts.poppins(fontSize: 12, fontWeight: FontWeight.w700, color: foodflow.ink))),
        IconButton(key: const Key('hideNote'), visualDensity: VisualDensity.compact, icon: const Icon(Icons.close, size: 16), onPressed: () => setState(() => _hideNote = true)),
      ]),
    ),
  );

  /// A thin note offering to ask for a service the driver does not have, or telling them where their request stands.
  Widget _note(ProductAccess a) {
    final label = DriverProduct.label(a.product);
    final (text, color, icon) = switch (a.status) {
      'requested' => (
          'Your $label request is waiting for approval.',
          const Color(0xFFD97706),
          Icons.hourglass_top,
        ),
      'rejected' => (
          'Your $label request was declined. Tap to see why.',
          foodflow.danger,
          Icons.info_outline,
        ),
      _ => (
          'Want to work in $label too? Ask for access.',
          foodflow.orange,
          Icons.add_circle_outline,
        ),
    };
    return InkWell(
      key: const Key('accessNote'),
      onTap: _openAccess,
      borderRadius: BorderRadius.circular(12),
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.only(left: 12, top: 4, bottom: 4, right: 2),
        decoration: BoxDecoration(
          color: color.withValues(alpha: .1),
          borderRadius: BorderRadius.circular(12),
        ),
        child: Row(children: [
          Icon(icon, size: 16, color: color),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              text,
              style: GoogleFonts.poppins(
                fontSize: 12,
                fontWeight: FontWeight.w700,
                color: foodflow.ink,
              ),
            ),
          ),
          IconButton(
            key: const Key('hideNote'),
            visualDensity: VisualDensity.compact,
            icon: const Icon(Icons.close, size: 16),
            onPressed: () => setState(() => _hideNote = true),
          ),
        ]),
      ),
    );
  }
}

/// Exact 1:1 mirror of Customer v2 `HypercomHomeHeader._buildServiceTab`
/// sloped-shoulder curved folder tab.
class _DriverServiceFolderTab extends StatelessWidget {
  const _DriverServiceFolderTab({
    required this.label,
    required this.active,
    required this.isLast,
    required this.accent,
    required this.onTap,
  });

  final String label;
  final bool active;
  final bool isLast;
  final Color accent;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: SizedBox(
        height: 40,
        child: CustomPaint(
          painter: _ServiceFolderTabPainter(
            isSelected: active,
            color: accent.withOpacity(0.92),
            isLast: isLast,
            isDark: foodflow.isDark,
          ),
          child: Padding(
            padding: EdgeInsets.only(
              left: 10,
              right: isLast ? 12 : 16,
              top: active ? 1 : 4,
            ),
            child: Center(
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  label,
                  maxLines: 1,
                  style: GoogleFonts.poppins(
                    fontSize: active ? 12.8 : 11.8,
                    fontWeight: FontWeight.w900,
                    fontStyle: active ? FontStyle.italic : FontStyle.normal,
                    color: active ? Colors.white : foodflow.ink,
                    letterSpacing: -0.25,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Exact HyperCom sloped-shoulder curved folder tab painter from Customer v2.
class _ServiceFolderTabPainter extends CustomPainter {
  const _ServiceFolderTabPainter({
    required this.isSelected,
    required this.color,
    this.isLast = false,
    this.isDark = false,
  });

  final bool isSelected;
  final Color color;
  final bool isLast;
  final bool isDark;

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width;
    final h = size.height;
    final yTop = isSelected ? 0.0 : 3.5;

    final path = Path()
      ..moveTo(0, h)
      ..lineTo(0, yTop + 13)
      ..quadraticBezierTo(0, yTop, 14, yTop);

    if (isLast) {
      path
        ..lineTo(w - 14, yTop)
        ..quadraticBezierTo(w, yTop, w, yTop + 13)
        ..lineTo(w, h)
        ..lineTo(0, h)
        ..close();
    } else {
      path
        ..lineTo(w - 22, yTop)
        ..quadraticBezierTo(w - 9, yTop, w - 5, yTop + 10)
        ..lineTo(w - 1, h - 6)
        ..quadraticBezierTo(w + 1, h, w + 9, h)
        ..lineTo(0, h)
        ..close();
    }

    if (!isSelected) {
      canvas.drawShadow(path, Colors.black.withOpacity(0.08), 3, false);
    }

    final fill = Paint()..style = PaintingStyle.fill;
    if (isSelected) {
      fill.color = color;
    } else {
      fill.shader = LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: isDark
            ? [
                const Color(0xFF1B2230),
                const Color(0xFF141A24),
              ]
            : [
                Colors.white.withOpacity(0.92),
                Colors.white.withOpacity(0.78),
              ],
      ).createShader(Rect.fromLTWH(0, 0, w, h));
    }
    canvas.drawPath(path, fill);

    final stroke = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.3
      ..shader = LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [
          Colors.white.withOpacity(isSelected ? 0.75 : 0.90),
          Colors.white.withOpacity(0.25),
        ],
      ).createShader(Rect.fromLTWH(0, 0, w, h));
    canvas.drawPath(path, stroke);
  }

  @override
  bool shouldRepaint(covariant _ServiceFolderTabPainter old) =>
      old.isSelected != isSelected ||
      old.color != color ||
      old.isLast != isLast ||
      old.isDark != isDark;
}

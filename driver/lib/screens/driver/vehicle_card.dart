import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import '../../services/driver_vehicle_service.dart';
import '../../theme/foodflow_theme.dart';
import 'my_vehicle_screen.dart';

/// The "My vehicle" card of the profile: the class, number and status in one line, and a tap to open the whole screen.
class VehicleCard extends StatefulWidget {
  const VehicleCard({super.key, this.service});

  final DriverVehicleService? service;

  @override
  State<VehicleCard> createState() => _VehicleCardState();
}

class _VehicleCardState extends State<VehicleCard> {
  late final DriverVehicleService _service = widget.service ?? DriverVehicleService();
  VehicleOverview? _data;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final d = await _service.load();
      if (mounted) setState(() { _data = d; _failed = false; });
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  Future<void> _open() async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => MyVehicleScreen(service: _service)));
    if (mounted) _load();
  }

  @override
  Widget build(BuildContext context) {
    final d = _data;
    if (d == null && !_failed) return const SizedBox.shrink();
    final v = d?.current ?? d?.submission;
    final (text, color) = _failed
        ? ('Could not load. Tap to try again.', foodflow.muted)
        : v == null
            ? ('Register your vehicle to start working', foodflow.orange)
            : d!.current != null && d.current!.suspended
                ? ('${v.className} · suspended', foodflow.danger)
                : d.current == null
                    ? ('${v.className} · ${v.statusLabel.toLowerCase()}', v.rejected ? foodflow.danger : foodflow.orange)
                    : ('${v.className}${(v.vehicleNumber ?? '').isNotEmpty ? ' · ${v.vehicleNumber}' : ''}${d.current!.needAttention.isNotEmpty ? ' · documents need you' : ''}', d.current!.needAttention.isNotEmpty ? foodflow.orange : foodflow.success);
    return InkWell(
      key: const Key('vehicleCard'),
      onTap: _failed ? _load : _open,
      borderRadius: BorderRadius.circular(18),
      child: Container(
        margin: const EdgeInsets.only(bottom: 12),
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(18), border: Border.all(color: foodflow.line)),
        child: Row(children: [
          Container(
            width: 42,
            height: 42,
            decoration: BoxDecoration(color: color.withValues(alpha: .12), borderRadius: BorderRadius.circular(12)),
            child: Icon(Icons.two_wheeler, color: color),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('My vehicle', style: GoogleFonts.poppins(fontSize: 14, fontWeight: FontWeight.w800, color: foodflow.ink)),
              Text(text, style: GoogleFonts.poppins(fontSize: 12, fontWeight: FontWeight.w600, color: color)),
            ]),
          ),
          Icon(Icons.chevron_right, color: foodflow.muted),
        ]),
      ),
    );
  }
}

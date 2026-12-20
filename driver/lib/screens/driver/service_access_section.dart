import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';

import '../../providers/access_provider.dart';
import '../../services/driver_access_service.dart';
import '../../theme/foodflow_theme.dart';
import 'access_request_dialog.dart';

/// The "Services" card of the profile: what the driver can work in, and a button to ask for the rest.
class ServiceAccessSection extends StatefulWidget {
  const ServiceAccessSection({super.key, this.service, this.pickPhoto});

  final DriverAccessService? service;
  final PhotoPicker? pickPhoto;

  @override
  State<ServiceAccessSection> createState() => _ServiceAccessSectionState();
}

class _ServiceAccessSectionState extends State<ServiceAccessSection> {
  late final DriverAccessService _service = widget.service ?? DriverAccessService();
  AccessSummary? _summary;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final s = await _service.summary();
      if (!mounted) return;
      setState(() {
        _summary = s;
        _failed = false;
      });
      _tell(s);
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  void _tell(AccessSummary s) {
    try {
      context.read<AccessProvider>().apply(s);
    } catch (_) {} // not under the provider (tests)
  }

  Future<void> _ask(String product) async {
    final result = await showAccessRequestDialog(context, product, service: _service, pickPhoto: widget.pickPhoto);
    if (result == null || !mounted) return;
    setState(() => _summary = result);
    _tell(result);
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(const SnackBar(content: Text('Request sent. We will let you know once it is approved.')));
  }

  @override
  Widget build(BuildContext context) {
    final s = _summary;
    if (s == null && !_failed) return const SizedBox.shrink();
    return Container(
      key: const Key('serviceAccessSection'),
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(20), border: Border.all(color: foodflow.line)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Services you can work in', style: GoogleFonts.plusJakartaSans(fontWeight: FontWeight.w800, fontSize: 15, color: foodflow.ink)),
          const SizedBox(height: 10),
          if (s == null)
            Row(children: [
              Expanded(child: Text('Could not load your services.', style: TextStyle(color: foodflow.muted))),
              TextButton(onPressed: _load, child: const Text('Try again')),
            ])
          else
            for (final product in const [DriverProduct.delivery, DriverProduct.rideParcel])
              if (s.of(product) != null) _row(s.of(product)!),
        ],
      ),
    );
  }

  Widget _row(ProductAccess a) {
    final (chip, color) = switch (a.status) {
      'enabled' => ('Enabled', foodflow.success),
      'requested' => ('Waiting for approval', const Color(0xFFD97706)),
      'rejected' => ('Declined', foodflow.danger),
      _ => ('Not enabled', foodflow.muted),
    };
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Icon(a.product == DriverProduct.rideParcel ? Icons.local_taxi_outlined : Icons.delivery_dining, size: 20, color: foodflow.orange),
          const SizedBox(width: 10),
          Expanded(child: Text(DriverProduct.label(a.product), style: const TextStyle(fontWeight: FontWeight.w700))),
          Text(chip, key: Key('profileChip_${a.product}'), style: TextStyle(color: color, fontWeight: FontWeight.w800, fontSize: 12)),
        ]),
        if (a.rejected && a.note != null)
          Padding(padding: const EdgeInsets.only(left: 30, top: 4), child: Text('Reason: ${a.note}', style: TextStyle(color: foodflow.muted, fontSize: 12.5))),
        if (!a.enabled && !a.requested)
          Padding(
            padding: const EdgeInsets.only(left: 30, top: 6),
            child: OutlinedButton(key: Key('profileAsk_${a.product}'), onPressed: () => _ask(a.product), child: Text(a.rejected ? 'Ask again' : 'Request access')),
          ),
      ]),
    );
  }
}

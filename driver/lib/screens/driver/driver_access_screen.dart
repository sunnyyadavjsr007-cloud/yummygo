import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';

import '../../providers/access_provider.dart';
import '../../providers/auth_provider.dart';
import '../../services/driver_access_service.dart';
import '../../theme/foodflow_theme.dart';
import 'access_request_dialog.dart';

/// What the driver is enabled for, with a way to ask for the rest. An admin approves each request.
/// Shown on its own when a driver is not enabled for anything yet, and opened from the top of the dashboard otherwise.
class DriverAccessScreen extends StatefulWidget {
  const DriverAccessScreen({super.key, this.service, this.canClose = false});

  final DriverAccessService? service;

  /// True when opened from the dashboard (shows a back button); false when it is all the driver can see.
  final bool canClose;

  @override
  State<DriverAccessScreen> createState() => _DriverAccessScreenState();
}

class _DriverAccessScreenState extends State<DriverAccessScreen> {
  late final DriverAccessService _service = widget.service ?? DriverAccessService();
  AccessSummary? _summary;
  String? _error;
  bool _loading = true;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final s = await _service.summary();
      if (!mounted) return;
      setState(() => _summary = s);
      _tell(s);
    } catch (e) {
      if (mounted) setState(() => _error = '$e'.replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _tell(AccessSummary s) {
    try {
      context.read<AccessProvider>().apply(s);
    } catch (_) {} // not under the provider (tests)
  }

  void _snack(String message, {bool error = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message), backgroundColor: error ? foodflow.danger : null));
  }

  Future<void> _ask(String product) async {
    if (_busy) return;
    final result = await showAccessRequestDialog(context, product, service: _service);
    if (result == null || !mounted) return;
    setState(() => _summary = result);
    _tell(result);
    _snack('Request sent. We will let you know once it is approved.');
  }

  @override
  Widget build(BuildContext context) {
    final s = _summary;
    return Scaffold(
      backgroundColor: foodflow.canvas,
      appBar: AppBar(
        automaticallyImplyLeading: widget.canClose,
        backgroundColor: foodflow.canvas,
        elevation: 0,
        title: Text('Your services', style: GoogleFonts.plusJakartaSans(fontWeight: FontWeight.w800, color: foodflow.ink)),
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading && s == null
            ? const Center(child: CircularProgressIndicator())
            : _error != null && s == null
            ? ListView(children: [
                const SizedBox(height: 120),
                Center(child: Text(_error!, textAlign: TextAlign.center)),
                const SizedBox(height: 12),
                Center(child: FilledButton(onPressed: _load, child: const Text('Try again'))),
              ])
            : ListView(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 32),
                children: [
                  if (!widget.canClose)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 14),
                      child: Text(
                        'Your account is not enabled for any service yet. Ask for the work you want to do. Our team reviews every request.',
                        style: TextStyle(color: foodflow.muted, height: 1.4),
                      ),
                    ),
                  for (final product in const [DriverProduct.delivery, DriverProduct.rideParcel])
                    if (s?.of(product) != null)
                      _ServiceCard(access: s!.of(product)!, busy: _busy, onAsk: () => _ask(product)),
                  if (!widget.canClose)
                    TextButton.icon(
                      onPressed: () async {
                        final nav = Navigator.of(context);
                        await context.read<AuthProvider>().logout();
                        nav.pushNamedAndRemoveUntil('/login', (_) => false);
                      },
                      icon: const Icon(Icons.logout, size: 18),
                      label: const Text('Log out'),
                    ),
                ],
              ),
      ),
    );
  }
}

class _ServiceCard extends StatelessWidget {
  const _ServiceCard({required this.access, required this.busy, required this.onAsk});

  final ProductAccess access;
  final bool busy;
  final VoidCallback onAsk;

  @override
  Widget build(BuildContext context) {
    final (chip, color) = switch (access.status) {
      'enabled' => ('Enabled', foodflow.success),
      'requested' => ('Waiting for approval', const Color(0xFFD97706)),
      'rejected' => ('Declined', foodflow.danger),
      _ => ('Not enabled', foodflow.muted),
    };
    return Container(
      key: Key('service_${access.product}'),
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(20), border: Border.all(color: foodflow.line)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(children: [
            Icon(access.product == DriverProduct.rideParcel ? Icons.local_taxi_outlined : Icons.delivery_dining, color: foodflow.orange),
            const SizedBox(width: 10),
            Expanded(child: Text(DriverProduct.label(access.product), style: GoogleFonts.plusJakartaSans(fontWeight: FontWeight.w800, fontSize: 16, color: foodflow.ink))),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
              decoration: BoxDecoration(color: color.withValues(alpha: .13), borderRadius: BorderRadius.circular(99)),
              child: Text(chip, key: Key('chip_${access.product}'), style: TextStyle(color: color, fontWeight: FontWeight.w800, fontSize: 11)),
            ),
          ]),
          const SizedBox(height: 6),
          Text(DriverProduct.blurb(access.product), style: TextStyle(color: foodflow.muted, height: 1.35)),
          if (access.rejected && access.note != null) ...[
            const SizedBox(height: 8),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(color: foodflow.danger.withValues(alpha: .08), borderRadius: BorderRadius.circular(12)),
              child: Text('Reason: ${access.note}', style: TextStyle(color: foodflow.ink, fontSize: 13)),
            ),
          ],
          if (!access.enabled && !access.requested) ...[
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                key: Key('ask_${access.product}'),
                onPressed: busy ? null : onAsk,
                style: FilledButton.styleFrom(backgroundColor: foodflow.orange, padding: const EdgeInsets.symmetric(vertical: 13), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14))),
                child: Text(access.rejected ? 'Ask again' : 'Request access'),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

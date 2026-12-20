import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import '../../services/driver_vehicle_service.dart';
import '../../theme/foodflow_theme.dart';
import 'access_request_dialog.dart' show PhotoPicker, pickPhotoFromPhone;
import 'vehicle_register_screen.dart';

/// "My vehicle": the one vehicle a driver works with, what it lets them do, the state of each document, and a way to
/// send a rejected or renewed document again or to register a replacement.
class MyVehicleScreen extends StatefulWidget {
  const MyVehicleScreen({super.key, this.service, this.pickPhoto, this.pickDate, this.blockedMessage, this.canClose = true});

  final DriverVehicleService? service;
  final PhotoPicker? pickPhoto;
  final DatePicker? pickDate;

  /// Why the driver cannot work right now (shown on top when the app sent them here).
  final String? blockedMessage;
  final bool canClose;

  @override
  State<MyVehicleScreen> createState() => _MyVehicleScreenState();
}

class _MyVehicleScreenState extends State<MyVehicleScreen> {
  late final DriverVehicleService _service = widget.service ?? DriverVehicleService();
  VehicleOverview? _data;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) setState(() { _loading = true; _error = null; });
    try {
      final d = await _service.load();
      if (mounted) setState(() => _data = d);
    } catch (e) {
      if (mounted && !quiet) setState(() => _error = vehicleErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _register({bool replacing = false}) async {
    final ok = await Navigator.of(context).push<bool>(MaterialPageRoute(
      builder: (_) => VehicleRegisterScreen(classes: _data!.classes, service: _service, pickPhoto: widget.pickPhoto, pickDate: widget.pickDate, replacing: replacing),
    ));
    if (ok == true) {
      await _load(quiet: true);
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: const Text('Sent for approval.'), backgroundColor: foodflow.success));
    }
  }

  Future<void> _sendAgain(DocState d) async {
    final path = await (widget.pickPhoto ?? pickPhotoFromPhone)();
    if (path == null || !mounted) return;
    final entry = DocEntry(path: path);
    if (d.hasNumber) {
      final n = await _ask('${d.name} number', d.number);
      if (n == null) return;
      entry.number = n;
    }
    if (d.needsExpiry) {
      if (!mounted) return;
      final date = await (widget.pickDate ?? pickFutureDate)(context);
      if (date == null) return;
      entry.expiry = date;
    }
    try {
      await _service.replaceDocument(d.id, entry);
      await _load(quiet: true);
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: const Text('Sent to admin for review.'), backgroundColor: foodflow.success));
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(vehicleErrorMessage(e)), backgroundColor: foodflow.danger));
    }
  }

  Future<String?> _ask(String label, String? initial) {
    final c = TextEditingController(text: initial);
    return showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(label),
        content: TextField(key: const Key('askField'), controller: c, autofocus: true, textCapitalization: TextCapitalization.characters),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          FilledButton(key: const Key('askOk'), onPressed: () => Navigator.pop(ctx, c.text.trim().isEmpty ? null : c.text.trim()), child: const Text('Send')),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final d = _data;
    return Scaffold(
      backgroundColor: foodflow.canvas,
      appBar: AppBar(
        backgroundColor: foodflow.canvas,
        elevation: 0,
        foregroundColor: foodflow.ink,
        automaticallyImplyLeading: widget.canClose,
        title: Text('My vehicle', style: GoogleFonts.poppins(fontWeight: FontWeight.w800, fontSize: 17)),
      ),
      body: RefreshIndicator(
        onRefresh: () => _load(quiet: true),
        child: _loading && d == null
            ? ListView(children: const [SizedBox(height: 200), Center(child: CircularProgressIndicator())])
            : _error != null && d == null
                ? ListView(children: [
                    const SizedBox(height: 160),
                    Center(child: Text(_error!, key: const Key('vehicleLoadError'), style: TextStyle(color: foodflow.danger))),
                    Center(child: TextButton(onPressed: _load, child: const Text('Try again'))),
                  ])
                : _content(d!),
      ),
    );
  }

  Widget _content(VehicleOverview d) {
    final cur = d.current;
    final sub = d.submission;
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 32),
      children: [
        if (widget.blockedMessage != null) _banner(widget.blockedMessage!, foodflow.danger, const Key('blockedBanner')),
        if (cur != null) ...[
          if (cur.suspended) _banner('Your vehicle is suspended${cur.reason != null ? ': ${cur.reason}' : ''}. Upload the renewed document below to start working again.', foodflow.danger, const Key('suspendedBanner')),
          if (cur.needsReview) _banner('Admin is reviewing your vehicle. You can keep working as before.', foodflow.orange, const Key('reviewBanner')),
          _vehicleCard(cur, title: 'Current vehicle'),
        ] else
          _empty(d),
        if (sub != null) ...[
          const SizedBox(height: 12),
          _vehicleCard(sub, title: sub.rejected ? 'Sent back' : 'Waiting for approval'),
        ],
        const SizedBox(height: 14),
        if (cur == null && sub == null || sub?.rejected == true)
          FilledButton(
            key: const Key('registerButton'),
            style: FilledButton.styleFrom(backgroundColor: foodflow.orange, minimumSize: const Size.fromHeight(50)),
            onPressed: () => _register(),
            child: Text(sub?.rejected == true ? 'Register again' : 'Register your vehicle'),
          )
        else if (sub == null)
          OutlinedButton(
            key: const Key('replaceButton'),
            style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
            onPressed: () => _register(replacing: true),
            child: const Text('Replace my vehicle'),
          ),
      ],
    );
  }

  Widget _empty(VehicleOverview d) => Container(
    padding: const EdgeInsets.all(18),
    decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(20), border: Border.all(color: foodflow.line)),
    child: Column(children: [
      Icon(Icons.two_wheeler, size: 40, color: foodflow.muted),
      const SizedBox(height: 8),
      Text('No vehicle yet', style: GoogleFonts.poppins(fontWeight: FontWeight.w800, fontSize: 16, color: foodflow.ink)),
      const SizedBox(height: 4),
      Text('Register the vehicle you drive. Once admin approves it, you can work in everything that vehicle allows.', textAlign: TextAlign.center, style: GoogleFonts.poppins(fontSize: 12, color: foodflow.muted)),
    ]),
  );

  Widget _banner(String text, Color color, Key key) => Container(
    key: key,
    margin: const EdgeInsets.only(bottom: 12),
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(color: color.withValues(alpha: .1), borderRadius: BorderRadius.circular(14)),
    child: Text(text, style: GoogleFonts.poppins(fontSize: 12.5, fontWeight: FontWeight.w600, color: foodflow.ink)),
  );

  Widget _vehicleCard(DriverVehicle v, {required String title}) {
    final tone = v.approved ? foodflow.success : (v.rejected || v.suspended) ? foodflow.danger : foodflow.orange;
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(20), border: Border.all(color: foodflow.line)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(child: Text(title, style: GoogleFonts.poppins(fontSize: 12, color: foodflow.muted, fontWeight: FontWeight.w700))),
          Container(
            key: Key('status_${v.id}'),
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
            decoration: BoxDecoration(color: tone.withValues(alpha: .12), borderRadius: BorderRadius.circular(99)),
            child: Text(v.statusLabel, style: GoogleFonts.poppins(fontSize: 11, fontWeight: FontWeight.w800, color: tone)),
          ),
        ]),
        const SizedBox(height: 6),
        Text(v.className, style: GoogleFonts.poppins(fontSize: 20, fontWeight: FontWeight.w800, color: foodflow.ink)),
        Text([if ((v.vehicleNumber ?? '').isNotEmpty) v.vehicleNumber!, if (v.title.isNotEmpty) v.title, if (v.year != null) '${v.year}'].join(' · '), style: GoogleFonts.poppins(fontSize: 12.5, color: foodflow.muted)),
        if (v.reason != null && v.rejected) Padding(padding: const EdgeInsets.only(top: 6), child: Text('Reason: ${v.reason}', style: TextStyle(color: foodflow.danger, fontSize: 12, fontWeight: FontWeight.w600))),
        const Divider(height: 22),
        Text('This vehicle lets you do', style: GoogleFonts.poppins(fontSize: 12, fontWeight: FontWeight.w800, color: foodflow.ink)),
        const SizedBox(height: 4),
        _allowRow(Icons.delivery_dining, 'Food and grocery delivery', v.allows.delivery ? 'Yes' : 'No', v.allows.delivery),
        _allowRow(Icons.local_taxi, 'Ride tiers', v.allows.rideTiers.isEmpty ? 'None' : v.allows.rideTiers.join(', '), v.allows.rideTiers.isNotEmpty),
        _allowRow(Icons.inventory_2_outlined, 'Parcels', v.allows.parcels.isEmpty ? 'None' : v.allows.parcels.join(', '), v.allows.parcels.isNotEmpty),
        if (v.documents.isNotEmpty) ...[
          const Divider(height: 22),
          Text('Documents', style: GoogleFonts.poppins(fontSize: 12, fontWeight: FontWeight.w800, color: foodflow.ink)),
          const SizedBox(height: 4),
          for (final d in v.documents) _docRow(d),
        ],
      ]),
    );
  }

  Widget _allowRow(IconData icon, String label, String value, bool yes) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 3),
    child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Icon(icon, size: 18, color: yes ? foodflow.success : foodflow.muted),
      const SizedBox(width: 8),
      Expanded(child: Text(label, style: GoogleFonts.poppins(fontSize: 12.5, color: foodflow.muted))),
      Flexible(child: Text(value, textAlign: TextAlign.end, style: GoogleFonts.poppins(fontSize: 12.5, fontWeight: FontWeight.w700, color: yes ? foodflow.ink : foodflow.muted))),
    ]),
  );

  Widget _docRow(DocState d) {
    final (label, color) = d.expired
        ? ('Expired', foodflow.danger)
        : d.rejected
            ? ('Sent back', foodflow.danger)
            : d.missing
                ? ('Missing', foodflow.danger)
                : d.approved
                    ? (d.expiringSoon ? ('Expires in ${d.expiresInDays} days', foodflow.orange) : ('Approved', foodflow.success))
                    : ('Waiting', foodflow.orange);
    final canSend = d.rejected || d.missing || d.expired || d.expiringSoon;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(child: Text(d.name, style: GoogleFonts.poppins(fontSize: 12.5, fontWeight: FontWeight.w600, color: foodflow.ink))),
          Text(label, key: Key('doc_${d.id}'), style: GoogleFonts.poppins(fontSize: 11.5, fontWeight: FontWeight.w800, color: color)),
        ]),
        if (d.rejected && d.reason != null) Text('Admin says: ${d.reason}', style: TextStyle(color: foodflow.danger, fontSize: 11.5)),
        if (d.expiryDate != null && d.approved) Text('Expires ${d.expiryDate}', style: GoogleFonts.poppins(fontSize: 11, color: foodflow.muted)),
        if (canSend)
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton(key: Key('again_${d.id}'), style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: const Size(0, 30)), onPressed: () => _sendAgain(d), child: Text(d.rejected || d.missing ? 'Upload again' : 'Upload renewed copy')),
          ),
      ]),
    );
  }
}

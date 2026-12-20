import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import '../../services/driver_vehicle_service.dart';
import '../../theme/foodflow_theme.dart';
import 'access_request_dialog.dart' show PhotoPicker, pickPhotoFromPhone;

/// Picks a date and returns it as yyyy-mm-dd, or null. Replaceable so tests need no dialog.
typedef DatePicker = Future<String?> Function(BuildContext context);

Future<String?> pickFutureDate(BuildContext context) async {
  final now = DateTime.now();
  final d = await showDatePicker(context: context, initialDate: now.add(const Duration(days: 365)), firstDate: now.add(const Duration(days: 1)), lastDate: DateTime(now.year + 30));
  if (d == null) return null;
  return '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
}

/// Register a vehicle, or a replacement: choose a class, enter the details, then upload the documents that class needs.
/// The vehicle waits for admin approval; the driver keeps working with the current one meanwhile.
class VehicleRegisterScreen extends StatefulWidget {
  const VehicleRegisterScreen({super.key, required this.classes, this.service, this.pickPhoto, this.pickDate, this.replacing = false});

  final List<VehicleClassInfo> classes;
  final DriverVehicleService? service;
  final PhotoPicker? pickPhoto;
  final DatePicker? pickDate;
  final bool replacing;

  @override
  State<VehicleRegisterScreen> createState() => _VehicleRegisterScreenState();
}

class _VehicleRegisterScreenState extends State<VehicleRegisterScreen> {
  late final DriverVehicleService _service = widget.service ?? DriverVehicleService();
  VehicleClassInfo? _class;
  final _number = TextEditingController();
  final _make = TextEditingController();
  final _model = TextEditingController();
  final _year = TextEditingController();
  final Map<int, DocEntry> _docs = {};
  final Map<int, TextEditingController> _docNumber = {};
  bool _sending = false;
  String? _error;

  @override
  void dispose() {
    for (final c in [_number, _make, _model, _year, ..._docNumber.values]) {
      c.dispose();
    }
    super.dispose();
  }

  void _choose(VehicleClassInfo c) => setState(() {
    _class = c;
    _error = null;
  });

  DocEntry _entry(int id) => _docs.putIfAbsent(id, () => DocEntry());

  Future<void> _pickFile(DocSpec d) async {
    final path = await (widget.pickPhoto ?? pickPhotoFromPhone)();
    if (path != null && mounted) setState(() => _entry(d.id).path = path);
  }

  Future<void> _pickExpiry(DocSpec d) async {
    final date = await (widget.pickDate ?? pickFutureDate)(context);
    if (date != null && mounted) setState(() => _entry(d.id).expiry = date);
  }

  String? _check() {
    final c = _class;
    if (c == null) return 'Choose your vehicle first.';
    if (_number.text.trim().isEmpty) return 'Enter the vehicle number.';
    for (final d in c.documents) {
      final e = _entry(d.id);
      if ((e.path ?? '').isEmpty) return 'Upload your ${d.name}.';
      if (d.hasNumber && (_docNumber[d.id]?.text.trim() ?? '').isEmpty) return 'Enter the ${d.name} number.';
      if (d.needsExpiry && (e.expiry ?? '').isEmpty) return 'Choose the expiry date of your ${d.name}.';
    }
    return null;
  }

  Future<void> _submit() async {
    final problem = _check();
    if (problem != null) {
      setState(() => _error = problem);
      return;
    }
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      for (final d in _class!.documents) {
        if (d.hasNumber) _entry(d.id).number = _docNumber[d.id]!.text.trim();
      }
      await _service.register(
        classId: _class!.id,
        number: _number.text.trim(),
        make: _make.text.trim(),
        model: _model.text.trim(),
        year: int.tryParse(_year.text.trim()),
        documents: {for (final d in _class!.documents) d.id: _entry(d.id)},
      );
      if (mounted) Navigator.of(context).pop(true);
    } catch (e) {
      if (mounted) {
        setState(() {
          _sending = false;
          _error = vehicleErrorMessage(e);
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = _class;
    return Scaffold(
      backgroundColor: foodflow.canvas,
      appBar: AppBar(
        backgroundColor: foodflow.canvas,
        elevation: 0,
        foregroundColor: foodflow.ink,
        title: Text(widget.replacing ? 'Replace your vehicle' : 'Register your vehicle', style: GoogleFonts.poppins(fontWeight: FontWeight.w800, fontSize: 17)),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 32),
        children: [
          if (widget.replacing)
            _note('Your current vehicle keeps working until admin approves this one.', foodflow.orange),
          _title('1. What do you drive?'),
          for (final k in widget.classes) _classTile(k),
          if (c != null) ...[
            const SizedBox(height: 14),
            _title('2. Vehicle details'),
            _field(_number, 'Vehicle number', key: const Key('vehicleNumber'), caps: true),
            Row(children: [
              Expanded(child: _field(_make, 'Make', key: const Key('vehicleMake'))),
              const SizedBox(width: 10),
              Expanded(child: _field(_model, 'Model', key: const Key('vehicleModel'))),
            ]),
            _field(_year, 'Year', key: const Key('vehicleYear'), keyboard: TextInputType.number),
            if (c.documents.isNotEmpty) ...[
              const SizedBox(height: 8),
              _title('3. Documents'),
              for (final d in c.documents) _docCard(d),
            ],
          ],
          if (_error != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text(_error!, key: const Key('registerError'), style: TextStyle(color: foodflow.danger, fontWeight: FontWeight.w600))),
          const SizedBox(height: 14),
          FilledButton(
            key: const Key('submitVehicle'),
            style: FilledButton.styleFrom(backgroundColor: foodflow.orange, minimumSize: const Size.fromHeight(50)),
            onPressed: _sending ? null : _submit,
            child: Text(_sending ? 'Sending…' : 'Send for approval'),
          ),
        ],
      ),
    );
  }

  Widget _classTile(VehicleClassInfo k) {
    final on = _class?.id == k.id;
    return GestureDetector(
      key: Key('class_${k.id}'),
      onTap: () => _choose(k),
      child: Container(
        margin: const EdgeInsets.only(bottom: 8),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: foodflow.surfaceColor,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: on ? foodflow.orange : foodflow.line, width: on ? 2 : 1),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Icon(on ? Icons.radio_button_checked : Icons.radio_button_off, color: on ? foodflow.orange : foodflow.muted, size: 20),
            const SizedBox(width: 8),
            Expanded(child: Text(k.name, style: GoogleFonts.poppins(fontWeight: FontWeight.w800, color: foodflow.ink))),
          ]),
          const SizedBox(height: 6),
          Text(_allowsText(k.allows), style: GoogleFonts.poppins(fontSize: 11.5, color: foodflow.muted)),
        ]),
      ),
    );
  }

  Widget _docCard(DocSpec d) {
    final e = _entry(d.id);
    final ctrl = _docNumber.putIfAbsent(d.id, () => TextEditingController());
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(16), border: Border.all(color: foodflow.line)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(d.name, style: GoogleFonts.poppins(fontWeight: FontWeight.w700, color: foodflow.ink)),
        if (d.help != null) Text(d.help!, style: GoogleFonts.poppins(fontSize: 11, color: foodflow.muted)),
        const SizedBox(height: 8),
        Wrap(spacing: 8, runSpacing: 8, children: [
          OutlinedButton.icon(
            key: Key('pick_${d.id}'),
            onPressed: () => _pickFile(d),
            icon: Icon((e.path ?? '').isEmpty ? Icons.upload_file : Icons.check_circle, size: 18, color: (e.path ?? '').isEmpty ? foodflow.orange : foodflow.success),
            label: Text((e.path ?? '').isEmpty ? 'Upload photo' : 'Photo added'),
          ),
          if (d.needsExpiry)
            OutlinedButton.icon(
              key: Key('expiry_${d.id}'),
              onPressed: () => _pickExpiry(d),
              icon: const Icon(Icons.event, size: 18),
              label: Text((e.expiry ?? '').isEmpty ? 'Expiry date' : e.expiry!),
            ),
        ]),
        if (d.hasNumber) ...[
          const SizedBox(height: 8),
          TextField(key: Key('number_${d.id}'), controller: ctrl, textCapitalization: TextCapitalization.characters, decoration: _deco('${d.name} number')),
        ],
      ]),
    );
  }

  String _allowsText(VehicleAllows a) {
    final parts = <String>[
      if (a.delivery) 'Food and grocery delivery',
      if (a.rideTiers.isNotEmpty) 'Rides: ${a.rideTiers.join(', ')}',
      if (a.parcels.isNotEmpty) 'Parcels: ${a.parcels.join(', ')}',
    ];
    return parts.isEmpty ? 'No services yet' : parts.join(' · ');
  }

  Widget _title(String t) => Padding(padding: const EdgeInsets.only(top: 6, bottom: 8), child: Text(t, style: GoogleFonts.poppins(fontSize: 15, fontWeight: FontWeight.w800, color: foodflow.ink)));

  Widget _note(String text, Color color) => Container(
    margin: const EdgeInsets.only(bottom: 10),
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(color: color.withValues(alpha: .1), borderRadius: BorderRadius.circular(14)),
    child: Text(text, style: GoogleFonts.poppins(fontSize: 12, fontWeight: FontWeight.w600, color: foodflow.ink)),
  );

  InputDecoration _deco(String label) => InputDecoration(labelText: label, border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)), isDense: true);

  Widget _field(TextEditingController c, String label, {Key? key, TextInputType? keyboard, bool caps = false}) => Padding(
    padding: const EdgeInsets.only(bottom: 10),
    child: TextField(key: key, controller: c, keyboardType: keyboard, textCapitalization: caps ? TextCapitalization.characters : TextCapitalization.none, decoration: _deco(label)),
  );
}

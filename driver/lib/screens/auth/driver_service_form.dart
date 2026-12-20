import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import '../../services/api_service.dart';
import '../../services/driver_vehicle_service.dart';
import '../../theme/foodflow_theme.dart';

/// What the sign-up form needs from the server for one service: the vehicles that fit it and the documents each one needs.
class ServiceFormData {
  const ServiceFormData({required this.product, required this.label, required this.intro, required this.classes});

  final String product;
  final String label;
  final String intro;
  final List<VehicleClassInfo> classes;

  factory ServiceFormData.fromJson(Map j) => ServiceFormData(
    product: '${j['product']}',
    label: '${j['label'] ?? ''}',
    intro: '${j['intro'] ?? ''}',
    classes: [for (final c in (j['classes'] as List? ?? const [])) if (c is Map) VehicleClassInfo.fromJson(c)],
  );
}

typedef FormLoader = Future<ServiceFormData> Function(String product);

Future<ServiceFormData> loadServiceForm(String product) async {
  final res = await ApiService().get('/partner-applications/driver-form?product=$product');
  return ServiceFormData.fromJson((res is Map && res['data'] is Map ? res['data'] : res) as Map);
}

/// Holds the service-aware part of the driver sign-up: which service the driver chose, the vehicle they picked, its details
/// and each required document. The form changes with the service and the vehicle, and every choice comes from the server.
class ServiceRegistration extends ChangeNotifier {
  ServiceRegistration({FormLoader? loader}) : _loader = loader ?? loadServiceForm;

  final FormLoader _loader;

  String? product;
  ServiceFormData? form;
  bool loading = false;
  String? error;
  VehicleClassInfo? selected;

  final number = TextEditingController();
  final make = TextEditingController();
  final model = TextEditingController();
  final year = TextEditingController();
  final Map<int, DocEntry> docs = {};
  final Map<int, TextEditingController> docNumbers = {};

  Future<void> choose(String p) async {
    product = p;
    selected = null;
    form = null;
    error = null;
    loading = true;
    notifyListeners();
    try {
      form = await _loader(p);
    } catch (e) {
      error = (e is ApiException ? e.message : '$e').replaceFirst('Exception: ', '');
    } finally {
      loading = false;
      notifyListeners();
    }
  }

  /// Back to the service question.
  void reset() {
    product = null;
    form = null;
    selected = null;
    error = null;
    notifyListeners();
  }

  void selectClass(VehicleClassInfo c) {
    selected = c;
    notifyListeners();
  }

  DocEntry entry(int id) => docs.putIfAbsent(id, () => DocEntry());

  TextEditingController numberFor(int id) => docNumbers.putIfAbsent(id, () => TextEditingController());

  void setPath(int id, String path) {
    entry(id).path = path;
    notifyListeners();
  }

  void setExpiry(int id, String date) {
    entry(id).expiry = date;
    notifyListeners();
  }

  /// Whether this vehicle asks for a registration number (one with a registration certificate does).
  bool get needsVehicleNumber => selected?.documents.any((d) => d.name.toLowerCase().contains('registration')) ?? false;

  String? validateVehicle() {
    final c = selected;
    if (c == null) return 'Choose the vehicle you drive.';
    if (needsVehicleNumber && number.text.trim().isEmpty) return 'Enter the vehicle number.';
    return null;
  }

  String? validateDocs() {
    final c = selected;
    if (c == null) return 'Choose the vehicle you drive.';
    for (final d in c.documents) {
      final e = entry(d.id);
      if ((e.path ?? '').isEmpty) return 'Upload your ${d.name}.';
      if (d.hasNumber && numberFor(d.id).text.trim().isEmpty) return 'Enter the ${d.name} number.';
      if (d.needsExpiry && (e.expiry ?? '').isEmpty) return 'Choose the expiry date of your ${d.name}.';
    }
    return null;
  }

  /// Fields to send with the application.
  Map<String, String> fields() {
    final c = selected!;
    final out = <String, String>{
      'service_product': product!,
      'vehicle_class_id': '${c.id}',
      'vehicle_number': number.text.trim(),
      'vehicle_make': make.text.trim(),
      'vehicle_model': model.text.trim(),
      if (year.text.trim().isNotEmpty) 'vehicle_year': year.text.trim(),
    };
    for (final d in c.documents) {
      if (d.hasNumber) out['document_numbers[${d.id}]'] = numberFor(d.id).text.trim();
      final exp = entry(d.id).expiry;
      if (d.needsExpiry && exp != null) out['document_expiry[${d.id}]'] = exp;
    }
    return out;
  }

  Map<String, String> files() {
    final c = selected!;
    return {for (final d in c.documents) if ((entry(d.id).path ?? '').isNotEmpty) 'documents[${d.id}]': entry(d.id).path!};
  }

  @override
  void dispose() {
    for (final c in [number, make, model, year, ...docNumbers.values]) {
      c.dispose();
    }
    super.dispose();
  }
}

/// The first question: what will you do? Everything after it follows the answer.
class ServiceChoiceView extends StatelessWidget {
  const ServiceChoiceView({super.key, required this.onPick, this.onBack});

  final ValueChanged<String> onPick;
  final VoidCallback? onBack;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.white,
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(24, 12, 24, 24),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            if (onBack != null) IconButton(key: const Key('choiceBack'), onPressed: onBack, icon: const Icon(Icons.arrow_back), padding: EdgeInsets.zero),
            const SizedBox(height: 12),
            Text('What do you want to do?', style: GoogleFonts.poppins(fontSize: 28, fontWeight: FontWeight.w800, color: foodflow.ink, height: 1.18, letterSpacing: -0.6)),
            const SizedBox(height: 8),
            Text('Choose how you will earn. The rest of the form follows your choice.', style: GoogleFonts.poppins(fontSize: 13.5, color: foodflow.muted, height: 1.4)),
            const SizedBox(height: 28),
            _card(const Key('chooseDelivery'), Icons.delivery_dining, 'Food & Quick Delivery', 'Deliver food and grocery orders from nearby stores on a bike, scooter or bicycle.', 'delivery'),
            const SizedBox(height: 14),
            _card(const Key('chooseRide'), Icons.local_taxi, 'Cab & Parcel', 'Take rides and carry parcels. What you can do depends on your vehicle.', 'ride_parcel'),
          ]),
        ),
      ),
    );
  }

  Widget _card(Key key, IconData icon, String title, String text, String product) => InkWell(
    key: key,
    onTap: () => onPick(product),
    borderRadius: BorderRadius.circular(20),
    child: Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(20), border: Border.all(color: foodflow.line, width: 1.4)),
      child: Row(children: [
        Container(width: 54, height: 54, decoration: BoxDecoration(color: foodflow.orange.withValues(alpha: .12), borderRadius: BorderRadius.circular(16)), child: Icon(icon, color: foodflow.orange, size: 28)),
        const SizedBox(width: 14),
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(title, style: GoogleFonts.poppins(fontSize: 16.5, fontWeight: FontWeight.w800, color: foodflow.ink)),
          const SizedBox(height: 3),
          Text(text, style: GoogleFonts.poppins(fontSize: 12.5, color: foodflow.muted, height: 1.35)),
        ])),
        Icon(Icons.chevron_right, color: foodflow.muted),
      ]),
    ),
  );
}

/// Step "Your vehicle": the vehicles that fit the chosen service, then the details that vehicle asks for.
class ServiceVehicleStep extends StatelessWidget {
  const ServiceVehicleStep({super.key, required this.reg, required this.onChangeService});

  final ServiceRegistration reg;
  final VoidCallback onChangeService;

  @override
  Widget build(BuildContext context) {
    final f = reg.form;
    if (reg.loading) return const Padding(padding: EdgeInsets.symmetric(vertical: 40), child: Center(child: CircularProgressIndicator()));
    if (f == null) {
      return Column(children: [
        Text(reg.error ?? 'Could not load the form.', key: const Key('formError'), style: TextStyle(color: foodflow.danger)),
        TextButton(onPressed: () => reg.choose(reg.product!), child: const Text('Try again')),
      ]);
    }
    final c = reg.selected;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(children: [
        Expanded(child: Text(f.label, key: const Key('serviceLabel'), style: GoogleFonts.poppins(fontSize: 13, fontWeight: FontWeight.w800, color: foodflow.orange))),
        TextButton(key: const Key('changeService'), onPressed: onChangeService, child: const Text('Change')),
      ]),
      Text(f.intro, style: GoogleFonts.poppins(fontSize: 12.5, color: foodflow.muted)),
      const SizedBox(height: 14),
      Text('What do you drive?', style: GoogleFonts.poppins(fontSize: 14, fontWeight: FontWeight.w800, color: foodflow.ink)),
      const SizedBox(height: 8),
      for (final k in f.classes) _classTile(k, c?.id == k.id),
      if (c != null) ...[
        const SizedBox(height: 14),
        _field(reg.number, reg.needsVehicleNumber ? 'Vehicle number *' : 'Vehicle number (optional)', key: const Key('regNumber'), caps: true),
        Row(children: [
          Expanded(child: _field(reg.make, 'Make', key: const Key('regMake'))),
          const SizedBox(width: 10),
          Expanded(child: _field(reg.model, 'Model', key: const Key('regModel'))),
        ]),
        _field(reg.year, 'Year (optional)', key: const Key('regYear'), keyboard: TextInputType.number),
      ],
    ]);
  }

  Widget _classTile(VehicleClassInfo k, bool on) => GestureDetector(
    key: Key('reg_class_${k.id}'),
    onTap: () => reg.selectClass(k),
    child: Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(16), border: Border.all(color: on ? foodflow.orange : foodflow.line, width: on ? 2 : 1)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Icon(on ? Icons.radio_button_checked : Icons.radio_button_off, color: on ? foodflow.orange : foodflow.muted, size: 20),
          const SizedBox(width: 8),
          Expanded(child: Text(k.name, style: GoogleFonts.poppins(fontWeight: FontWeight.w800, color: foodflow.ink))),
        ]),
        const SizedBox(height: 4),
        Text(_allows(k.allows), style: GoogleFonts.poppins(fontSize: 11.5, color: foodflow.muted)),
      ]),
    ),
  );

  String _allows(VehicleAllows a) {
    final p = <String>[
      if (a.delivery) 'Food and grocery delivery',
      if (a.rideTiers.isNotEmpty) 'Rides: ${a.rideTiers.join(', ')}',
      if (a.parcels.isNotEmpty) 'Parcels: ${a.parcels.join(', ')}',
    ];
    return p.isEmpty ? 'No services yet' : p.join(' · ');
  }

  Widget _field(TextEditingController c, String label, {Key? key, TextInputType? keyboard, bool caps = false}) => Padding(
    padding: const EdgeInsets.only(bottom: 10),
    child: TextField(key: key, controller: c, keyboardType: keyboard, textCapitalization: caps ? TextCapitalization.characters : TextCapitalization.none, decoration: InputDecoration(labelText: label, border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)), isDense: true)),
  );
}

/// Step "Documents": exactly the papers the chosen vehicle needs, each with a photo, a number and an expiry date where asked.
class ServiceDocumentsStep extends StatelessWidget {
  const ServiceDocumentsStep({super.key, required this.reg, required this.pickPath, required this.pickDate});

  final ServiceRegistration reg;
  final Future<String?> Function() pickPath;
  final Future<String?> Function() pickDate;

  @override
  Widget build(BuildContext context) {
    final c = reg.selected;
    if (c == null) return Text('Choose your vehicle first.', style: GoogleFonts.poppins(color: foodflow.muted));
    if (c.documents.isEmpty) return Text('${c.name} needs no documents.', style: GoogleFonts.poppins(color: foodflow.muted));
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text('Upload clear photos or scans (JPG, PNG or PDF, up to 5 MB). These are the documents for a ${c.name}.', style: GoogleFonts.poppins(fontSize: 13, color: foodflow.muted, height: 1.4)),
      const SizedBox(height: 14),
      for (final d in c.documents) _card(d),
    ]);
  }

  Widget _card(DocSpec d) {
    final e = reg.entry(d.id);
    final has = (e.path ?? '').isNotEmpty;
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(16), border: Border.all(color: has ? foodflow.success : foodflow.line)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(d.name, style: GoogleFonts.poppins(fontWeight: FontWeight.w700, color: foodflow.ink)),
        if (d.help != null) Text(d.help!, style: GoogleFonts.poppins(fontSize: 11, color: foodflow.muted)),
        const SizedBox(height: 8),
        Wrap(spacing: 8, runSpacing: 8, children: [
          OutlinedButton.icon(
            key: Key('reg_pick_${d.id}'),
            onPressed: () async {
              final p = await pickPath();
              if (p != null) reg.setPath(d.id, p);
            },
            icon: Icon(has ? Icons.check_circle : Icons.upload_file, size: 18, color: has ? foodflow.success : foodflow.orange),
            label: Text(has ? 'Added' : 'Upload'),
          ),
          if (d.needsExpiry)
            OutlinedButton.icon(
              key: Key('reg_expiry_${d.id}'),
              onPressed: () async {
                final date = await pickDate();
                if (date != null) reg.setExpiry(d.id, date);
              },
              icon: const Icon(Icons.event, size: 18),
              label: Text((e.expiry ?? '').isEmpty ? 'Expiry date' : e.expiry!),
            ),
        ]),
        if (d.hasNumber) ...[
          const SizedBox(height: 8),
          TextField(key: Key('reg_number_${d.id}'), controller: reg.numberFor(d.id), textCapitalization: TextCapitalization.characters, decoration: InputDecoration(labelText: '${d.name} number', border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)), isDense: true)),
        ],
      ]),
    );
  }
}

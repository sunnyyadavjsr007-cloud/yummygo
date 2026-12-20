import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:image_picker/image_picker.dart';

import '../../services/driver_access_service.dart';
import '../../theme/foodflow_theme.dart';
import '../../widgets/aurora/aurora.dart';

/// Picks a photo and returns its path, or null if the driver backs out. Replaceable so tests need no camera.
typedef PhotoPicker = Future<String?> Function();

Future<String?> pickPhotoFromPhone() async {
  final file = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 80, maxWidth: 1800);
  return file?.path;
}

/// Opens the request form for one service as a popup. The questions come from the server. Returns the fresh summary
/// when the request was sent, or null when the driver closed the popup.
Future<AccessSummary?> showAccessRequestDialog(
  BuildContext context,
  String product, {
  DriverAccessService? service,
  PhotoPicker? pickPhoto,
}) {
  return showDialog<AccessSummary>(
    context: context,
    barrierDismissible: false,
    builder: (_) => AccessRequestDialog(product: product, service: service ?? DriverAccessService(), pickPhoto: pickPhoto ?? pickPhotoFromPhone),
  );
}

class AccessRequestDialog extends StatefulWidget {
  const AccessRequestDialog({super.key, required this.product, required this.service, required this.pickPhoto});

  final String product;
  final DriverAccessService service;
  final PhotoPicker pickPhoto;

  @override
  State<AccessRequestDialog> createState() => _AccessRequestDialogState();
}

class _AccessRequestDialogState extends State<AccessRequestDialog> {
  AccessForm? _form;
  String? _loadError;
  bool _loading = true;
  bool _sending = false;
  String? _sendError;

  final Map<String, TextEditingController> _text = {};
  final Map<String, dynamic> _values = {}; // select, multiselect, date, checkbox
  final Map<String, String> _files = {};
  final Map<String, String> _errors = {};

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    for (final c in _text.values) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });
    try {
      final f = await widget.service.form(widget.product);
      for (final field in f.fields) {
        if (const ['text', 'textarea', 'number', 'phone'].contains(field.type)) {
          _text[field.key] = TextEditingController();
        }
      }
      if (mounted) setState(() => _form = f);
    } catch (e) {
      if (mounted) setState(() => _loadError = '$e'.replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  String _dateText(DateTime d) => '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  /// What the driver has entered for a question, or null if nothing.
  dynamic _answerFor(RequestQuestion f) {
    switch (f.type) {
      case 'text' || 'textarea' || 'phone':
        final t = _text[f.key]!.text.trim();
        return t.isEmpty ? null : t;
      case 'number':
        final t = _text[f.key]!.text.trim();
        return t.isEmpty ? null : num.tryParse(t) ?? t;
      case 'multiselect':
        final l = (_values[f.key] as List<String>? ?? const []);
        return l.isEmpty ? null : l;
      case 'checkbox':
        return _values[f.key] == true ? true : null;
      case 'photo':
        return _files[f.key];
      default:
        return _values[f.key];
    }
  }

  /// Checks the form on the phone first, so the driver is told what is missing before anything is sent.
  bool _validate() {
    _errors.clear();
    for (final f in _form!.fields) {
      final v = _answerFor(f);
      if (f.required && v == null) {
        _errors[f.key] = f.type == 'photo' ? 'Please add a photo.' : f.type == 'checkbox' ? 'Please confirm to continue.' : 'This is required.';
        continue;
      }
      if (f.type == 'number' && v != null) {
        if (v is! num) {
          _errors[f.key] = 'Enter a number.';
        } else if ((f.min != null && v < f.min!) || (f.max != null && v > f.max!)) {
          _errors[f.key] = 'Enter a number between ${f.min ?? 0} and ${f.max ?? ''}.';
        }
      }
      if (f.type == 'phone' && v != null && !RegExp(r'^[0-9+\-\s]{7,20}$').hasMatch('$v')) {
        _errors[f.key] = 'Enter a valid phone number.';
      }
    }
    setState(() {});
    return _errors.isEmpty;
  }

  Future<void> _send() async {
    setState(() => _sendError = null);
    if (!_validate()) {
      setState(() => _sendError = 'Please fix the highlighted questions.');
      return;
    }
    final answers = <String, dynamic>{};
    for (final f in _form!.fields) {
      if (f.type == 'photo') continue;
      final v = _answerFor(f);
      if (v != null) answers[f.key] = v;
    }
    setState(() => _sending = true);
    try {
      final summary = await widget.service.submit(widget.product, answers: answers, files: Map.of(_files));
      if (mounted) Navigator.of(context).pop(summary);
    } catch (e) {
      if (mounted) setState(() => _sendError = '$e'.replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.of(context).size;
    return Dialog(
      backgroundColor: foodflow.surfaceColor,
      insetPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 24),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(24),
        side: BorderSide(color: foodflow.line, width: 1.1),
      ),
      child: AuroraEntrance(
        offset: 12,
        duration: const Duration(milliseconds: 340),
        child: ConstrainedBox(
          constraints: BoxConstraints(maxWidth: 560, maxHeight: size.height * .88),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 14, 10, 4),
                child: Row(children: [
                  Expanded(
                    child: Text(
                      _form?.title ?? 'Request access',
                      style: GoogleFonts.poppins(
                        fontSize: 18,
                        fontWeight: FontWeight.w800,
                        letterSpacing: -0.3,
                        color: foodflow.ink,
                      ),
                    ),
                  ),
                  IconButton(
                    key: const Key('closeForm'),
                    icon: const Icon(Icons.close_rounded),
                    onPressed: _sending ? null : () => Navigator.of(context).pop(),
                  ),
                ]),
              ),
              Flexible(child: _body()),
              if (_form != null) _footer(),
            ],
          ),
        ),
      ),
    );
  }

  Widget _body() {
    if (_loading) return const Padding(padding: EdgeInsets.all(48), child: Center(child: CircularProgressIndicator()));
    if (_loadError != null) {
      return Padding(
        padding: const EdgeInsets.all(24),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(_loadError!, textAlign: TextAlign.center),
          const SizedBox(height: 12),
          FilledButton(onPressed: _load, child: const Text('Try again')),
        ]),
      );
    }
    final fields = _form!.fields;
    String? section;
    final children = <Widget>[
      Text('Our team reviews every request and switches the service on for you.', style: TextStyle(color: foodflow.muted, height: 1.35)),
      const SizedBox(height: 6),
    ];
    for (final f in fields) {
      if (f.section != null && f.section != section) {
        section = f.section;
        children.add(Padding(
          padding: const EdgeInsets.only(top: 18, bottom: 6),
          child: Text(section!.toUpperCase(), style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, letterSpacing: .8, color: foodflow.orange)),
        ));
      }
      children.add(Padding(padding: const EdgeInsets.only(bottom: 12), child: _field(f)));
    }
    return SingleChildScrollView(padding: const EdgeInsets.fromLTRB(20, 4, 20, 8), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: children));
  }

  Widget _footer() => Container(
    padding: const EdgeInsets.fromLTRB(20, 8, 20, 16),
    decoration: BoxDecoration(border: Border(top: BorderSide(color: foodflow.line))),
    child: Column(mainAxisSize: MainAxisSize.min, children: [
      if (_sendError != null)
        Container(
          key: const Key('formError'),
          width: double.infinity,
          margin: const EdgeInsets.only(bottom: 8),
          padding: const EdgeInsets.all(10),
          decoration: BoxDecoration(color: foodflow.danger.withValues(alpha: .1), borderRadius: BorderRadius.circular(12)),
          child: Text(_sendError!, style: TextStyle(color: foodflow.danger, fontWeight: FontWeight.w600, fontSize: 13)),
        ),
      SizedBox(
        width: double.infinity,
        child: FilledButton(
          key: const Key('submitForm'),
          onPressed: _sending ? null : _send,
          style: FilledButton.styleFrom(backgroundColor: foodflow.orange, padding: const EdgeInsets.symmetric(vertical: 14), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14))),
          child: _sending ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : const Text('Send request'),
        ),
      ),
    ]),
  );

  InputDecoration _deco(RequestQuestion f) => InputDecoration(
    labelText: f.required ? '${f.label} *' : f.label,
    hintText: f.hint,
    errorText: _errors[f.key],
    border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)),
  );

  Widget _field(RequestQuestion f) {
    switch (f.type) {
      case 'textarea':
        return TextField(key: Key('field_${f.key}'), controller: _text[f.key], maxLines: 3, maxLength: f.max?.toInt() ?? 500, decoration: _deco(f));
      case 'number':
        return TextField(key: Key('field_${f.key}'), controller: _text[f.key], keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: _deco(f));
      case 'phone':
        return TextField(key: Key('field_${f.key}'), controller: _text[f.key], keyboardType: TextInputType.phone, decoration: _deco(f));
      case 'select':
        return DropdownButtonFormField<String>(
          key: Key('field_${f.key}'),
          value: _values[f.key] as String?,
          isExpanded: true,
          decoration: _deco(f),
          items: [for (final o in f.options) DropdownMenuItem(value: o.value, child: Text(o.label))],
          onChanged: (v) => setState(() {
            _values[f.key] = v;
            _errors.remove(f.key);
          }),
        );
      case 'multiselect':
        final picked = (_values[f.key] as List<String>? ?? <String>[]);
        return InputDecorator(
          decoration: _deco(f),
          child: Wrap(spacing: 8, runSpacing: 4, children: [
            for (final o in f.options)
              FilterChip(
                key: Key('chip_${f.key}_${o.value}'),
                label: Text(o.label),
                selected: picked.contains(o.value),
                onSelected: (on) => setState(() => _values[f.key] = on ? [...picked, o.value] : picked.where((e) => e != o.value).toList()),
              ),
          ]),
        );
      case 'date':
        final d = _values[f.key] as String?;
        return InkWell(
          key: Key('field_${f.key}'),
          borderRadius: BorderRadius.circular(14),
          onTap: () async {
            final now = DateTime.now();
            final first = f.future ? now.add(const Duration(days: 1)) : DateTime(now.year - 80);
            final picked = await showDatePicker(context: context, initialDate: first, firstDate: first, lastDate: DateTime(now.year + 30));
            if (picked != null) {
              setState(() {
                _values[f.key] = _dateText(picked);
                _errors.remove(f.key);
              });
            }
          },
          child: InputDecorator(decoration: _deco(f).copyWith(suffixIcon: const Icon(Icons.calendar_today, size: 18)), child: Text(d ?? 'Choose a date', style: TextStyle(color: d == null ? foodflow.faint : foodflow.ink))),
        );
      case 'photo':
        final path = _files[f.key];
        return InputDecorator(
          decoration: _deco(f),
          child: Row(children: [
            Icon(path == null ? Icons.add_a_photo_outlined : Icons.check_circle, color: path == null ? foodflow.muted : foodflow.success),
            const SizedBox(width: 10),
            Expanded(child: Text(path == null ? 'No photo yet' : path.split(RegExp(r'[\\/]')).last, maxLines: 1, overflow: TextOverflow.ellipsis)),
            TextButton(
              key: Key('field_${f.key}'),
              onPressed: () async {
                final p = await widget.pickPhoto();
                if (p != null && mounted) {
                  setState(() {
                    _files[f.key] = p;
                    _errors.remove(f.key);
                  });
                }
              },
              child: Text(path == null ? 'Add photo' : 'Change'),
            ),
          ]),
        );
      case 'checkbox':
        return Container(
          decoration: BoxDecoration(border: Border.all(color: _errors[f.key] != null ? foodflow.danger : foodflow.line), borderRadius: BorderRadius.circular(14)),
          child: CheckboxListTile(
            key: Key('field_${f.key}'),
            value: _values[f.key] == true,
            onChanged: (v) => setState(() {
              _values[f.key] = v == true;
              _errors.remove(f.key);
            }),
            controlAffinity: ListTileControlAffinity.leading,
            title: Text(f.required ? '${f.label} *' : f.label, style: const TextStyle(fontSize: 13.5)),
            subtitle: _errors[f.key] == null ? null : Text(_errors[f.key]!, style: TextStyle(color: foodflow.danger, fontSize: 12)),
          ),
        );
      default:
        return TextField(key: Key('field_${f.key}'), controller: _text[f.key], maxLength: f.max?.toInt(), decoration: _deco(f).copyWith(counterText: ''));
    }
  }
}

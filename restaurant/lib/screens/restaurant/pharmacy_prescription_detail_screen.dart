import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../services/api_service.dart';
import '../../services/pharmacy_prescription_service.dart';
import '../../theme/foodflow_theme.dart';
import '../../utils/currency_utils.dart';
import 'pharmacy_prescription_chat_screen.dart';

/// One prescription request, from the pharmacist's side: read the prescription,
/// verify it, then build and send a quote.
class PharmacyPrescriptionDetailScreen extends StatefulWidget {
  const PharmacyPrescriptionDetailScreen({super.key, required this.targetId});

  final int targetId;

  @override
  State<PharmacyPrescriptionDetailScreen> createState() =>
      _PharmacyPrescriptionDetailScreenState();
}

/// Editable quote line plus the text controllers behind its fields.
class _Line {
  _Line([QuoteLineDraft? draft]) : draft = draft ?? QuoteLineDraft() {
    name = TextEditingController(text: this.draft.name);
    qty = TextEditingController(text: '${this.draft.quantity}');
    price = TextEditingController();
    mrp = TextEditingController();
    substituteFor = TextEditingController();
  }

  final QuoteLineDraft draft;
  late final TextEditingController name;
  late final TextEditingController qty;
  late final TextEditingController price;
  late final TextEditingController mrp;
  late final TextEditingController substituteFor;

  /// Copy field text into the draft before reading totals / submitting.
  QuoteLineDraft sync() {
    draft
      ..name = name.text
      ..quantity = int.tryParse(qty.text) ?? 1
      ..unitPrice = double.tryParse(price.text) ?? 0
      ..mrp = double.tryParse(mrp.text)
      ..substituteFor = substituteFor.text;
    return draft;
  }

  void dispose() {
    name.dispose();
    qty.dispose();
    price.dispose();
    mrp.dispose();
    substituteFor.dispose();
  }
}

class _PharmacyPrescriptionDetailScreenState
    extends State<PharmacyPrescriptionDetailScreen> {
  final PharmacyPrescriptionService _service = PharmacyPrescriptionService();
  final List<_Line> _lines = [];
  final TextEditingController _delivery = TextEditingController(text: '0');
  final TextEditingController _discount = TextEditingController(text: '0');
  final TextEditingController _eta = TextEditingController(text: '45');
  final TextEditingController _note = TextEditingController();
  int _validMinutes = 60;

  RxCase? _case;
  bool _loading = true;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    for (final l in _lines) {
      l.dispose();
    }
    _delivery.dispose();
    _discount.dispose();
    _eta.dispose();
    _note.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final c = await _service.detail(widget.targetId);
      if (!mounted) return;
      setState(() {
        _case = c;
        _loading = false;
        _error = null;
        if (_lines.isEmpty && c.canQuote) _lines.add(_Line());
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e.toString();
      });
    }
  }

  void _toast(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
  }

  /// Runs [action], toasting any failure. Returns true when it succeeded.
  Future<bool> _guard(Future<void> Function() action) async {
    setState(() => _busy = true);
    try {
      await action();
      return true;
    } on ApiException catch (e) {
      _toast(e.message);
    } catch (_) {
      _toast('Something went wrong. Please try again.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
    return false;
  }

  Future<String?> _askReason(String title, {bool required = true}) {
    final ctl = TextEditingController();
    return showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(title),
        content: TextField(
          controller: ctl,
          autofocus: true,
          maxLength: 200,
          decoration: const InputDecoration(hintText: 'Reason'),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () {
              if (required && ctl.text.trim().isEmpty) return;
              Navigator.pop(ctx, ctl.text.trim());
            },
            child: const Text('Confirm'),
          ),
        ],
      ),
    );
  }

  Future<void> _verify(bool approved) async {
    String? reason;
    if (!approved) {
      reason = await _askReason('Why is this prescription rejected?');
      if (reason == null) return;
    }
    final ok = await _guard(
      () => _service.verify(widget.targetId, approved: approved, reason: reason),
    );
    if (ok && mounted) await _load();
  }

  Future<void> _decline() async {
    final reason = await _askReason('Decline this request?', required: false);
    if (reason == null) return;
    final ok = await _guard(
      () => _service.decline(widget.targetId, reason: reason),
    );
    if (ok && mounted) Navigator.pop(context);
  }

  double get _subtotal =>
      _lines.fold(0.0, (sum, l) => sum + l.sync().lineTotal);

  double get _fee => double.tryParse(_delivery.text) ?? 0;

  double get _disc {
    final d = double.tryParse(_discount.text) ?? 0;
    return d > _subtotal ? _subtotal : d;
  }

  bool get _needsVerification =>
      _lines.any((l) => l.draft.isRxRequired && l.draft.isAvailable);

  Future<void> _send() async {
    final c = _case!;
    final drafts = _lines.map((l) => l.sync()).toList();

    if (drafts.any((l) => l.name.trim().isEmpty)) {
      _toast('Every line needs a medicine name');
      return;
    }
    if (drafts.any((l) => l.isAvailable && l.unitPrice <= 0)) {
      _toast('Enter a price for every available medicine');
      return;
    }
    if (drafts.every((l) => !l.isAvailable)) {
      _toast('Mark at least one medicine as available, or decline the request');
      return;
    }
    if (_needsVerification && c.rxStatus != 'verified') {
      _toast('Verify the prescription before quoting prescription-only medicines');
      return;
    }

    final ok = await _guard(
      () => _service.sendQuote(
        widget.targetId,
        lines: drafts,
        deliveryFee: _fee,
        discount: _disc,
        etaMinutes: int.tryParse(_eta.text),
        validMinutes: _validMinutes,
        note: _note.text,
      ),
    );
    if (ok && mounted) {
      _toast('Quote sent to the customer');
      Navigator.pop(context);
    }
  }

  Future<void> _pickFromCatalog(int index) async {
    final item = await showModalBottomSheet<CatalogItem>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _CatalogSheet(service: _service),
    );
    if (item == null || !mounted) return;

    final line = _lines[index];
    setState(() {
      line.draft
        ..menuItemId = item.id
        ..isAvailable = item.inStock
        ..isRxRequired = item.isRxRequired;
      line.name.text = item.name;
      line.price.text = item.unitPrice.toStringAsFixed(2);
      line.mrp.text = item.mrp > 0 ? item.mrp.toStringAsFixed(2) : '';
    });
  }

  void _addTyped(String name) {
    final line = _Line(QuoteLineDraft(name: name));
    setState(() => _lines.add(line));
  }

  @override
  Widget build(BuildContext context) {
    final c = _case;
    return Scaffold(
      backgroundColor: foodflow.canvas,
      appBar: AppBar(
        title: Text(c?.reference ?? 'Prescription'),
        actions: [
          if (c != null && (c.isOpen || c.requestStatus == 'accepted'))
            IconButton(
              tooltip: 'Chat with customer',
              icon: const Icon(Icons.chat_bubble_outline),
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute(
                  builder: (_) => PharmacyPrescriptionChatScreen(
                    targetId: widget.targetId,
                    title: c.patientName,
                  ),
                ),
              ),
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : c == null
              ? Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(_error ?? 'Could not load this request'),
                      TextButton(onPressed: _load, child: const Text('Retry')),
                    ],
                  ),
                )
              : ListView(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
                  children: [
                    _summary(c),
                    if (c.files.isNotEmpty) _files(c),
                    _rxReview(c),
                    if (c.canQuote) ..._quoteBuilder(c),
                    if (!c.canQuote) _closedBanner(c),
                  ],
                ),
    );
  }

  Widget _card({required Widget child, EdgeInsets? margin}) => Container(
        margin: margin ?? const EdgeInsets.only(top: 12),
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: foodflow.line),
        ),
        child: child,
      );

  Widget _summary(RxCase c) {
    return _card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(c.patientName,
              style:
                  const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
          const SizedBox(height: 4),
          Text(c.deliveryAddress,
              style: TextStyle(color: foodflow.muted, fontSize: 13)),
          if (c.note?.trim().isNotEmpty == true) ...[
            const SizedBox(height: 8),
            Text('Customer note: ${c.note}',
                style: const TextStyle(fontSize: 13)),
          ],
          const SizedBox(height: 8),
          Text(
            c.allowSubstitutes
                ? 'Substitutes allowed'
                : 'No substitutes - quote exact medicines only',
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w600,
              color: c.allowSubstitutes ? foodflow.success : foodflow.crimson,
            ),
          ),
          if (c.typedMedicines.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('Customer typed these medicines (tap to add a line):',
                style: TextStyle(color: foodflow.muted, fontSize: 12)),
            const SizedBox(height: 4),
            Wrap(
              spacing: 8,
              children: [
                for (final m in c.typedMedicines)
                  ActionChip(
                    label: Text(m),
                    onPressed: c.canQuote ? () => _addTyped(m) : null,
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }

  Future<void> _openPdf(RxFile file) async {
    final ok = await launchUrl(
      Uri.parse(file.url),
      mode: LaunchMode.externalApplication,
    );
    if (!ok) _toast('No app found to open this PDF');
  }

  Widget _files(RxCase c) {
    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: SizedBox(
        height: 120,
        child: ListView.separated(
          scrollDirection: Axis.horizontal,
          itemCount: c.files.length,
          separatorBuilder: (_, __) => const SizedBox(width: 8),
          itemBuilder: (_, i) {
            final file = c.files[i];
            if (file.isPdf) {
              return GestureDetector(
                onTap: () => _openPdf(file),
                child: Container(
                  width: 120,
                  height: 120,
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: foodflow.line),
                  ),
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Icon(Icons.picture_as_pdf_outlined,
                          size: 38, color: foodflow.danger),
                      const SizedBox(height: 6),
                      const Text('Open PDF', style: TextStyle(fontSize: 12)),
                    ],
                  ),
                ),
              );
            }
            return GestureDetector(
              onTap: () => Navigator.of(context).push(
                MaterialPageRoute(
                  builder: (_) => Scaffold(
                    backgroundColor: Colors.black,
                    appBar: AppBar(
                      backgroundColor: Colors.black,
                      foregroundColor: Colors.white,
                      title: Text('Prescription ${i + 1} of ${c.files.length}'),
                    ),
                    body: Center(
                      child: InteractiveViewer(
                        maxScale: 6,
                        child: Image.network(
                          file.url,
                          errorBuilder: (_, __, ___) => const Text(
                            'Could not load the file',
                            style: TextStyle(color: Colors.white),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
              child: ClipRRect(
                borderRadius: BorderRadius.circular(10),
                child: Image.network(
                  file.url,
                  width: 120,
                  height: 120,
                  fit: BoxFit.cover,
                  errorBuilder: (_, __, ___) => Container(
                    width: 120,
                    height: 120,
                    color: foodflow.line,
                    child: const Icon(Icons.description_outlined),
                  ),
                ),
              ),
            );
          },
        ),
      ),
    );
  }

  Widget _rxReview(RxCase c) {
    final (label, color, icon) = switch (c.rxStatus) {
      'verified' => ('Prescription verified', foodflow.success, Icons.verified),
      'rejected' => ('Prescription rejected', foodflow.danger, Icons.block),
      _ => ('Prescription not reviewed', foodflow.muted, Icons.rule),
    };
    return _card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(icon, color: color),
              const SizedBox(width: 8),
              Text(label,
                  style: TextStyle(color: color, fontWeight: FontWeight.w700)),
            ],
          ),
          if (c.rxRejectReason?.isNotEmpty == true)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(c.rxRejectReason!,
                  style: TextStyle(color: foodflow.muted, fontSize: 13)),
            ),
          if (c.isOpen) ...[
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    onPressed: _busy ? null : () => _verify(false),
                    child: const Text('Reject'),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: FilledButton(
                    onPressed: _busy ? null : () => _verify(true),
                    child: const Text('Verify'),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              'Only verify after checking the doctor details, date and medicines. This is logged against your account.',
              style: TextStyle(color: foodflow.muted, fontSize: 11),
            ),
          ],
        ],
      ),
    );
  }

  List<Widget> _quoteBuilder(RxCase c) {
    return [
      _card(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Quote',
                style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
            const SizedBox(height: 8),
            for (var i = 0; i < _lines.length; i++) _lineEditor(i, c),
            TextButton.icon(
              onPressed: () => setState(() => _lines.add(_Line())),
              icon: const Icon(Icons.add),
              label: const Text('Add medicine'),
            ),
          ],
        ),
      ),
      _card(
        child: Column(
          children: [
            Row(
              children: [
                Expanded(child: _numberField(_delivery, 'Delivery fee')),
                const SizedBox(width: 10),
                Expanded(child: _numberField(_discount, 'Discount')),
              ],
            ),
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(
                  child: _numberField(_eta, 'Delivery ETA (min)', decimal: false),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: DropdownButtonFormField<int>(
                    initialValue: _validMinutes,
                    decoration: const InputDecoration(
                      labelText: 'Quote valid for',
                      border: OutlineInputBorder(),
                      isDense: true,
                    ),
                    items: const [
                      DropdownMenuItem(value: 30, child: Text('30 min')),
                      DropdownMenuItem(value: 60, child: Text('1 hour')),
                      DropdownMenuItem(value: 120, child: Text('2 hours')),
                    ],
                    onChanged: (v) => setState(() => _validMinutes = v ?? 60),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _note,
              maxLines: 2,
              maxLength: 500,
              decoration: const InputDecoration(
                labelText: 'Note to customer (optional)',
                border: OutlineInputBorder(),
              ),
            ),
            const Divider(),
            _totalRow('Items', _subtotal),
            _totalRow('Delivery', _fee),
            if (_disc > 0) _totalRow('Discount', -_disc),
            _totalRow('Total', _subtotal + _fee - _disc, bold: true),
            if (_needsVerification && c.rxStatus != 'verified')
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(
                  'Prescription-only medicines need a verified prescription.',
                  style: TextStyle(color: foodflow.danger, fontSize: 12),
                ),
              ),
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              height: 50,
              child: FilledButton(
                onPressed: _busy ? null : _send,
                child: _busy
                    ? const SizedBox(
                        width: 22,
                        height: 22,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : Text(c.hasQuote ? 'Send revised quote' : 'Send quote'),
              ),
            ),
            TextButton(
              onPressed: _busy ? null : _decline,
              child: Text('Decline request',
                  style: TextStyle(color: foodflow.danger)),
            ),
          ],
        ),
      ),
    ];
  }

  Widget _lineEditor(int index, RxCase c) {
    final line = _lines[index];
    final d = line.draft;
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: foodflow.line),
        color: d.isAvailable ? null : foodflow.canvas,
      ),
      child: Column(
        children: [
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: line.name,
                  textCapitalization: TextCapitalization.words,
                  onChanged: (_) => d.menuItemId = null,
                  decoration: InputDecoration(
                    labelText: 'Medicine',
                    isDense: true,
                    border: const OutlineInputBorder(),
                    helperText: d.menuItemId != null ? 'From your catalog' : null,
                  ),
                ),
              ),
              IconButton(
                tooltip: 'Search your catalog',
                onPressed: () => _pickFromCatalog(index),
                icon: const Icon(Icons.search),
              ),
              IconButton(
                tooltip: 'Remove',
                onPressed: _lines.length <= 1
                    ? null
                    : () => setState(() => _lines.removeAt(index).dispose()),
                icon: const Icon(Icons.delete_outline),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              SizedBox(
                width: 70,
                child: TextField(
                  controller: line.qty,
                  keyboardType: TextInputType.number,
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                  onChanged: (_) => setState(() {}),
                  decoration: const InputDecoration(
                    labelText: 'Qty',
                    isDense: true,
                    border: OutlineInputBorder(),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: _numberField(line.price, 'Price each',
                    enabled: d.isAvailable),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: _numberField(line.mrp, 'MRP', enabled: d.isAvailable),
              ),
            ],
          ),
          Wrap(
            spacing: 4,
            children: [
              FilterChip(
                label: const Text('In stock'),
                selected: d.isAvailable,
                onSelected: (v) => setState(() => d.isAvailable = v),
              ),
              if (c.allowSubstitutes)
                FilterChip(
                  label: const Text('Substitute'),
                  selected: d.isSubstitute,
                  onSelected: d.isAvailable
                      ? (v) => setState(() => d.isSubstitute = v)
                      : null,
                ),
              FilterChip(
                label: const Text('Rx only'),
                selected: d.isRxRequired,
                onSelected: (v) => setState(() => d.isRxRequired = v),
              ),
            ],
          ),
          if (d.isSubstitute && c.allowSubstitutes)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: TextField(
                controller: line.substituteFor,
                decoration: const InputDecoration(
                  labelText: 'Substitute for (requested medicine)',
                  isDense: true,
                  border: OutlineInputBorder(),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _numberField(TextEditingController ctl, String label,
      {bool decimal = true, bool enabled = true}) {
    return TextField(
      controller: ctl,
      enabled: enabled,
      keyboardType: TextInputType.numberWithOptions(decimal: decimal),
      inputFormatters: [
        FilteringTextInputFormatter.allow(
          decimal ? RegExp(r'^\d*\.?\d{0,2}') : RegExp(r'^\d*'),
        ),
      ],
      onChanged: (_) => setState(() {}),
      decoration: InputDecoration(
        labelText: label,
        isDense: true,
        border: const OutlineInputBorder(),
      ),
    );
  }

  Widget _totalRow(String label, double value, {bool bold = false}) {
    final style = TextStyle(
      fontWeight: bold ? FontWeight.w700 : FontWeight.w400,
      fontSize: bold ? 15 : 13,
    );
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: style),
          Text(formatCurrency(context, value), style: style),
        ],
      ),
    );
  }

  Widget _closedBanner(RxCase c) {
    final text = c.status == 'declined'
        ? 'You declined this request.'
        : c.requestStatus == 'accepted'
            ? 'The customer accepted a quote. Find it in your orders.'
            : 'This request is closed.';
    return _card(child: Text(text));
  }
}

/// Bottom sheet: search the pharmacy's own catalog and pick one item.
class _CatalogSheet extends StatefulWidget {
  const _CatalogSheet({required this.service});

  final PharmacyPrescriptionService service;

  @override
  State<_CatalogSheet> createState() => _CatalogSheetState();
}

class _CatalogSheetState extends State<_CatalogSheet> {
  final TextEditingController _query = TextEditingController();
  Timer? _debounce;
  List<CatalogItem> _results = const [];
  bool _loading = false;
  String? _error;
  int _requestId = 0;

  @override
  void dispose() {
    _debounce?.cancel();
    _query.dispose();
    super.dispose();
  }

  void _onChanged(String value) {
    _debounce?.cancel();
    final term = value.trim();
    if (term.length < 2) {
      setState(() {
        _results = const [];
        _error = null;
        _loading = false;
      });
      return;
    }
    _debounce = Timer(const Duration(milliseconds: 350), () => _search(term));
  }

  Future<void> _search(String term) async {
    final id = ++_requestId;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final results = await widget.service.searchCatalog(term);
      if (!mounted || id != _requestId) return;
      setState(() {
        _results = results;
        _loading = false;
      });
    } catch (e) {
      if (!mounted || id != _requestId) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(
            16, 0, 16, MediaQuery.of(context).viewInsets.bottom + 12),
        child: SizedBox(
          height: MediaQuery.of(context).size.height * 0.6,
          child: Column(
            children: [
              TextField(
                controller: _query,
                autofocus: true,
                onChanged: _onChanged,
                decoration: const InputDecoration(
                  hintText: 'Search your catalog (name or SKU)',
                  prefixIcon: Icon(Icons.search),
                  border: OutlineInputBorder(),
                  isDense: true,
                ),
              ),
              const SizedBox(height: 8),
              if (_loading) const LinearProgressIndicator(),
              Expanded(
                child: _error != null
                    ? Center(child: Text(_error!))
                    : _results.isEmpty
                        ? Center(
                            child: Text(
                              _query.text.trim().length < 2
                                  ? 'Type at least 2 letters'
                                  : (_loading ? '' : 'No matching medicine in your catalog'),
                              style: TextStyle(color: foodflow.muted),
                            ),
                          )
                        : ListView.separated(
                            itemCount: _results.length,
                            separatorBuilder: (_, __) => const Divider(height: 1),
                            itemBuilder: (_, i) {
                              final item = _results[i];
                              return ListTile(
                                contentPadding: EdgeInsets.zero,
                                title: Text(item.name),
                                subtitle: Text([
                                  formatCurrency(context, item.unitPrice),
                                  if (item.mrp > item.unitPrice)
                                    'MRP ${formatCurrency(context, item.mrp)}',
                                  if (item.isRxRequired) 'Rx only',
                                  if (!item.inStock) 'Out of stock',
                                ].join(' - ')),
                                onTap: () => Navigator.pop(context, item),
                              );
                            },
                          ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

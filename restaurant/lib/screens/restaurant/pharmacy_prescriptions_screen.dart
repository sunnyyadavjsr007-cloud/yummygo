import 'package:flutter/material.dart';

import '../../services/pharmacy_prescription_service.dart';
import '../../theme/foodflow_theme.dart';
import 'pharmacy_prescription_detail_screen.dart';

/// Pharmacist inbox: prescription requests sent to this pharmacy.
class PharmacyPrescriptionsScreen extends StatefulWidget {
  const PharmacyPrescriptionsScreen({super.key});

  @override
  State<PharmacyPrescriptionsScreen> createState() =>
      _PharmacyPrescriptionsScreenState();
}

enum _Filter { fresh, quoted, ordered }

class _PharmacyPrescriptionsScreenState
    extends State<PharmacyPrescriptionsScreen> {
  final PharmacyPrescriptionService _service = PharmacyPrescriptionService();
  List<RxInboxItem> _items = const [];
  _Filter _filter = _Filter.fresh;
  bool _loading = true;
  String? _error;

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
      final items = await _service.inbox();
      if (!mounted) return;
      setState(() {
        _items = items;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  List<RxInboxItem> get _visible => _items.where((i) {
        switch (_filter) {
          case _Filter.fresh:
            return (i.status == 'sent' || i.status == 'viewed') &&
                i.requestStatus != 'accepted';
          case _Filter.quoted:
            return i.status == 'quoted' && i.requestStatus != 'accepted';
          case _Filter.ordered:
            return i.requestStatus == 'accepted' && i.status == 'quoted';
        }
      }).toList();

  Future<void> _open(RxInboxItem item) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => PharmacyPrescriptionDetailScreen(targetId: item.id),
      ),
    );
    if (mounted) _load();
  }

  @override
  Widget build(BuildContext context) {
    final visible = _visible;
    return Scaffold(
      backgroundColor: foodflow.canvas,
      appBar: AppBar(title: const Text('Prescription requests')),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
            child: Wrap(
              spacing: 8,
              children: [
                for (final f in _Filter.values)
                  ChoiceChip(
                    label: Text(switch (f) {
                      _Filter.fresh => 'New',
                      _Filter.quoted => 'Quoted',
                      _Filter.ordered => 'Ordered',
                    }),
                    selected: _filter == f,
                    onSelected: (_) => setState(() => _filter = f),
                  ),
              ],
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _error != null
                    ? Center(
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(_error!, textAlign: TextAlign.center),
                            TextButton(
                              onPressed: _load,
                              child: const Text('Retry'),
                            ),
                          ],
                        ),
                      )
                    : RefreshIndicator(
                        onRefresh: _load,
                        child: visible.isEmpty
                            ? ListView(
                                children: [
                                  Padding(
                                    padding: const EdgeInsets.all(48),
                                    child: Text(
                                      'Nothing here yet.',
                                      textAlign: TextAlign.center,
                                      style: TextStyle(color: foodflow.muted),
                                    ),
                                  ),
                                ],
                              )
                            : ListView.separated(
                                padding:
                                    const EdgeInsets.fromLTRB(16, 8, 16, 24),
                                itemCount: visible.length,
                                separatorBuilder: (_, __) =>
                                    const SizedBox(height: 10),
                                itemBuilder: (_, i) => _tile(visible[i]),
                              ),
                      ),
          ),
        ],
      ),
    );
  }

  Widget _tile(RxInboxItem item) {
    final isNew = item.status == 'sent';
    final rx = switch (item.rxStatus) {
      'verified' => ('Rx verified', foodflow.success),
      'rejected' => ('Rx rejected', foodflow.danger),
      _ => ('Rx not reviewed', foodflow.muted),
    };
    return InkWell(
      borderRadius: BorderRadius.circular(12),
      onTap: () => _open(item),
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: foodflow.line),
        ),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Flexible(
                        child: Text(
                          item.patientName,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(fontWeight: FontWeight.w600),
                        ),
                      ),
                      if (isNew) ...[
                        const SizedBox(width: 8),
                        Container(
                          padding: const EdgeInsets.symmetric(
                              horizontal: 6, vertical: 2),
                          decoration: BoxDecoration(
                            color: foodflow.crimson,
                            borderRadius: BorderRadius.circular(6),
                          ),
                          child: const Text('NEW',
                              style: TextStyle(
                                  color: Colors.white,
                                  fontSize: 10,
                                  fontWeight: FontWeight.w700)),
                        ),
                      ],
                    ],
                  ),
                  const SizedBox(height: 2),
                  Text(item.reference,
                      style: TextStyle(color: foodflow.muted, fontSize: 12)),
                ],
              ),
            ),
            Text(rx.$1,
                style: TextStyle(
                    color: rx.$2, fontSize: 12, fontWeight: FontWeight.w600)),
          ],
        ),
      ),
    );
  }
}

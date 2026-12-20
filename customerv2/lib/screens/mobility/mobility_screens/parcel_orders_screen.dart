part of '../mobility_screens.dart';

/// Customer Parcel Orders history screen wired to GET /parcel/orders.
class ParcelOrdersScreen extends StatefulWidget {
  const ParcelOrdersScreen({super.key});

  @override
  State<ParcelOrdersScreen> createState() => _ParcelOrdersScreenState();
}

class _ParcelOrdersScreenState extends State<ParcelOrdersScreen> {
  static const _accent = AppTheme.mobilityBlue;

  List<ParcelOrderModel> _orders = [];
  bool _loading = true;
  String _filter = 'all'; // all | active | delivered

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (!ApiClient.isAuthenticated) {
      setState(() => _loading = false);
      return;
    }
    setState(() => _loading = true);
    try {
      final res = await ApiClient.get('/parcel/orders');
      final data = res['data'];
      final raw = data is List
          ? data
          : (data is Map && data['data'] is List)
              ? data['data'] as List
              : const [];
      if (mounted) {
        setState(() {
          _orders = raw
              .whereType<Map>()
              .map((e) => ParcelOrderModel.fromJson(Map<String, dynamic>.from(e)))
              .toList();
        });
      }
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final visible = _orders.where((o) {
      if (_filter == 'active') return !o.isDelivered && !o.isCancelled;
      if (_filter == 'delivered') return o.isDelivered;
      return true;
    }).toList();

    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(title: Text(tr('My Parcel Orders'))),
      floatingActionButton: FloatingActionButton.extended(
        backgroundColor: _accent,
        foregroundColor: Colors.white,
        onPressed: () async {
          await Navigator.of(context).push(
            MaterialPageRoute(builder: (_) => const ParcelBookingScreen()),
          );
          if (mounted) _load();
        },
        icon: const Icon(Icons.add_box_outlined),
        label: const Text('Send Parcel'),
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
            child: Row(
              children: [
                for (final (key, lbl) in const [
                  ('all', 'All'),
                  ('active', 'Active'),
                  ('delivered', 'Delivered'),
                ])
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ChoiceChip(
                      label: Text(lbl),
                      selected: _filter == key,
                      selectedColor: _accent,
                      labelStyle: TextStyle(
                        color: _filter == key ? Colors.white : AppTheme.ink,
                        fontWeight: FontWeight.w700,
                      ),
                      onSelected: (_) => setState(() => _filter = key),
                    ),
                  ),
              ],
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : RefreshIndicator(
                    onRefresh: _load,
                    child: visible.isEmpty
                        ? ListView(
                            children: const [
                              SizedBox(height: 120),
                              Icon(
                                Icons.inventory_2_outlined,
                                size: 48,
                                color: Color(0xFF94A3B8),
                              ),
                              SizedBox(height: 10),
                              Center(
                                child: Text(
                                  'No parcel orders yet',
                                  style: TextStyle(
                                    fontWeight: FontWeight.w800,
                                    fontSize: 15,
                                  ),
                                ),
                              ),
                            ],
                          )
                        : ListView.builder(
                            padding: const EdgeInsets.fromLTRB(16, 4, 16, 96),
                            itemCount: visible.length,
                            itemBuilder: (_, i) {
                              final o = visible[i];
                              final statusColor = o.isDelivered
                                  ? AppTheme.qcGreen
                                  : o.isCancelled
                                      ? const Color(0xFFE5484D)
                                      : _accent;
                              return GestureDetector(
                                onTap: () async {
                                  await Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => ParcelTrackingScreen(
                                        orderId: o.id,
                                        initialOrder: o,
                                      ),
                                    ),
                                  );
                                  if (mounted) _load();
                                },
                                child: Container(
                                  margin: const EdgeInsets.only(bottom: 12),
                                  padding: const EdgeInsets.all(14),
                                  decoration: BoxDecoration(
                                    color: Colors.white,
                                    borderRadius: BorderRadius.circular(20),
                                    border: Border.all(
                                      color: const Color(0xFFE2E8F0),
                                    ),
                                    boxShadow: [
                                      BoxShadow(
                                        color: AppTheme.ink
                                            .withValues(alpha: 0.04),
                                        blurRadius: 12,
                                        offset: const Offset(0, 4),
                                      ),
                                    ],
                                  ),
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        children: [
                                          Expanded(
                                            child: Text(
                                              '#${o.orderNumber}',
                                              style: const TextStyle(
                                                fontSize: 14,
                                                fontWeight: FontWeight.w800,
                                              ),
                                            ),
                                          ),
                                          Container(
                                            padding: const EdgeInsets.symmetric(
                                              horizontal: 9,
                                              vertical: 3.5,
                                            ),
                                            decoration: BoxDecoration(
                                              color: statusColor
                                                  .withValues(alpha: 0.11),
                                              borderRadius:
                                                  BorderRadius.circular(99),
                                            ),
                                            child: Text(
                                              o.status.replaceAll('_', ' '),
                                              style: TextStyle(
                                                fontSize: 10.5,
                                                fontWeight: FontWeight.w800,
                                                color: statusColor,
                                              ),
                                            ),
                                          ),
                                        ],
                                      ),
                                      const SizedBox(height: 6),
                                      Text(
                                        '${o.packageType} · ${o.declaredWeightKg.toStringAsFixed(1)} kg'
                                        '${o.isWeightVerified ? ' · Weight verified' : ''}',
                                        style: const TextStyle(
                                          fontSize: 12.5,
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        '${o.pickupAddress} → ${o.dropAddress}',
                                        maxLines: 2,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(
                                          fontSize: 11.5,
                                          color: AppTheme.muted,
                                        ),
                                      ),
                                      const SizedBox(height: 10),
                                      Row(
                                        mainAxisAlignment:
                                            MainAxisAlignment.spaceBetween,
                                        children: [
                                          const Text(
                                            'Track & Details ›',
                                            style: TextStyle(
                                              fontSize: 12,
                                              fontWeight: FontWeight.w700,
                                              color: _accent,
                                            ),
                                          ),
                                          Text(
                                            AppTheme.formatMoney(o.total),
                                            style: const TextStyle(
                                              fontSize: 14.5,
                                              fontWeight: FontWeight.w900,
                                              color: AppTheme.ink,
                                            ),
                                          ),
                                        ],
                                      ),
                                    ],
                                  ),
                                ),
                              );
                            },
                          ),
                  ),
          ),
        ],
      ),
    );
  }
}

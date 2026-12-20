import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/api_client.dart';
import '../../core/local_catalog.dart';
import '../../core/app_theme.dart';
import '../../models/catalog_models.dart';
import '../../providers/app_shell_provider.dart';
import '../../providers/cart_provider.dart';
import '../../widgets/glass_surface.dart';
import '../../widgets/hypercom_product_card.dart';
import '../quick/qc_screens.dart';
import '../../l10n/tr.dart';

class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key, this.serviceType = 'grocery'});

  final String serviceType;

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  final _ctrl = TextEditingController();
  Timer? _debounce;
  List<ProductItem> _results = [];
  List<String> _trending = [];
  bool _loading = false;

  @override
  void initState() {
    super.initState();
    _loadTrending();
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _ctrl.dispose();
    super.dispose();
  }

  Future<void> _loadTrending() async {
    try {
      final res = await ApiClient.get('/v1/search/trending');
      final raw = res['data'] as List? ?? const [];
      if (mounted) {
        setState(() {
          _trending = raw
              .map(
                (e) => e is Map
                    ? (e['query'] ?? e['term'] ?? '').toString()
                    : e.toString(),
              )
              .where((s) => s.isNotEmpty)
              .toList();
        });
      }
    } catch (_) {}
  }

  void _onChanged(String q) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 300), () => _search(q));
  }

  Future<void> _search(String q) async {
    if (q.trim().isEmpty) {
      setState(() => _results = []);
      return;
    }
    setState(() => _loading = true);
    final loc = context.read<AppShellProvider>().locationQuery;
    try {
      final res = await ApiClient.get(
        '/v1/search',
        query: {'q': q.trim(), 'service_type': widget.serviceType, ...loc},
      );
      // The search answers { data: { foods: [...], restaurants: [...], brands: [...], … } }.
      final raw = listFrom(res, const ['foods', 'products', 'items']);
      if (mounted) {
        setState(() {
          _results = raw
              .whereType<Map>()
              .map((e) => ProductItem.fromJson(Map<String, dynamic>.from(e)))
              .toList();
        });
      }
    } catch (_) {
      // Offline or the server is unreachable: search the copy of the catalogue saved on the phone.
      final local = await LocalCatalog.products(
        q,
        serviceType: widget.serviceType,
      );
      if (mounted && local.isNotEmpty) {
        setState(() => _results = local.map(ProductItem.fromJson).toList());
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    final shell = context.watch<AppShellProvider>();
    final cardDesign = shell.defaultCardDesign;
    final accent = AppTheme.defaultColorForSlug(widget.serviceType);

    return GlassScreenScaffold(
      title: tr('Search'),
      accent: accent,
      titleWidget: Container(
        height: 40,
        padding: const EdgeInsets.symmetric(horizontal: 12),
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.92),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: accent.withValues(alpha: 0.25), width: 1.4),
        ),
        child: TextField(
          controller: _ctrl,
          autofocus: true,
          onChanged: _onChanged,
          style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700),
          decoration: InputDecoration(
            hintText: tr('Search products, dishes, stores…'),
            border: InputBorder.none,
            isDense: true,
            contentPadding: EdgeInsets.symmetric(vertical: 9),
          ),
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _ctrl.text.trim().isEmpty
          ? Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (_trending.isNotEmpty) ...[
                    Text(
                      tr('Trending Searches'),
                      style: TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    const SizedBox(height: 10),
                  ],
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      for (final t in _trending)
                        GlassCard(
                          accent: accent,
                          radius: 99,
                          padding: const EdgeInsets.symmetric(
                            horizontal: 14,
                            vertical: 8,
                          ),
                          onTap: () {
                            _ctrl.text = t;
                            _search(t);
                          },
                          child: Text(
                            t,
                            style: const TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                        ),
                    ],
                  ),
                ],
              ),
            )
          : GridView.builder(
              padding: const EdgeInsets.all(12),
              gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: 2,
                mainAxisSpacing: 10,
                crossAxisSpacing: 10,
                childAspectRatio: HypercomProductCard.gridAspectRatio(
                  availableWidth: MediaQuery.sizeOf(context).width,
                  columns: 2,
                  horizontalPadding: 12,
                  spacing: 10,
                  designConfig: cardDesign,
                ),
              ),
              itemCount: _results.length,
              itemBuilder: (_, i) {
                final p = _results[i];
                return HypercomProductCard(
                  product: p,
                  designConfig: cardDesign,
                  quantity: cart.quantityOf(p.id),
                  onQuantityChanged: (q) =>
                      cart.setQuantity(p, q, serviceType: widget.serviceType),
                  onTap: () => showQcProductDetailSheet(
                    context,
                    _results,
                    i,
                    serviceSlug: widget.serviceType,
                  ),
                );
              },
            ),
    );
  }
}

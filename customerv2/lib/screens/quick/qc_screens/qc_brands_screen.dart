part of '../qc_screens.dart';

/// Brands catalog: Header shows "Brands", left sidebar shows all real brands from /api/brands/popular.
class QcBrandsScreen extends StatefulWidget {
  const QcBrandsScreen({
    super.key,
    this.initialBrandId,
    this.serviceSlug = 'grocery',
  });

  final int? initialBrandId;
  final String serviceSlug;

  @override
  State<QcBrandsScreen> createState() => _QcBrandsScreenState();
}

class _QcBrandsScreenState extends State<QcBrandsScreen> {
  List<CategoryItem> _brands = const [CategoryItem(id: null, name: 'All')];
  List<ProductItem> _products = [];
  HomeLayoutResponse? _brandLayout;
  Map<String, dynamic>? _biggestDiscountDesign;
  int? _selectedBrandId;
  String _search = '';
  bool _loading = true;
  Timer? _searchDebounce;

  @override
  void initState() {
    super.initState();
    _selectedBrandId = widget.initialBrandId;
    _load();
  }

  @override
  void dispose() {
    _searchDebounce?.cancel();
    super.dispose();
  }

  void _onSearchChanged(String v) {
    _search = v;
    _searchDebounce?.cancel();
    _searchDebounce = Timer(const Duration(milliseconds: 320), () {
      if (mounted) _load();
    });
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    final loc = context.read<AppShellProvider>().locationQuery;
    try {
      final results = await Future.wait([
        ApiClient.get(
          '/brands/popular',
          query: {'service_type': widget.serviceSlug},
        ).catchError((_) => const <String, dynamic>{}),
        ApiClient.get(
          '/v2/home-layout',
          query: {'service': widget.serviceSlug, ...loc},
        ).catchError((_) => const <String, dynamic>{}),
        ApiClient.get(
          '/home/filtered-products',
          query: {
            'service_type': widget.serviceSlug,
            ...loc,
            'limit': '50',
            if (_selectedBrandId != null) 'brand_id': '$_selectedBrandId',
            if (_search.trim().isNotEmpty) 'q': _search.trim(),
          },
        ).catchError((_) => const <String, dynamic>{}),
        if (_selectedBrandId != null && _search.trim().isEmpty)
          ApiClient.get(
            '/v2/home-layout',
            query: {
              'service': 'brand_screen',
              'brand_id': '$_selectedBrandId',
              ...loc,
            },
          ).catchError((_) => const <String, dynamic>{})
        else
          Future.value(const <String, dynamic>{}),
      ]);

      final layout = HomeLayoutResponse.fromJson(
        results[1],
        widget.serviceSlug,
      );
      final brandScreenRaw = results[3];
      final hasBrandLayout = brandScreenRaw['has_custom_layout'] == true;
      final brandLayout = hasBrandLayout
          ? HomeLayoutResponse.fromJson(brandScreenRaw, 'brand_screen')
          : null;
      final discDesign = _extractBiggestDiscountDesign(layout);
      var rawBrands = results[0]['data'] is List
          ? results[0]['data'] as List
          : const [];
      if (rawBrands.isEmpty) {
        for (final s in layout.sections) {
          if (s.type == 'brands_row') {
            rawBrands = s.items;
            break;
          }
        }
      }
      final brands = <CategoryItem>[
        const CategoryItem(id: null, name: 'All'),
        ...rawBrands.whereType<Map>().map(
          (e) => CategoryItem.fromJson(Map<String, dynamic>.from(e)),
        ),
      ];
      final rawProds = listFrom(results[2]);
      final prods = rawProds
          .whereType<Map>()
          .map((e) => ProductItem.fromJson(Map<String, dynamic>.from(e)))
          .toList();

      if (mounted) {
        setState(() {
          _brands = brands;
          if (discDesign != null) _biggestDiscountDesign = discDesign;
          _products = prods;
          _brandLayout = (brandLayout != null && brandLayout.sections.isNotEmpty)
              ? brandLayout
              : null;
        });
      }
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    final cardDesign =
        _biggestDiscountDesign ?? _biggestDiscountCardDesignFallback;
    final activeBrand = _brands.firstWhere(
      (b) => b.id == _selectedBrandId,
      orElse: () => _brands.first,
    );
    final gridW = MediaQuery.sizeOf(context).width - 80;
    final gridCols = HypercomProductCard.responsiveColumns(gridW);

    return GlassAmbientScaffold(
      accent: AppTheme.qcGreen,
      child: Column(
        children: [
          GlassCatalogTopBar(
            title: tr('Brands'),
            subtitle: _loading
                ? tr('Loading…')
                : '${activeBrand.name} · ${_products.length} products',
            logoUrl: activeBrand.image,
            accent: AppTheme.qcGreen,
            searchQuery: _search,
            onSearchChanged: _onSearchChanged,
            bagCount: cart.itemCount,
            onBagTap: () => Navigator.of(context).push(
              MaterialPageRoute(builder: (_) => const CartCheckoutScreen()),
            ),
          ),
          Expanded(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                GlassLeftSidebar(
                  items: _brands,
                  selectedId: _selectedBrandId,
                  accent: AppTheme.qcGreen,
                  onSelect: (id) {
                    setState(() => _selectedBrandId = id);
                    _load();
                  },
                ),
                Expanded(
                  child: _loading
                      ? const Center(child: CircularProgressIndicator())
                      : (_brandLayout != null && _search.trim().isEmpty)
                      ? SingleChildScrollView(
                          padding: const EdgeInsets.only(bottom: 96),
                          child: HomeLayoutRenderer(
                            layout: _brandLayout!,
                            onOpenCategory: (_) {},
                            onOpenBrand: (b) {
                              if (b.id != null) {
                                setState(() => _selectedBrandId = b.id);
                                _load();
                              }
                            },
                            onOpenStore: (_) {},
                            onOpenProduct: (p) => showQcProductDetailSheet(
                              context,
                              [p],
                              0,
                              serviceSlug: widget.serviceSlug,
                            ),
                            onSeeAllCatalog: () {},
                          ),
                        )
                      : _products.isEmpty
                      ? Center(
                          child: Text(
                            tr('No products found for this brand.'),
                            style: TextStyle(color: AppTheme.muted),
                          ),
                        )
                      : GridView.builder(
                          padding: const EdgeInsets.fromLTRB(10, 10, 10, 96),
                          gridDelegate:
                              SliverGridDelegateWithFixedCrossAxisCount(
                                crossAxisCount: gridCols,
                                mainAxisSpacing: 10,
                                crossAxisSpacing: 10,
                                childAspectRatio:
                                    HypercomProductCard.gridAspectRatio(
                                      availableWidth: gridW,
                                      columns: gridCols,
                                      horizontalPadding: 10,
                                      spacing: 10,
                                      designConfig: cardDesign,
                                    ),
                              ),
                          itemCount: _products.length,
                          itemBuilder: (_, i) {
                            final p = _products[i];
                            return HypercomProductCard(
                              product: p,
                              designConfig: cardDesign,
                              quantity: cart.quantityOf(p.id),
                              onQuantityChanged: (q) => cart.setQuantity(
                                p,
                                q,
                                serviceType: widget.serviceSlug,
                              ),
                              onTap: () => showQcProductDetailSheet(
                                context,
                                _products,
                                i,
                                serviceSlug: widget.serviceSlug,
                              ),
                            );
                          },
                        ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

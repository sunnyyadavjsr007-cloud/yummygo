part of '../qc_screens.dart';

/// Exact HyperCom Catalog Screen: Glass top bar with width-morphing searchbar,
/// Solid Opaque Filter/Sort Sheet, left Category Sidebar, 2-col QcProductCard grid & Floating Bag Bar.
class QcCatalogScreen extends StatefulWidget {
  QcCatalogScreen({
    super.key,
    this.initialCategoryId,
    this.title = 'Catalog',
    this.serviceSlug = 'grocery',
    this.initialProducts,
    this.designConfig,
  });

  final int? initialCategoryId;
  final String title;
  final String serviceSlug;
  final List<ProductItem>? initialProducts;
  final Map<String, dynamic>? designConfig;

  @override
  State<QcCatalogScreen> createState() => _QcCatalogScreenState();
}

class _QcCatalogScreenState extends State<QcCatalogScreen> {
  List<CategoryItem> _categories = const [CategoryItem(id: null, name: 'All')];
  List<ProductItem> _products = [];
  Map<String, dynamic>? _biggestDiscountDesign;
  int? _selectedCatId;

  /// The wide banner the admin set for the chosen category, if any.
  String? get _selectedBanner {
    for (final c in _categories) {
      if (c.id != null && c.id == _selectedCatId) return c.banner;
    }
    return null;
  }
  String _search = '';
  bool _onlyDiscount = false;
  double? _maxPrice;
  String _sortBy = 'relevance'; // relevance, price_asc, price_desc, discount
  bool _loading = true;
  Timer? _searchDebounce;

  @override
  void initState() {
    super.initState();
    _selectedCatId = widget.initialCategoryId;
    if (widget.initialProducts != null && widget.initialProducts!.isNotEmpty) {
      _products = List<ProductItem>.from(widget.initialProducts!);
    }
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
      final effectiveCatId = _selectedCatId ?? widget.initialCategoryId;
      final results = await Future.wait([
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
            if (effectiveCatId != null) 'category_id': '$effectiveCatId',
            if (_search.trim().isNotEmpty) 'q': _search.trim(),
          },
        ).catchError((_) => const <String, dynamic>{}),
      ]);

      final layout = HomeLayoutResponse.fromJson(
        results[0],
        widget.serviceSlug,
      );
      final discDesign = _extractBiggestDiscountDesign(layout);
      final cats = <CategoryItem>[
        CategoryItem(id: widget.initialCategoryId, name: 'All'),
      ];
      // HyperCom Category Catalog behavior: if a parent category was tapped and has
      // child subcategories, show its subcategories in the left sidebar rail!
      bool addedSubcats = false;
      if (widget.initialCategoryId != null) {
        for (final s in layout.sections) {
          if (s.type == 'category_grid' ||
              s.type == 'explore_aisles' ||
              s.type == 'category_group') {
            for (final raw in s.items) {
              if ((raw['id'] as num?)?.toInt() == widget.initialCategoryId) {
                final children = (raw['children'] as List? ?? const [])
                    .whereType<Map>()
                    .map(
                      (e) =>
                          CategoryItem.fromJson(Map<String, dynamic>.from(e)),
                    )
                    .toList();
                if (children.isNotEmpty) {
                  cats.addAll(children);
                  addedSubcats = true;
                }
                break;
              }
            }
            if (addedSubcats) break;
          }
        }
      }
      if (!addedSubcats) {
        for (final s in layout.sections) {
          if (s.type == 'category_grid' ||
              s.type == 'explore_aisles' ||
              s.type == 'category_group') {
            cats.addAll(s.items.map(CategoryItem.fromJson));
            break;
          }
        }
      }

      final rawProds = listFrom(results[1]);
      var prods = rawProds
          .whereType<Map>()
          .map((e) => ProductItem.fromJson(Map<String, dynamic>.from(e)))
          .toList();
      if (prods.isEmpty &&
          widget.initialProducts != null &&
          _selectedCatId == widget.initialCategoryId &&
          _search.trim().isEmpty) {
        prods = List<ProductItem>.from(widget.initialProducts!);
      }
      if (_onlyDiscount) {
        prods = prods.where((p) => p.discountPercent >= 20).toList();
      }
      if (_maxPrice != null) {
        prods = prods.where((p) => p.price <= _maxPrice!).toList();
      }
      if (_search.trim().isNotEmpty) {
        final q = _search.trim().toLowerCase();
        prods = prods.where((p) => p.name.toLowerCase().contains(q)).toList();
      }
      if (_sortBy == 'price_asc') {
        prods.sort((a, b) => a.price.compareTo(b.price));
      } else if (_sortBy == 'price_desc') {
        prods.sort((a, b) => b.price.compareTo(a.price));
      } else if (_sortBy == 'discount') {
        prods.sort((a, b) => b.discountPercent.compareTo(a.discountPercent));
      }

      if (mounted) {
        setState(() {
          if (cats.length > 1) _categories = cats;
          if (discDesign != null) _biggestDiscountDesign = discDesign;
          _products = prods;
        });
      }
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openFilterSheet() async {
    String tmpSort = _sortBy;
    bool tmpDisc = _onlyDiscount;
    double? tmpMax = _maxPrice;

    await showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.white, // Solid opaque per design rule
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (context, setModal) => SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      tr('Sort & Filter'),
                      style: TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    TextButton(
                      onPressed: () => setModal(() {
                        tmpSort = 'relevance';
                        tmpDisc = false;
                        tmpMax = null;
                      }),
                      child: Text(tr('Reset')),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                Text(
                  tr('Sort By'),
                  style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
                ),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final s in [
                      ('relevance', tr('Relevance')),
                      ('price_asc', tr('Price: Low to High')),
                      ('price_desc', tr('Price: High to Low')),
                      ('discount', tr('Biggest Discount')),
                    ])
                      ChoiceChip(
                        label: Text(s.$2),
                        selected: tmpSort == s.$1,
                        onSelected: (_) => setModal(() => tmpSort = s.$1),
                      ),
                  ],
                ),
                const SizedBox(height: 14),
                Text(
                  tr('Filters'),
                  style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
                ),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    FilterChip(
                      label: Text(tr('20%+ Off')),
                      selected: tmpDisc,
                      onSelected: (v) => setModal(() => tmpDisc = v),
                    ),
                    FilterChip(
                      label: Text(tr('Under {0}99', [AppCurrency.symbol])),
                      selected: tmpMax == 99,
                      onSelected: (v) => setModal(() => tmpMax = v ? 99 : null),
                    ),
                    FilterChip(
                      label: Text(tr('Under {0}199', [AppCurrency.symbol])),
                      selected: tmpMax == 199,
                      onSelected: (v) =>
                          setModal(() => tmpMax = v ? 199 : null),
                    ),
                  ],
                ),
                const SizedBox(height: 18),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton(
                    onPressed: () {
                      setState(() {
                        _sortBy = tmpSort;
                        _onlyDiscount = tmpDisc;
                        _maxPrice = tmpMax;
                      });
                      Navigator.of(ctx).pop();
                      _load();
                    },
                    style: FilledButton.styleFrom(
                      backgroundColor: AppTheme.qcGreen,
                      padding: const EdgeInsets.symmetric(vertical: 14),
                    ),
                    child: Text(
                      tr('Apply Filters'),
                      style: TextStyle(fontWeight: FontWeight.w900),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    final cardDesign =
        widget.designConfig ??
        _biggestDiscountDesign ??
        _biggestDiscountCardDesignFallback;
    final gridW = MediaQuery.sizeOf(context).width - 80;
    final gridCols = HypercomProductCard.responsiveColumns(gridW);

    return GlassAmbientScaffold(
      accent: AppTheme.qcGreen,
      child: Stack(
        children: [
          Column(
            children: [
              GlassCatalogTopBar(
                title: tr(widget.title),
                subtitle: _loading
                    ? tr('Loading…')
                    : '${_products.length} products',
                accent: AppTheme.qcGreen,
                searchQuery: _search,
                onSearchChanged: _onSearchChanged,
                bagCount: cart.itemCount,
                onBagTap: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const CartCheckoutScreen()),
                ),
              ),
              SizedBox(
                height: 46,
                child: ListView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 6,
                  ),
                  children: [
                    ActionChip(
                      avatar: const Icon(Icons.tune_rounded, size: 16),
                      label: Text(tr('Sort & Filter')),
                      onPressed: _openFilterSheet,
                    ),
                    const SizedBox(width: 8),
                    FilterChip(
                      label: Text(tr('20%+ Off')),
                      selected: _onlyDiscount,
                      onSelected: (v) {
                        setState(() => _onlyDiscount = v);
                        _load();
                      },
                    ),
                    const SizedBox(width: 8),
                    FilterChip(
                      label: Text(tr('Under {0}99', [AppCurrency.symbol])),
                      selected: _maxPrice == 99,
                      onSelected: (v) {
                        setState(() => _maxPrice = v ? 99 : null);
                        _load();
                      },
                    ),
                  ],
                ),
              ),
              if (_selectedBanner != null)
                Padding(
                  padding: const EdgeInsets.fromLTRB(10, 0, 10, 8),
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(14),
                    child: CachedNetworkImage(
                      key: const Key('categoryBanner'),
                      imageUrl: _selectedBanner!,
                      height: 96,
                      width: double.infinity,
                      fit: BoxFit.cover,
                      errorWidget: (_, _, _) => const SizedBox.shrink(),
                    ),
                  ),
                ),
              Expanded(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    GlassLeftSidebar(
                      items: _categories,
                      selectedId: _selectedCatId,
                      accent: AppTheme.qcGreen,
                      onSelect: (id) {
                        setState(() => _selectedCatId = id);
                        _load();
                      },
                    ),
                    Expanded(
                      child: _loading
                          ? const Center(child: CircularProgressIndicator())
                          : _products.isEmpty
                          ? Center(
                              child: Text(
                                tr('No products found.'),
                                style: TextStyle(color: AppTheme.muted),
                              ),
                            )
                          : GridView.builder(
                              padding: EdgeInsets.fromLTRB(
                                10,
                                10,
                                10,
                                cart.itemCount > 0 ? 100 : 28,
                              ),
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
          if (cart.itemCount > 0)
            Positioned(
              left: 14,
              right: 14,
              bottom: 16,
              child: SafeArea(
                top: false,
                child: _QcFloatingBagBar(
                  itemCount: cart.itemCount,
                  total: cart.payable,
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => const CartCheckoutScreen(),
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

part of '../qc_screens.dart';

/// Exact HyperCom Quick Commerce Home Screen — 100% driven by Admin Home Layout & Product Card Builder.
class QcHomeScreen extends StatefulWidget {
  const QcHomeScreen({super.key, this.serviceSlug = 'grocery'});

  final String serviceSlug;

  @override
  State<QcHomeScreen> createState() => _QcHomeScreenState();
}

class _QcHomeScreenState extends State<QcHomeScreen> {
  HomeLayoutResponse? _layout;
  List<CategoryItem> _tabs = const [];
  int? _selectedTabId;
  String? _tabKey; // category-wise home: the tab being shown
  bool _tabbed = false;
  int _lastLocVersion = -1;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final ver = context.watch<AppShellProvider>().locationVersion;
    if (ver != _lastLocVersion) {
      _lastLocVersion = ver;
      _load();
    }
  }

  Future<void> _load({String? tabKey, bool force = false}) async {
    setState(() => _loading = true);
    final loc = context.read<AppShellProvider>().locationQuery;
    try {
      // Saved copy first (instant), then whatever the server has that is newer.
      await for (final r in ApiClient.getSwr(
        '/v2/home-layout',
        query: {'service': widget.serviceSlug, ...loc, 'category': ?tabKey},
        minGap: force ? Duration.zero : const Duration(seconds: 20),
      )) {
        _applyHome(r.data);
        logFirstContent(
          r.fromCache
              ? 'quick home from saved copy'
              : 'quick home from network',
        );
        if (mounted) setState(() => _loading = false);
      }
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _applyHome(Map<String, dynamic> res) {
    final parsed = HomeLayoutResponse.fromJson(res, widget.serviceSlug);
    // Category-wise home: the builder's tabs become the header tabs and each opens its own home.
    if (parsed.tabs.isNotEmpty) {
      final idx = parsed.tabs.indexWhere((t) => t.id == parsed.activeTab);
      if (mounted) {
        setState(() {
          _layout = parsed;
          _tabbed = true;
          _tabKey = parsed.activeTab;
          _tabs = [
            for (var i = 0; i < parsed.tabs.length; i++)
              CategoryItem(
                id: i + 1,
                name: parsed.tabs[i].name,
                image: parsed.tabs[i].image,
              ),
          ];
          _selectedTabId = (idx < 0 ? 0 : idx) + 1;
        });
      }
      return;
    }
    _tabbed = false;
    final tabs = <CategoryItem>[const CategoryItem(id: null, name: 'All')];
    for (final sec in parsed.sections) {
      if (sec.type == 'category_grid' ||
          sec.type == 'explore_aisles' ||
          sec.type == 'category_group') {
        for (final item in sec.items) {
          tabs.add(CategoryItem.fromJson(item));
        }
        break;
      }
    }
    if (mounted) {
      setState(() {
        _layout = parsed;
        _tabs = tabs;
      });
    }
  }

  static const _categoryHeaderPalette = [
    Color(0xFF059669),
    Color(0xFF2563EB),
    Color(0xFFD97706),
    Color(0xFFE11D48),
    Color(0xFF7C3AED),
    Color(0xFF0D9488),
    Color(0xFFEA580C),
    Color(0xFF0284C7),
  ];

  Color _headerColorForActiveTab(AppShellProvider shell) {
    final base = shell.activeService.headerColor;
    final layoutColor = _layout?.headerBg;
    final activeKey = _tabKey ?? _layout?.activeTab;
    if (_tabbed && activeKey != null && activeKey != 'all') {
      if (layoutColor != null && layoutColor != base) return layoutColor;
      final tabIdNum = int.tryParse(activeKey);
      if (tabIdNum != null) {
        return _categoryHeaderPalette[tabIdNum % _categoryHeaderPalette.length];
      }
    }
    return layoutColor ?? base;
  }

  @override
  Widget build(BuildContext context) {
    final shell = context.watch<AppShellProvider>();
    final cart = context.watch<CartProvider>();
    final accent = _headerColorForActiveTab(shell);

    return Stack(
      children: [
        RefreshIndicator(
          onRefresh: () => _load(tabKey: _tabKey, force: true),
          child: CustomScrollView(
            slivers: [
              HypercomHomeHeader(
                services: shell.headerServices,
                activeServiceSlug: shell.activeServiceSlug,
                onSelectService: shell.selectService,
                headerColor: accent,
                etaLabel: _layout?.etaLabel ?? '10-15 mins',
                locationTitle: shell.selectedAddress?.label ?? tr('Welcome'),
                locationSubtitle:
                    shell.selectedAddress?.addressLine ??
                    tr('Tap to set delivery address'),
                searchHint: tr('Search groceries, essentials & more…'),
                bagCount: cart.itemCount,
                onLocationTap: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const AddressBookScreen()),
                ),
                onSearchTap: () => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) =>
                        SearchScreen(serviceType: widget.serviceSlug),
                  ),
                ),
                onBagTap: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const CartCheckoutScreen()),
                ),
                onProfileTap: () => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) => const AccountWalletScreen(),
                  ),
                ),
                headerImage: _layout?.headerImage,
                tabTextColor: _layout?.tabTextColor,
                tabActiveTextColor: _layout?.tabActiveTextColor,
                textColor: _layout?.headerTextColor ?? Colors.white,
                categoryTabs: _tabs,
                selectedCategoryId: _selectedTabId,
                onSelectCategory: (cat) {
                  if (_tabbed && _layout != null) {
                    final i = (cat.id ?? 1) - 1;
                    if (i >= 0 && i < _layout!.tabs.length) {
                      _load(tabKey: _layout!.tabs[i].id);
                    }
                    return;
                  }
                  setState(() => _selectedTabId = cat.id);
                  if (cat.id != null) {
                    Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) => QcCatalogScreen(
                          initialCategoryId: cat.id,
                          title: cat.name,
                          serviceSlug: widget.serviceSlug,
                        ),
                      ),
                    );
                  }
                },
              ).buildSliver(context),
              if (_loading)
                const SliverFillRemaining(
                  hasScrollBody: false,
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (_layout != null)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: EdgeInsets.only(
                      bottom:
                          (cart.itemCount > 0 ? 156 : 92) +
                          MediaQuery.paddingOf(context).bottom,
                    ),
                    child: HomeLayoutRenderer(
                      layout: _layout!,
                      onOpenCategory: (cat) => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => QcCatalogScreen(
                            initialCategoryId: cat.id,
                            title: cat.name,
                            serviceSlug: widget.serviceSlug,
                          ),
                        ),
                      ),
                      onOpenBrand: (b) => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => Scaffold(
                            backgroundColor: Colors.white,
                            body: QcBrandsScreen(
                              initialBrandId: b.id,
                              serviceSlug: widget.serviceSlug,
                            ),
                          ),
                        ),
                      ),
                      onOpenStore: (store) => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => RestaurantMenuScreen(store: store),
                        ),
                      ),
                      onOpenProduct: (p) => showQcProductDetailSheet(
                        context,
                        [p],
                        0,
                        serviceSlug: widget.serviceSlug,
                      ),
                      onSeeAllCatalog: () => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) =>
                              QcCatalogScreen(serviceSlug: widget.serviceSlug),
                        ),
                      ),
                      onSeeAllCategories: () => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => Scaffold(
                            backgroundColor: Colors.white,
                            body: QcCategoriesScreen(
                              serviceSlug: widget.serviceSlug,
                            ),
                          ),
                        ),
                      ),
                      onSeeAllBrands: () => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => Scaffold(
                            backgroundColor: Colors.white,
                            body: QcBrandsScreen(
                              serviceSlug: widget.serviceSlug,
                            ),
                          ),
                        ),
                      ),
                      onSeeAllSection: (sec) {
                        final prods = sec.items
                            .map(ProductItem.fromJson)
                            .toList();
                        final catId = int.tryParse(
                          '${sec.config['category_id'] ?? ''}',
                        );
                        Navigator.of(context).push(
                          MaterialPageRoute(
                            builder: (_) => QcCatalogScreen(
                              initialCategoryId: catId,
                              title: sec.title.isNotEmpty
                                  ? sec.title
                                  : tr('Products'),
                              serviceSlug: widget.serviceSlug,
                              initialProducts: prods,
                              designConfig: sec.productCardDesign,
                            ),
                          ),
                        );
                      },
                    ),
                  ),
                ),
            ],
          ),
        ),
        if (cart.itemCount > 0)
          Positioned(
            left: 14,
            right: 14,
            bottom:
                (MediaQuery.paddingOf(context).bottom > 0
                    ? MediaQuery.paddingOf(context).bottom
                    : 12) +
                68,
            child: _QcFloatingBagBar(
              itemCount: cart.itemCount,
              total: cart.payable,
              onTap: () => Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const CartCheckoutScreen()),
              ),
            ),
          ),
      ],
    );
  }
}

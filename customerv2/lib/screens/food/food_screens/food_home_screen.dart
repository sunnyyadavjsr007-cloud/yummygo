part of '../food_screens.dart';

/// Swiggy Toing-inspired Food Delivery Home mapped to Cuisines & live /api/v2/home-layout?service=food.
class FoodHomeScreen extends StatefulWidget {
  const FoodHomeScreen({super.key});

  @override
  State<FoodHomeScreen> createState() => _FoodHomeScreenState();
}

class _FoodHomeScreenState extends State<FoodHomeScreen> {
  HomeLayoutResponse? _layout;
  List<CategoryItem> _cuisines = const [CategoryItem(id: null, name: 'All')];
  Map<int, int> _cuisineMinPrices = {};
  List<Map<String, dynamic>> _restaurants = [];
  List<ProductItem> _dishes = [];
  int? _selectedCuisineId;
  int _lastLocVersion = -1;
  bool _vegOnly = false;
  bool _under99 = false;
  bool _fastDelivery = false;
  bool _loading = true;
  bool _loadingCuisine = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final ver = context.watch<AppShellProvider>().locationVersion;
    if (ver != _lastLocVersion) {
      _lastLocVersion = ver;
      _load();
    }
  }

  Future<void> _load({bool force = false}) async {
    setState(() => _loading = true);
    final loc = context.read<AppShellProvider>().locationQuery;
    try {
      // Saved copy first (instant), then whatever the server has that is newer.
      await for (final r in ApiClient.getSwr(
        '/v2/home-layout',
        query: {'service': 'food', ...loc},
        minGap: force ? Duration.zero : const Duration(seconds: 20),
      )) {
        await _applyFood(r.data, loc);
        if (mounted) setState(() => _loading = false);
      }
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _applyFood(
    Map<String, dynamic> layoutJson,
    Map<String, String> loc,
  ) async {
    {
      final parsed = HomeLayoutResponse.fromJson(layoutJson, 'food');

      // Extract cuisine-based categories directly from the food home layout
      final cuisines = <CategoryItem>[
        const CategoryItem(id: null, name: 'All'),
      ];
      final minPrices = <int, int>{};
      final dishes = <ProductItem>[];
      final rests = <Map<String, dynamic>>[];

      for (final sec in parsed.sections) {
        if ((sec.type == 'cuisine_grid' ||
                sec.type == 'category_grid' ||
                sec.type == 'explore_aisles') &&
            cuisines.length == 1) {
          for (final item in sec.items) {
            final cat = CategoryItem.fromJson(item);
            cuisines.add(cat);
            final mp = int.tryParse('${item['min_price'] ?? ''}');
            if (cat.id != null && mp != null && mp > 0) {
              minPrices[cat.id!] = mp;
            }
          }
        } else if (sec.type == 'restaurant_grid' ||
            sec.type == 'restaurant_rail') {
          for (final r in sec.items) {
            rests.add(r);
            final topDishes = r['top_dishes'] as List? ?? const [];
            for (final d in topDishes) {
              if (d is Map) {
                dishes.add(ProductItem.fromJson(Map<String, dynamic>.from(d)));
              }
            }
          }
        } else if (sec.type == 'product_rail' || sec.type == 'product_grid') {
          for (final d in sec.items) {
            dishes.add(ProductItem.fromJson(d));
          }
        }
      }

      // Fallback to /api/restaurants if layout had no restaurant items (only then is it fetched)
      // Only without a location: with one, an empty layout means nothing is deliverable there (geofenced).
      if (rests.isEmpty && loc.isEmpty) {
        final fallback = await ApiClient.get(
          '/restaurants/search',
          query: {'service_type': 'food', ...loc},
        ).catchError((_) => const <String, dynamic>{});
        final rawRests = fallback['data'] is List
            ? fallback['data'] as List
            : (fallback['restaurants'] as List? ?? const []);
        for (final r in rawRests) {
          if (r is Map) rests.add(Map<String, dynamic>.from(r));
        }
      }

      if (mounted) {
        setState(() {
          _layout = parsed;
          _cuisines = cuisines;
          _cuisineMinPrices = minPrices;
          _restaurants = rests;
          _dishes = dishes;
        });
      }
    }
  }

  Future<void> _selectCuisine(CategoryItem c) async {
    setState(() {
      _selectedCuisineId = c.id;
      _loadingCuisine = true;
    });

    if (c.id == null) {
      await _load();
      if (mounted) setState(() => _loadingCuisine = false);
      return;
    }

    final loc = context.read<AppShellProvider>().locationQuery;
    try {
      final results = await Future.wait([
        ApiClient.get(
          '/home/filtered-products',
          query: {
            'service_type': 'food',
            'category_id': '${c.id}',
            'q': c.name,
            ...loc,
          },
        ).catchError((_) => const <String, dynamic>{}),
        // Stores stay as the geofenced list from the home layout; the cuisine chip filters them client-side.
        Future.value(const <String, dynamic>{}),
      ]);

      final rawProds = listFrom(results[0]);
      final fetchedDishes = rawProds
          .whereType<Map>()
          .map((e) => ProductItem.fromJson(Map<String, dynamic>.from(e)))
          .toList();

      if (mounted) {
        setState(() {
          if (fetchedDishes.isNotEmpty) _dishes = fetchedDishes;
        });
      }
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loadingCuisine = false);
    }
  }

  String? get _selectedCuisineName => _selectedCuisineId == null
      ? null
      : _cuisines
            .where((c) => c.id == _selectedCuisineId)
            .map((c) => c.name)
            .firstOrNull;

  List<ProductItem> get _filteredDishes {
    return _dishes.where((d) {
      if (_vegOnly && !d.isVeg) return false;
      if (_under99 && d.price > 99) return false;
      return true;
    }).toList();
  }

  List<Map<String, dynamic>> get _filteredRestaurants {
    final selectedName = _selectedCuisineId == null
        ? null
        : _cuisines
              .where((c) => c.id == _selectedCuisineId)
              .map((c) => c.name.toLowerCase())
              .firstOrNull;
    return _restaurants.where((r) {
      if (selectedName != null && selectedName != 'all') {
        final cuisinesStr = '${r['cuisines'] ?? r['cuisine_type'] ?? ''}'
            .toLowerCase();
        if (cuisinesStr.isNotEmpty && !cuisinesStr.contains(selectedName)) {
          return false;
        }
      }
      return true;
    }).toList();
  }

  @override
  Widget build(BuildContext context) {
    final shell = context.watch<AppShellProvider>();
    final cart = context.watch<CartProvider>();
    final accent = _layout?.headerBg ?? AppTheme.foodCoral;
    final dishes = _filteredDishes;
    final rests = _filteredRestaurants;

    final cuisineStrip = <Widget>[
      // 1. Compact Exact Toing Cuisine/Category Strip (ceramic plate rim + overlapping magenta pill)
      if (_cuisines.length > 1) ...[
        const SizedBox(height: 12),
        SizedBox(
          height: 102,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            itemCount: _cuisines.length,
            separatorBuilder: (_, _) => const SizedBox(width: 10),
            itemBuilder: (_, i) {
              final c = _cuisines[i];
              final selected = c.id == _selectedCuisineId;
              final isAll = c.id == null;
              const toingMagenta = Color(0xFFE0008C);
              final minPrice = c.id != null ? _cuisineMinPrices[c.id!] : null;

              return GestureDetector(
                onTap: () => _selectCuisine(c),
                child: SizedBox(
                  width: 76,
                  height: 100,
                  child: Stack(
                    clipBehavior: Clip.none,
                    alignment: Alignment.topCenter,
                    children: [
                      // Top compact rounded backdrop card
                      Positioned(
                        top: 0,
                        left: 1,
                        right: 1,
                        height: 60,
                        child: AnimatedContainer(
                          duration: const Duration(milliseconds: 180),
                          padding: const EdgeInsets.fromLTRB(4, 6, 4, 0),
                          decoration: BoxDecoration(
                            gradient: selected
                                ? const LinearGradient(
                                    begin: Alignment.topCenter,
                                    end: Alignment.bottomCenter,
                                    colors: [
                                      Color(0xFFFFD6F2),
                                      Color(0xFFFFF4FC),
                                    ],
                                  )
                                : null,
                            color: selected ? null : Colors.white,
                            borderRadius: BorderRadius.circular(14),
                            border: selected
                                ? null
                                : Border.all(
                                    color: const Color(0xFFE5E7EB),
                                    width: 1.1,
                                  ),
                          ),
                          alignment: Alignment.topCenter,
                          child: Text(
                            c.name,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontSize: 11,
                              fontWeight: selected
                                  ? FontWeight.w800
                                  : FontWeight.w600,
                              color: selected
                                  ? toingMagenta
                                  : const Color(0xFF475569),
                            ),
                          ),
                        ),
                      ),

                      // Overlapping dish artwork (transparent PNG cutout, no circle clip/border)
                      Positioned(
                        top: 24,
                        child: SizedBox(
                          width: 74,
                          height: 66,
                          child: isAll
                              ? Image.asset(
                                  'assets/images/food_all_category.png',
                                  width: 74,
                                  height: 66,
                                  fit: BoxFit.contain,
                                )
                              : c.image != null
                                  ? CachedNetworkImage(
                                      imageUrl: c.image!,
                                      width: 74,
                                      height: 66,
                                      fit: BoxFit.contain,
                                      errorWidget: (_, _, _) =>
                                          _cuisineFallbackIcon(accent),
                                    )
                                  : _cuisineFallbackIcon(accent),
                        ),
                      ),

                      // Compact bottom overlapping magenta pill
                      if (!isAll)
                        Positioned(
                          bottom: 1,
                          child: Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 7,
                              vertical: 2,
                            ),
                            decoration: BoxDecoration(
                              color: toingMagenta,
                              borderRadius: BorderRadius.circular(99),
                            ),
                            child: Text(
                              minPrice != null
                                  ? tr('FROM {0}{1}', [AppCurrency.symbol, minPrice])
                                  : tr('EXPLORE'),
                              style: const TextStyle(
                                color: Colors.white,
                                fontSize: 8.2,
                                fontWeight: FontWeight.w900,
                                letterSpacing: 0.2,
                              ),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
              );
            },
          ),
        ),
        if (_loadingCuisine)
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 6, 14, 0),
            child: LinearProgressIndicator(
              minHeight: 2.5,
              color: accent,
              backgroundColor: accent.withValues(alpha: 0.14),
            ),
          ),
      ],
    ];
    final filterBar = Padding(
      padding: const EdgeInsets.fromLTRB(14, 6, 14, 10),
      child: SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        child: Row(
          children: [
            _ToingFilterPill(
              label: tr('Veg Only'),
              selected: _vegOnly,
              activeColor: const Color(0xFF16A34A),
              onTap: () => setState(() => _vegOnly = !_vegOnly),
            ),
            const SizedBox(width: 8),
            _ToingFilterPill(
              label: tr('{0}99 & under', [AppCurrency.symbol]),
              selected: _under99,
              activeColor: const Color(0xFFD81B60),
              onTap: () => setState(() => _under99 = !_under99),
            ),
            const SizedBox(width: 8),
            _ToingFilterPill(
              label: tr('Under 30 mins'),
              selected: _fastDelivery,
              activeColor: accent,
              onTap: () => setState(() => _fastDelivery = !_fastDelivery),
            ),
          ],
        ),
      ),
    );
    final dishRail = <Widget>[
      // 4. Toing "Meals & Popular Dishes" Horizontal Rail
      if (dishes.isNotEmpty) ...[
        Padding(
          padding: const EdgeInsets.fromLTRB(14, 4, 14, 10),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                _selectedCuisineName != null
                    ? tr('Popular in {0}', [_selectedCuisineName])
                    : (_under99
                          ? tr('Meals under {0}99', [AppCurrency.symbol])
                          : tr('Popular Dishes Near You')),
                style: const TextStyle(
                  fontSize: 17,
                  fontWeight: FontWeight.w900,
                  color: AppTheme.ink,
                  letterSpacing: -0.3,
                ),
              ),
              GestureDetector(
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) => const SearchScreen(serviceType: 'food'),
                  ),
                ),
                child: Text(
                  tr('See All ›'),
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w800,
                    color: accent,
                  ),
                ),
              ),
            ],
          ),
        ),
        SizedBox(
          height: 220,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            itemCount: dishes.length,
            separatorBuilder: (_, _) => const SizedBox(width: 12),
            itemBuilder: (_, i) => _ToingDishCard(
              dish: dishes[i],
              quantity: cart.quantityOf(dishes[i].id),
              onTap: () => showToingDishSheet(context, dishes[i]),
              onChangeQty: (q) =>
                  cart.setQuantity(dishes[i], q, serviceType: 'food'),
            ),
          ),
        ),
      ],
    ];
    final restBlock = <Widget>[
      // 5. Toing "Explore All Restaurants" with Inline Dish Carousels
      Padding(
        padding: const EdgeInsets.fromLTRB(14, 14, 14, 8),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              _selectedCuisineName != null
                  ? tr('{0} Restaurants', [_selectedCuisineName])
                  : tr('Explore all restaurants'),
              style: const TextStyle(
                fontSize: 17,
                fontWeight: FontWeight.w900,
                color: AppTheme.ink,
                letterSpacing: -0.3,
              ),
            ),
            Text(
              tr('{0} restaurant{1} ready to deliver', [rests.length, rests.length == 1 ? '' : 's']),
              style: const TextStyle(
                fontSize: 12,
                color: AppTheme.muted,
                fontWeight: FontWeight.w600,
              ),
            ),
          ],
        ),
      ),
      if (rests.isEmpty)
        Padding(
          padding: const EdgeInsets.all(24),
          child: Center(
            child: Text(
              tr('No restaurants available for this cuisine yet.'),
              style: const TextStyle(color: AppTheme.muted),
            ),
          ),
        )
      else
        for (final r in rests)
          _ToingRestaurantCard(
            data: r,
            accent: accent,
            onOpenRestaurant: () => Navigator.of(context).push(
              MaterialPageRoute(
                builder: (_) =>
                    RestaurantMenuScreen(store: StoreModel.fromJson(r)),
              ),
            ),
            onOpenDish: (d) => showToingDishSheet(context, d),
          ),
    ];
    Widget layoutPart(List<HomeLayoutSection> secs, {bool isFirst = false}) =>
        HomeLayoutRenderer(
          layout: HomeLayoutResponse(
            service: _layout!.service,
            headerBg: _layout!.headerBg,
            headerTextColor: _layout!.headerTextColor,
            etaLabel: _layout!.etaLabel,
            defaultCardDesign: _layout!.defaultCardDesign,
            sections: secs,
          ),
          stripFirstHeroTopMargin: isFirst,
          onOpenCategory: (_) {},
          onOpenBrand: (_) {},
          onOpenStore: (store) => Navigator.of(context).push(
            MaterialPageRoute(
              builder: (_) => RestaurantMenuScreen(store: store),
            ),
          ),
          onOpenProduct: (p) => showToingDishSheet(context, p),
          onSeeAllCatalog: () => Navigator.of(context).push(
            MaterialPageRoute(
              builder: (_) => const SearchScreen(serviceType: 'food'),
            ),
          ),
        );
    final adminOrdered = _layout != null && _layout!.sections.isNotEmpty;
    final ordered = <Widget>[];
    if (adminOrdered) {
      // Render every admin section in the order saved in the Home Layout Builder; the app's own
      // interactive blocks (cuisine filter strip, restaurant list) take the place of their sections.
      var stripDone = false, restDone = false;
      for (final sec in _layout!.sections) {
        if (sec.type == 'cuisine_grid' || sec.type == 'category_grid') {
          if (!stripDone && _cuisines.length > 1) {
            stripDone = true;
            if (sec.title.trim().isNotEmpty) {
              ordered.add(
                Padding(
                  padding: const EdgeInsets.fromLTRB(14, 14, 14, 0),
                  child: Text(
                    sec.title,
                    style: const TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.w900,
                      color: AppTheme.ink,
                      letterSpacing: -0.3,
                    ),
                  ),
                ),
              );
            }
            ordered.addAll(cuisineStrip);
            continue;
          }
        }
        if (sec.type == 'restaurant_grid' && !restDone) {
          restDone = true;
          ordered.add(filterBar);
          ordered.addAll(restBlock);
          continue;
        }
        if (sec.items.isNotEmpty) {
          ordered.add(layoutPart([sec], isFirst: ordered.isEmpty));
        }
      }
      if (!restDone) {
        ordered.add(filterBar);
        ordered.addAll(restBlock);
      }
    }

    return Stack(
      children: [
        RefreshIndicator(
          onRefresh: () => _load(force: true),
          child: CustomScrollView(
            slivers: [
              HypercomHomeHeader(
                services: shell.headerServices,
                activeServiceSlug: shell.activeServiceSlug,
                onSelectService: shell.selectService,
                headerColor: accent,
                etaLabel: _layout?.etaLabel ?? '20-25 mins',
                locationTitle: shell.selectedAddress?.label ?? tr('Welcome'),
                locationSubtitle:
                    shell.selectedAddress?.addressLine ??
                    tr('Tap to set delivery address'),
                searchHint: tr('Search for \'Biryani\', \'Pizza\', \'Momos\'…'),
                bagCount: cart.itemCount,
                onLocationTap: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const AddressBookScreen()),
                ),
                onSearchTap: () => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) => const SearchScreen(serviceType: 'food'),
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
                categoryTabs: const [],
                selectedCategoryId: null,
                onSelectCategory: (_) {},
              ).buildSliver(context),

              if (_loading)
                const SliverFillRemaining(
                  hasScrollBody: false,
                  child: Center(child: CircularProgressIndicator()),
                )
              else
                SliverToBoxAdapter(
                  child: Padding(
                    padding: EdgeInsets.only(
                      bottom:
                          (cart.itemCount > 0 ? 156 : 96) +
                          MediaQuery.paddingOf(context).bottom,
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (adminOrdered)
                          ...ordered
                        else ...[
                          ...cuisineStrip,
                          if (_layout != null)
                            layoutPart(
                              _layout!.sections
                                  .where(
                                    (s) =>
                                        s.type == 'bento_collage' ||
                                        s.type == 'hero_carousel' ||
                                        s.type == 'offers_banner',
                                  )
                                  .toList(),
                            ),
                          filterBar,
                          ...dishRail,
                          ...restBlock,
                        ],
                      ],
                    ),
                  ),
                ),
            ],
          ),
        ),

        // Toing Floating Checkout Bar above bottom nav
        if (cart.itemCount > 0)
          Positioned(
            left: 14,
            right: 14,
            bottom:
                (MediaQuery.paddingOf(context).bottom > 0
                    ? MediaQuery.paddingOf(context).bottom
                    : 12) +
                68,
            child: _ToingFloatingCartBar(
              itemCount: cart.itemCount,
              total: cart.payable,
              onCheckout: () => Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const CartCheckoutScreen()),
              ),
            ),
          ),
      ],
    );
  }

  Widget _cuisineFallbackIcon(Color accent) => Container(
    width: 54,
    height: 54,
    color: accent.withValues(alpha: 0.12),
    child: Icon(Icons.restaurant_menu_rounded, color: accent, size: 26),
  );
}

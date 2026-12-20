part of '../service_booking_screens.dart';

/// Service Booking home: live categories from GET /api/v2/services/categories plus the
/// admin-built sections from GET /api/v2/home-layout?service=services.
class ServicesHomeScreen extends StatefulWidget {
  const ServicesHomeScreen({super.key});

  @override
  State<ServicesHomeScreen> createState() => _ServicesHomeScreenState();
}

class _ServicesHomeScreenState extends State<ServicesHomeScreen> {
  HomeLayoutResponse? _layout;
  List<Map<String, dynamic>> _categories = [];
  bool _loading = true;
  String? _error;
  bool _notServed = false; // the selected address is outside every area we work in

  @override
  void initState() {
    super.initState();
    _load();
  }

  /// Shows what was saved last time at once, then updates from the server (same approach as the other tabs).
  /// Pull-to-refresh (`force`) always asks the server.
  Future<void> _load({bool force = false}) async {
    final loc = context.read<AppShellProvider>().locationQuery;
    final gap = force ? Duration.zero : const Duration(seconds: 60);
    setState(() {
      _loading = _layout == null;
      _error = null;
    });
    Future<void> layout() async {
      await for (final r in ApiClient.getSwr(
        '/v2/home-layout',
        query: {'service': 'services', ...loc},
        minGap: gap,
      )) {
        if (!mounted) return;
        setState(() {
          _layout = HomeLayoutResponse.fromJson(r.data, 'services');
          _loading = false;
        });
      }
    }

    Future<void> categories() async {
      await for (final r in ApiClient.getSwr(
        '/v2/services/categories',
        minGap: gap,
      )) {
        if (!mounted) return;
        setState(() {
          _categories = (r.data['data'] as List? ?? const [])
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList();
        });
      }
    }

    Future<void> serviceability() async {
      if (!loc.containsKey('lat')) {
        if (mounted) setState(() => _notServed = false);
        return;
      }
      try {
        final r = await ApiClient.get('/v1/service/serviceability', query: loc);
        final d = r['data'];
        if (mounted && d is Map) setState(() => _notServed = d['serviceable'] == false);
      } catch (_) {} // never block the screen on this check
    }

    try {
      await Future.wait([layout(), categories(), serviceability()]);
    } on ApiException catch (e) {
      if (mounted && _layout == null) setState(() => _error = e.message);
    } catch (_) {
      if (mounted && _layout == null) {
        setState(() => _error = tr('Could not load services. Pull to retry.'));
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _openCatalog({int? categoryId, String? title}) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) =>
            ServiceCatalogScreen(categoryId: categoryId, title: title),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final shell = context.watch<AppShellProvider>();
    final accent = resolveServiceAccent(context, override: _layout?.headerBg);
    final softAccentBg = Color.alphaBlend(
      accent.withValues(alpha: 0.10),
      Colors.white,
    );

    return ColoredBox(
      color: Colors.white,
      child: RefreshIndicator(
        color: accent,
        onRefresh: () => _load(force: true),
        child: CustomScrollView(
          slivers: [
            SliverToBoxAdapter(
              child: HypercomHomeHeader(
                services: shell.headerServices,
                activeServiceSlug: shell.activeServiceSlug,
                onSelectService: shell.selectService,
                headerColor: _layout?.headerBg ?? accent,
                etaLabel: _layout?.etaLabel ?? tr('Verified Pros'),
                locationTitle:
                    shell.selectedAddress?.label ?? tr('Service Address'),
                locationSubtitle:
                    shell.selectedAddress?.addressLine ??
                    tr('Tap to choose address for home services'),
                searchHint: tr('Search for \'AC service\', \'Salon\', \'Cleaning\'…'),
                bagCount: 0,
                onLocationTap: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const AddressBookScreen()),
                ),
                onSearchTap: () => _openCatalog(),
                onBagTap: () => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) => const ServiceBookingsScreen(),
                  ),
                ),
                onProfileTap: () => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) => const AccountWalletScreen(),
                  ),
                ),
                categoryTabs: const [],
                selectedCategoryId: null,
                onSelectCategory: (_) {},
              ),
            ),
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(14, 14, 14, 112),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    // Frosted white glass trust strip
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 11,
                      ),
                      decoration: _glassCard(radius: 18),
                      child: Row(
                        children: [
                          Expanded(
                            child: _TrustPill(
                              icon: Icons.verified_user_rounded,
                              label: tr('Verified Pros'),
                              accent: accent,
                            ),
                          ),
                          Container(
                            width: 1,
                            height: 24,
                            color: const Color(0xFFE2E8F0),
                          ),
                          Expanded(
                            child: _TrustPill(
                              icon: Icons.shield_outlined,
                              label: tr('Service Warranty'),
                              accent: accent,
                            ),
                          ),
                          Container(
                            width: 1,
                            height: 24,
                            color: const Color(0xFFE2E8F0),
                          ),
                          Expanded(
                            child: _TrustPill(
                              icon: Icons.sell_outlined,
                              label: tr('Fixed Pricing'),
                              accent: accent,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 18),
                    if (_notServed)
                      Container(
                        width: double.infinity,
                        margin: const EdgeInsets.only(bottom: 14),
                        padding: const EdgeInsets.all(14),
                        decoration: BoxDecoration(
                          color: const Color(0xFFFEF2F2),
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: const Color(0xFFFECACA)),
                        ),
                        child: Row(
                          children: [
                            const Icon(
                              Icons.location_off_rounded,
                              color: Color(0xFFDC2626),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Text(
                                tr('We do not provide home services at this address yet. Pick another address to see what is available.'),
                                style: TextStyle(
                                  fontSize: 13,
                                  color: Color(0xFF7F1D1D),
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    if (_layout != null && !_layout!.serviceable)
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(22),
                        decoration: _glassCard(radius: 20),
                        child: Column(
                          children: [
                            Container(
                              width: 48,
                              height: 48,
                              decoration: BoxDecoration(
                                color: softAccentBg,
                                shape: BoxShape.circle,
                              ),
                              child: Icon(
                                Icons.location_off_rounded,
                                color: accent,
                              ),
                            ),
                            const SizedBox(height: 10),
                            Text(
                              tr('We don\'t offer home services at this location yet.\nTry a different address.'),
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                color: AppTheme.muted,
                                fontWeight: FontWeight.w600,
                                height: 1.4,
                              ),
                            ),
                          ],
                        ),
                      )
                    else ...[
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              tr('What are you looking for?'),
                              style: TextStyle(
                                fontSize: 16.5,
                                fontWeight: FontWeight.w900,
                                color: AppTheme.ink,
                                letterSpacing: -0.3,
                              ),
                            ),
                          ),
                          GestureDetector(
                            onTap: () => _openCatalog(),
                            child: Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 10,
                                vertical: 5,
                              ),
                              decoration: BoxDecoration(
                                color: softAccentBg,
                                borderRadius: BorderRadius.circular(99),
                              ),
                              child: Text(
                                tr('See all'),
                                style: TextStyle(
                                  fontSize: 11.5,
                                  fontWeight: FontWeight.w800,
                                  color: accent,
                                ),
                              ),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 12),
                      if (_loading && _categories.isEmpty)
                        Padding(
                          padding: const EdgeInsets.all(28),
                          child: Center(
                            child: CircularProgressIndicator(color: accent),
                          ),
                        )
                      else if (_error != null && _categories.isEmpty)
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(18),
                          decoration: _glassCard(radius: 18),
                          child: Column(
                            children: [
                              Text(
                                _error!,
                                textAlign: TextAlign.center,
                                style: const TextStyle(color: AppTheme.muted),
                              ),
                              const SizedBox(height: 8),
                              FilledButton(
                                onPressed: _load,
                                style: FilledButton.styleFrom(
                                  backgroundColor: accent,
                                ),
                                child: Text(tr('Retry')),
                              ),
                            ],
                          ),
                        )
                      else if (_categories.isEmpty)
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(18),
                          decoration: _glassCard(radius: 18),
                          child: Text(
                            tr('No service categories yet.'),
                            textAlign: TextAlign.center,
                            style: TextStyle(color: AppTheme.muted),
                          ),
                        )
                      else
                        GridView.builder(
                          padding: EdgeInsets.zero,
                          shrinkWrap: true,
                          physics: const NeverScrollableScrollPhysics(),
                          itemCount: _categories.length,
                          gridDelegate:
                              const SliverGridDelegateWithFixedCrossAxisCount(
                                crossAxisCount: 4,
                                mainAxisSpacing: 10,
                                crossAxisSpacing: 9,
                                childAspectRatio: 0.86,
                              ),
                          itemBuilder: (_, i) {
                            final c = _categories[i];
                            final bg = _hex(
                              c['card_color']?.toString(),
                              softAccentBg,
                            );
                            final img = c['image']?.toString() ?? '';
                            return GestureDetector(
                              onTap: () => _openCatalog(
                                categoryId: (c['id'] as num).toInt(),
                                title: '${c['name']}',
                              ),
                              child: Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 6,
                                  vertical: 9,
                                ),
                                decoration: _glassCard(radius: 18),
                                child: Column(
                                  mainAxisAlignment: MainAxisAlignment.center,
                                  children: [
                                    Container(
                                      width: 44,
                                      height: 44,
                                      clipBehavior: Clip.antiAlias,
                                      decoration: BoxDecoration(
                                        color: bg,
                                        borderRadius: BorderRadius.circular(14),
                                        border: Border.all(
                                          color: Colors.white,
                                          width: 1.5,
                                        ),
                                      ),
                                      child: img.isNotEmpty
                                          ? CachedNetworkImage(
                                              imageUrl: img,
                                              fit: BoxFit.cover,
                                              memCacheWidth: 300,
                                              errorWidget: (_, _, _) => Icon(
                                                _categoryIcon(
                                                  c['icon']?.toString(),
                                                  '${c['name']}',
                                                ),
                                                color: accent,
                                                size: 21,
                                              ),
                                            )
                                          : Icon(
                                              _categoryIcon(
                                                c['icon']?.toString(),
                                                '${c['name']}',
                                              ),
                                              color: accent,
                                              size: 21,
                                            ),
                                    ),
                                    const SizedBox(height: 6),
                                    Text(
                                      '${c['name']}',
                                      maxLines: 2,
                                      textAlign: TextAlign.center,
                                      overflow: TextOverflow.ellipsis,
                                      style: const TextStyle(
                                        fontSize: 10.5,
                                        fontWeight: FontWeight.w800,
                                        color: AppTheme.ink,
                                        height: 1.15,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            );
                          },
                        ),
                      const SizedBox(height: 18),
                      if (!_loading &&
                          _layout != null &&
                          _layout!.sections.any((s) => s.items.isNotEmpty))
                        HomeLayoutRenderer(
                          layout: _layout!,
                          onOpenCategory: (c) =>
                              _openCatalog(categoryId: c.id, title: c.name),
                          onOpenBrand: (_) {},
                          onOpenStore: (_) {},
                          onOpenProduct: (p) => Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => ServiceBookingScreen(
                                service: {
                                  'id': p.id,
                                  'name': p.name,
                                  'price': p.price,
                                  'mrp': p.mrp,
                                  if (p.image != null) 'image': p.image,
                                },
                              ),
                            ),
                          ),
                          onSeeAllCatalog: () => _openCatalog(),
                        ),
                    ],
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

part of '../qc_screens.dart';

/// Exact mirror of HyperCom's QcCategoriesView: delivery header, department tabs, and 4-column cream subcategory tiles.
class QcCategoriesScreen extends StatefulWidget {
  const QcCategoriesScreen({super.key, this.serviceSlug = 'grocery'});

  final String serviceSlug;

  @override
  State<QcCategoriesScreen> createState() => _QcCategoriesScreenState();
}

class _QcCategoriesScreenState extends State<QcCategoriesScreen> {
  List<Map<String, dynamic>> _parents = [];
  int _selectedIdx = 0;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await ApiClient.get(
        '/v2/home-layout',
        query: {'service': widget.serviceSlug},
      );
      final parsed = HomeLayoutResponse.fromJson(res, widget.serviceSlug);
      final found = <Map<String, dynamic>>[];
      for (final sec in parsed.sections) {
        if (sec.type == 'explore_aisles' ||
            sec.type == 'category_grid' ||
            sec.type == 'category_group') {
          found.addAll(sec.items);
          break;
        }
      }
      if (mounted) setState(() => _parents = found);
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final shell = context.watch<AppShellProvider>();
    final cart = context.watch<CartProvider>();
    final accent = shell.activeService.headerColor;
    final selected = _parents.isEmpty
        ? null
        : _parents[_selectedIdx.clamp(0, _parents.length - 1)];
    final children = (selected?['children'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final tiles = children.isNotEmpty
        ? children
        : (selected != null ? [selected] : const <Map<String, dynamic>>[]);

    return Column(
      children: [
        // Gradient Glass Delivery Header (mirroring QcCategoriesView)
        Container(
          decoration: BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [accent, Color.lerp(accent, Colors.white, 0.72)!],
            ),
          ),
          padding: EdgeInsets.only(
            top: MediaQuery.paddingOf(context).top + 10,
            bottom: _parents.isNotEmpty ? 0 : 14,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: GestureDetector(
                            onTap: () => Navigator.of(context).push(
                              MaterialPageRoute(
                                builder: (_) => const AddressBookScreen(),
                              ),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  tr('Shop by Category'),
                                  style: TextStyle(
                                    fontSize: 12,
                                    fontWeight: FontWeight.w700,
                                    color: Colors.white,
                                  ),
                                ),
                                Text(
                                  shell.selectedAddress?.label ??
                                      tr('Deliver to Home'),
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    fontSize: 17,
                                    fontWeight: FontWeight.w900,
                                    color: Colors.white,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                        IconButton(
                          onPressed: () => Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => const CartCheckoutScreen(),
                            ),
                          ),
                          icon: Badge(
                            isLabelVisible: cart.itemCount > 0,
                            label: Text('${cart.itemCount}'),
                            child: const Icon(
                              Icons.shopping_bag_outlined,
                              color: Colors.white,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    GestureDetector(
                      onTap: () => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) =>
                              SearchScreen(serviceType: widget.serviceSlug),
                        ),
                      ),
                      child: Container(
                        height: 44,
                        padding: const EdgeInsets.symmetric(horizontal: 14),
                        decoration: BoxDecoration(
                          color: Colors.white.withValues(alpha: 0.94),
                          borderRadius: BorderRadius.circular(14),
                        ),
                        child: Row(
                          children: [
                            Icon(Icons.search_rounded, color: accent, size: 20),
                            const SizedBox(width: 8),
                            Text(
                              tr('Search categories & products…'),
                              style: TextStyle(
                                fontSize: 13.5,
                                color: AppTheme.muted,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              if (_parents.isNotEmpty) ...[
                const SizedBox(height: 10),
                HypercomCategoryTabStrip(
                  tabs: [
                    for (var i = 0; i < _parents.length; i++)
                      CategoryItem(
                        id: i,
                        name: (_parents[i]['name'] ?? '').toString(),
                        image: ApiConfig.resolveMedia(_parents[i]['image']),
                      ),
                  ],
                  selectedCategoryId: _selectedIdx,
                  activeColor: accent,
                  onSelect: (tab) => setState(() => _selectedIdx = tab.id ?? 0),
                ),
              ],
            ],
          ),
        ),

        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _parents.isEmpty
              ? Center(
                  child: Text(
                    tr('No categories configured for this service yet.'),
                    style: TextStyle(color: AppTheme.muted),
                  ),
                )
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.only(top: 12, bottom: 108),
                    children: [
                      if (selected != null)
                        Padding(
                          padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                          child: Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Text(
                                (selected['name'] ?? '').toString(),
                                style: const TextStyle(
                                  fontSize: 17,
                                  fontWeight: FontWeight.w900,
                                  color: AppTheme.ink,
                                ),
                              ),
                              GestureDetector(
                                onTap: () => Navigator.of(context).push(
                                  MaterialPageRoute(
                                    builder: (_) => QcCatalogScreen(
                                      initialCategoryId: int.tryParse(
                                        '${selected['id']}',
                                      ),
                                      title: (selected['name'] ?? tr('Catalog'))
                                          .toString(),
                                      serviceSlug: widget.serviceSlug,
                                    ),
                                  ),
                                ),
                                child: Text(
                                  tr('View All ›'),
                                  style: TextStyle(
                                    fontSize: 12.5,
                                    fontWeight: FontWeight.w800,
                                    color: accent,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),

                      // 4-Column Cream Subcategory Tiles (Exact HyperCom QcCategoryGroup)
                      GridView.builder(
                        shrinkWrap: true,
                        physics: const NeverScrollableScrollPhysics(),
                        padding: const EdgeInsets.symmetric(horizontal: 14),
                        itemCount: tiles.length,
                        gridDelegate:
                            const SliverGridDelegateWithFixedCrossAxisCount(
                              crossAxisCount: 4,
                              mainAxisSpacing: 12,
                              crossAxisSpacing: 8,
                              childAspectRatio: 0.74,
                            ),
                        itemBuilder: (_, i) {
                          final t = tiles[i];
                          final img = ApiConfig.resolveMedia(t['image']);
                          final name = (t['name'] ?? '').toString();
                          final id = int.tryParse('${t['id']}');
                          return GestureDetector(
                            onTap: () => Navigator.of(context).push(
                              MaterialPageRoute(
                                builder: (_) => QcCatalogScreen(
                                  initialCategoryId: id,
                                  title: name,
                                  serviceSlug: widget.serviceSlug,
                                ),
                              ),
                            ),
                            child: Column(
                              children: [
                                Expanded(
                                  child: Container(
                                    width: double.infinity,
                                    padding: const EdgeInsets.all(8),
                                    decoration: BoxDecoration(
                                      color: const Color(
                                        0xFFFFF6E5,
                                      ).withValues(alpha: 0.92),
                                      borderRadius: BorderRadius.circular(14),
                                      border: Border.all(
                                        color: Colors.white,
                                        width: 1.2,
                                      ),
                                    ),
                                    child: img != null
                                        ? CachedNetworkImage(
                                            imageUrl: img,
                                            fit: BoxFit.contain,
                                            errorWidget: (_, _, _) => Icon(
                                              Icons.category_outlined,
                                              color: accent,
                                            ),
                                          )
                                        : Icon(
                                            Icons.category_outlined,
                                            color: accent,
                                          ),
                                  ),
                                ),
                                const SizedBox(height: 5),
                                Text(
                                  name,
                                  maxLines: 2,
                                  textAlign: TextAlign.center,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    fontSize: 10.5,
                                    fontWeight: FontWeight.w800,
                                    height: 1.15,
                                  ),
                                ),
                              ],
                            ),
                          );
                        },
                      ),
                    ],
                  ),
                ),
        ),
      ],
    );
  }
}

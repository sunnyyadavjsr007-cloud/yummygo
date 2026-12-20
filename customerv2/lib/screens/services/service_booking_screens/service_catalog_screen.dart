part of '../service_booking_screens.dart';

/// Browse bookable services (GET /api/v1/service/catalog), optionally within a category.
class ServiceCatalogScreen extends StatefulWidget {
  const ServiceCatalogScreen({super.key, this.categoryId, this.title});
  final int? categoryId;
  final String? title;

  @override
  State<ServiceCatalogScreen> createState() => _ServiceCatalogScreenState();
}

class _ServiceCatalogScreenState extends State<ServiceCatalogScreen> {
  final _search = TextEditingController();
  List<Map<String, dynamic>> _items = [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  void _applyItems(Map<String, dynamic> res) {
    _items = (res['data'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .map(
          (m) => {
            ...m,
            'price': m['starting_price'] ?? m['price'],
            'duration_mins': m['duration_minutes'] ?? m['duration_mins'],
          },
        )
        .toList();
  }

  /// Saved copy first, then the server's (like the other tabs). A typed search always asks the server.
  Future<void> _load({bool force = false}) async {
    final q = _search.text.trim();
    final query = {
      'per_page': '50',
      if (widget.categoryId != null) 'category_id': '${widget.categoryId}',
      if (q.isNotEmpty) 'q': q,
    };
    setState(() {
      _loading = _items.isEmpty;
      _error = null;
    });
    try {
      if (q.isNotEmpty) {
        final res = await ApiClient.get('/v1/service/catalog', query: query);
        if (mounted) setState(() => _applyItems(res));
      } else {
        await for (final r in ApiClient.getSwr(
          '/v1/service/catalog',
          query: query,
          minGap: force ? Duration.zero : const Duration(seconds: 60),
        )) {
          if (!mounted) return;
          setState(() {
            _applyItems(r.data);
            _loading = false;
          });
        }
      }
    } on ApiException catch (e) {
      if (mounted && _items.isEmpty) setState(() => _error = e.message);
    } catch (_) {
      if (mounted && _items.isEmpty) {
        setState(() => _error = tr('Could not load services.'));
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final accent = resolveServiceAccent(context);
    final softAccent = Color.alphaBlend(
      accent.withValues(alpha: 0.10),
      Colors.white,
    );

    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        elevation: 0,
        title: Text(
          widget.title ?? tr('All Services'),
          style: const TextStyle(
            fontWeight: FontWeight.w900,
            fontSize: 17,
            color: AppTheme.ink,
          ),
        ),
        actions: [
          IconButton(
            tooltip: tr('My Bookings'),
            icon: Icon(Icons.calendar_month_rounded, color: accent),
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(builder: (_) => const ServiceBookingsScreen()),
            ),
          ),
        ],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 6, 14, 10),
            child: Container(
              decoration: _glassCard(radius: 16),
              child: TextField(
                controller: _search,
                textInputAction: TextInputAction.search,
                onSubmitted: (_) => _load(),
                style: const TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.w600,
                  color: AppTheme.ink,
                ),
                decoration: InputDecoration(
                  hintText: tr('Search services…'),
                  hintStyle: const TextStyle(
                    color: AppTheme.muted,
                    fontWeight: FontWeight.w500,
                  ),
                  prefixIcon: Icon(Icons.search_rounded, color: accent),
                  suffixIcon: _search.text.isNotEmpty
                      ? IconButton(
                          icon: const Icon(
                            Icons.close_rounded,
                            size: 18,
                            color: AppTheme.muted,
                          ),
                          onPressed: () {
                            _search.clear();
                            _load();
                          },
                        )
                      : null,
                  border: InputBorder.none,
                  contentPadding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 13,
                  ),
                ),
                onChanged: (_) => setState(() {}),
              ),
            ),
          ),
          Expanded(
            child: _loading
                ? Center(child: CircularProgressIndicator(color: accent))
                : _error != null
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Container(
                        padding: const EdgeInsets.all(20),
                        decoration: _glassCard(radius: 20),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              _error!,
                              textAlign: TextAlign.center,
                              style: const TextStyle(color: AppTheme.muted),
                            ),
                            const SizedBox(height: 10),
                            FilledButton(
                              onPressed: _load,
                              style: FilledButton.styleFrom(
                                backgroundColor: accent,
                              ),
                              child: Text(tr('Retry')),
                            ),
                          ],
                        ),
                      ),
                    ),
                  )
                : _items.isEmpty
                ? Center(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Container(
                          width: 56,
                          height: 56,
                          decoration: BoxDecoration(
                            color: softAccent,
                            shape: BoxShape.circle,
                          ),
                          child: Icon(
                            Icons.home_repair_service_rounded,
                            color: accent,
                          ),
                        ),
                        const SizedBox(height: 10),
                        Text(
                          tr('No services found.'),
                          style: TextStyle(
                            fontWeight: FontWeight.w700,
                            color: AppTheme.muted,
                          ),
                        ),
                      ],
                    ),
                  )
                : RefreshIndicator(
                    color: accent,
                    onRefresh: () => _load(force: true),
                    child: ListView.separated(
                      padding: const EdgeInsets.fromLTRB(14, 4, 14, 24),
                      itemCount: _items.length,
                      separatorBuilder: (_, _) => const SizedBox(height: 12),
                      itemBuilder: (_, i) {
                        final s = _items[i];
                        final mrp = (s['mrp'] as num?) ?? 0;
                        final price = (s['price'] as num?) ?? 0;
                        final rating = s['rating'];
                        final duration = s['duration_mins'];
                        final warranty = (s['warranty_days'] as num?) ?? 0;
                        final img = s['image']?.toString() ?? '';
                        final bookingType = '${s['booking_type'] ?? ''}';

                        return GestureDetector(
                          onTap: () => Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => ServiceBookingScreen(service: s),
                            ),
                          ),
                          child: Container(
                            padding: const EdgeInsets.all(12),
                            decoration: _glassCard(radius: 20),
                            child: Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                // Editorial 92x92 photo thumbnail with rating pill overlay
                                Stack(
                                  children: [
                                    Container(
                                      width: 92,
                                      height: 92,
                                      clipBehavior: Clip.antiAlias,
                                      decoration: BoxDecoration(
                                        color: softAccent,
                                        borderRadius: BorderRadius.circular(16),
                                        border: Border.all(
                                          color: const Color(0xFFE2E8F0),
                                        ),
                                      ),
                                      child: img.isNotEmpty
                                          ? CachedNetworkImage(
                                              imageUrl: img,
                                              fit: BoxFit.cover,
                                              memCacheWidth: 300,
                                              errorWidget: (_, _, _) => Icon(
                                                Icons
                                                    .home_repair_service_rounded,
                                                color: accent,
                                                size: 32,
                                              ),
                                            )
                                          : Icon(
                                              Icons.home_repair_service_rounded,
                                              color: accent,
                                              size: 32,
                                            ),
                                    ),
                                    if (rating != null && '$rating'.isNotEmpty)
                                      Positioned(
                                        left: 6,
                                        bottom: 6,
                                        child: Container(
                                          padding: const EdgeInsets.symmetric(
                                            horizontal: 6,
                                            vertical: 2,
                                          ),
                                          decoration: BoxDecoration(
                                            color: const Color(0xFF0F172A),
                                            borderRadius: BorderRadius.circular(
                                              8,
                                            ),
                                          ),
                                          child: Row(
                                            mainAxisSize: MainAxisSize.min,
                                            children: [
                                              const Icon(
                                                Icons.star_rounded,
                                                size: 11,
                                                color: Color(0xFFFBBF24),
                                              ),
                                              const SizedBox(width: 2),
                                              Text(
                                                '$rating',
                                                style: const TextStyle(
                                                  fontSize: 10,
                                                  fontWeight: FontWeight.w800,
                                                  color: Colors.white,
                                                ),
                                              ),
                                            ],
                                          ),
                                        ),
                                      ),
                                  ],
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        '${s['name']}',
                                        maxLines: 2,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(
                                          fontWeight: FontWeight.w900,
                                          fontSize: 14.5,
                                          color: AppTheme.ink,
                                          height: 1.2,
                                        ),
                                      ),
                                      const SizedBox(height: 6),
                                      Wrap(
                                        spacing: 6,
                                        runSpacing: 4,
                                        children: [
                                          if (duration != null)
                                            _MetaPill(
                                              icon: Icons.schedule_rounded,
                                              label: tr('{0} mins', [duration]),
                                            ),
                                          if (warranty > 0)
                                            _MetaPill(
                                              icon: Icons.verified_outlined,
                                              label:
                                                  tr('{0}d warranty', [warranty.toInt()]),
                                              color: const Color(0xFF15803D),
                                              bg: const Color(0xFFF0FDF4),
                                            ),
                                          if (bookingType == 'quotation')
                                            _MetaPill(
                                              icon:
                                                  Icons.request_quote_outlined,
                                              label: tr('Inspection quote'),
                                              color: accent,
                                              bg: softAccent,
                                            ),
                                        ],
                                      ),
                                      const SizedBox(height: 10),
                                      Row(
                                        mainAxisAlignment:
                                            MainAxisAlignment.spaceBetween,
                                        crossAxisAlignment:
                                            CrossAxisAlignment.center,
                                        children: [
                                          Flexible(
                                            child: Row(
                                              crossAxisAlignment:
                                                  CrossAxisAlignment.baseline,
                                              textBaseline:
                                                  TextBaseline.alphabetic,
                                              children: [
                                                Text(
                                                  _priceLabel(s, price),
                                                  style: const TextStyle(
                                                    fontWeight: FontWeight.w900,
                                                    fontSize: 16,
                                                    color: AppTheme.ink,
                                                  ),
                                                ),
                                                if (mrp > price)
                                                  Padding(
                                                    padding:
                                                        const EdgeInsets.only(
                                                          left: 6,
                                                        ),
                                                    child: Text(
                                                      _money(mrp),
                                                      style: const TextStyle(
                                                        decoration:
                                                            TextDecoration
                                                                .lineThrough,
                                                        color: AppTheme.muted,
                                                        fontSize: 11.5,
                                                        fontWeight:
                                                            FontWeight.w600,
                                                      ),
                                                    ),
                                                  ),
                                              ],
                                            ),
                                          ),
                                          Container(
                                            padding: const EdgeInsets.symmetric(
                                              horizontal: 13,
                                              vertical: 7,
                                            ),
                                            decoration: BoxDecoration(
                                              color: accent,
                                              borderRadius:
                                                  BorderRadius.circular(12),
                                              boxShadow: [
                                                BoxShadow(
                                                  color: accent.withValues(
                                                    alpha: 0.25,
                                                  ),
                                                  blurRadius: 10,
                                                  offset: const Offset(0, 3),
                                                ),
                                              ],
                                            ),
                                            child: Text(
                                              tr('Book →'),
                                              style: TextStyle(
                                                color: Colors.white,
                                                fontWeight: FontWeight.w900,
                                                fontSize: 12,
                                              ),
                                            ),
                                          ),
                                        ],
                                      ),
                                    ],
                                  ),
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

part of '../food_screens.dart';

/// Pinned sticky search bar + Veg/Non-Veg toggle switches + filter chips
/// (transitions seamlessly between expanded and collapsed states like Screenshot 1 & 2).
class _RestaurantStickyFilterDelegate extends SliverPersistentHeaderDelegate {
  _RestaurantStickyFilterDelegate({
    required this.topInset,
    required this.isCollapsed,
    required this.restaurantName,
    required this.searchController,
    required this.onSearchChanged,
    required this.onBack,
    required this.dietFilter,
    required this.onToggleVeg,
    required this.onToggleNonVeg,
    required this.rating4Plus,
    required this.onToggleRating,
    required this.popularOnly,
    required this.onTogglePopular,
    required this.activeSectionLabel,
  });

  final double topInset;
  final bool isCollapsed;
  final String restaurantName;
  final TextEditingController searchController;
  final ValueChanged<String> onSearchChanged;
  final VoidCallback onBack;
  final String? dietFilter;
  final VoidCallback onToggleVeg;
  final VoidCallback onToggleNonVeg;
  final bool rating4Plus;
  final VoidCallback onToggleRating;
  final bool popularOnly;
  final VoidCallback onTogglePopular;
  final String activeSectionLabel;

  @override
  double get minExtent =>
      (isCollapsed ? topInset + 5 : 4) +
      38 +
      8 +
      30 +
      8 +
      (activeSectionLabel.isNotEmpty ? 26 : 0);

  @override
  double get maxExtent => minExtent;

  @override
  Widget build(
    BuildContext context,
    double shrinkOffset,
    bool overlapsContent,
  ) {
    final pinned = isCollapsed;
    return SizedBox.expand(
      child: Material(
        color: Colors.white,
        child: Padding(
          padding: EdgeInsets.only(top: pinned ? topInset + 5 : 4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // Search Pill (becomes "<  Search in Restaurant  🔍" when scrolled/pinned)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 14),
                child: Container(
                  height: 38,
                  decoration: BoxDecoration(
                    color: const Color(0xFFF6F7F9),
                    borderRadius: BorderRadius.circular(20),
                    border: Border.all(color: const Color(0xFFE5E7EB)),
                  ),
                  child: Row(
                    children: [
                      if (pinned)
                        InkWell(
                          onTap: onBack,
                          borderRadius: BorderRadius.circular(18),
                          child: const Padding(
                            padding: EdgeInsets.symmetric(horizontal: 10),
                            child: Icon(
                              Icons.chevron_left_rounded,
                              size: 21,
                              color: Color(0xFF334155),
                            ),
                          ),
                        )
                      else
                        const Padding(
                          padding: EdgeInsets.only(left: 12, right: 7),
                          child: Icon(
                            Icons.search_rounded,
                            size: 18,
                            color: Color(0xFF64748B),
                          ),
                        ),
                      Expanded(
                        child: TextField(
                          controller: searchController,
                          onChanged: onSearchChanged,
                          textAlign: pinned
                              ? TextAlign.center
                              : TextAlign.start,
                          style: const TextStyle(
                            fontSize: 12.5,
                            fontWeight: FontWeight.w500,
                            color: Color(0xFF0F172A),
                          ),
                          decoration: InputDecoration(
                            hintText: pinned
                                ? tr('Search in {0}', [restaurantName])
                                : tr('Search for dishes'),
                            hintStyle: const TextStyle(
                              fontSize: 12.5,
                              color: Color(0xFF64748B),
                              fontWeight: FontWeight.w500,
                            ),
                            border: InputBorder.none,
                            isDense: true,
                            contentPadding: const EdgeInsets.symmetric(
                              vertical: 8,
                            ),
                          ),
                        ),
                      ),
                      if (searchController.text.isNotEmpty)
                        InkWell(
                          onTap: () {
                            searchController.clear();
                            onSearchChanged('');
                          },
                          child: const Padding(
                            padding: EdgeInsets.symmetric(horizontal: 9),
                            child: Icon(
                              Icons.close_rounded,
                              size: 16,
                              color: Color(0xFF64748B),
                            ),
                          ),
                        )
                      else if (pinned)
                        const Padding(
                          padding: EdgeInsets.only(right: 12, left: 6),
                          child: Icon(
                            Icons.search_rounded,
                            size: 18,
                            color: Color(0xFF475569),
                          ),
                        )
                      else
                        const SizedBox(width: 10),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 8),

              // Veg Toggle + Non-Veg Toggle + Ratings 4.0+ + Popular Filter Strip
              SizedBox(
                height: 30,
                child: ListView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                  children: [
                    _DietSwitchPill(
                      isVeg: true,
                      active: dietFilter == 'veg',
                      onTap: onToggleVeg,
                    ),
                    const SizedBox(width: 7),
                    _DietSwitchPill(
                      isVeg: false,
                      active: dietFilter == 'non_veg',
                      onTap: onToggleNonVeg,
                    ),
                    const SizedBox(width: 7),
                    _FilterOutlinePill(
                      label: tr('Ratings 4.0+'),
                      active: rating4Plus,
                      onTap: onToggleRating,
                    ),
                    const SizedBox(width: 7),
                    _FilterOutlinePill(
                      label: tr('Popular'),
                      active: popularOnly,
                      onTap: onTogglePopular,
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 7),
              if (activeSectionLabel.isNotEmpty) ...[
                const Divider(height: 1, color: Color(0xFFE2E8F0)),
                Expanded(
                  child: Align(
                    alignment: Alignment.centerLeft,
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 14),
                      child: Text(
                        activeSectionLabel,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontSize: 11.5,
                          fontWeight: FontWeight.w700,
                          color: Color(0xFF475569),
                        ),
                      ),
                    ),
                  ),
                ),
              ] else
                const Divider(height: 1, color: Color(0xFFF1F5F9)),
            ],
          ),
        ),
      ),
    );
  }

  @override
  bool shouldRebuild(covariant _RestaurantStickyFilterDelegate old) =>
      old.isCollapsed != isCollapsed ||
      old.dietFilter != dietFilter ||
      old.rating4Plus != rating4Plus ||
      old.popularOnly != popularOnly ||
      old.activeSectionLabel != activeSectionLabel ||
      old.restaurantName != restaurantName;
}

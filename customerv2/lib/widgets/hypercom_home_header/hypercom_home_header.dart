part of '../hypercom_home_header.dart';

/// Exact HyperCom Glassmorphism Header:
/// 1. Curved folder-tab service switcher (_ServiceFolderTabPainter, zero hardcoded icons)
/// 2. Frosted tinted glass greeting/location row + circular translucent Bag & Profile buttons
/// 3. Frosted glass pill search bar with mic divider
/// 4. Exact curved folder category tabs (_CategoryFolderTabPainter with 3-layer glowing glass liner)
class HypercomHomeHeader extends StatelessWidget {
  const HypercomHomeHeader({
    super.key,
    required this.services,
    required this.activeServiceSlug,
    required this.onSelectService,
    required this.headerColor,
    required this.etaLabel,
    required this.locationTitle,
    required this.locationSubtitle,
    required this.searchHint,
    required this.onLocationTap,
    required this.onSearchTap,
    required this.onBagTap,
    required this.onProfileTap,
    required this.bagCount,
    required this.categoryTabs,
    required this.selectedCategoryId,
    required this.onSelectCategory,
    this.headerImage,
    this.textColor = Colors.white,
    this.tabTextColor,
    this.tabActiveTextColor,
  });

  final List<ServiceTabModel> services;
  final String activeServiceSlug;
  final ValueChanged<String> onSelectService;
  final Color headerColor;
  final String etaLabel;
  final String locationTitle;
  final String locationSubtitle;
  final String searchHint;
  final VoidCallback onLocationTap;
  final VoidCallback onSearchTap;
  final VoidCallback onBagTap;
  final VoidCallback onProfileTap;
  final int bagCount;
  final List<CategoryItem> categoryTabs;
  final int? selectedCategoryId;
  final ValueChanged<CategoryItem> onSelectCategory;

  /// Optional picture behind the header (set per tab in the builder) and the colour of its text.
  final String? headerImage;
  final Color textColor;

  /// Service tab label colours (inactive / selected); null keeps the built-in look.
  final Color? tabTextColor;
  final Color? tabActiveTextColor;

  /// Builds a pinned SliverAppBar where the top Service Switcher & Location row
  /// scroll away cleanly while the Search Bar + Category Folder Tabs freeze at the top.
  Widget buildSliver(BuildContext context) {
    final topInset = MediaQuery.paddingOf(context).top;
    final stripBg = Color.lerp(headerColor, Colors.black, 0.14)!;
    final hasCats = categoryTabs.isNotEmpty;
    final searchBlockH = hasCats ? 52.0 : 54.0;
    final catBlockH = hasCats ? 44.0 : 0.0;
    final bottomH = searchBlockH + catBlockH;
    const serviceRowH = 43.0;
    const locationRowH = 70.0;

    return SliverAppBar(
      pinned: true,
      primary: true,
      automaticallyImplyLeading: false,
      elevation: 0,
      scrolledUnderElevation: 0,
      backgroundColor: headerColor,
      surfaceTintColor: Colors.transparent,
      toolbarHeight: 0,
      collapsedHeight: 0,
      expandedHeight: serviceRowH + locationRowH + bottomH,
      flexibleSpace: FlexibleSpaceBar(
        collapseMode: CollapseMode.pin,
        background: Container(
          decoration: BoxDecoration(
            image: (headerImage != null && headerImage!.isNotEmpty)
                ? DecorationImage(
                    image: CachedNetworkImageProvider(headerImage!),
                    fit: BoxFit.cover,
                  )
                : null,
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [
                headerColor.withValues(
                  alpha: (headerImage != null && headerImage!.isNotEmpty)
                      ? 0.35
                      : 0.96,
                ),
                headerColor.withValues(
                  alpha: (headerImage != null && headerImage!.isNotEmpty)
                      ? 0.25
                      : 0.88,
                ),
              ],
            ),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              // 1. Flexible Curved Folder-Tab Service Switcher
              Container(
                color: stripBg.withValues(alpha: 0.85),
                padding: EdgeInsets.only(top: topInset + 3),
                child: SizedBox(
                  height: 40,
                  child: services.length <= 5
                      ? Padding(
                          padding: const EdgeInsets.only(left: 6, right: 10),
                          child: Row(
                            children: List.generate(services.length, (i) {
                              final svc = services[i];
                              final active = svc.slug == activeServiceSlug;
                              final label = svc.displayLabel;
                              final flex = (label.length + 5).clamp(8, 16);
                              return Expanded(
                                flex: flex,
                                child: _buildServiceTab(
                                  svc: svc,
                                  active: active,
                                  label: label,
                                  isLast: i == services.length - 1,
                                ),
                              );
                            }),
                          ),
                        )
                      : ListView.builder(
                          scrollDirection: Axis.horizontal,
                          clipBehavior: Clip.none,
                          padding: const EdgeInsets.symmetric(horizontal: 6),
                          itemCount: services.length,
                          itemBuilder: (_, i) {
                            final svc = services[i];
                            final active = svc.slug == activeServiceSlug;
                            final label = svc.displayLabel;
                            final tabW = (label.length * 8.2 + 38.0).clamp(
                              92.0,
                              168.0,
                            );
                            return SizedBox(
                              width: tabW,
                              height: 40,
                              child: _buildServiceTab(
                                svc: svc,
                                active: active,
                                label: label,
                                isLast: i == services.length - 1,
                              ),
                            );
                          },
                        ),
                ),
              ),
              // 2. Greeting & Location Row
              SizedBox(
                height: locationRowH,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(14, 6, 14, 6),
                  child: _buildLocationRow(),
                ),
              ),
            ],
          ),
        ),
      ),
      bottom: PreferredSize(
        preferredSize: Size.fromHeight(bottomH),
        child: Container(
          decoration: BoxDecoration(color: headerColor),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              // 3. Frozen Pill Search Bar
              Padding(
                padding: EdgeInsets.fromLTRB(14, 4, 14, hasCats ? 6 : 8),
                child: _buildSearchBar(),
              ),
              // 4. Frozen Curved Folder Category Tabs
              if (hasCats) _buildCategoryTabs(),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildLocationRow() {
    return Row(
      children: [
        GestureDetector(
          onTap: onLocationTap,
          child: Container(
            width: 36,
            height: 36,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: Colors.white.withValues(alpha: 0.22),
              border: Border.all(color: Colors.white.withValues(alpha: 0.35)),
            ),
            child: Icon(
              Icons.location_on_rounded,
              color: tabTextColor ?? textColor,
              size: 18,
            ),
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: onLocationTap,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Text(
                      tr('Deliver to'),
                      style: TextStyle(
                        color: textColor.withValues(alpha: 0.92),
                        fontSize: 11,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    if (etaLabel.isNotEmpty) ...[
                      const SizedBox(width: 6),
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 7,
                          vertical: 1.5,
                        ),
                        decoration: BoxDecoration(
                          color: textColor.withValues(alpha: 0.24),
                          borderRadius: BorderRadius.circular(99),
                          border: Border.all(
                            color: textColor.withValues(alpha: 0.35),
                            width: 0.8,
                          ),
                        ),
                        child: Text(
                          etaLabel,
                          style: TextStyle(
                            color: textColor,
                            fontSize: 9.5,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
                Text(
                  '$locationTitle ▾',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    color: textColor,
                    fontSize: 15,
                    fontWeight: FontWeight.w900,
                    height: 1.15,
                  ),
                ),
                if (locationSubtitle.isNotEmpty)
                  Text(
                    locationSubtitle,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: textColor.withValues(alpha: 0.86),
                      fontSize: 10.5,
                    ),
                  ),
              ],
            ),
          ),
        ),
        const SizedBox(width: 8),
        _HeaderCircleAction(
          icon: Icons.shopping_bag_outlined,
          badge: bagCount,
          onTap: onBagTap,
          color: tabTextColor ?? textColor,
        ),
        const SizedBox(width: 8),
        _HeaderCircleAction(
          icon: Icons.person_outline_rounded,
          onTap: onProfileTap,
          color: tabTextColor ?? textColor,
        ),
      ],
    );
  }

  Widget _buildSearchBar() {
    return GestureDetector(
      onTap: onSearchTap,
      child: Container(
        height: 42,
        padding: const EdgeInsets.symmetric(horizontal: 14),
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.94),
          borderRadius: BorderRadius.circular(22),
          border: Border.all(
            color: Colors.white.withValues(alpha: 0.98),
            width: 1.2,
          ),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withValues(alpha: 0.08),
              blurRadius: 10,
              offset: const Offset(0, 2),
            ),
          ],
        ),
        child: Row(
          children: [
            Icon(Icons.search_rounded, color: headerColor, size: 20),
            const SizedBox(width: 9),
            Expanded(
              child: Text(
                searchHint,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  color: Color(0xFF475569),
                ),
              ),
            ),
            Container(width: 1, height: 18, color: const Color(0xFFCBD5E1)),
            const SizedBox(width: 9),
            Icon(
              Icons.mic_none_rounded,
              color: tabTextColor ?? headerColor,
              size: 20,
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildCategoryTabs() {
    return HypercomCategoryTabStrip(
      tabs: categoryTabs,
      selectedCategoryId: selectedCategoryId,
      activeColor: headerColor,
      onSelect: onSelectCategory,
    );
  }

  @override
  Widget build(BuildContext context) {
    final topInset = MediaQuery.paddingOf(context).top;
    final stripBg = Color.lerp(headerColor, Colors.black, 0.14)!;

    return ClipRect(
      child: BackdropFilter(
        filter: ImageFilter.blur(sigmaX: 20, sigmaY: 20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            // 1. Exact Curved Folder-Tab Service Switcher (flexible full-width)
            Container(
              color: stripBg.withValues(alpha: 0.85),
              padding: EdgeInsets.only(top: topInset + 3),
              child: SizedBox(
                height: 40,
                child: services.length <= 5
                    ? Padding(
                        padding: const EdgeInsets.only(left: 6, right: 10),
                        child: Row(
                          children: List.generate(services.length, (i) {
                            final svc = services[i];
                            final active = svc.slug == activeServiceSlug;
                            final label = svc.displayLabel;
                            final flex = (label.length + 5).clamp(8, 16);
                            return Expanded(
                              flex: flex,
                              child: _buildServiceTab(
                                svc: svc,
                                active: active,
                                label: label,
                                isLast: i == services.length - 1,
                              ),
                            );
                          }),
                        ),
                      )
                    : ListView.builder(
                        scrollDirection: Axis.horizontal,
                        clipBehavior: Clip.none,
                        padding: const EdgeInsets.symmetric(horizontal: 6),
                        itemCount: services.length,
                        itemBuilder: (_, i) {
                          final svc = services[i];
                          final active = svc.slug == activeServiceSlug;
                          final label = svc.displayLabel;
                          final tabW = (label.length * 8.2 + 38.0).clamp(
                            92.0,
                            168.0,
                          );
                          return SizedBox(
                            width: tabW,
                            height: 40,
                            child: _buildServiceTab(
                              svc: svc,
                              active: active,
                              label: label,
                              isLast: i == services.length - 1,
                            ),
                          );
                        },
                      ),
              ),
            ),

            // 2. Frosted Tinted Glass Header Body
            Container(
              decoration: BoxDecoration(
                image: (headerImage != null && headerImage!.isNotEmpty)
                    ? DecorationImage(
                        image: CachedNetworkImageProvider(headerImage!),
                        fit: BoxFit.cover,
                      )
                    : null,
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [
                    headerColor.withValues(
                      alpha: (headerImage != null && headerImage!.isNotEmpty)
                          ? 0.35
                          : 0.90,
                    ),
                    headerColor.withValues(
                      alpha: (headerImage != null && headerImage!.isNotEmpty)
                          ? 0.2
                          : 0.74,
                    ),
                  ],
                ),
                border: Border(
                  bottom: BorderSide(
                    color: Colors.white.withValues(alpha: 0.45),
                    width: 1,
                  ),
                ),
              ),
              child: Column(
                children: [
                  // Greeting & Location Row
                  Padding(
                    padding: const EdgeInsets.fromLTRB(14, 8, 14, 10),
                    child: Row(
                      children: [
                        GestureDetector(
                          onTap: onLocationTap,
                          child: Container(
                            width: 36,
                            height: 36,
                            decoration: BoxDecoration(
                              shape: BoxShape.circle,
                              color: Colors.white.withValues(alpha: 0.22),
                              border: Border.all(
                                color: Colors.white.withValues(alpha: 0.35),
                              ),
                            ),
                            child: Icon(
                              Icons.location_on_rounded,
                              color: textColor,
                              size: 18,
                            ),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: GestureDetector(
                            behavior: HitTestBehavior.opaque,
                            onTap: onLocationTap,
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    Text(
                                      tr('Deliver to'),
                                      style: TextStyle(
                                        color: textColor.withValues(
                                          alpha: 0.92,
                                        ),
                                        fontSize: 11,
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                    if (etaLabel.isNotEmpty) ...[
                                      const SizedBox(width: 6),
                                      Container(
                                        padding: const EdgeInsets.symmetric(
                                          horizontal: 7,
                                          vertical: 1.5,
                                        ),
                                        decoration: BoxDecoration(
                                          color: textColor.withValues(
                                            alpha: 0.24,
                                          ),
                                          borderRadius: BorderRadius.circular(
                                            99,
                                          ),
                                          border: Border.all(
                                            color: textColor.withValues(
                                              alpha: 0.35,
                                            ),
                                            width: 0.8,
                                          ),
                                        ),
                                        child: Text(
                                          etaLabel,
                                          style: TextStyle(
                                            color: textColor,
                                            fontSize: 9.5,
                                            fontWeight: FontWeight.w800,
                                          ),
                                        ),
                                      ),
                                    ],
                                  ],
                                ),
                                Text(
                                  '$locationTitle ▾',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    color: textColor,
                                    fontSize: 15,
                                    fontWeight: FontWeight.w900,
                                    height: 1.15,
                                  ),
                                ),
                                if (locationSubtitle.isNotEmpty)
                                  Text(
                                    locationSubtitle,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: TextStyle(
                                      color: textColor.withValues(alpha: 0.86),
                                      fontSize: 10.5,
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        _HeaderCircleAction(
                          icon: Icons.shopping_bag_outlined,
                          badge: bagCount,
                          onTap: onBagTap,
                        ),
                        const SizedBox(width: 8),
                        _HeaderCircleAction(
                          icon: Icons.person_outline_rounded,
                          onTap: onProfileTap,
                        ),
                      ],
                    ),
                  ),

                  // Frosted Glass Pill Search Bar
                  Padding(
                    padding: const EdgeInsets.fromLTRB(14, 0, 14, 10),
                    child: GestureDetector(
                      onTap: onSearchTap,
                      child: Container(
                        height: 42,
                        padding: const EdgeInsets.symmetric(horizontal: 14),
                        decoration: BoxDecoration(
                          color: Colors.white.withValues(alpha: 0.90),
                          borderRadius: BorderRadius.circular(22),
                          border: Border.all(
                            color: Colors.white.withValues(alpha: 0.96),
                            width: 1.2,
                          ),
                          boxShadow: [
                            BoxShadow(
                              color: Colors.black.withValues(alpha: 0.08),
                              blurRadius: 12,
                              offset: const Offset(0, 3),
                            ),
                          ],
                        ),
                        child: Row(
                          children: [
                            Icon(
                              Icons.search_rounded,
                              color: headerColor,
                              size: 20,
                            ),
                            const SizedBox(width: 9),
                            Expanded(
                              child: Text(
                                searchHint,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 13,
                                  fontWeight: FontWeight.w600,
                                  color: Color(0xFF475569),
                                ),
                              ),
                            ),
                            Container(
                              width: 1,
                              height: 18,
                              color: const Color(0xFFCBD5E1),
                            ),
                            const SizedBox(width: 9),
                            Icon(
                              Icons.mic_none_rounded,
                              color: headerColor,
                              size: 20,
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),

                  // 4. Exact HyperCom Curved Folder Category Tabs (HeaderCategoryTabPainter)
                  if (categoryTabs.isNotEmpty)
                    SizedBox(
                      height: 44,
                      child: ListView.builder(
                        scrollDirection: Axis.horizontal,
                        clipBehavior: Clip.none,
                        padding: const EdgeInsets.fromLTRB(10, 4, 14, 0),
                        itemCount: categoryTabs.length,
                        itemBuilder: (_, i) {
                          final tab = categoryTabs[i];
                          final active = tab.id == selectedCategoryId;
                          final isLast = i == categoryTabs.length - 1;
                          final tabW = (tab.name.length * 7.2 + 56.0).clamp(
                            92.0,
                            154.0,
                          );

                          return GestureDetector(
                            behavior: HitTestBehavior.opaque,
                            onTap: () => onSelectCategory(tab),
                            child: SizedBox(
                              width: isLast ? tabW : (tabW - 6.0),
                              height: 40,
                              child: OverflowBox(
                                alignment: Alignment.bottomLeft,
                                minWidth: tabW,
                                maxWidth: tabW,
                                minHeight: active ? 40 : 36,
                                maxHeight: active ? 40 : 36,
                                child: CustomPaint(
                                  painter: _CategoryFolderTabPainter(
                                    selected: active,
                                    isLast: isLast,
                                    activeColor: headerColor,
                                  ),
                                  child: Padding(
                                    padding: const EdgeInsets.fromLTRB(
                                      10,
                                      0,
                                      16,
                                      4,
                                    ),
                                    child: Row(
                                      mainAxisSize: MainAxisSize.min,
                                      children: [
                                        Container(
                                          width: 22,
                                          height: 22,
                                          decoration: BoxDecoration(
                                            color: const Color(0xFFF1F5F9),
                                            borderRadius: BorderRadius.circular(
                                              7,
                                            ),
                                          ),
                                          clipBehavior: Clip.antiAlias,
                                          child: tab.image != null
                                              ? CachedNetworkImage(
                                                  imageUrl: tab.image!,
                                                  fit: BoxFit.cover,
                                                  errorWidget: (_, _, _) =>
                                                      Icon(
                                                        Icons.grid_view_rounded,
                                                        size: 13,
                                                        color: headerColor,
                                                      ),
                                                )
                                              : Icon(
                                                  tab.id == null
                                                      ? Icons.storefront_rounded
                                                      : Icons.category_outlined,
                                                  size: 13,
                                                  color: headerColor,
                                                ),
                                        ),
                                        const SizedBox(width: 6),
                                        Flexible(
                                          child: Text(
                                            tab.name,
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: TextStyle(
                                              fontSize: 11.5,
                                              fontWeight: active
                                                  ? FontWeight.w900
                                                  : FontWeight.w700,
                                              color: const Color(0xFF0F172A),
                                            ),
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                ),
                              ),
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
      ),
    );
  }

  Widget _buildServiceTab({
    required ServiceTabModel svc,
    required bool active,
    required String label,
    required bool isLast,
  }) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => onSelectService(svc.slug),
      child: SizedBox(
        height: 40,
        child: CustomPaint(
          painter: _ServiceFolderTabPainter(
            isSelected: active,
            color: headerColor.withValues(alpha: 0.90),
            isLast: isLast,
          ),
          child: Padding(
            padding: EdgeInsets.only(
              left: 10,
              right: isLast ? 12 : 16,
              top: active ? 1 : 4,
            ),
            child: Center(
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  label,
                  maxLines: 1,
                  style: TextStyle(
                    fontSize: active ? 12.6 : 11.6,
                    fontWeight: FontWeight.w900,
                    fontStyle: active ? FontStyle.italic : FontStyle.normal,
                    color: active
                        ? (tabActiveTextColor ?? Colors.white)
                        : (tabTextColor ?? const Color(0xFF0F172A)),
                    letterSpacing: -0.25,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

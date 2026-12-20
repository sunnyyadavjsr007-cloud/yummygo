part of '../home_layout_renderer.dart';

extension _CategorySections on HomeLayoutRenderer {
  /// Subcategories section added from Admin Home Layouts — supports View as Rail or Grid.
  Widget _subcategoriesSection(HomeLayoutSection sec, Color accent) {
    final cats = sec.items.map(CategoryItem.fromJson).toList();
    if (cats.isEmpty) return const SizedBox.shrink();
    final viewLayout =
        (sec.config['layout'] ?? sec.config['view_style'] ?? 'scroll')
            .toString()
            .toLowerCase();
    final isRail = viewLayout == 'scroll' || viewLayout == 'rail';
    final cols = (int.tryParse('${sec.config['columns'] ?? 4}') ?? 4).clamp(
      2,
      5,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (sec.title.trim().isNotEmpty)
          _sectionHeader(
            sec.title,
            subtitle: sec.subtitle,
            accent: accent,
            onSeeAll: onSeeAllCategories ?? onSeeAllCatalog,
          ),
        if (isRail)
          SizedBox(
            height: 112,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.fromLTRB(14, 4, 14, 6),
              itemCount: cats.length,
              separatorBuilder: (_, _) => const SizedBox(width: 10),
              itemBuilder: (_, i) {
                final c = cats[i];
                return GestureDetector(
                  onTap: () => onOpenCategory(c),
                  child: SizedBox(
                    width: 74,
                    child: Column(
                      children: [
                        Container(
                          width: 66,
                          height: 66,
                          padding: const EdgeInsets.all(6),
                          decoration: BoxDecoration(
                            color: Colors.white,
                            borderRadius: BorderRadius.circular(14),
                            border: Border.all(color: const Color(0xFFE2E8F0)),
                            boxShadow: const [
                              BoxShadow(
                                color: Color(0x0A000000),
                                blurRadius: 5,
                                offset: Offset(0, 2),
                              ),
                            ],
                          ),
                          clipBehavior: Clip.antiAlias,
                          child: c.image != null
                              ? CachedNetworkImage(
                                  imageUrl: c.image!,
                                  fit: BoxFit.contain,
                                  errorWidget: (_, _, _) => Icon(
                                    Icons.category_outlined,
                                    color: accent,
                                  ),
                                )
                              : Icon(Icons.category_outlined, color: accent),
                        ),
                        const SizedBox(height: 5),
                        Text(
                          c.name,
                          maxLines: 2,
                          textAlign: TextAlign.center,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 10.2,
                            fontWeight: FontWeight.w700,
                            color: Color(0xFF1E293B),
                            height: 1.15,
                          ),
                        ),
                      ],
                    ),
                  ),
                );
              },
            ),
          )
        else
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 0, 14, 12),
            child: LayoutBuilder(
              builder: (context, box) {
                const gap = 9.0;
                final side = (box.maxWidth - gap * (cols - 1)) / cols;
                return Wrap(
                  spacing: gap,
                  runSpacing: 12,
                  children: [
                    for (final c in cats)
                      SizedBox(
                        width: side,
                        child: GestureDetector(
                          onTap: () => onOpenCategory(c),
                          child: Column(
                            children: [
                              Container(
                                width: side,
                                height: side * 0.92,
                                padding: const EdgeInsets.all(6),
                                decoration: BoxDecoration(
                                  color: Colors.white,
                                  borderRadius: BorderRadius.circular(14),
                                  border: Border.all(
                                    color: const Color(0xFFE2E8F0),
                                  ),
                                  boxShadow: const [
                                    BoxShadow(
                                      color: Color(0x0A000000),
                                      blurRadius: 5,
                                      offset: Offset(0, 2),
                                    ),
                                  ],
                                ),
                                clipBehavior: Clip.antiAlias,
                                child: c.image != null
                                    ? CachedNetworkImage(
                                        imageUrl: c.image!,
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
                              const SizedBox(height: 5),
                              Text(
                                c.name,
                                maxLines: 2,
                                textAlign: TextAlign.center,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 10.5,
                                  fontWeight: FontWeight.w700,
                                  color: Color(0xFF1E293B),
                                  height: 1.15,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                );
              },
            ),
          ),
      ],
    );
  }

  Widget _categoryGrid(HomeLayoutSection sec, Color accent) {
    final cats = sec.items.map(CategoryItem.fromJson).toList();
    final viewLayout =
        (sec.config['layout'] ?? sec.config['view_style'] ?? 'grid')
            .toString()
            .toLowerCase();
    if (viewLayout == 'scroll' || viewLayout == 'rail') {
      return _subcategoriesSection(sec, accent);
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionHeader(
          sec.title,
          accent: accent,
          onSeeAll: onSeeAllCategories ?? onSeeAllCatalog,
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(14, 0, 14, 12),
          child: LayoutBuilder(
            builder: (context, box) {
              const gap = 9.0;
              final side = (box.maxWidth - gap * 3) / 4;
              return Wrap(
                spacing: gap,
                runSpacing: 12,
                children: [
                  for (final cat in cats)
                    SizedBox(
                      width: side,
                      child: GestureDetector(
                        onTap: () => onOpenCategory(cat),
                        child: Column(
                          children: [
                            Container(
                              width: side,
                              height: side * 0.92,
                              padding: const EdgeInsets.all(6),
                              decoration: BoxDecoration(
                                color: Colors.white,
                                borderRadius: BorderRadius.circular(14),
                                border: Border.all(
                                  color: const Color(0xFFE2E8F0),
                                  width: 1.0,
                                ),
                                boxShadow: const [
                                  BoxShadow(
                                    color: Color(0x0A000000),
                                    blurRadius: 5,
                                    offset: Offset(0, 2),
                                  ),
                                ],
                              ),
                              clipBehavior: Clip.antiAlias,
                              child: cat.image != null
                                  ? CachedNetworkImage(
                                      imageUrl: cat.image!,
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
                            const SizedBox(height: 5),
                            Text(
                              cat.name,
                              maxLines: 2,
                              textAlign: TextAlign.center,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontSize: 10.5,
                                fontWeight: FontWeight.w700,
                                color: Color(0xFF1E293B),
                                height: 1.15,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              );
            },
          ),
        ),
      ],
    );
  }

  /// HyperCom Department & 4-Column Subcategory Cream Tiles (category_group)
  Widget _categoryGroup(HomeLayoutSection sec, Color accent) {
    final cats = sec.items.map(CategoryItem.fromJson).toList();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionHeader(
          sec.title,
          subtitle: sec.subtitle,
          accent: accent,
          onSeeAll: onSeeAllCategories ?? onSeeAllCatalog,
        ),
        GridView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          padding: const EdgeInsets.symmetric(horizontal: 14),
          itemCount: cats.length,
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 4,
            mainAxisSpacing: 10,
            crossAxisSpacing: 8,
            childAspectRatio: 0.74,
          ),
          itemBuilder: (_, i) {
            final c = cats[i];
            return GestureDetector(
              onTap: () => onOpenCategory(c),
              child: Column(
                children: [
                  Expanded(
                    child: Container(
                      width: double.infinity,
                      padding: const EdgeInsets.all(8),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFFF6E5).withValues(alpha: 0.9),
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(color: Colors.white, width: 1.2),
                      ),
                      child: c.image != null
                          ? CachedNetworkImage(
                              imageUrl: c.image!,
                              fit: BoxFit.contain,
                              errorWidget: (_, _, _) =>
                                  Icon(Icons.category_outlined, color: accent),
                            )
                          : Icon(Icons.category_outlined, color: accent),
                    ),
                  ),
                  const SizedBox(height: 5),
                  Text(
                    c.name,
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
    );
  }

  Widget _brandsRow(HomeLayoutSection sec, Color accent) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionHeader(
          sec.title,
          accent: accent,
          onSeeAll: onSeeAllBrands ?? onSeeAllCatalog,
        ),
        SizedBox(
          height: 102,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            itemCount: sec.items.length,
            separatorBuilder: (_, _) => const SizedBox(width: 10),
            itemBuilder: (_, i) {
              final brand = CategoryItem.fromJson(sec.items[i]);
              return GestureDetector(
                onTap: () => onOpenBrand(brand),
                child: SizedBox(
                  width: 78,
                  child: Column(
                    children: [
                      ClipRRect(
                        borderRadius: BorderRadius.circular(16),
                        child: BackdropFilter(
                          filter: ImageFilter.blur(sigmaX: 12, sigmaY: 12),
                          child: Container(
                            width: 74,
                            height: 74,
                            padding: const EdgeInsets.all(8),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(18),
                              border: Border.all(
                                color: const Color(0xFFE5E7EB),
                                width: 1.8,
                              ),
                              boxShadow: [
                                BoxShadow(
                                  color: Colors.black.withValues(alpha: 0.04),
                                  blurRadius: 8,
                                  offset: const Offset(0, 3),
                                ),
                              ],
                            ),
                            child: brand.image != null
                                ? CachedNetworkImage(
                                    imageUrl: brand.image!,
                                    fit: BoxFit.contain,
                                    errorWidget: (_, _, _) => Icon(
                                      Icons.verified_outlined,
                                      color: accent,
                                    ),
                                  )
                                : Icon(Icons.verified_outlined, color: accent),
                          ),
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        brand.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontSize: 10.5,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ],
                  ),
                ),
              );
            },
          ),
        ),
      ],
    );
  }
}

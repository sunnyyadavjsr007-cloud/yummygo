part of '../hypercom_home_header.dart';

/// Reusable HyperCom Curved Folder Category Tab Strip (used in both Home Header and Category Catalog).
class HypercomCategoryTabStrip extends StatelessWidget {
  const HypercomCategoryTabStrip({
    super.key,
    required this.tabs,
    required this.selectedCategoryId,
    required this.activeColor,
    required this.onSelect,
  });

  final List<CategoryItem> tabs;
  final int? selectedCategoryId;
  final Color activeColor;
  final ValueChanged<CategoryItem> onSelect;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 44,
      child: ListView.builder(
        scrollDirection: Axis.horizontal,
        clipBehavior: Clip.none,
        padding: const EdgeInsets.fromLTRB(10, 4, 14, 0),
        itemCount: tabs.length,
        itemBuilder: (_, i) {
          final tab = tabs[i];
          final active = tab.id == selectedCategoryId;
          final isLast = i == tabs.length - 1;
          final tabW = (tab.name.length * 7.2 + 56.0).clamp(92.0, 154.0);

          return GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: () => onSelect(tab),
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
                    activeColor: activeColor,
                  ),
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(10, 0, 16, 4),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Container(
                          width: 22,
                          height: 22,
                          decoration: BoxDecoration(
                            color: const Color(0xFFF1F5F9),
                            borderRadius: BorderRadius.circular(7),
                          ),
                          clipBehavior: Clip.antiAlias,
                          child: tab.image != null
                              ? CachedNetworkImage(
                                  imageUrl: tab.image!,
                                  fit: BoxFit.cover,
                                  errorWidget: (_, _, _) => Icon(
                                    Icons.grid_view_rounded,
                                    size: 13,
                                    color: activeColor,
                                  ),
                                )
                              : Icon(
                                  tab.id == null
                                      ? Icons.storefront_rounded
                                      : Icons.category_outlined,
                                  size: 13,
                                  color: activeColor,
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
    );
  }
}

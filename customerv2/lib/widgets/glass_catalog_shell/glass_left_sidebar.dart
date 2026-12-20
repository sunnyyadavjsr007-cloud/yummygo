part of '../glass_catalog_shell.dart';

/// Left frosted glass sidebar (80px) with sliding glass pill & glowing 3px accent bar.
class GlassLeftSidebar extends StatelessWidget {
  const GlassLeftSidebar({
    super.key,
    required this.items,
    required this.selectedId,
    required this.accent,
    required this.onSelect,
  });

  final List<CategoryItem> items;
  final int? selectedId;
  final Color accent;
  final ValueChanged<int?> onSelect;

  static const _itemH = 84.0;
  static const _gap = 6.0;

  @override
  Widget build(BuildContext context) {
    final activeIdx = items
        .indexWhere((c) => c.id == selectedId)
        .clamp(0, items.isEmpty ? 0 : items.length - 1);

    return ClipRect(
      child: BackdropFilter(
        filter: ImageFilter.blur(sigmaX: 16, sigmaY: 16),
        child: Container(
          width: 80,
          decoration: BoxDecoration(
            color: Colors.white.withValues(alpha: 0.64),
            border: Border(
              right: BorderSide(color: Colors.white.withValues(alpha: 0.90)),
            ),
          ),
          child: SingleChildScrollView(
            padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 4),
            child: SizedBox(
              height: items.length * (_itemH + _gap),
              child: Stack(
                children: [
                  AnimatedPositioned(
                    duration: const Duration(milliseconds: 300),
                    curve: Curves.easeOutCubic,
                    top: activeIdx * (_itemH + _gap),
                    left: 0,
                    right: 0,
                    height: _itemH,
                    child: Container(
                      decoration: BoxDecoration(
                        color: Colors.white.withValues(alpha: 0.94),
                        borderRadius: BorderRadius.circular(16),
                        boxShadow: [
                          BoxShadow(
                            color: accent.withValues(alpha: 0.22),
                            blurRadius: 12,
                            offset: const Offset(0, 4),
                          ),
                        ],
                      ),
                      child: Align(
                        alignment: Alignment.centerLeft,
                        child: Container(
                          width: 3,
                          height: 38,
                          margin: const EdgeInsets.only(left: 2),
                          decoration: BoxDecoration(
                            color: accent,
                            borderRadius: BorderRadius.circular(99),
                          ),
                        ),
                      ),
                    ),
                  ),
                  for (var i = 0; i < items.length; i++)
                    Positioned(
                      top: i * (_itemH + _gap),
                      left: 0,
                      right: 0,
                      height: _itemH,
                      child: GestureDetector(
                        behavior: HitTestBehavior.opaque,
                        onTap: () => onSelect(items[i].id),
                        child: Padding(
                          padding: const EdgeInsets.fromLTRB(9, 6, 5, 6),
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Container(
                                width: 40,
                                height: 40,
                                decoration: BoxDecoration(
                                  color: Colors.white,
                                  borderRadius: BorderRadius.circular(12),
                                  border: Border.all(
                                    color: const Color(0xFFF1F5F9),
                                  ),
                                ),
                                clipBehavior: Clip.antiAlias,
                                child: items[i].image != null
                                    ? CachedNetworkImage(
                                        imageUrl: items[i].image!,
                                        fit: BoxFit.cover,
                                        errorWidget: (_, _, _) => Icon(
                                          Icons.grid_view_rounded,
                                          size: 18,
                                          color: accent,
                                        ),
                                      )
                                    : Icon(
                                        items[i].id == null
                                            ? Icons.grid_view_rounded
                                            : Icons.verified_outlined,
                                        size: 18,
                                        color: i == activeIdx
                                            ? accent
                                            : const Color(0xFF475569),
                                      ),
                              ),
                              const SizedBox(height: 5),
                              Text(
                                items[i].name,
                                maxLines: 2,
                                textAlign: TextAlign.center,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                  fontSize: 9.8,
                                  height: 1.15,
                                  fontWeight: i == activeIdx
                                      ? FontWeight.w900
                                      : FontWeight.w600,
                                  color: i == activeIdx
                                      ? const Color(0xFF0F172A)
                                      : const Color(0xFF475569),
                                ),
                              ),
                            ],
                          ),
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
  }
}

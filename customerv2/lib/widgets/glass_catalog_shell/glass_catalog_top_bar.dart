part of '../glass_catalog_shell.dart';

/// Frosted glass top app bar with smooth horizontal width-morphing searchbar
/// (zero vertical squishing, zero nested input box borders).
class GlassCatalogTopBar extends StatefulWidget {
  GlassCatalogTopBar({
    super.key,
    required this.title,
    required this.subtitle,
    required this.accent,
    required this.searchQuery,
    required this.onSearchChanged,
    required this.bagCount,
    required this.onBagTap,
    this.logoUrl,
    this.searchHint = 'Search products…',
  });

  final String title;
  final String subtitle;
  final Color accent;
  final String searchQuery;
  final ValueChanged<String> onSearchChanged;
  final int bagCount;
  final VoidCallback onBagTap;
  final String? logoUrl;
  final String searchHint;

  @override
  State<GlassCatalogTopBar> createState() => _GlassCatalogTopBarState();
}

class _GlassCatalogTopBarState extends State<GlassCatalogTopBar>
    with SingleTickerProviderStateMixin {
  late final TextEditingController _controller;
  late final FocusNode _focusNode;
  late final AnimationController _anim;
  late final Animation<double> _curve;
  bool _open = false;

  @override
  void initState() {
    super.initState();
    _controller = TextEditingController(text: widget.searchQuery);
    _focusNode = FocusNode();
    _open = widget.searchQuery.isNotEmpty;
    _anim = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 200),
      reverseDuration: const Duration(milliseconds: 170),
      value: _open ? 1.0 : 0.0,
    );
    _curve = CurvedAnimation(
      parent: _anim,
      curve: Curves.easeOutCubic,
      reverseCurve: Curves.easeInCubic,
    );
  }

  @override
  void dispose() {
    _anim.dispose();
    _controller.dispose();
    _focusNode.dispose();
    super.dispose();
  }

  void _openSearch() {
    if (_open) return;
    setState(() => _open = true);
    _anim.forward().whenComplete(() {
      if (mounted && _open) _focusNode.requestFocus();
    });
  }

  void _closeSearch() {
    _focusNode.unfocus();
    _controller.clear();
    setState(() => _open = false);
    _anim.reverse();
    if (widget.searchQuery.isNotEmpty) widget.onSearchChanged('');
  }

  @override
  Widget build(BuildContext context) {
    return RepaintBoundary(
      child: Container(
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.96),
          border: const Border(
            bottom: BorderSide(color: Color(0xFFF1F5F9), width: 1),
          ),
          boxShadow: [
            BoxShadow(
              color: const Color(0xFF0F172A).withValues(alpha: 0.04),
              blurRadius: 10,
              offset: const Offset(0, 2),
            ),
          ],
        ),
        child: SafeArea(
          bottom: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
            child: SizedBox(
              height: 42,
              child: LayoutBuilder(
                builder: (context, constraints) {
                  const bagSpace = 46.0;
                  final expandedW = (constraints.maxWidth - bagSpace).clamp(
                    120.0,
                    constraints.maxWidth,
                  );
                  return AnimatedBuilder(
                    animation: _curve,
                    builder: (context, _) {
                      final t = _curve.value;
                      final headerOpacity = (1.0 - t * 2.2).clamp(0.0, 1.0);
                      final contentOpacity = ((t - 0.25) / 0.75).clamp(
                        0.0,
                        1.0,
                      );
                      final pillW = lerpDouble(38.0, expandedW, t)!;

                      return Stack(
                        alignment: Alignment.center,
                        children: [
                          Opacity(
                            opacity: headerOpacity,
                            child: Transform.translate(
                              offset: Offset(-12 * t, 0),
                              child: IgnorePointer(
                                ignoring: _open,
                                child: Row(
                                  children: [
                                    _circleBtn(
                                      Icons.arrow_back_rounded,
                                      () => RootShellScreen.handleBack(context),
                                    ),
                                    const SizedBox(width: 10),
                                    if (widget.logoUrl != null &&
                                        widget.logoUrl!.isNotEmpty) ...[
                                      Container(
                                        width: 30,
                                        height: 30,
                                        padding: const EdgeInsets.all(2),
                                        decoration: BoxDecoration(
                                          color: Colors.white,
                                          borderRadius: BorderRadius.circular(
                                            9,
                                          ),
                                          border: Border.all(
                                            color: const Color(0xFFE2E8F0),
                                          ),
                                        ),
                                        child: CachedNetworkImage(
                                          imageUrl: widget.logoUrl!,
                                          fit: BoxFit.contain,
                                          errorWidget: (_, _, _) =>
                                              const SizedBox.shrink(),
                                        ),
                                      ),
                                      const SizedBox(width: 8),
                                    ],
                                    Expanded(
                                      child: Column(
                                        mainAxisAlignment:
                                            MainAxisAlignment.center,
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Text(
                                            widget.title,
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: const TextStyle(
                                              fontSize: 15.5,
                                              fontWeight: FontWeight.w800,
                                              color: Color(0xFF0F172A),
                                            ),
                                          ),
                                          if (widget.subtitle.isNotEmpty)
                                            Text(
                                              widget.subtitle,
                                              maxLines: 1,
                                              overflow: TextOverflow.ellipsis,
                                              style: const TextStyle(
                                                fontSize: 11,
                                                fontWeight: FontWeight.w600,
                                                color: Color(0xFF64748B),
                                              ),
                                            ),
                                        ],
                                      ),
                                    ),
                                    const SizedBox(width: 8),
                                    _circleBtn(
                                      Icons.search_rounded,
                                      _openSearch,
                                    ),
                                    const SizedBox(width: bagSpace),
                                  ],
                                ),
                              ),
                            ),
                          ),
                          if (t > 0.001)
                            Positioned(
                              right: bagSpace,
                              top: 1,
                              bottom: 1,
                              child: IgnorePointer(
                                ignoring: !_open,
                                child: ClipRRect(
                                  borderRadius: BorderRadius.circular(20),
                                  child: Container(
                                    width: pillW,
                                    height: 40,
                                    decoration: BoxDecoration(
                                      color: Colors.white,
                                      borderRadius: BorderRadius.circular(20),
                                      border: Border.all(
                                        color: widget.accent.withValues(
                                          alpha: 0.25 + 0.25 * t,
                                        ),
                                        width: 1.15,
                                      ),
                                    ),
                                    child: OverflowBox(
                                      alignment: Alignment.centerLeft,
                                      minWidth: expandedW,
                                      maxWidth: expandedW,
                                      child: Row(
                                        children: [
                                          const SizedBox(width: 12),
                                          Icon(
                                            Icons.search_rounded,
                                            size: 18,
                                            color: widget.accent,
                                          ),
                                          const SizedBox(width: 8),
                                          Expanded(
                                            child: Opacity(
                                              opacity: contentOpacity,
                                              child: TextField(
                                                controller: _controller,
                                                focusNode: _focusNode,
                                                textAlignVertical:
                                                    TextAlignVertical.center,
                                                onChanged:
                                                    widget.onSearchChanged,
                                                cursorColor: widget.accent,
                                                style: const TextStyle(
                                                  fontSize: 13.5,
                                                  fontWeight: FontWeight.w600,
                                                ),
                                                decoration: InputDecoration(
                                                  hintText: tr(widget.searchHint),
                                                  filled: false,
                                                  border: InputBorder.none,
                                                  enabledBorder:
                                                      InputBorder.none,
                                                  focusedBorder:
                                                      InputBorder.none,
                                                  isCollapsed: true,
                                                  contentPadding:
                                                      const EdgeInsets.symmetric(
                                                        vertical: 10,
                                                      ),
                                                ),
                                              ),
                                            ),
                                          ),
                                          Opacity(
                                            opacity: contentOpacity,
                                            child: GestureDetector(
                                              behavior: HitTestBehavior.opaque,
                                              onTap: _closeSearch,
                                              child: Container(
                                                width: 28,
                                                height: 28,
                                                margin: const EdgeInsets.only(
                                                  right: 6,
                                                ),
                                                decoration: const BoxDecoration(
                                                  shape: BoxShape.circle,
                                                  color: Color(0xFFF1F5F9),
                                                ),
                                                child: const Icon(
                                                  Icons.close_rounded,
                                                  size: 15,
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
                            ),
                          Positioned(
                            right: 0,
                            child: Stack(
                              clipBehavior: Clip.none,
                              children: [
                                _circleBtn(
                                  Icons.shopping_bag_outlined,
                                  widget.onBagTap,
                                ),
                                if (widget.bagCount > 0)
                                  Positioned(
                                    top: -3,
                                    right: -3,
                                    child: Container(
                                      constraints: const BoxConstraints(
                                        minWidth: 18,
                                        minHeight: 18,
                                      ),
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 4,
                                      ),
                                      decoration: BoxDecoration(
                                        color: widget.accent,
                                        borderRadius: BorderRadius.circular(10),
                                        border: Border.all(
                                          color: Colors.white,
                                          width: 1.5,
                                        ),
                                      ),
                                      alignment: Alignment.center,
                                      child: Text(
                                        '${widget.bagCount}',
                                        style: const TextStyle(
                                          color: Colors.white,
                                          fontSize: 10,
                                          fontWeight: FontWeight.w900,
                                        ),
                                      ),
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        ],
                      );
                    },
                  );
                },
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _circleBtn(IconData icon, VoidCallback onTap) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Container(
        width: 38,
        height: 38,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: Colors.white.withValues(alpha: 0.90),
          border: Border.all(color: Colors.white, width: 1.2),
          boxShadow: [
            BoxShadow(
              color: const Color(0xFF0F172A).withValues(alpha: 0.08),
              blurRadius: 8,
              offset: const Offset(0, 2),
            ),
          ],
        ),
        child: Icon(icon, size: 19, color: const Color(0xFF0F172A)),
      ),
    );
  }
}

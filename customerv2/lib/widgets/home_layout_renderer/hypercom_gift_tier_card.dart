part of '../home_layout_renderer.dart';

class _HypercomGiftTierCard extends StatelessWidget {
  const _HypercomGiftTierCard({
    required this.theme,
    required this.minAmount,
    required this.maxAmount,
    required this.offerPrice,
    required this.selected,
    required this.unlocked,
    required this.onTap,
  });

  final String theme;
  final double minAmount;
  final double? maxAmount;
  final double offerPrice;
  final bool selected;
  final bool unlocked;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final rangeLabel = maxAmount == null || maxAmount! <= 0
        ? '${AppCurrency.symbol}${minAmount.round()}+'
        : '${AppCurrency.symbol}${minAmount.round()}–${AppCurrency.symbol}${maxAmount!.round()}';

    final (
      bgTop,
      bgMid,
      bgBottom,
      borderCol,
      glowCol,
      textCol,
    ) = switch (theme) {
      'pink' => (
        const Color(0xFFFFF5F9),
        const Color(0xFFFFDCEB),
        const Color(0xFFFFB8D4),
        const Color(0xFFF497BC),
        const Color(0xFFEC4899),
        const Color(0xFF8C001A),
      ),
      'green' => (
        const Color(0xFFF2FFF5),
        const Color(0xFFD6FDE0),
        const Color(0xFF9AF4A6),
        const Color(0xFF6EE082),
        const Color(0xFF10B981),
        const Color(0xFF0E6018),
      ),
      'purple' => (
        const Color(0xFFFAF5FF),
        const Color(0xFFEDE0FF),
        const Color(0xFFD4B0FF),
        const Color(0xFFB888F8),
        const Color(0xFF8B5CF6),
        const Color(0xFF4C1D95),
      ),
      'blue' => (
        const Color(0xFFF0F9FF),
        const Color(0xFFD4EEFE),
        const Color(0xFF8CD6FC),
        const Color(0xFF56C2F6),
        const Color(0xFF0EA5E9),
        const Color(0xFF0C4A6E),
      ),
      _ => (
        const Color(0xFFFFFDF0),
        const Color(0xFFFFF5C2),
        const Color(0xFFFFE27A),
        const Color(0xFFF1CA55),
        const Color(0xFFF59E0B),
        const Color(0xFF4C3200),
      ),
    };

    return GestureDetector(
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 220),
        curve: Curves.easeOutCubic,
        height: 164,
        transform: Matrix4.translationValues(0, selected ? -2.0 : 0.0, 0),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(18),
          boxShadow: [
            BoxShadow(
              color: (selected ? glowCol : Colors.black).withValues(
                alpha: selected ? 0.24 : 0.07,
              ),
              blurRadius: selected ? 14 : 8,
              spreadRadius: selected ? 0.5 : 0,
              offset: Offset(0, selected ? 6 : 3),
            ),
            if (selected)
              BoxShadow(
                color: Colors.white.withValues(alpha: 0.75),
                blurRadius: 1,
                spreadRadius: 1,
              ),
          ],
        ),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(18),
          child: Stack(
            children: [
              Positioned.fill(
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [
                        bgTop.withValues(alpha: 0.92),
                        bgMid.withValues(alpha: 0.86),
                        bgBottom.withValues(alpha: 0.94),
                      ],
                      stops: const [0.0, 0.52, 1.0],
                    ),
                  ),
                ),
              ),
              Positioned.fill(
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [
                        Colors.white.withValues(alpha: selected ? 0.68 : 0.52),
                        Colors.white.withValues(alpha: 0.14),
                        Colors.white.withValues(alpha: 0.0),
                        Colors.white.withValues(alpha: 0.22),
                      ],
                      stops: const [0.0, 0.35, 0.65, 1.0],
                    ),
                  ),
                ),
              ),
              Positioned(
                top: -22,
                left: -18,
                child: Container(
                  width: 78,
                  height: 78,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    gradient: RadialGradient(
                      colors: [
                        Colors.white.withValues(alpha: 0.65),
                        Colors.white.withValues(alpha: 0.0),
                      ],
                    ),
                  ),
                ),
              ),
              Positioned(
                top: 11,
                left: 6,
                right: 6,
                height: 62,
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.start,
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    SizedBox(
                      height: 14,
                      child: Center(
                        child: Text(
                          tr('SHOP FOR'),
                          maxLines: 1,
                          style: TextStyle(
                            fontSize: 9.5,
                            fontWeight: FontWeight.w800,
                            letterSpacing: 0.5,
                            color: Color(0xFF1E293B),
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(height: 2),
                    SizedBox(
                      height: 24,
                      child: Center(
                        child: FittedBox(
                          fit: BoxFit.scaleDown,
                          child: Text(
                            rangeLabel,
                            maxLines: 1,
                            style: TextStyle(
                              fontSize: maxAmount == null ? 16.5 : 13.0,
                              fontWeight: FontWeight.w900,
                              letterSpacing: -0.2,
                              color: textCol,
                            ),
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(height: 2),
                    SizedBox(
                      height: 14,
                      child: Center(
                        child: FittedBox(
                          fit: BoxFit.scaleDown,
                          child: Text(
                            tr('& GET GIFT AT {0}{1}', [AppCurrency.symbol, offerPrice.round()]),
                            maxLines: 1,
                            style: const TextStyle(
                              fontSize: 8.5,
                              fontWeight: FontWeight.w700,
                              letterSpacing: 0.1,
                              color: Color(0xFF334155),
                            ),
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const Positioned(
                left: 0,
                right: 0,
                bottom: 0,
                height: 82,
                child: Align(
                  alignment: Alignment.bottomCenter,
                  child: SizedBox(
                    height: 82,
                    width: 98,
                    child: CustomPaint(painter: _HypercomBlueGiftBoxPainter()),
                  ),
                ),
              ),
              Positioned.fill(
                child: IgnorePointer(
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(18),
                      border: Border.all(
                        color: selected
                            ? Colors.white.withValues(alpha: 0.95)
                            : Colors.white.withValues(alpha: 0.72),
                        width: selected ? 2.0 : 1.4,
                      ),
                    ),
                  ),
                ),
              ),
              Positioned.fill(
                child: IgnorePointer(
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(18),
                      border: Border.all(
                        color: selected
                            ? glowCol.withValues(alpha: 0.65)
                            : borderCol.withValues(alpha: 0.55),
                        width: selected ? 1.5 : 1.0,
                      ),
                    ),
                  ),
                ),
              ),
              if (selected)
                Positioned(
                  left: 16,
                  right: 16,
                  bottom: 2.5,
                  height: 3.0,
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(99),
                      color: glowCol,
                      boxShadow: [
                        BoxShadow(
                          color: glowCol.withValues(alpha: 0.65),
                          blurRadius: 6,
                          spreadRadius: 0.5,
                        ),
                      ],
                    ),
                  ),
                ),
              if (unlocked)
                Positioned(
                  top: 6,
                  right: 6,
                  child: Container(
                    width: 17,
                    height: 17,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: const Color(0xFF059669),
                      border: Border.all(color: Colors.white, width: 1.2),
                      boxShadow: const [
                        BoxShadow(
                          color: Color(0x33059669),
                          blurRadius: 4,
                          offset: Offset(0, 1),
                        ),
                      ],
                    ),
                    child: const Icon(
                      Icons.check,
                      size: 10.5,
                      color: Colors.white,
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

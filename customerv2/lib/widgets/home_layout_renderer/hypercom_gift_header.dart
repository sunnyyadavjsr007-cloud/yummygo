part of '../home_layout_renderer.dart';

class _HypercomGiftHeader extends StatelessWidget {
  const _HypercomGiftHeader({
    required this.title,
    required this.iconType,
    required this.badgeText,
    required this.headlineStyle,
    required this.customIcon,
    required this.showWings,
  });

  final String title;
  final String iconType;
  final String badgeText;
  final String headlineStyle;
  final String? customIcon;
  final bool showWings;

  @override
  Widget build(BuildContext context) {
    final is3d = headlineStyle != 'clean_bold';
    final isGold = iconType == 'gold_coin';

    final titleWidget = is3d
        ? Stack(
            children: [
              Transform.translate(
                offset: const Offset(0, 2.5),
                child: Text(
                  title.toUpperCase(),
                  style: TextStyle(
                    fontSize: 22,
                    fontWeight: FontWeight.w900,
                    letterSpacing: 0.4,
                    foreground: Paint()
                      ..style = PaintingStyle.stroke
                      ..strokeWidth = 5
                      ..color = const Color(0xFF111827),
                  ),
                ),
              ),
              Text(
                title.toUpperCase(),
                style: TextStyle(
                  fontSize: 22,
                  fontWeight: FontWeight.w900,
                  letterSpacing: 0.4,
                  foreground: Paint()
                    ..style = PaintingStyle.stroke
                    ..strokeWidth = 5
                    ..color = const Color(0xFF111827),
                ),
              ),
              Text(
                title.toUpperCase(),
                style: const TextStyle(
                  fontSize: 22,
                  fontWeight: FontWeight.w900,
                  letterSpacing: 0.4,
                  color: Colors.white,
                ),
              ),
            ],
          )
        : Text(
            title.toUpperCase(),
            style: const TextStyle(
              fontSize: 20,
              fontWeight: FontWeight.w900,
              letterSpacing: -0.2,
              color: Color(0xFF0F172A),
            ),
          );

    Widget? badgeWidget;
    if (iconType == 'silver_coin' || iconType == 'gold_coin') {
      badgeWidget = Container(
        width: 34,
        height: 34,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: isGold
                ? const [
                    Color(0xFFFEF9C3),
                    Color(0xFFF59E0B),
                    Color(0xFFB45309),
                  ]
                : const [
                    Color(0xFFFFFFFF),
                    Color(0xFFCBD5E1),
                    Color(0xFF64748B),
                  ],
          ),
          border: Border.all(
            color: isGold ? const Color(0xFFB45309) : const Color(0xFF475569),
            width: 1.5,
          ),
          boxShadow: const [
            BoxShadow(
              color: Color(0x40000000),
              blurRadius: 4,
              offset: Offset(0, 2),
            ),
          ],
        ),
        alignment: Alignment.center,
        child: Container(
          width: 26,
          height: 26,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            gradient: RadialGradient(
              center: const Alignment(-0.3, -0.3),
              colors: isGold
                  ? const [
                      Color(0xFFFFFBEB),
                      Color(0xFFFDE68A),
                      Color(0xFFD97706),
                    ]
                  : const [
                      Color(0xFFFFFFFF),
                      Color(0xFFE2E8F0),
                      Color(0xFF94A3B8),
                    ],
            ),
            border: Border.all(
              color: isGold ? const Color(0xFFF59E0B) : const Color(0xFF94A3B8),
              width: 1,
            ),
          ),
          alignment: Alignment.center,
          child: FittedBox(
            fit: BoxFit.scaleDown,
            child: Padding(
              padding: const EdgeInsets.all(2),
              child: Text(
                badgeText,
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w900,
                  color: isGold
                      ? const Color(0xFF78350F)
                      : const Color(0xFF1E293B),
                ),
              ),
            ),
          ),
        ),
      );
    } else if (iconType == 'custom_badge' &&
        customIcon != null &&
        customIcon!.isNotEmpty) {
      badgeWidget = ClipOval(
        child: SizedBox(
          width: 34,
          height: 34,
          child: CachedNetworkImage(imageUrl: customIcon!, fit: BoxFit.contain),
        ),
      );
    }

    Widget wing(bool left) => Expanded(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            height: 1.5,
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: left ? Alignment.centerLeft : Alignment.centerRight,
                end: left ? Alignment.centerRight : Alignment.centerLeft,
                colors: const [Color(0x00111827), Color(0xBF111827)],
              ),
            ),
          ),
          const SizedBox(height: 3),
          Padding(
            padding: EdgeInsets.only(left: left ? 16 : 0, right: left ? 0 : 16),
            child: Container(
              height: 1,
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: left ? Alignment.centerLeft : Alignment.centerRight,
                  end: left ? Alignment.centerRight : Alignment.centerLeft,
                  colors: const [Color(0x00111827), Color(0x73111827)],
                ),
              ),
            ),
          ),
        ],
      ),
    );

    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        if (showWings) ...[wing(true), const SizedBox(width: 10)],
        titleWidget,
        if (badgeWidget != null) ...[const SizedBox(width: 6), badgeWidget],
        if (showWings) ...[const SizedBox(width: 10), wing(false)],
      ],
    );
  }
}

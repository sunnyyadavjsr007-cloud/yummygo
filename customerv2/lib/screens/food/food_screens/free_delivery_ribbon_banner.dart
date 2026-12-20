part of '../food_screens.dart';

/// Sample-matched magenta "Free delivery on orders above ₹X" ribbon banner.
/// Only rendered when real backend free_delivery_threshold > 0.
class _FreeDeliveryRibbonBanner extends StatelessWidget {
  const _FreeDeliveryRibbonBanner({required this.threshold});
  final double threshold;

  @override
  Widget build(BuildContext context) {
    final amountStr = threshold % 1 == 0
        ? threshold.toInt().toString()
        : threshold.toStringAsFixed(0);
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 4),
      child: Row(
        children: [
          Container(
            width: 18,
            height: 2,
            color: const Color(0xFFF472B6).withValues(alpha: 0.65),
          ),
          const SizedBox(width: 6),
          Expanded(
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  colors: [Color(0xFFE6008C), Color(0xFFD9007B)],
                ),
                borderRadius: BorderRadius.circular(8),
                boxShadow: [
                  BoxShadow(
                    color: const Color(0xFFE6008C).withValues(alpha: 0.20),
                    blurRadius: 10,
                    offset: const Offset(0, 3),
                  ),
                ],
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Flexible(
                    child: Text(
                      tr('Free delivery on orders above {0}{1}', [AppCurrency.symbol, amountStr]),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 12.2,
                        fontWeight: FontWeight.w700,
                        letterSpacing: -0.1,
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  const Icon(
                    Icons.delivery_dining_rounded,
                    color: Colors.white,
                    size: 19,
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(width: 6),
          Container(
            width: 18,
            height: 2,
            color: const Color(0xFFF472B6).withValues(alpha: 0.65),
          ),
        ],
      ),
    );
  }
}

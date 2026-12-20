// lib/widgets/new_order_notification_dialog.dart
import 'dart:async';

import 'package:flutter/material.dart';
import '../models/order.dart';
import '../theme/foodflow_theme.dart';
import '../utils/currency_utils.dart';
import 'aurora/aurora.dart';

class NewOrderNotificationDialog extends StatefulWidget {
  final Order order;
  final FutureOr<void> Function() onAccept;
  final FutureOr<void> Function() onReject;

  const NewOrderNotificationDialog({
    Key? key,
    required this.order,
    required this.onAccept,
    required this.onReject,
  }) : super(key: key);

  @override
  State<NewOrderNotificationDialog> createState() =>
      _NewOrderNotificationDialogState();
}

class _NewOrderNotificationDialogState extends State<NewOrderNotificationDialog>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 420),
  )..forward();
  late final Animation<double> _in =
      CurvedAnimation(parent: _c, curve: Curves.easeOutCubic);

  bool _isAccepting = false;
  bool _isRejecting = false;
  bool get _isBusy => _isAccepting || _isRejecting;

  String _earningText(BuildContext context) {
    final earning = formatCurrency(context, widget.order.driverEarningAmount);
    if (widget.order.driverIncentiveAmount > 0) {
      return '$earning + ${formatCurrency(context, widget.order.driverIncentiveAmount)} incentive';
    }
    return earning;
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final order = widget.order;
    final accent = foodflow.orange;
    final accentLight = Color.lerp(accent, Colors.white, 0.24)!;

    return Dialog(
      backgroundColor: Colors.transparent,
      insetPadding: const EdgeInsets.all(16),
      child: FadeTransition(
        opacity: _in,
        child: ScaleTransition(
          scale: Tween<double>(begin: 0.93, end: 1).animate(_in),
          child: Container(
            decoration: BoxDecoration(
              color: foodflow.surfaceColor,
              borderRadius: BorderRadius.circular(24),
              border: Border.all(
                color: accent.withOpacity(0.18),
                width: 1.3,
              ),
              boxShadow: [
                BoxShadow(
                  color: const Color(0xFF0F172A).withOpacity(0.18),
                  blurRadius: 36,
                  offset: const Offset(0, 14),
                ),
              ],
            ),
            clipBehavior: Clip.antiAlias,
            child: Stack(
              children: [
                // Customer-Login-matched subtle ambient radial glow orb
                Positioned(
                  top: -70,
                  right: -50,
                  child: IgnorePointer(
                    child: Container(
                      width: 210,
                      height: 210,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        gradient: RadialGradient(
                          colors: [
                            accent.withOpacity(0.18),
                            accent.withOpacity(0.0),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
                SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(20, 22, 20, 20),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      // Floating Customer-Login-style brand emblem
                      FloatBob(
                        amplitude: 5,
                        child: Container(
                          width: 64,
                          height: 64,
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(20),
                            gradient: LinearGradient(
                              begin: Alignment.topLeft,
                              end: Alignment.bottomRight,
                              colors: [accentLight, accent],
                            ),
                            boxShadow: [
                              BoxShadow(
                                color: accent.withOpacity(0.32),
                                blurRadius: 20,
                                offset: const Offset(0, 9),
                              ),
                            ],
                          ),
                          child: const Icon(
                            Icons.notifications_active_rounded,
                            color: Colors.white,
                            size: 29,
                          ),
                        ),
                      ),
                      const SizedBox(height: 16),
                      AuroraEntrance(
                        delay: const Duration(milliseconds: 60),
                        child: Text(
                          'New delivery request',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontSize: 20,
                            fontWeight: FontWeight.w800,
                            letterSpacing: -0.3,
                            color: foodflow.ink,
                          ),
                        ),
                      ),
                      const SizedBox(height: 8),
                      AuroraEntrance(
                        delay: const Duration(milliseconds: 110),
                        child: BrandStatusPill(
                          label: 'Earn ${_earningText(context)}',
                          icon: Icons.payments_rounded,
                          color: foodflow.success,
                        ),
                      ),
                      const SizedBox(height: 18),
                      AuroraEntrance(
                        delay: const Duration(milliseconds: 160),
                        child: Container(
                          padding: const EdgeInsets.all(14),
                          decoration: foodflow.softSurface(radius: 16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      'Order #${order.orderNumber}',
                                      style: TextStyle(
                                        fontSize: 14.5,
                                        fontWeight: FontWeight.w800,
                                        color: foodflow.ink,
                                      ),
                                    ),
                                  ),
                                  _meta(
                                    order.isCodPayment
                                        ? Icons.payments_outlined
                                        : Icons.credit_card_outlined,
                                    order.isCodPayment ? 'COD' : 'Prepaid',
                                  ),
                                  const SizedBox(width: 10),
                                  _meta(
                                    Icons.shopping_bag_outlined,
                                    '${order.items.length} item${order.items.length == 1 ? '' : 's'}',
                                  ),
                                ],
                              ),
                              const SizedBox(height: 14),
                              _row(
                                Icons.storefront_rounded,
                                accent,
                                order.restaurant?.name ?? 'Pickup',
                                order.restaurant?.address ?? '',
                              ),
                              Padding(
                                padding: const EdgeInsets.only(left: 15),
                                child: SizedBox(
                                  height: 16,
                                  child: VerticalDivider(
                                    color: foodflow.line,
                                    thickness: 2,
                                    width: 2,
                                  ),
                                ),
                              ),
                              _row(
                                Icons.location_on_rounded,
                                foodflow.success,
                                order.customerName,
                                order.deliveryAddress,
                              ),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 18),
                      AuroraEntrance(
                        delay: const Duration(milliseconds: 220),
                        child: Row(
                          children: [
                            Expanded(
                              child: PressScale(
                                enabled: !_isBusy,
                                child: OutlinedButton(
                                  onPressed: _isBusy ? null : _reject,
                                  style: OutlinedButton.styleFrom(
                                    foregroundColor: foodflow.inkSoft,
                                    side: BorderSide(color: foodflow.line, width: 1.2),
                                    minimumSize: const Size.fromHeight(50),
                                    shape: RoundedRectangleBorder(
                                      borderRadius: BorderRadius.circular(16),
                                    ),
                                  ),
                                  child: _isRejecting
                                      ? const SizedBox(
                                          width: 18,
                                          height: 18,
                                          child: CircularProgressIndicator(
                                            strokeWidth: 2,
                                          ),
                                        )
                                      : const Text(
                                          'Reject',
                                          style: TextStyle(fontWeight: FontWeight.w700),
                                        ),
                                ),
                              ),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              flex: 2,
                              child: PressScale(
                                enabled: !_isBusy,
                                child: Container(
                                  height: 50,
                                  decoration: BoxDecoration(
                                    borderRadius: BorderRadius.circular(16),
                                    boxShadow: [
                                      BoxShadow(
                                        color: foodflow.success.withOpacity(0.28),
                                        blurRadius: 14,
                                        offset: const Offset(0, 5),
                                      ),
                                    ],
                                  ),
                                  child: FilledButton(
                                    onPressed: _isBusy ? null : _accept,
                                    style: FilledButton.styleFrom(
                                      backgroundColor: foodflow.success,
                                      elevation: 0,
                                      minimumSize: const Size.fromHeight(50),
                                      shape: RoundedRectangleBorder(
                                        borderRadius: BorderRadius.circular(16),
                                      ),
                                    ),
                                    child: _isAccepting
                                        ? const SizedBox(
                                            width: 18,
                                            height: 18,
                                            child: CircularProgressIndicator(
                                              strokeWidth: 2,
                                              color: Colors.white,
                                            ),
                                          )
                                        : const Text(
                                            'Accept delivery',
                                            style: TextStyle(
                                              fontSize: 14.5,
                                              fontWeight: FontWeight.w800,
                                            ),
                                          ),
                                  ),
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _accept() async {
    setState(() => _isAccepting = true);
    await widget.onAccept();
    if (!mounted) return;
    Navigator.pop(context);
  }

  Future<void> _reject() async {
    setState(() => _isRejecting = true);
    await widget.onReject();
    if (!mounted) return;
    Navigator.pop(context);
  }

  Widget _row(IconData icon, Color color, String title, String subtitle) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Container(
          width: 30,
          height: 30,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: color.withOpacity(0.12),
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: color.withOpacity(0.20)),
          ),
          child: Icon(icon, size: 16, color: color),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 13.5,
                  fontWeight: FontWeight.w800,
                  color: foodflow.ink,
                ),
              ),
              if (subtitle.trim().isNotEmpty)
                Text(
                  subtitle,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(fontSize: 12, color: foodflow.muted),
                ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _meta(IconData icon, String label) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 14, color: foodflow.faint),
        const SizedBox(width: 4),
        Text(
          label,
          style: TextStyle(
            fontSize: 12,
            fontWeight: FontWeight.w700,
            color: foodflow.muted,
          ),
        ),
      ],
    );
  }
}

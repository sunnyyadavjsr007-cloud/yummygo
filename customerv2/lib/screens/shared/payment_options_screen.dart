import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../l10n/tr.dart';
import '../../models/order_models.dart';
import '../../providers/app_shell_provider.dart';
import '../../providers/cart_provider.dart';
import 'orders_tracking_screens.dart';

const _bg = Color(0xFFF4F5F7);
const _muted = Color(0xFF7E808C);
const _secondary = Color(0xFF535665);
const _divider = Color(0xFFECEEF2);
const _danger = Color(0xFFE43B4F);

/// Display name for a payment method key.
String paymentLabel(String key) => switch (key) {
  'cod' => tr('Cash on Delivery'),
  'wallet' => tr('Wallet'),
  'razorpay' => tr('UPI / Cards / Netbanking'),
  _ => key.isEmpty ? '' : key[0].toUpperCase() + key.substring(1),
};

bool isOnlineMethod(String key) => key != 'cod' && key != 'wallet';

/// Gateways the customer app can actually drive. The admin may enable others; they are only offered once supported.
const _supportedGateways = ['razorpay'];

/// Lets the customer choose how to pay, from what the admin has enabled. Pops with the chosen method key.
class PaymentOptionsScreen extends StatefulWidget {
  const PaymentOptionsScreen({
    super.key,
    required this.selected,
    required this.total,
    required this.itemCount,
  });

  final String selected;
  final double total;
  final int itemCount;

  @override
  State<PaymentOptionsScreen> createState() => _PaymentOptionsScreenState();
}

class _PaymentOptionsScreenState extends State<PaymentOptionsScreen> {
  late String _selected = widget.selected;
  double? _wallet;

  @override
  void initState() {
    super.initState();
    _loadWallet();
  }

  Future<void> _loadWallet() async {
    if (!ApiClient.isAuthenticated) return;
    try {
      final res = await ApiClient.get('/wallet');
      final data = res['data'] is Map ? res['data'] as Map : res;
      final w = data['wallet'] is Map ? data['wallet'] as Map : data;
      if (mounted) {
        setState(
          () => _wallet = double.tryParse('${w['balance'] ?? 0}') ?? 0,
        );
      }
    } catch (_) {}
  }

  @override
  Widget build(BuildContext context) {
    final shell = context.watch<AppShellProvider>();
    final accent = shell.activeService.headerColor;
    final gateways = shell.paymentGateways
        .where(_supportedGateways.contains)
        .toList();
    final walletOk = _wallet != null && _wallet! >= widget.total;

    Widget section(String t) => Padding(
      padding: const EdgeInsets.fromLTRB(2, 20, 0, 10),
      child: Text(
        t,
        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w900),
      ),
    );

    Widget tile({
      required String key,
      required IconData icon,
      required Color color,
      required String title,
      String? subtitle,
      bool enabled = true,
    }) {
      final sel = _selected == key;
      return ListTile(
        enabled: enabled,
        onTap: () => setState(() => _selected = key),
        leading: Container(
          width: 38,
          height: 38,
          decoration: BoxDecoration(
            color: color.withValues(alpha: 0.12),
            borderRadius: BorderRadius.circular(10),
          ),
          child: Icon(icon, color: color, size: 20),
        ),
        title: Text(
          title,
          style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14.5),
        ),
        subtitle: subtitle == null
            ? null
            : Text(subtitle, style: const TextStyle(fontSize: 12.5)),
        trailing: Icon(
          sel ? Icons.check_circle_rounded : Icons.radio_button_unchecked_rounded,
          color: sel ? accent : _muted,
        ),
      );
    }

    Widget group(List<Widget> children) => Container(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
      ),
      child: Column(
        children: [
          for (var i = 0; i < children.length; i++) ...[
            if (i > 0) const Divider(height: 1, indent: 64, color: _divider),
            children[i],
          ],
        ],
      ),
    );

    final online = [
      for (final g in gateways)
        tile(
          key: g,
          icon: Icons.credit_card_rounded,
          color: const Color(0xFF1A73E8),
          title: paymentLabel(g),
          subtitle: tr('Pay securely now with UPI, cards or netbanking'),
        ),
    ];
    final other = [
      tile(
        key: 'wallet',
        icon: Icons.account_balance_wallet_rounded,
        color: const Color(0xFFEA0C12),
        title: tr('Wallet'),
        subtitle: _wallet == null
            ? tr('Checking balance…')
            : '${tr('Balance')}: ${AppTheme.formatMoney(_wallet!)}${walletOk ? '' : ' · ${tr('insufficient')}'}',
        enabled: _wallet == null || walletOk,
      ),
      if (shell.codEnabled)
        tile(
          key: 'cod',
          icon: Icons.payments_outlined,
          color: const Color(0xFF1BA672),
          title: tr('Cash on Delivery'),
          subtitle: tr('Pay in cash or UPI at your doorstep'),
        ),
    ];

    return Scaffold(
      backgroundColor: _bg,
      appBar: AppBar(
        backgroundColor: Colors.white,
        foregroundColor: AppTheme.ink,
        elevation: 0,
        scrolledUnderElevation: 0,
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              tr('Payment Options'),
              style: const TextStyle(fontWeight: FontWeight.w900, fontSize: 17),
            ),
            Text(
              '${widget.itemCount} ${tr('item')} • ${tr('Total')}: ${AppTheme.formatMoney(widget.total)}',
              style: const TextStyle(
                fontSize: 12.5,
                color: _secondary,
                fontWeight: FontWeight.w500,
              ),
            ),
          ],
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
        children: [
          if (online.isNotEmpty) ...[
            section(tr('Pay online')),
            group(online),
          ],
          section(tr('More payment options')),
          group(other),
          if (online.isEmpty && !shell.codEnabled && _wallet == null)
            const SizedBox.shrink(),
        ],
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
          child: SizedBox(
            height: 52,
            child: FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: accent,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(14),
                ),
              ),
              onPressed: _selected.isEmpty
                  ? null
                  : () => Navigator.of(context).pop(_selected),
              child: Text(
                '${tr('Continue with')} ${paymentLabel(_selected)}',
                style: const TextStyle(fontWeight: FontWeight.w900),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Runs the checkout. For online payments the order is created by the server only after the gateway payment has been
/// verified, so closing the payment sheet or a failed payment never leaves an order behind.
class PlacingOrderScreen extends StatefulWidget {
  const PlacingOrderScreen({
    super.key,
    required this.address,
    required this.paymentMethod,
    this.instructions,
    this.scheduledFor,
    this.phone,
  });

  final AddressModel? address;
  final String paymentMethod;
  final String? instructions;
  final DateTime? scheduledFor;
  final String? phone;

  @override
  State<PlacingOrderScreen> createState() => _PlacingOrderScreenState();
}

class _PlacingOrderScreenState extends State<PlacingOrderScreen>
    with SingleTickerProviderStateMixin {
  late final AnimationController _arc = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1600),
  )..repeat();
  String? _error;
  bool _running = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _run());
  }

  @override
  void dispose() {
    _arc.dispose();
    super.dispose();
  }

  Future<void> _run() async {
    if (_running) return;
    _running = true;
    setState(() => _error = null);
    final cart = context.read<CartProvider>();
    try {
      final orders = await cart.placeOrders(
        address: widget.address,
        paymentMethod: widget.paymentMethod,
        instructions: widget.instructions,
        scheduledFor: widget.scheduledFor,
        customerPhone: widget.phone,
      );
      if (!mounted) return;
      final nav = Navigator.of(context);
      final messenger = ScaffoldMessenger.of(context);
      if (orders.length == 1) {
        nav.pushReplacement(
          MaterialPageRoute(
            builder: (_) => OrderTrackingScreen(order: orders.first),
          ),
        );
      } else {
        nav.pushReplacement(
          MaterialPageRoute(builder: (_) => const OrdersScreen()),
        );
        messenger.showSnackBar(
          SnackBar(
            content: Text(
              tr('{0} orders placed, one per restaurant.', [orders.length]),
            ),
          ),
        );
      }
    } catch (e) {
      if (mounted) {
        setState(
          () => _error = e is ApiException
              ? e.message
              : e.toString().replaceFirst('Exception: ', ''),
        );
      }
    } finally {
      _running = false;
    }
  }

  @override
  Widget build(BuildContext context) {
    final accent = context.watch<AppShellProvider>().activeService.headerColor;
    final online = isOnlineMethod(widget.paymentMethod);
    final addr = widget.address;

    return PopScope(
      canPop: _error != null,
      child: Scaffold(
        backgroundColor: Colors.white,
        body: SafeArea(
          child: Center(
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 32),
              child: _error != null
                  ? Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Container(
                          width: 64,
                          height: 64,
                          decoration: BoxDecoration(
                            color: _danger.withValues(alpha: 0.1),
                            shape: BoxShape.circle,
                          ),
                          child: const Icon(
                            Icons.error_outline_rounded,
                            color: _danger,
                            size: 34,
                          ),
                        ),
                        const SizedBox(height: 16),
                        Text(
                          online ? tr('Payment not completed') : tr('Could not place order'),
                          style: const TextStyle(
                            fontSize: 20,
                            fontWeight: FontWeight.w900,
                          ),
                        ),
                        const SizedBox(height: 8),
                        Text(
                          _error!,
                          textAlign: TextAlign.center,
                          style: const TextStyle(color: _secondary, fontSize: 14),
                        ),
                        const SizedBox(height: 8),
                        if (online)
                          Text(
                            tr('No order has been placed.'),
                            style: const TextStyle(color: _muted, fontSize: 12.5),
                          ),
                        const SizedBox(height: 22),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            OutlinedButton(
                              onPressed: () => Navigator.of(context).pop(),
                              child: Text(tr('Back to Cart')),
                            ),
                            const SizedBox(width: 12),
                            FilledButton(
                              style: FilledButton.styleFrom(
                                backgroundColor: accent,
                              ),
                              onPressed: _run,
                              child: Text(tr('Retry')),
                            ),
                          ],
                        ),
                      ],
                    )
                  : Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        SizedBox(
                          width: 176,
                          height: 176,
                          child: Stack(
                            alignment: Alignment.center,
                            children: [
                              Container(
                                width: 158,
                                height: 158,
                                decoration: const BoxDecoration(
                                  color: Color(0xFFECEFF3),
                                  shape: BoxShape.circle,
                                ),
                                child: CustomPaint(painter: _GridPainter()),
                              ),
                              AnimatedBuilder(
                                animation: _arc,
                                builder: (_, _) => Transform.rotate(
                                  angle: _arc.value * 2 * math.pi,
                                  child: CustomPaint(
                                    size: const Size(172, 172),
                                    painter: _ArcPainter(accent),
                                  ),
                                ),
                              ),
                              Container(
                                width: 52,
                                height: 52,
                                decoration: const BoxDecoration(
                                  color: Color(0xFF2D3138),
                                  shape: BoxShape.circle,
                                ),
                                child: Icon(
                                  online
                                      ? Icons.lock_rounded
                                      : Icons.near_me_rounded,
                                  color: Colors.white,
                                  size: 26,
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 28),
                        Text(
                          online
                              ? tr('Complete your payment')
                              : tr('Placing order to'),
                          style: const TextStyle(
                            fontSize: 17,
                            fontWeight: FontWeight.w500,
                          ),
                        ),
                        const SizedBox(height: 8),
                        Text(
                          addr?.label ?? tr('your location'),
                          style: const TextStyle(
                            fontSize: 22,
                            fontWeight: FontWeight.w900,
                          ),
                        ),
                        if (addr != null) ...[
                          const SizedBox(height: 8),
                          Text(
                            addr.addressLine,
                            textAlign: TextAlign.center,
                            maxLines: 3,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontSize: 14,
                              color: _secondary,
                              height: 1.4,
                            ),
                          ),
                        ],
                        if (online) ...[
                          const SizedBox(height: 14),
                          Text(
                            tr('Your order is placed only after the payment is confirmed.'),
                            textAlign: TextAlign.center,
                            style: const TextStyle(color: _muted, fontSize: 12.5),
                          ),
                        ],
                      ],
                    ),
            ),
          ),
        ),
      ),
    );
  }
}

class _GridPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final p = Paint()
      ..color = Colors.white
      ..strokeWidth = 7
      ..strokeCap = StrokeCap.round;
    canvas.drawLine(
      Offset(size.width * 0.2, 0),
      Offset(size.width * 0.55, size.height),
      p,
    );
    canvas.drawLine(
      Offset(0, size.height * 0.62),
      Offset(size.width, size.height * 0.35),
      p,
    );
    canvas.drawLine(
      Offset(size.width * 0.72, 0),
      Offset(size.width * 0.85, size.height),
      p..strokeWidth = 5,
    );
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class _ArcPainter extends CustomPainter {
  _ArcPainter(this.color);
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final p = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 5.5
      ..strokeCap = StrokeCap.round;
    canvas.drawArc(
      Rect.fromLTWH(4, 4, size.width - 8, size.height - 8),
      -math.pi * 0.65,
      math.pi * 1.15,
      false,
      p,
    );
  }

  @override
  bool shouldRepaint(covariant _ArcPainter old) => old.color != color;
}

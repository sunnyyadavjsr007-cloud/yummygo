import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../models/order_models.dart';
import '../../providers/app_shell_provider.dart';
import '../../providers/cart_provider.dart';
import '../auth/auth_screens.dart';
import 'address_book_screen.dart';
import 'payment_options_screen.dart';
import '../../l10n/tr.dart';

/// Solid opaque Toing + HyperCom checkout screen wired to POST /api/coupons/validate & POST /api/orders.
class CartCheckoutScreen extends StatefulWidget {
  const CartCheckoutScreen({super.key});

  @override
  State<CartCheckoutScreen> createState() => _CartCheckoutScreenState();
}

class _CartCheckoutScreenState extends State<CartCheckoutScreen> {
  final _couponCtrl = TextEditingController();
  final _notesCtrl = TextEditingController();
  String _paymentMethod = 'cod';
  String _quoteKey = '';

  // Service-specific choices: Quick has delivery timing + leave-at-door, Food has cutlery + timing.
  DateTime? _scheduledFor; // null = deliver now
  bool _noCutlery = true;
  bool _leaveAtDoor = false;

  Future<void> _pickSchedule(Color accent) async {
    final now = DateTime.now();
    final day = await showDatePicker(
      context: context,
      initialDate: _scheduledFor ?? now,
      firstDate: now,
      lastDate: now.add(const Duration(days: 6)),
    );
    if (day == null || !mounted) return;
    final time = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.fromDateTime(
        _scheduledFor ?? now.add(const Duration(hours: 1)),
      ),
    );
    if (time == null) return;
    final at = DateTime(day.year, day.month, day.day, time.hour, time.minute);
    if (at.isBefore(now.add(const Duration(minutes: 20)))) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(tr('Pick a time at least 20 minutes from now.')),
          ),
        );
      }
      return;
    }
    setState(() => _scheduledFor = at);
  }

  @override
  void initState() {
    super.initState();
    // Start on a method the admin has actually enabled.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final shell = context.read<AppShellProvider>();
      if (!shell.codEnabled && _paymentMethod == 'cod') {
        final online = shell.paymentGateways.where((g) => g == 'razorpay');
        setState(() => _paymentMethod = online.isNotEmpty ? online.first : 'wallet');
      }
    });
  }

  @override
  void dispose() {
    _couponCtrl.dispose();
    _notesCtrl.dispose();
    super.dispose();
  }

  Future<void> _placeOrder() async {
    if (!ApiClient.isAuthenticated) {
      final loggedIn = await Navigator.of(
        context,
      ).push<bool>(MaterialPageRoute(builder: (_) => const LoginScreen()));
      if (loggedIn != true || !mounted) return;
    }

    final cart = context.read<CartProvider>();
    final shell = context.read<AppShellProvider>();
    if (shell.selectedAddress == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(tr('Choose a delivery address first.'))),
      );
      return;
    }
    // What the customer chose for this service is passed to the store as instructions.
    final extras = <String>[
      if (cart.serviceType == 'food' && _noCutlery) tr('Don\'t send cutlery'),
      if (cart.serviceType != 'food' && _leaveAtDoor)
        tr('Leave the order at the door'),
    ];
    final note = _notesCtrl.text.trim();
    final instructions = [if (note.isNotEmpty) note, ...extras].join(' | ');
    // The placing screen takes over: COD / wallet create the order straight away, online payments create it only
    // after the gateway payment has been verified by the server.
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => PlacingOrderScreen(
          address: shell.selectedAddress,
          paymentMethod: _paymentMethod,
          instructions: instructions,
          scheduledFor: _scheduledFor,
        ),
      ),
    );
  }

  Future<void> _choosePayment(CartProvider cart) async {
    final picked = await Navigator.of(context).push<String>(
      MaterialPageRoute(
        builder: (_) => PaymentOptionsScreen(
          selected: _paymentMethod,
          total: cart.toPay,
          itemCount: cart.itemCount,
        ),
      ),
    );
    if (picked != null && mounted) setState(() => _paymentMethod = picked);
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>();
    final shell = context.watch<AppShellProvider>();
    final isFood = cart.serviceType == 'food';
    final qKey = '${shell.selectedAddress?.id}|${cart.itemCount}|${cart.subtotal}|${cart.couponCode}';
    if (qKey != _quoteKey) {
      _quoteKey = qKey;
      WidgetsBinding.instance.addPostFrameCallback(
        (_) => mounted ? cart.refreshQuote(shell.selectedAddress) : null,
      );
    }
    final q = cart.quote;
    final accent = isFood ? AppTheme.foodCoral : AppTheme.qcGreen;

    return Scaffold(
      backgroundColor: const Color(0xFFF6F7FB),
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        elevation: 0.5,
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              isFood ? tr('Food Cart & Checkout') : tr('Your Bag & Checkout'),
              style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w900),
            ),
            if (cart.itemCount > 0)
              Text(
                tr('{0} item{1} · {2}', [cart.itemCount, cart.itemCount == 1 ? '' : 's', isFood ? '20-25 mins' : '10-15 mins']),
                style: const TextStyle(fontSize: 11, color: AppTheme.muted),
              ),
          ],
        ),
      ),
      body: cart.lines.isEmpty
          ? Center(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    isFood
                        ? Icons.fastfood_outlined
                        : Icons.shopping_bag_outlined,
                    size: 56,
                    color: AppTheme.muted.withValues(alpha: 0.45),
                  ),
                  const SizedBox(height: 12),
                  Text(
                    tr('Your bag is empty'),
                    style: TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w800,
                      color: AppTheme.ink,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    tr('Add items to start an order'),
                    style: TextStyle(color: AppTheme.muted, fontSize: 13),
                  ),
                ],
              ),
            )
          : ListView(
              padding: const EdgeInsets.fromLTRB(14, 12, 14, 24),
              children: [
                // 1. Delivery ETA & Address Card (Toing / HyperCom style)
                Container(
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(color: AppTheme.border),
                  ),
                  child: Column(
                    children: [
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 14,
                          vertical: 10,
                        ),
                        decoration: BoxDecoration(
                          color: accent.withValues(alpha: 0.08),
                          borderRadius: const BorderRadius.vertical(
                            top: Radius.circular(17),
                          ),
                        ),
                        child: Row(
                          children: [
                            Icon(Icons.bolt_rounded, size: 18, color: accent),
                            const SizedBox(width: 6),
                            Text(
                              isFood
                                  ? tr('Delivery in 20-25 mins')
                                  : tr('Express delivery in 10-15 mins'),
                              style: TextStyle(
                                fontWeight: FontWeight.w900,
                                fontSize: 13,
                                color: accent,
                              ),
                            ),
                          ],
                        ),
                      ),
                      ListTile(
                        leading: Container(
                          width: 38,
                          height: 38,
                          decoration: BoxDecoration(
                            color: accent.withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: Icon(Icons.location_on_rounded, color: accent),
                        ),
                        title: Text(
                          shell.selectedAddress?.label ??
                              tr('Select Delivery Address'),
                          style: const TextStyle(
                            fontWeight: FontWeight.w800,
                            fontSize: 14,
                          ),
                        ),
                        subtitle: Text(
                          shell.selectedAddress?.addressLine ??
                              tr('Tap to choose your delivery location'),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(fontSize: 12),
                        ),
                        trailing: Text(
                          tr('Change'),
                          style: TextStyle(
                            color: accent,
                            fontWeight: FontWeight.w800,
                            fontSize: 12.5,
                          ),
                        ),
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute(
                            builder: (_) => const AddressBookScreen(),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),

                // 2. Cart Items Card
                Container(
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(color: AppTheme.border),
                  ),
                  child: Column(
                    children: [
                      if (isFood && cart.groups.length > 1)
                        for (final g in cart.groups.entries) ...[
                          Container(
                            width: double.infinity,
                            padding: const EdgeInsets.fromLTRB(14, 10, 14, 6),
                            color: accent.withValues(alpha: 0.06),
                            child: Text(
                              tr('{0} · separate order', [g.value.first.product.restaurantName ?? 'Restaurant']),
                              style: TextStyle(
                                fontWeight: FontWeight.w900,
                                fontSize: 12.5,
                                color: accent,
                              ),
                            ),
                          ),
                          for (final line in g.value)
                            _CartLineRow(
                              line: line,
                              accent: accent,
                              isFood: isFood,
                              onChange: (q) => cart.setQuantity(
                                line.product,
                                q,
                                serviceType: cart.serviceType,
                              ),
                            ),
                        ]
                      else
                        for (int i = 0; i < cart.lines.length; i++) ...[
                          if (i > 0)
                            const Divider(height: 1, indent: 14, endIndent: 14),
                          _CartLineRow(
                            line: cart.lines[i],
                            accent: accent,
                            isFood: isFood,
                            onChange: (q) => cart.setQuantity(
                              cart.lines[i].product,
                              q,
                              serviceType: cart.serviceType,
                            ),
                          ),
                        ],
                      const Divider(height: 1),
                      InkWell(
                        onTap: () => Navigator.of(context).pop(),
                        borderRadius: const BorderRadius.vertical(
                          bottom: Radius.circular(18),
                        ),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 14,
                            vertical: 12,
                          ),
                          child: Row(
                            children: [
                              Icon(
                                Icons.add_circle_outline_rounded,
                                size: 18,
                                color: accent,
                              ),
                              const SizedBox(width: 8),
                              Text(
                                tr('Add more items'),
                                style: TextStyle(
                                  fontWeight: FontWeight.w800,
                                  fontSize: 13,
                                  color: accent,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),

                // 3. Coupon & Offers Card
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(color: AppTheme.border),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Icon(
                            Icons.local_offer_rounded,
                            size: 17,
                            color: Color(0xFFD81B60),
                          ),
                          SizedBox(width: 6),
                          Text(
                            tr('Apply Coupon'),
                            style: TextStyle(
                              fontWeight: FontWeight.w900,
                              fontSize: 14,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          Expanded(
                            child: TextField(
                              controller: _couponCtrl,
                              textCapitalization: TextCapitalization.characters,
                              decoration: InputDecoration(
                                hintText: tr('Enter promo code'),
                                filled: true,
                                fillColor: const Color(0xFFF8FAFC),
                                contentPadding: const EdgeInsets.symmetric(
                                  horizontal: 12,
                                  vertical: 10,
                                ),
                                border: OutlineInputBorder(
                                  borderRadius: BorderRadius.circular(12),
                                  borderSide: const BorderSide(
                                    color: AppTheme.border,
                                  ),
                                ),
                                isDense: true,
                              ),
                            ),
                          ),
                          const SizedBox(width: 8),
                          FilledButton(
                            onPressed: () async {
                              final err = await cart.applyCoupon(
                                _couponCtrl.text,
                              );
                              if (err != null && context.mounted) {
                                ScaffoldMessenger.of(
                                  context,
                                ).showSnackBar(SnackBar(content: Text(err)));
                              }
                            },
                            style: FilledButton.styleFrom(
                              backgroundColor: accent,
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(12),
                              ),
                            ),
                            child: Text(
                              tr('APPLY'),
                              style: TextStyle(fontWeight: FontWeight.w900),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),

                // 3b. This service's own options
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(color: AppTheme.border),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        isFood ? tr('Delivery time') : tr('Delivery option'),
                        style: const TextStyle(
                          fontWeight: FontWeight.w900,
                          fontSize: 14,
                        ),
                      ),
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          ChoiceChip(
                            avatar: Icon(
                              isFood
                                  ? Icons.delivery_dining_rounded
                                  : Icons.bolt_rounded,
                              size: 16,
                            ),
                            label: Text(
                              isFood
                                  ? tr('As soon as possible · 20-25 mins')
                                  : tr('Express · 10-15 mins'),
                            ),
                            selected: _scheduledFor == null,
                            selectedColor: accent.withValues(alpha: 0.14),
                            onSelected: (_) =>
                                setState(() => _scheduledFor = null),
                          ),
                          ChoiceChip(
                            avatar: const Icon(
                              Icons.schedule_rounded,
                              size: 16,
                            ),
                            label: Text(
                              _scheduledFor == null
                                  ? tr('Schedule for later')
                                  : tr('Scheduled · {0}/{1} {2}', [_scheduledFor!.day, _scheduledFor!.month, TimeOfDay.fromDateTime(_scheduledFor!).format(context)]),
                            ),
                            selected: _scheduledFor != null,
                            selectedColor: accent.withValues(alpha: 0.14),
                            onSelected: (_) => _pickSchedule(accent),
                          ),
                        ],
                      ),
                      const SizedBox(height: 6),
                      if (isFood)
                        SwitchListTile(
                          contentPadding: EdgeInsets.zero,
                          dense: true,
                          activeThumbColor: accent,
                          title: Text(
                            tr('Don\'t send cutlery'),
                            style: TextStyle(
                              fontWeight: FontWeight.w700,
                              fontSize: 13,
                            ),
                          ),
                          subtitle: Text(
                            tr('Help reduce plastic waste'),
                            style: TextStyle(fontSize: 11),
                          ),
                          value: _noCutlery,
                          onChanged: (v) => setState(() => _noCutlery = v),
                        )
                      else
                        SwitchListTile(
                          contentPadding: EdgeInsets.zero,
                          dense: true,
                          activeThumbColor: accent,
                          title: Text(
                            tr('Leave at the door'),
                            style: TextStyle(
                              fontWeight: FontWeight.w700,
                              fontSize: 13,
                            ),
                          ),
                          subtitle: Text(
                            tr('Contactless delivery, no need to ring the bell'),
                            style: TextStyle(fontSize: 11),
                          ),
                          value: _leaveAtDoor,
                          onChanged: (v) => setState(() => _leaveAtDoor = v),
                        ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),

                // 4. Cooking / Delivery Instructions
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(color: AppTheme.border),
                  ),
                  child: TextField(
                    controller: _notesCtrl,
                    decoration: InputDecoration(
                      prefixIcon: const Icon(Icons.edit_note_rounded),
                      hintText: isFood
                          ? tr('Cooking or delivery instructions (optional)')
                          : tr('Delivery instructions (optional)'),
                      border: InputBorder.none,
                      isDense: true,
                    ),
                  ),
                ),
                const SizedBox(height: 12),

                // 5. Payment Method
                Container(
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(color: AppTheme.border),
                  ),
                  child: ListTile(
                    onTap: () => _choosePayment(cart),
                    leading: Container(
                      width: 38,
                      height: 38,
                      decoration: BoxDecoration(
                        color: accent.withValues(alpha: 0.12),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: Icon(
                        _paymentMethod == 'cod'
                            ? Icons.payments_outlined
                            : _paymentMethod == 'wallet'
                            ? Icons.account_balance_wallet_outlined
                            : Icons.credit_card_rounded,
                        color: accent,
                        size: 20,
                      ),
                    ),
                    title: Text(
                      tr('Payment Method'),
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppTheme.muted,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    subtitle: Text(
                      paymentLabel(_paymentMethod),
                      style: const TextStyle(
                        fontWeight: FontWeight.w900,
                        fontSize: 14.5,
                        color: AppTheme.ink,
                      ),
                    ),
                    trailing: Text(
                      tr('Change'),
                      style: TextStyle(
                        color: accent,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 12),

                // 6. Detailed Bill Summary
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(color: AppTheme.border),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        tr('Bill Details'),
                        style: TextStyle(
                          fontWeight: FontWeight.w900,
                          fontSize: 14,
                        ),
                      ),
                      const SizedBox(height: 8),
                      _row(tr('Item Total'), AppTheme.formatMoney(q?['subtotal'] ?? cart.subtotal)),
                      if (q != null)
                        _row(
                          tr('Delivery Fee'),
                          (q['customer_delivery_fee'] ?? 0) > 0
                              ? AppTheme.formatMoney(q['customer_delivery_fee']!)
                              : tr('FREE'),
                          valueColor: (q['customer_delivery_fee'] ?? 0) > 0 ? null : AppTheme.qcGreen,
                        ),
                      if (q != null && (q['platform_fee'] ?? 0) > 0)
                        _row(tr('Platform Fee'), AppTheme.formatMoney(q['platform_fee']!)),
                      if (q != null && (q['tax'] ?? 0) > 0)
                        _row(tr('Taxes & charges'), AppTheme.formatMoney(q['tax']!)),
                      if ((q?['discount'] ?? cart.discount) > 0)
                        _row(
                          tr('Discount'),
                          '-${AppTheme.formatMoney(q?['discount'] ?? cart.discount)}',
                          valueColor: AppTheme.qcGreen,
                        ),
                      const Divider(height: 18),
                      _row(
                        tr('To Pay'),
                        AppTheme.formatMoney(cart.toPay),
                        bold: true,
                      ),
                    ],
                  ),
                ),
              ],
            ),
      bottomNavigationBar: cart.lines.isEmpty
          ? null
          : SafeArea(
              child: Container(
                padding: const EdgeInsets.fromLTRB(14, 10, 14, 12),
                decoration: const BoxDecoration(
                  color: Colors.white,
                  border: Border(top: BorderSide(color: AppTheme.border)),
                ),
                child: Row(
                  children: [
                    Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          AppTheme.formatMoney(cart.toPay),
                          style: const TextStyle(
                            fontSize: 17,
                            fontWeight: FontWeight.w900,
                            color: AppTheme.ink,
                          ),
                        ),
                        Text(
                          paymentLabel(_paymentMethod),
                          style: const TextStyle(
                            fontSize: 10.5,
                            fontWeight: FontWeight.w700,
                            color: AppTheme.muted,
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: FilledButton(
                        onPressed: _placeOrder,
                        style: FilledButton.styleFrom(
                          backgroundColor: AppTheme.qcGreen,
                          padding: const EdgeInsets.symmetric(vertical: 15),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(14),
                          ),
                        ),
                        child: Text(
                          isOnlineMethod(_paymentMethod) ? tr('Pay & Place Order →') : tr('Place Order →'),
                          style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.w900,
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
    );
  }

  Widget _row(String k, String v, {bool bold = false, Color? valueColor}) =>
      Padding(
        padding: const EdgeInsets.symmetric(vertical: 3),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(
              k,
              style: TextStyle(
                fontSize: bold ? 14.5 : 13,
                fontWeight: bold ? FontWeight.w900 : FontWeight.w500,
                color: bold ? AppTheme.ink : AppTheme.muted,
              ),
            ),
            Text(
              v,
              style: TextStyle(
                fontSize: bold ? 15 : 13,
                fontWeight: bold ? FontWeight.w900 : FontWeight.w700,
                color: valueColor ?? AppTheme.ink,
              ),
            ),
          ],
        ),
      );
}

class _CartLineRow extends StatelessWidget {
  const _CartLineRow({
    required this.line,
    required this.accent,
    required this.isFood,
    required this.onChange,
  });

  final CartLine line;
  final Color accent;
  final bool isFood;
  final ValueChanged<int> onChange;

  @override
  Widget build(BuildContext context) {
    final p = line.product;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
      child: Row(
        children: [
          if (p.image != null)
            ClipRRect(
              borderRadius: BorderRadius.circular(10),
              child: CachedNetworkImage(
                imageUrl: p.image!,
                width: 46,
                height: 46,
                fit: BoxFit.cover,
                errorWidget: (_, _, _) => const SizedBox.shrink(),
              ),
            ),
          if (p.image != null) const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    if (isFood) ...[
                      Container(
                        width: 13,
                        height: 13,
                        decoration: BoxDecoration(
                          border: Border.all(
                            color: p.isVeg ? Colors.green : Colors.red,
                            width: 1.4,
                          ),
                          borderRadius: BorderRadius.circular(3),
                        ),
                        alignment: Alignment.center,
                        child: Icon(
                          Icons.circle,
                          size: 6,
                          color: p.isVeg ? Colors.green : Colors.red,
                        ),
                      ),
                      const SizedBox(width: 5),
                    ],
                    Expanded(
                      child: Text(
                        p.name,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontWeight: FontWeight.w800,
                          fontSize: 13.5,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 3),
                Text(
                  AppTheme.formatMoney(p.price * line.quantity),
                  style: const TextStyle(
                    fontWeight: FontWeight.w800,
                    fontSize: 12.5,
                    color: AppTheme.muted,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 8),
          Container(
            decoration: BoxDecoration(
              color: accent.withValues(alpha: 0.1),
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: accent.withValues(alpha: 0.35)),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                InkWell(
                  onTap: () => onChange(line.quantity - 1),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 8,
                      vertical: 5,
                    ),
                    child: Icon(Icons.remove, size: 15, color: accent),
                  ),
                ),
                Text(
                  '${line.quantity}',
                  style: TextStyle(
                    fontWeight: FontWeight.w900,
                    fontSize: 13,
                    color: accent,
                  ),
                ),
                InkWell(
                  onTap: () => onChange(line.quantity + 1),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 8,
                      vertical: 5,
                    ),
                    child: Icon(Icons.add, size: 15, color: accent),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

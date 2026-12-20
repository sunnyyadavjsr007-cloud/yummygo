import 'dart:async';
import 'package:flutter/material.dart';
import 'package:razorpay_flutter/razorpay_flutter.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../l10n/tr.dart';

/// Opens the gateway's payment sheet and reports what happened. Behind a small interface so tests can replace it.
abstract class OnlinePaymentLauncher {
  /// Shows the payment sheet for [client] (what the server returned from `/pay`). Returns the proof to send back to the
  /// server on success, or null when the customer closed it or the payment failed (with [lastError] explaining).
  Future<Map<String, String>?> pay(
    Map<String, dynamic> client, {
    String? name,
    String? phone,
    String? email,
  });
  String? get lastError;
}

class RazorpayLauncher implements OnlinePaymentLauncher {
  String? _error;

  @override
  String? get lastError => _error;

  @override
  Future<Map<String, String>?> pay(
    Map<String, dynamic> client, {
    String? name,
    String? phone,
    String? email,
  }) {
    _error = null;
    final done = Completer<Map<String, String>?>();
    final r = Razorpay();
    void finish(Map<String, String>? v) {
      if (!done.isCompleted) done.complete(v);
      r.clear();
    }

    r.on(Razorpay.EVENT_PAYMENT_SUCCESS, (PaymentSuccessResponse s) {
      finish({
        'order_id': '${s.orderId ?? client['order_id']}',
        'razorpay_payment_id': '${s.paymentId}',
        'razorpay_signature': '${s.signature}',
      });
    });
    r.on(Razorpay.EVENT_PAYMENT_ERROR, (PaymentFailureResponse f) {
      _error = f.code == Razorpay.PAYMENT_CANCELLED
          ? null
          : (f.message ?? tr('The payment did not go through.'));
      finish(null);
    });
    r.on(Razorpay.EVENT_EXTERNAL_WALLET, (_) {});
    r.open({
      'key': client['key'],
      'order_id': client['order_id'],
      'amount': client['amount_minor'],
      'currency': client['currency'] ?? 'INR',
      'name': name ?? 'YummyGo Services',
      'prefill': {
        if (phone != null) 'contact': phone,
        if (email != null) 'email': email,
      },
      'timeout': 600,
    });

    return done.future;
  }
}

/// What the customer sees on an online booking that has not been paid yet: the amount, and a button to pay.
/// The server says whether paying is possible (`payment.can_pay`); the booking is confirmed only when the server has
/// checked the proof of payment, never because the app says so.
class PayNowCard extends StatefulWidget {
  const PayNowCard({
    super.key,
    required this.booking,
    required this.accent,
    required this.onBooking,
    this.launcher,
  });

  final Map<String, dynamic> booking;
  final Color accent;
  final void Function(Map<String, dynamic> booking) onBooking;
  final OnlinePaymentLauncher? launcher;

  @override
  State<PayNowCard> createState() => _PayNowCardState();
}

class _PayNowCardState extends State<PayNowCard> {
  bool _busy = false;
  String? _message;

  Future<void> _pay() async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _message = null;
    });
    final launcher = widget.launcher ?? RazorpayLauncher();
    try {
      final id = widget.booking['id'];
      final started = await ApiClient.post('/v1/service/bookings/$id/pay');
      final client = Map<String, dynamic>.from(
        ((started['data'] as Map)['payment'] as Map)['client'] as Map,
      );
      if ('${client['gateway']}' == 'test') {
        setState(
          () => _message =
              tr('This is a test payment set-up: use a real gateway to pay.'),
        );
        return;
      }
      final proof = await launcher.pay(client);
      if (proof == null) {
        if (mounted)
          setState(
            () => _message =
                launcher.lastError ??
                tr('Payment was not completed. You can try again.'),
          );
        return;
      }
      final res = await ApiClient.post(
        '/v1/service/bookings/$id/payment/verify',
        body: proof,
      );
      if (mounted)
        widget.onBooking(Map<String, dynamic>.from(res['data'] as Map));
    } on ApiException catch (e) {
      if (mounted) setState(() => _message = e.message);
    } catch (_) {
      if (mounted)
        setState(
          () => _message =
              tr('Could not start the payment. Check your connection and try again.'),
        );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final pay = (widget.booking['payment'] as Map?) ?? const {};
    if (pay['can_pay'] != true) return const SizedBox.shrink();

    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(top: 14),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: const Color(0xFFFFFBEB),
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFFDE68A)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            tr('Complete your payment'),
            style: TextStyle(
              fontWeight: FontWeight.w900,
              fontSize: 15,
              color: AppTheme.ink,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            tr('Your booking is held for a short time. We start looking for a professional as soon as you have paid {0}.', [AppTheme.formatMoney((widget.booking['total'] as num?) ?? 0)]),
            style: const TextStyle(
              color: AppTheme.muted,
              height: 1.4,
              fontSize: 13,
            ),
          ),
          if (_message != null)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                _message!,
                style: const TextStyle(
                  color: Color(0xFFDC2626),
                  fontSize: 12.5,
                ),
              ),
            ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            height: 48,
            child: FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: widget.accent,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(16),
                ),
              ),
              onPressed: _busy ? null : _pay,
              child: _busy
                  ? const SizedBox(
                      width: 20,
                      height: 20,
                      child: CircularProgressIndicator(
                        strokeWidth: 2.2,
                        color: Colors.white,
                      ),
                    )
                  : Text(
                      tr('Pay {0}', [AppTheme.formatMoney((widget.booking['total'] as num?) ?? 0)]),
                      style: const TextStyle(fontWeight: FontWeight.w800),
                    ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Which ways of paying the server has switched on.
class PaymentOptions {
  const PaymentOptions({this.cod = true, this.online = false});
  final bool cod;
  final bool online;

  static Future<PaymentOptions> load() async {
    try {
      final d =
          (await ApiClient.get('/v1/service/payment-options'))['data'] as Map?;
      return PaymentOptions(
        cod: d?['cod'] != false,
        online: d?['online'] == true,
      );
    } catch (_) {
      return const PaymentOptions(); // pay after service is the safe fallback
    }
  }
}

/// "Pay online" or "Pay after service" on the booking screen (only the ones the server allows).
class PaymentMethodPicker extends StatelessWidget {
  const PaymentMethodPicker({
    super.key,
    required this.options,
    required this.method,
    required this.accent,
    required this.onChanged,
  });

  final PaymentOptions options;
  final String method; // 'cod' | 'online'
  final Color accent;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    if (!options.online || !options.cod)
      return const SizedBox.shrink(); // nothing to choose
    Widget tile(String value, String title, String sub, IconData icon) {
      final on = method == value;
      return Expanded(
        child: GestureDetector(
          onTap: () => onChanged(value),
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 160),
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: on ? accent.withValues(alpha: .08) : Colors.white,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(
                color: on ? accent : AppTheme.border,
                width: on ? 1.6 : 1,
              ),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(icon, color: on ? accent : AppTheme.muted, size: 20),
                const SizedBox(height: 6),
                Text(
                  title,
                  style: const TextStyle(
                    fontWeight: FontWeight.w800,
                    color: AppTheme.ink,
                    fontSize: 13.5,
                  ),
                ),
                Text(
                  sub,
                  style: const TextStyle(color: AppTheme.muted, fontSize: 11.5),
                ),
              ],
            ),
          ),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Row(
        children: [
          tile(
            'online',
            tr('Pay online'),
            tr('Card, UPI, wallet'),
            Icons.credit_card_rounded,
          ),
          const SizedBox(width: 10),
          tile(
            'cod',
            tr('Pay after service'),
            tr('Cash to the professional'),
            Icons.payments_rounded,
          ),
        ],
      ),
    );
  }
}

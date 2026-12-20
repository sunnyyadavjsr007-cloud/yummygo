import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:food_delivery_driver/screens/ride/ride_earnings_tab.dart';
import 'package:food_delivery_driver/services/driver_access_service.dart';
import 'package:food_delivery_driver/services/ride_earnings_service.dart';

class _Api implements SubscriptionApi {
  _Api(this.data);
  Map<String, dynamic> data;
  final List<(String, Map<String, dynamic>)> posts = [];

  @override
  Future<Map<String, dynamic>> get(String path) async => {'success': true, 'data': data};

  @override
  Future<Map<String, dynamic>> post(String path, Map<String, dynamic> body) async {
    posts.add((path, body));
    if (path.endsWith('/payout-account')) {
      data = {...data, 'payout_account': {'upi_id': body['upi_id']}};
    }
    return {'success': true};
  }

  @override
  Future<Map<String, dynamic>> postMultipart(String path, Map<String, String> fields, Map<String, String> files) async => {};
}

Map<String, dynamic> _data({double withdrawable = 400, double due = 0, bool blocked = false, Map account = const {}, double requested = 0}) => {
  'currency_symbol': '₹',
  'summary': {'earned': 400, 'cash_due': due, 'balance': withdrawable, 'withdrawable': withdrawable, 'requested': requested, 'paid_out': 100, 'trips': 2, 'today_earning': 160, 'week_earning': 400, 'cash_due_limit': 150, 'blocked': blocked, 'min_withdrawal': 0},
  'payout_account': account,
  'trips': [
    {'ride_number': 'R-1', 'payment_method': 'cash', 'fare': 200, 'commission': 40, 'earning': 160, 'cash_due': 40, 'status': 'pending'},
  ],
  'withdrawals': [],
};

Future<void> _pump(WidgetTester t, _Api api) async {
  await t.binding.setSurfaceSize(const Size(420, 1000));
  await t.pumpWidget(MaterialApp(home: Scaffold(body: RideEarningsTab(service: RideEarningsService(api)))));
  await t.pumpAndSettle();
}

void main() {
  testWidgets('shows the balance, today, and each trip with the cash it owes', (t) async {
    await _pump(t, _Api(_data(due: 40)));
    expect(find.byKey(const Key('withdrawable')), findsOneWidget);
    expect(find.text('₹400'), findsWidgets);
    expect(find.text('R-1'), findsOneWidget);
    expect(find.text('owe ₹40'), findsOneWidget);
  });

  testWidgets('without a payout account, withdraw asks for one first and then sends the request', (t) async {
    final api = _Api(_data());
    await _pump(t, api);
    await t.tap(find.byKey(const Key('withdrawButton')));
    await t.pumpAndSettle();
    expect(find.text('Where should we pay you?'), findsOneWidget);
    await t.enterText(find.byKey(const Key('upi')), 'asha@okbank');
    await t.tap(find.byKey(const Key('saveAccount')));
    await t.pumpAndSettle();
    expect(api.posts.map((p) => p.$1), containsAllInOrder(['/driver/rides/earnings/payout-account', '/driver/rides/earnings/withdraw']));
    expect(api.posts.first.$2['upi_id'], 'asha@okbank');
  });

  testWidgets('a pending request disables withdraw; nothing to withdraw disables it too', (t) async {
    await _pump(t, _Api(_data(requested: 400, account: {'upi_id': 'a@b'})));
    expect(t.widget<FilledButton>(find.byKey(const Key('withdrawButton'))).onPressed, isNull);
    expect(find.text('Request pending (₹400)'), findsOneWidget);

    await _pump(t, _Api(_data(withdrawable: 0, account: {'upi_id': 'a@b'})));
    expect(t.widget<FilledButton>(find.byKey(const Key('withdrawButton'))).onPressed, isNull);
  });

  testWidgets('tells the driver when the cash limit blocks new rides', (t) async {
    await _pump(t, _Api(_data(due: 200, blocked: true, withdrawable: 0)));
    expect(find.byKey(const Key('blockedNote')), findsOneWidget);
  });
}

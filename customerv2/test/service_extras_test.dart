import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:customerv2/core/api_client.dart';
import 'package:customerv2/screens/services/service_coupon_box.dart';
import 'package:customerv2/screens/services/service_notifications_screen.dart';
import 'package:customerv2/screens/services/service_payment.dart';
import 'package:customerv2/screens/services/service_review_section.dart';
import 'package:customerv2/screens/services/service_tracking_card.dart';

/// A tiny fake server: answers by "METHOD /path" and remembers what was sent.
class Api {
  final Map<String, http.Response Function(Map<String, dynamic>? body)> routes =
      {};
  final Map<String, List<Map<String, dynamic>?>> calls = {};

  Future<http.Response> handle(http.Request r) async {
    final key = '${r.method} ${r.url.path.replaceFirst('/api', '')}';
    final body = r.body.isEmpty
        ? null
        : Map<String, dynamic>.from(jsonDecode(r.body) as Map);
    (calls[key] ??= []).add(body);
    final h = routes[key];
    return h == null
        ? http.Response(
            '{"message":"not found: $key"}',
            404,
            headers: {'content-type': 'application/json'},
          )
        : h(body);
  }

  static http.Response ok(
    Object data, [
    Map<String, dynamic> meta = const {},
  ]) => http.Response(
    jsonEncode({'success': true, 'data': data, 'meta': meta}),
    200,
    headers: {'content-type': 'application/json'},
  );
  static http.Response fail(String message, String code, int status) =>
      http.Response(
        jsonEncode({'success': false, 'message': message, 'code': code}),
        status,
        headers: {'content-type': 'application/json'},
      );
}

Future<void> setUpApi() async {
  SharedPreferences.setMockInitialValues({});
  await ApiClient.setToken('test-token');
}

Widget host(Widget child) => MaterialApp(
  home: Scaffold(body: SingleChildScrollView(child: child)),
);

class FakeLauncher implements OnlinePaymentLauncher {
  FakeLauncher(this.result, {this.error});
  final Map<String, String>? result;
  final String? error;
  Map<String, dynamic>? shown;

  @override
  String? get lastError => error;

  @override
  Future<Map<String, String>?> pay(
    Map<String, dynamic> client, {
    String? name,
    String? phone,
    String? email,
  }) async {
    shown = client;
    return result;
  }
}

void main() {
  testWidgets(
    'a discount code is sent in capitals, refused with the reason, and shown with the saving once applied',
    (tester) async {
      String? sent;
      var removed = false;
      await tester.pumpWidget(
        host(
          CouponBox(
            accent: Colors.purple,
            appliedCode: '',
            onApply: (c) async {
              sent = c;
              return 'That code has expired.';
            },
            onRemove: () => removed = true,
          ),
        ),
      );

      await tester.enterText(find.byType(TextField), 'welcome');
      await tester.tap(find.text('Apply'));
      await tester.pumpAndSettle();
      expect(sent, 'WELCOME');
      expect(find.text('That code has expired.'), findsOneWidget);

      await tester.pumpWidget(
        host(
          CouponBox(
            accent: Colors.purple,
            appliedCode: 'WELCOME',
            saving: 50,
            onApply: (c) async => null,
            onRemove: () => removed = true,
          ),
        ),
      );
      expect(find.text('WELCOME applied'), findsOneWidget);
      expect(find.textContaining('You save'), findsOneWidget);
      await tester.tap(find.text('Remove'));
      expect(removed, isTrue);
    },
  );

  testWidgets(
    'a completed booking can be rated; the review is sent and the booking reloaded',
    (tester) async {
      await setUpApi();
      final api = Api();
      final reviewed = {
        'id': 7,
        'can_review': false,
        'technician': {'name': 'Imran'},
        'review': {
          'rating': 4,
          'comment': 'Quick and tidy',
          'reply': 'Thanks!',
        },
      };
      api.routes['POST /v1/service/bookings/7/review'] = (_) =>
          Api.ok({'id': 1, 'rating': 4}, {});
      api.routes['GET /v1/service/bookings/7'] = (_) => Api.ok(reviewed);
      Map<String, dynamic>? reloaded;

      await http.runWithClient(() async {
        await tester.pumpWidget(
          host(
            ReviewSection(
              accent: Colors.purple,
              booking: {
                'id': 7,
                'can_review': true,
                'technician': {'name': 'Imran'},
              },
              onBooking: (m) => reloaded = m,
            ),
          ),
        );
        expect(find.text('How was your service?'), findsOneWidget);
        expect(find.text('And Imran?'), findsOneWidget);

        // no stars chosen yet: nothing is sent
        await tester.tap(find.text('Submit review'));
        await tester.pump();
        expect(
          find.text('Tap the stars to rate your service.'),
          findsOneWidget,
        );
        expect(api.calls['POST /v1/service/bookings/7/review'], isNull);

        await tester.tap(
          find.byIcon(Icons.star_outline_rounded).at(3),
        ); // the 4th star of the service
        await tester.enterText(find.byType(TextField), 'Quick and tidy');
        await tester.tap(find.text('Submit review'));
        await tester.pumpAndSettle();

        final body = api.calls['POST /v1/service/bookings/7/review']!.single!;
        expect(body['rating'], 4);
        expect(body['comment'], 'Quick and tidy');
        expect(
          body.containsKey('technician_rating'),
          isFalse,
          reason: 'the technician was not rated',
        );
        expect(reloaded?['review']['rating'], 4);
      }, () => MockClient(api.handle));
    },
  );

  testWidgets(
    'an existing review shows with the provider reply, and a booking that cannot be reviewed shows nothing',
    (tester) async {
      await tester.pumpWidget(
        host(
          ReviewSection(
            accent: Colors.purple,
            onBooking: (_) {},
            booking: {
              'id': 1,
              'can_review': false,
              'review': {
                'rating': 5,
                'comment': 'Great',
                'reply': 'Thank you!',
              },
            },
          ),
        ),
      );
      expect(find.text('Your review'), findsOneWidget);
      expect(find.text('Great'), findsOneWidget);
      expect(
        find.textContaining('Provider replied: Thank you!'),
        findsOneWidget,
      );

      await tester.pumpWidget(
        host(
          ReviewSection(
            accent: Colors.purple,
            onBooking: (_) {},
            booking: {'id': 1, 'can_review': false, 'review': null},
          ),
        ),
      );
      expect(find.text('Your review'), findsNothing);
      expect(find.text('How was your service?'), findsNothing);
    },
  );

  testWidgets(
    'paying online opens the gateway sheet, then the server checks the proof and the booking is confirmed',
    (tester) async {
      await setUpApi();
      final api = Api();
      api.routes['POST /v1/service/bookings/9/pay'] = (_) => Api.ok({
        'payment': {
          'client': {
            'gateway': 'razorpay',
            'key': 'rzp_k',
            'order_id': 'order_1',
            'amount_minor': 50000,
            'currency': 'INR',
          },
        },
      });
      api.routes['POST /v1/service/bookings/9/payment/verify'] = (_) => Api.ok({
        'id': 9,
        'status': 'confirmed',
        'payment': {'can_pay': false, 'status': 'captured'},
      });
      final launcher = FakeLauncher({
        'order_id': 'order_1',
        'razorpay_payment_id': 'pay_1',
        'razorpay_signature': 'sig',
      });
      Map<String, dynamic>? updated;

      await http.runWithClient(() async {
        await tester.pumpWidget(
          host(
            PayNowCard(
              accent: Colors.purple,
              launcher: launcher,
              booking: {
                'id': 9,
                'total': 500,
                'payment': {'can_pay': true},
              },
              onBooking: (m) => updated = m,
            ),
          ),
        );
        expect(find.text('Complete your payment'), findsOneWidget);
        await tester.tap(find.textContaining('Pay ₹'));
        await tester.pumpAndSettle();

        expect(launcher.shown?['order_id'], 'order_1');
        expect(
          api.calls['POST /v1/service/bookings/9/payment/verify']!.single,
          {
            'order_id': 'order_1',
            'razorpay_payment_id': 'pay_1',
            'razorpay_signature': 'sig',
          },
        );
        expect(updated?['status'], 'confirmed');
      }, () => MockClient(api.handle));
    },
  );

  testWidgets(
    'a payment the customer closes is not verified or reported as done, and a booking not waiting for payment shows no card',
    (tester) async {
      await setUpApi();
      final api = Api();
      api.routes['POST /v1/service/bookings/9/pay'] = (_) => Api.ok({
        'payment': {
          'client': {
            'gateway': 'razorpay',
            'key': 'k',
            'order_id': 'o',
            'amount_minor': 100,
          },
        },
      });
      var changed = false;

      await http.runWithClient(() async {
        await tester.pumpWidget(
          host(
            PayNowCard(
              accent: Colors.purple,
              launcher: FakeLauncher(null, error: 'Card declined'),
              booking: {
                'id': 9,
                'total': 1,
                'payment': {'can_pay': true},
              },
              onBooking: (_) => changed = true,
            ),
          ),
        );
        await tester.tap(find.textContaining('Pay ₹'));
        await tester.pumpAndSettle();
        expect(find.text('Card declined'), findsOneWidget);
        expect(
          api.calls['POST /v1/service/bookings/9/payment/verify'],
          isNull,
          reason: 'nothing to verify',
        );
        expect(changed, isFalse);

        await tester.pumpWidget(
          host(
            PayNowCard(
              accent: Colors.purple,
              booking: {
                'id': 9,
                'payment': {'can_pay': false},
              },
              onBooking: (_) {},
            ),
          ),
        );
        expect(find.text('Complete your payment'), findsNothing);
      }, () => MockClient(api.handle));
    },
  );

  testWidgets('the payment choice appears only when both ways are available', (
    tester,
  ) async {
    String? picked;
    Widget picker(PaymentOptions o) => host(
      PaymentMethodPicker(
        options: o,
        method: 'cod',
        accent: Colors.purple,
        onChanged: (m) => picked = m,
      ),
    );

    await tester.pumpWidget(
      picker(const PaymentOptions(cod: true, online: false)),
    );
    expect(find.text('Pay online'), findsNothing);
    await tester.pumpWidget(
      picker(const PaymentOptions(cod: false, online: true)),
    );
    expect(find.text('Pay after service'), findsNothing);

    await tester.pumpWidget(
      picker(const PaymentOptions(cod: true, online: true)),
    );
    expect(find.text('Pay online'), findsOneWidget);
    await tester.tap(find.text('Pay online'));
    expect(picked, 'online');
  });

  testWidgets(
    'the tracking card says how far away the technician is, warns when the location is old, and stays silent when not travelling',
    (tester) async {
      await setUpApi();
      final api = Api();
      var stale = false;
      api.routes['GET /v1/service/bookings/5/tracking'] = (_) => Api.ok({
        'live': true,
        'status': 'on_the_way',
        'technician': {'name': 'Imran'},
        'location': {'lat': 18.5200, 'lng': 73.8500, 'stale': stale},
        'destination': {'lat': 18.5290, 'lng': 73.8500},
      });

      await http.runWithClient(() async {
        await tester.pumpWidget(
          host(
            const TrackingCard(
              bookingId: 5,
              status: 'on_the_way',
              accent: Colors.purple,
            ),
          ),
        );
        await tester.pumpAndSettle();
        expect(
          find.textContaining('Imran is about 1.0 km away'),
          findsOneWidget,
          reason: '0.009 degrees of latitude is about 1 km',
        );

        stale = true;
        await tester.pumpWidget(const SizedBox());
        await tester.pumpWidget(
          host(
            const TrackingCard(
              bookingId: 5,
              status: 'on_the_way',
              accent: Colors.purple,
            ),
          ),
        );
        await tester.pumpAndSettle();
        expect(find.textContaining('has not updated'), findsOneWidget);
        await tester.pumpWidget(const SizedBox());

        api.calls.clear();
        await tester.pumpWidget(
          host(
            const TrackingCard(
              bookingId: 5,
              status: 'accepted',
              accent: Colors.purple,
            ),
          ),
        );
        await tester.pumpAndSettle();
        expect(find.byType(Icon), findsNothing);
        expect(
          api.calls,
          isEmpty,
          reason: 'a booking that is not on the way costs no requests',
        );
        await tester.pumpWidget(const SizedBox());
      }, () => MockClient(api.handle));
    },
  );

  testWidgets(
    'notifications list unread ones first, mark them read on tap and all at once',
    (tester) async {
      await setUpApi();
      final api = Api();
      final items = [
        {
          'id': 2,
          'type': 'booking.on_the_way',
          'title': 'Your technician is on the way',
          'body': 'Open the app to see your arrival code.',
          'booking_id': null,
          'read': false,
          'at': DateTime.now().toIso8601String(),
        },
        {
          'id': 1,
          'type': 'booking.confirmed',
          'title': 'Booking confirmed',
          'body': 'We are finding a professional.',
          'booking_id': null,
          'read': true,
          'at': DateTime.now()
              .subtract(const Duration(days: 2))
              .toIso8601String(),
        },
      ];
      api.routes['GET /v1/service/notifications'] = (_) => Api.ok(items, {
        'unread': items.where((n) => n['read'] != true).length,
      });
      api.routes['POST /v1/service/notifications/2/read'] = (_) {
        items[0]['read'] = true;
        return Api.ok(items[0]);
      };
      api.routes['POST /v1/service/notifications/read-all'] = (_) =>
          Api.ok({'marked': 0});

      await http.runWithClient(() async {
        await tester.pumpWidget(
          const MaterialApp(home: ServiceNotificationsScreen()),
        );
        await tester.pumpAndSettle();
        expect(find.text('Your technician is on the way'), findsOneWidget);
        expect(find.text('Booking confirmed'), findsOneWidget);
        expect(find.text('Mark all read'), findsOneWidget);

        await tester.tap(find.text('Your technician is on the way'));
        await tester.pumpAndSettle();
        expect(api.calls['POST /v1/service/notifications/2/read'], isNotNull);
        expect(
          find.text('Mark all read'),
          findsNothing,
          reason: 'nothing unread left',
        );
        await tester.pumpWidget(const SizedBox());
      }, () => MockClient(api.handle));
    },
  );

  testWidgets('with no notifications the screen says so', (tester) async {
    await setUpApi();
    final api = Api();
    api.routes['GET /v1/service/notifications'] = (_) =>
        Api.ok([], {'unread': 0});
    await http.runWithClient(() async {
      await tester.pumpWidget(
        const MaterialApp(home: ServiceNotificationsScreen()),
      );
      await tester.pumpAndSettle();
      expect(find.textContaining('Nothing yet'), findsOneWidget);
      await tester.pumpWidget(const SizedBox());
    }, () => MockClient(api.handle));
  });
}

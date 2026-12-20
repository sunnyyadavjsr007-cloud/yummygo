import 'dart:convert';
import 'package:customerv2/core/api_client.dart';
import 'package:customerv2/models/order_models.dart';
import 'package:customerv2/providers/app_shell_provider.dart';
import 'package:customerv2/providers/auth_provider.dart';
import 'package:customerv2/screens/services/market_booking_screens.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// The marketplace booking screens against a fake server that answers like the real API.
class FakeServer {
  final calls = <String>[];
  final bodies = <String, List<Map<String, dynamic>>>{};
  bool slotTaken = false; // makes POST /bookings answer SLOT_UNAVAILABLE once
  String bookingStatus = 'confirmed';
  bool cancelled = false;
  bool reportNoShowOpen = false;
  String scheduledAt = '2026-12-03T10:00:00+05:30';

  static const _policy = {
    'free_cancel_hours': 24,
    'late_cancel_fee_percent': 20,
    'reschedule_allowed': true,
    'reschedule_cutoff_hours': 4,
  };

  Map<String, dynamic> get detail => {
    'id': 1,
    'name': 'AC service',
    'booking_type': 'fixed',
    'duration_minutes': 60,
    'description': 'Gas check and foam wash',
    'inclusions': ['Gas check'],
    'exclusions': ['Spare parts'],
    'warranty_days': 15,
    'pricing': {'base_price': 500, 'hourly': null},
    'variants': [
      {'id': 11, 'name': 'Split AC', 'price': 599, 'duration_minutes': 60},
      {'id': 12, 'name': '2 AC units', 'price': 1099, 'duration_minutes': 90},
    ],
    'packages': [],
    'addons': [
      {
        'id': 21,
        'name': 'Foam wash',
        'price': 150,
        'pricing_type': 'flat',
        'duration_minutes': 15,
        'max_quantity': 1,
      },
    ],
    'questions': [
      {
        'id': 31,
        'question': 'AC type?',
        'type': 'select',
        'required': true,
        'options': [
          {'label': 'Split', 'value': 'split'},
          {'label': 'Window', 'value': 'window'},
        ],
      },
    ],
    'policy': _policy,
  };

  Map<String, dynamic> quote(Map<String, dynamic> b) {
    final v = [599, 1099][(b['variant_id'] == 12) ? 1 : 0];
    final hasAddon = (b['addons'] as List?)?.isNotEmpty ?? false;
    final lines = [
      {
        'type': 'variant',
        'name':
            'AC service - ${b['variant_id'] == 12 ? '2 AC units' : 'Split AC'}',
        'quantity': 1,
        'unit_price': v,
        'total': v,
      },
      if (hasAddon)
        {
          'type': 'addon',
          'name': 'Foam wash',
          'quantity': 1,
          'unit_price': 150,
          'total': 150,
        },
    ];
    final total = v + (hasAddon ? 150 : 0);

    return {
      'lines': lines,
      'subtotal': total,
      'discount': 0,
      'tax': 0,
      'total': total,
      'tax_inclusive': false,
      'advance_amount': 0,
      'duration_minutes': 60,
      'booking_type': 'fixed',
    };
  }

  Map<String, dynamic> booking() => {
    'id': 77,
    'booking_number': 'SM261203ABC123',
    'status': cancelled ? 'cancelled' : bookingStatus,
    'payment_status': 'pending',
    'payment_method': 'cod',
    'service': {'id': 1, 'name': 'AC service', 'booking_type': 'fixed'},
    'scheduled_at': scheduledAt,
    'ends_at': '2026-12-03T11:00:00+05:30',
    'total': 599,
    'provider':
        const ['accepted', 'on_the_way', 'in_progress'].contains(bookingStatus)
        ? {'id': 5, 'name': 'Ravi Cooling', 'type': 'individual'}
        : null,
    if (bookingStatus != 'confirmed')
      'technician': {'id': 9, 'name': 'Imran Tech', 'photo': null},
    // the code the customer reads out to the technician while they travel; gone once work has started
    'arrival_code': bookingStatus == 'on_the_way' ? '4821' : null,
    'completion_summary':
        const [
          'awaiting_customer_confirmation',
          'completed',
          'disputed',
        ].contains(bookingStatus)
        ? 'Cleaned the filters and refilled gas'
        : null,
    'evidence':
        const [
          'awaiting_customer_confirmation',
          'completed',
          'disputed',
        ].contains(bookingStatus)
        ? [
            {
              'id': 1,
              'type': 'after',
              'caption': null,
              'url': '/api/v1/service/bookings/77/evidence/1',
            },
          ]
        : const [],
    'can_confirm_completion': bookingStatus == 'awaiting_customer_confirmation',
    'can_dispute': bookingStatus == 'awaiting_customer_confirmation',
    'can_report_no_show': reportNoShowOpen,
    'can_cancel': !cancelled,
    'can_reschedule': !cancelled,
    'address': {'name': 'Home', 'address': '12 MG Road', 'city': 'Pune'},
    'pricing': {
      'subtotal': 599,
      'discount': 0,
      'tax': 0,
      'total': 599,
      'tax_inclusive': false,
      'advance_amount': 0,
    },
    'items': [
      {
        'type': 'variant',
        'name': 'AC service - Split AC',
        'quantity': 1,
        'unit_price': 599,
        'total': 599,
      },
    ],
    'answers': [
      {'question': 'AC type?', 'answer': 'split'},
    ],
    'notes': null,
    'policy': _policy,
    'timeline': [
      {
        'status': 'pending_confirmation',
        'at': '2026-12-01T09:00:00+05:30',
        'by': 'customer',
      },
      {
        'status': 'confirmed',
        'at': '2026-12-01T09:00:01+05:30',
        'by': 'customer',
      },
      if (cancelled)
        {
          'status': 'cancelled',
          'at': '2026-12-01T10:00:00+05:30',
          'by': 'customer',
        },
    ],
    'cancellation': cancelled
        ? {
            'fee': 0,
            'refund_amount': 0,
            'by': 'customer',
            'reason': 'Plans changed',
          }
        : null,
  };

  http.Response _ok(
    Object data, [
    Map<String, dynamic> meta = const {},
    int status = 200,
  ]) => http.Response(
    jsonEncode({'success': true, 'message': 'ok', 'data': data, 'meta': meta}),
    status,
    headers: {'content-type': 'application/json'},
  );

  Future<http.Response> handle(http.Request r) async {
    final path = r.url.path.replaceFirst('/api', '');
    calls.add('${r.method} $path');
    final body = r.body.isEmpty
        ? <String, dynamic>{}
        : Map<String, dynamic>.from(jsonDecode(r.body) as Map);
    if (r.method == 'POST') (bodies['POST $path'] ??= []).add(body);

    if (path == '/v1/service/catalog/1') return _ok(detail);
    if (path == '/v1/service/catalog/1/providers') {
      return _ok([
        {
          'id': 5,
          'name': 'Ravi Cooling',
          'type': 'individual',
          'city': 'Pune',
          'experience_years': 6,
          'price': 599,
        },
      ]);
    }
    if (path == '/v1/service/pricing/quote') return _ok(quote(body));
    if (path == '/v1/service/availability' ||
        path == '/v1/service/bookings/77/availability') {
      return _ok({
        'date': r.url.queryParameters['date'],
        'duration_minutes': 60,
        'slots': [
          {
            'start': '2026-12-03T10:00:00+05:30',
            'end': '2026-12-03T11:00:00+05:30',
            'available_providers': 2,
          },
          {
            'start': '2026-12-03T10:30:00+05:30',
            'end': '2026-12-03T11:30:00+05:30',
            'available_providers': 1,
          },
        ],
      });
    }
    if (path == '/v1/service/bookings' && r.method == 'POST') {
      if (slotTaken) {
        slotTaken = false;
        return http.Response(
          jsonEncode({
            'success': false,
            'message': 'That time is no longer available.',
            'code': 'SLOT_UNAVAILABLE',
            'errors': {
              'rules': ['That time is no longer available.'],
            },
          }),
          409,
          headers: {'content-type': 'application/json'},
        );
      }
      return _ok(booking(), {'replayed': false}, 201);
    }
    if (path == '/v1/service/bookings/77' && r.method == 'GET')
      return _ok(booking());
    if (path == '/v1/service/bookings/77/cancel') {
      cancelled = true;
      return _ok(booking());
    }
    if (path == '/v1/service/bookings/77/reschedule') return _ok(booking());
    if (path == '/v1/service/bookings/77/confirm-completion') {
      bookingStatus = 'completed';
      return _ok(booking());
    }
    if (path == '/v1/service/bookings/77/dispute') {
      bookingStatus = 'disputed';
      return _ok(booking());
    }
    if (path == '/v1/service/bookings/77/report-no-show') {
      bookingStatus = 'no_show';
      reportNoShowOpen = false;
      return _ok(booking());
    }
    if (path == '/v1/service/bookings/77/evidence/1') {
      return http.Response(
        '',
        404,
      ); // the photo itself: the widget shows a placeholder
    }
    if (path == '/v1/service/bookings') return _ok([booking()], {'total': 1});

    return http.Response('not found: $path', 404);
  }
}

class _LoggedIn extends AuthProvider {
  @override
  bool get isLoggedIn => true;
}

/// A snack bar starts its 4 s timer only once it has finished sliding in, so time has to move in steps.
Future<void> dismissSnack(WidgetTester t) async {
  for (var i = 0; i < 4; i++) {
    await t.pump(const Duration(seconds: 3));
  }
  await t.pump(const Duration(milliseconds: 600));
}

/// The booking screen shows a spinner while a professional is being found, so "settled" never happens: move time instead.
Future<void> settleWithSpinner(WidgetTester t) async {
  for (var i = 0; i < 6; i++) {
    await t.pump(const Duration(milliseconds: 400));
  }
}

Future<void> pumpApp(
  WidgetTester tester,
  FakeServer server,
  Widget home,
) async {
  SharedPreferences.setMockInitialValues({});
  await ApiClient.setToken('test-token');
  final shell = AppShellProvider();
  await shell.confirmLocation(
    const AddressModel(
      id: 5,
      label: 'Home',
      addressLine: '12 MG Road',
      city: 'Pune',
    ),
  );
  await tester.binding.setSurfaceSize(const Size(430, 2600));
  addTearDown(() => tester.binding.setSurfaceSize(null));
  await tester.pumpWidget(
    MultiProvider(
      providers: [
        ChangeNotifierProvider<AppShellProvider>.value(value: shell),
        ChangeNotifierProvider<AuthProvider>(create: (_) => _LoggedIn()),
      ],
      child: MaterialApp(home: home),
    ),
  );
}

void main() {
  tearDown(() async => ApiClient.setToken(null));

  testWidgets(
    'book a service: options re-price, a time is required, the answer is required, then it books once',
    (tester) async {
      final server = FakeServer();
      await http.runWithClient(() async {
        await pumpApp(
          tester,
          server,
          const ServiceBookingScreen(service: {'id': 1, 'name': 'AC service'}),
        );
        await tester.pumpAndSettle();

        // the service, its options, the add-on, the question and the provider list are all shown
        expect(find.text('AC service'), findsWidgets);
        expect(find.text('Split AC'), findsOneWidget);
        expect(find.text('2 AC units'), findsOneWidget);
        expect(find.text('Foam wash'), findsOneWidget);
        expect(find.text('Ravi Cooling'), findsOneWidget);
        expect(find.text('Any available professional'), findsOneWidget);
        expect(find.text('Gas check'), findsOneWidget);
        expect(
          find.textContaining('Free cancellation until 24 hours before'),
          findsOneWidget,
        );
        // first option is preselected and priced by the server
        expect(find.text('Confirm booking →'), findsOneWidget);
        // slots are real times from the server, not invented here
        expect(find.text('10:00 AM'), findsOneWidget);
        expect(find.text('10:30 AM'), findsOneWidget);

        // choosing another option and an add-on re-prices through the server
        await tester.tap(find.text('2 AC units'));
        await tester.pumpAndSettle();
        expect(
          server.bodies['POST /v1/service/pricing/quote']!.last['variant_id'],
          12,
        );
        await tester.tap(find.byType(Switch).first);
        await tester.pumpAndSettle();
        expect(
          (server.bodies['POST /v1/service/pricing/quote']!.last['addons']
                  as List)
              .first['addon_id'],
          21,
        );
        expect(find.text('Confirm booking →'), findsOneWidget);
        expect(
          find.text('₹1249'),
          findsWidgets,
          reason: 'the total after the add-on',
        );

        // no time chosen yet: nothing is sent
        await tester.tap(find.textContaining('Confirm booking'));
        await tester.pump();
        expect(find.text('Pick a time slot.'), findsOneWidget);
        expect(server.bodies['POST /v1/service/bookings'], isNull);

        // a time chosen but the required question unanswered: still nothing is sent
        await tester.tap(find.text('10:00 AM'));
        await tester.pump();
        await dismissSnack(tester);
        await tester.tap(find.textContaining('Confirm booking'));
        await tester.pump();
        expect(find.textContaining('Please answer: AC type?'), findsOneWidget);
        expect(server.bodies['POST /v1/service/bookings'], isNull);

        // answer, then book
        await dismissSnack(tester);
        await tester.tap(find.byType(DropdownButtonFormField<String>));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Split').last);
        await tester.pumpAndSettle();
        await tester.tap(find.textContaining('Confirm booking'));
        await settleWithSpinner(tester);

        final sent = server.bodies['POST /v1/service/bookings']!.single;
        expect(sent['service_id'], 1);
        expect(sent['variant_id'], 12);
        expect(sent['address_id'], 5);
        expect(
          sent['scheduled_at'],
          '2026-12-03T10:00:00+05:30',
          reason: 'the slot goes back exactly as the server offered it',
        );
        expect(sent['payment_method'], 'cod');
        expect(sent['expected_total'], 1249);
        expect(
          (sent['idempotency_key'] as String).length,
          greaterThanOrEqualTo(8),
        );
        expect(sent['answers'], [
          {'question_id': 31, 'answer': 'split'},
        ]);
        expect(
          sent.containsKey('total'),
          isFalse,
          reason: 'the app never sends a price to be trusted',
        );

        // and lands on the booking, saying it is being matched
        expect(find.text('SM261203ABC123'), findsOneWidget);
        expect(find.textContaining('Booking placed!'), findsOneWidget);
        expect(find.text('Finding a professional'), findsWidgets);
        await tester.pumpWidget(
          const SizedBox(),
        ); // stop the screen's refresh timer
      }, () => MockClient(server.handle));
    },
  );

  testWidgets(
    'a taken slot is explained and the times are reloaded; choosing a provider is sent along',
    (tester) async {
      final server = FakeServer()..slotTaken = true;
      await http.runWithClient(() async {
        await pumpApp(
          tester,
          server,
          const ServiceBookingScreen(service: {'id': 1, 'name': 'AC service'}),
        );
        await tester.pumpAndSettle();

        await tester.tap(find.text('Ravi Cooling'));
        await tester.pumpAndSettle();
        expect(
          server.calls.where((c) => c == 'GET /v1/service/availability').length,
          2,
          reason: 'times reload for the chosen provider',
        );
        await tester.tap(find.text('10:00 AM'));
        await tester.pump();
        await tester.tap(find.byType(DropdownButtonFormField<String>));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Window').last);
        await tester.pumpAndSettle();

        final slotLoads = server.calls
            .where((c) => c == 'GET /v1/service/availability')
            .length;
        await tester.tap(find.textContaining('Confirm booking'));
        await tester.pumpAndSettle();
        expect(
          server.bodies['POST /v1/service/bookings']!.single['provider_id'],
          5,
        );
        expect(find.text('That time is no longer available.'), findsOneWidget);
        expect(
          server.calls.where((c) => c == 'GET /v1/service/availability').length,
          slotLoads + 1,
          reason: 'the times are refreshed after a conflict',
        );
        expect(
          find.byType(ServiceBookingScreen),
          findsOneWidget,
          reason: 'the customer stays and picks another time',
        );

        // the retry after the conflict uses the SAME key only when nothing changed
        await dismissSnack(tester);
        await tester.tap(find.text('10:30 AM'));
        await tester.pump();
        await tester.tap(find.textContaining('Confirm booking'));
        await settleWithSpinner(tester);
        final keys = server.bodies['POST /v1/service/bookings']!
            .map((b) => b['idempotency_key'])
            .toList();
        expect(keys.length, 2);
        expect(
          keys[0] != keys[1],
          isTrue,
          reason: 'a different time is a different request, so a new key',
        );
        await tester.pumpWidget(const SizedBox());
      }, () => MockClient(server.handle));
    },
  );

  testWidgets(
    'a booking can be cancelled with the fee explained first, and shows the provider once assigned',
    (tester) async {
      final server = FakeServer()..bookingStatus = 'accepted';
      await http.runWithClient(() async {
        await pumpApp(
          tester,
          server,
          const ServiceBookingDetailScreen(bookingId: 77),
        );
        await tester.pumpAndSettle();

        expect(find.text('Ravi Cooling'), findsOneWidget);
        expect(find.text('Professional confirmed'), findsWidgets);
        expect(find.text('Reschedule booking'), findsOneWidget);
        expect(find.text('Cancel booking'), findsOneWidget);
        expect(find.text('Please confirm completion'), findsNothing);

        await tester.tap(find.text('Cancel booking'));
        await tester.pumpAndSettle();
        expect(find.text('Cancel this booking?'), findsOneWidget);
        expect(
          find.textContaining('without a charge'),
          findsOneWidget,
          reason: 'days ahead: inside the free window',
        );
        await tester.tap(find.widgetWithText(FilledButton, 'Cancel'));
        await tester.pumpAndSettle();

        expect(server.bodies['POST /v1/service/bookings/77/cancel'], isNotNull);
        expect(find.text('Cancelled'), findsWidgets);
        expect(find.text('Cancel booking'), findsNothing);
        expect(find.text('Reschedule booking'), findsNothing);
        expect(find.textContaining('No charge'), findsOneWidget);
        await tester.pumpWidget(const SizedBox());
      }, () => MockClient(server.handle));
    },
  );

  testWidgets(
    'while the technician is on the way the customer sees who is coming and the code to share',
    (tester) async {
      final server = FakeServer()..bookingStatus = 'on_the_way';
      await http.runWithClient(() async {
        await pumpApp(
          tester,
          server,
          const ServiceBookingDetailScreen(bookingId: 77),
        );
        await tester.pumpAndSettle();

        expect(find.text('On the way'), findsWidgets);
        expect(find.text('Technician: Imran Tech'), findsOneWidget);
        expect(find.text('START-WORK PIN'), findsOneWidget);
        for (final digit in ['4', '8', '2', '1']) {
          expect(find.text(digit), findsOneWidget, reason: 'one box per digit');
        }
        await tester.pumpWidget(const SizedBox());
      }, () => MockClient(server.handle));
    },
  );

  testWidgets('once work has started the code is no longer shown', (
    tester,
  ) async {
    final server = FakeServer()..bookingStatus = 'in_progress';
    await http.runWithClient(() async {
      await pumpApp(
        tester,
        server,
        const ServiceBookingDetailScreen(bookingId: 77),
      );
      await tester.pumpAndSettle();

      expect(find.text('In progress'), findsWidgets);
      expect(find.text('START-WORK PIN'), findsNothing);
      await tester.pumpWidget(const SizedBox());
    }, () => MockClient(server.handle));
  });

  testWidgets(
    'finished work shows the note and photo, and the customer can confirm it',
    (tester) async {
      final server = FakeServer()
        ..bookingStatus = 'awaiting_customer_confirmation';
      await http.runWithClient(() async {
        await pumpApp(
          tester,
          server,
          const ServiceBookingDetailScreen(bookingId: 77),
        );
        await tester.pumpAndSettle();

        expect(find.text('Work done'), findsOneWidget);
        expect(
          find.text('Cleaned the filters and refilled gas'),
          findsOneWidget,
        );
        expect(
          find.text('After'),
          findsOneWidget,
          reason: 'one photo, labelled',
        );
        expect(find.text('Report a problem'), findsOneWidget);

        await tester.tap(find.text('Confirm completion'));
        await tester.pumpAndSettle();

        expect(
          server.bodies['POST /v1/service/bookings/77/confirm-completion'],
          isNotNull,
        );
        expect(find.text('Completed'), findsWidgets);
        expect(find.text('Confirm completion'), findsNothing);
        expect(find.text('Report a problem'), findsNothing);
        await dismissSnack(tester);
        await tester.pumpWidget(const SizedBox());
      }, () => MockClient(server.handle));
    },
  );

  testWidgets('a problem needs a few words and is sent to the team', (
    tester,
  ) async {
    final server = FakeServer()
      ..bookingStatus = 'awaiting_customer_confirmation';
    await http.runWithClient(() async {
      await pumpApp(
        tester,
        server,
        const ServiceBookingDetailScreen(bookingId: 77),
      );
      await tester.pumpAndSettle();

      await tester.tap(find.text('Report a problem'));
      await tester.pumpAndSettle();
      expect(find.text('What went wrong?'), findsOneWidget);

      await tester.enterText(find.byType(TextField), 'no');
      await tester.tap(find.widgetWithText(FilledButton, 'Send report'));
      await tester.pumpAndSettle();
      expect(find.text('Please write a few words.'), findsOneWidget);
      expect(server.bodies['POST /v1/service/bookings/77/dispute'], isNull);

      await tester.enterText(
        find.byType(TextField),
        'The AC is still not cooling',
      );
      await tester.tap(find.widgetWithText(FilledButton, 'Send report'));
      await tester.pumpAndSettle();

      final body = server.bodies['POST /v1/service/bookings/77/dispute']!.last;
      expect(body['reason'], 'The AC is still not cooling');
      expect(find.text('Under review'), findsWidgets);
      expect(find.text('Report a problem'), findsNothing);
      await dismissSnack(tester);
      await tester.pumpWidget(const SizedBox());
    }, () => MockClient(server.handle));
  });

  testWidgets(
    'when nobody comes the customer can say so once the server allows it',
    (tester) async {
      final server = FakeServer()
        ..bookingStatus = 'accepted'
        ..reportNoShowOpen = true;
      await http.runWithClient(() async {
        await pumpApp(
          tester,
          server,
          const ServiceBookingDetailScreen(bookingId: 77),
        );
        await tester.pumpAndSettle();

        await tester.tap(find.text('Nobody came'));
        await tester.pumpAndSettle();
        await tester.tap(find.widgetWithText(FilledButton, 'Report'));
        await tester.pumpAndSettle();

        expect(
          server.bodies['POST /v1/service/bookings/77/report-no-show'],
          isNotNull,
        );
        expect(find.text('Nobody came'), findsNothing);
        await dismissSnack(tester);
        await tester.pumpWidget(const SizedBox());
      }, () => MockClient(server.handle));
    },
  );

  testWidgets(
    'reschedule offers the booking\'s own free times and sends the chosen one',
    (tester) async {
      final server = FakeServer()..bookingStatus = 'accepted';
      await http.runWithClient(() async {
        await pumpApp(
          tester,
          server,
          const ServiceBookingDetailScreen(bookingId: 77),
        );
        await tester.pumpAndSettle();
        await tester.tap(find.text('Reschedule booking'));
        await tester.pumpAndSettle();
        expect(find.text('Choose a new time'), findsOneWidget);
        expect(
          server.calls,
          contains('GET /v1/service/bookings/77/availability'),
        );
        await tester.tap(find.text('10:30 AM'));
        await tester.pumpAndSettle();
        expect(
          server
              .bodies['POST /v1/service/bookings/77/reschedule']!
              .single['scheduled_at'],
          '2026-12-03T10:30:00+05:30',
        );
        expect(find.text('Booking rescheduled.'), findsOneWidget);
        await tester.pumpWidget(const SizedBox());
      }, () => MockClient(server.handle));
    },
  );

  testWidgets(
    'my bookings lists the customer\'s bookings with status and total',
    (tester) async {
      final server = FakeServer();
      await http.runWithClient(() async {
        await pumpApp(tester, server, const ServiceBookingsScreen());
        await tester.pumpAndSettle();
        expect(find.text('AC service'), findsOneWidget);
        expect(find.text('Finding a professional'), findsOneWidget);
        expect(find.text('₹599'), findsOneWidget);
        expect(find.text('Active'), findsOneWidget);
        expect(find.text('Past'), findsOneWidget);
        await tester.tap(find.text('Past'));
        await tester.pumpAndSettle();
        expect(
          server.calls.where((c) => c == 'GET /v1/service/bookings').length,
          2,
        );
      }, () => MockClient(server.handle));
    },
  );

  testWidgets(
    'cancelling close to the appointment explains the fee from the saved policy first',
    (tester) async {
      final server = FakeServer()
        ..bookingStatus = 'accepted'
        ..scheduledAt = DateTime.now()
            .add(const Duration(hours: 3))
            .toIso8601String();
      await http.runWithClient(() async {
        await pumpApp(
          tester,
          server,
          const ServiceBookingDetailScreen(bookingId: 77),
        );
        await tester.pumpAndSettle();
        await tester.tap(find.text('Cancel booking'));
        await tester.pumpAndSettle();
        expect(find.textContaining('24-hour free window'), findsOneWidget);
        expect(
          find.textContaining('20% fee (₹119.80)'),
          findsOneWidget,
          reason: '20% of ₹599, from the policy saved on the booking',
        );
        await tester.pumpWidget(const SizedBox());
      }, () => MockClient(server.handle));
    },
  );
}

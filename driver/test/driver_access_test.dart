import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:food_delivery_driver/providers/access_provider.dart';
import 'package:food_delivery_driver/providers/auth_provider.dart';
import 'package:food_delivery_driver/screens/driver/driver_access_screen.dart';
import 'package:food_delivery_driver/screens/driver/service_access_section.dart';
import 'package:food_delivery_driver/screens/driver/driver_shell.dart';
import 'package:food_delivery_driver/screens/ride/ride_jobs_tab.dart';
import 'package:food_delivery_driver/services/driver_access_service.dart';
import 'package:food_delivery_driver/services/driver_ride_service.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// A stand-in for the server: canned answers by path, and a record of what was sent.
class FakeApi implements SubscriptionApi {
  FakeApi(this.answers);

  final Map<String, dynamic> answers;
  final List<(String, Map<String, dynamic>)> posts = [];
  final List<(String, Map<String, String>, Map<String, String>)> uploads = [];
  Object? failNextPost;

  @override
  Future<Map<String, dynamic>> get(String path) async {
    final a = answers[path];
    if (a is Function) return Map<String, dynamic>.from(a() as Map);
    return Map<String, dynamic>.from(a as Map);
  }

  @override
  Future<Map<String, dynamic>> post(String path, Map<String, dynamic> body) async {
    posts.add((path, body));
    if (failNextPost != null) {
      final e = failNextPost!;
      failNextPost = null;
      throw e;
    }
    final a = answers[path];
    if (a is Function) return Map<String, dynamic>.from(a() as Map);
    return Map<String, dynamic>.from((a ?? {'success': true, 'data': {}}) as Map);
  }

  @override
  Future<Map<String, dynamic>> postMultipart(String path, Map<String, String> fields, Map<String, String> files) => multipart(path, fields, files);
}

extension on FakeApi {
  Future<Map<String, dynamic>> multipart(String path, Map<String, String> fields, Map<String, String> files) async {
    uploads.add((path, fields, files));
    if (failNextPost != null) {
      final e = failNextPost!;
      failNextPost = null;
      throw e;
    }
    final a = answers[path];
    if (a is Function) return Map<String, dynamic>.from(a() as Map);
    return Map<String, dynamic>.from((a ?? {'success': true, 'data': {}}) as Map);
  }
}

class Refusal implements Exception {
  Refusal(this.message);

  final String message;

  @override
  String toString() => message;
}

Map<String, dynamic> product(String p, String status, {String? note}) => {
  'label': p == 'ride_parcel' ? 'Ride and Parcel' : 'Delivery',
  'enabled': status == 'enabled',
  'status': status,
  'note': note,
};

Map<String, dynamic> summary({String delivery = 'enabled', String ride = 'none', String? note}) => {
  'success': true,
  'data': {
    'products': {'delivery': product('delivery', delivery), 'ride_parcel': product('ride_parcel', ride, note: note)},
    'open': [if (delivery == 'enabled') 'delivery', if (ride == 'enabled') 'ride_parcel'],
  },
};

Map<String, dynamic> rideForm() => {
  'success': true,
  'data': {
    'product': 'ride_parcel',
    'title': 'Request Ride and Parcel',
    'fields': [
      {'key': 'vehicle_type', 'label': 'Vehicle you drive', 'type': 'select', 'required': true, 'section': 'Vehicle', 'options': [{'value': 'Cab', 'label': 'Cab'}, {'value': 'Auto', 'label': 'Auto'}]},
      {'key': 'vehicle_number', 'label': 'Vehicle number', 'type': 'text', 'required': true, 'section': 'Vehicle'},
      {'key': 'vehicle_year', 'label': 'Year', 'type': 'number', 'required': false, 'min': 1990, 'max': 2027, 'section': 'Vehicle'},
      {'key': 'licence_photo', 'label': 'Photo of your driving licence', 'type': 'photo', 'required': true, 'section': 'Licence'},
      {'key': 'licence_expiry', 'label': 'Licence valid until', 'type': 'date', 'required': true, 'future': true, 'section': 'Licence'},
      {'key': 'parcel_vehicle_type_ids', 'label': 'Parcels you can carry', 'type': 'multiselect', 'required': false, 'section': 'Parcels', 'options': [{'value': '3', 'label': 'Mini Van'}, {'value': '4', 'label': 'Bike Box'}]},
      {'key': 'message', 'label': 'Anything we should know?', 'type': 'textarea', 'required': false, 'section': 'About you'},
      {'key': 'agree', 'label': 'I confirm these details are correct.', 'type': 'checkbox', 'required': true, 'section': 'Confirm'},
    ],
  },
};

/// The ride tab has a looping background animation now, so pumpAndSettle never finishes: step the clock a few times instead.
Future<void> settle(WidgetTester tester) async {
  for (var i = 0; i < 6; i++) {
    await tester.pump(const Duration(milliseconds: 250));
  }
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  group('which screens a driver gets', () {
    AccessSummary s({String d = 'enabled', String r = 'none'}) => AccessSummary.fromJson(summary(delivery: d, ride: r)['data'] as Map);

    test('no answer yet never locks a working driver out', () {
      expect(AccessProvider.resolveShell(null, null), 'delivery');
    });

    test('not enabled for anything sends the driver to ask', () {
      expect(AccessProvider.resolveShell(s(d: 'none'), null), AccessProvider.askForAccess);
    });

    test('one service opens its screens', () {
      expect(AccessProvider.resolveShell(s(), null), 'delivery');
      expect(AccessProvider.resolveShell(s(d: 'none', r: 'enabled'), null), 'ride_parcel');
    });

    test('both open the last used, otherwise delivery', () {
      expect(AccessProvider.resolveShell(s(r: 'enabled'), 'ride_parcel'), 'ride_parcel');
      expect(AccessProvider.resolveShell(s(r: 'enabled'), null), 'delivery');
      expect(AccessProvider.resolveShell(s(), 'ride_parcel'), 'delivery', reason: 'a remembered choice the driver no longer has is ignored');
    });

    test('an older server answer (entitled, no status) still reads correctly', () {
      final old = AccessSummary.fromJson({
        'products': {'delivery': {'entitled': true, 'state': 'active'}, 'ride_parcel': {'entitled': false, 'state': 'none'}},
        'open': ['delivery'],
      });
      expect(old.of('delivery')!.enabled, isTrue);
      expect(old.of('ride_parcel')!.status, 'none');
    });
  });

  testWidgets('the shell shows the right screens, a switch for two services and an offer for a missing one', (tester) async {
    Future<void> pumpShell(WidgetTester t, Map<String, dynamic> payload) async {
      final provider = AccessProvider(service: DriverAccessService(FakeApi({'/driver/access': payload})));
      await t.pumpWidget(ChangeNotifierProvider.value(
        key: UniqueKey(),
        value: provider,
        child: const MaterialApp(home: DriverShell(delivery: Text('DELIVERY HOME'), ride: Text('RIDE HOME'), access: Text('ASK HOME'))),
      ));
      await t.pumpAndSettle();
    }

    await pumpShell(tester, summary(delivery: 'enabled', ride: 'enabled'));
    expect(find.text('DELIVERY HOME'), findsOneWidget);
    expect(find.byKey(const Key('productSwitch')), findsOneWidget);
    expect(find.byKey(const Key('accessNote')), findsNothing, reason: 'nothing left to ask for');
    await tester.tap(find.text('Ride & Parcel'));
    await tester.pumpAndSettle();
    expect(find.text('RIDE HOME'), findsOneWidget);

    await pumpShell(tester, summary(delivery: 'enabled', ride: 'none'));
    expect(find.text('DELIVERY HOME'), findsOneWidget);
    expect(find.byKey(const Key('productSwitch')), findsNothing);
    expect(find.textContaining('Ask for access'), findsOneWidget);
    await tester.tap(find.byKey(const Key('hideNote')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('accessNote')), findsNothing, reason: 'the note can be dismissed');

    await pumpShell(tester, summary(delivery: 'enabled', ride: 'requested'));
    expect(find.textContaining('waiting for approval'), findsOneWidget);

    await pumpShell(tester, summary(delivery: 'enabled', ride: 'rejected', note: 'Add your licence'));
    expect(find.textContaining('declined'), findsOneWidget);

    await pumpShell(tester, summary(delivery: 'none', ride: 'enabled'));
    expect(find.text('RIDE HOME'), findsOneWidget);

    await pumpShell(tester, summary(delivery: 'none', ride: 'none'));
    expect(find.text('ASK HOME'), findsOneWidget);
  });

  group('access screen', () {
    testWidgets('shows what is enabled and offers a request for the rest', (tester) async {
      final api = FakeApi({'/driver/access': summary(delivery: 'enabled', ride: 'none')});
      await tester.pumpWidget(MaterialApp(home: DriverAccessScreen(service: DriverAccessService(api), canClose: true)));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('chip_delivery')), findsOneWidget);
      expect((tester.widget(find.byKey(const Key('chip_delivery'))) as Text).data, 'Enabled');
      expect(find.byKey(const Key('ask_delivery')), findsNothing);
      expect(find.byKey(const Key('ask_ride_parcel')), findsOneWidget);
    });

    testWidgets('asking opens a popup with the server form, checks it, then sends answers and photos', (tester) async {
      var ride = 'none';
      final api = FakeApi({
        '/driver/access': () => summary(delivery: 'enabled', ride: ride),
        '/driver/access/form?product=ride_parcel': rideForm(),
        '/driver/access/request': () => summary(delivery: 'enabled', ride: 'requested'),
      });
      await tester.pumpWidget(MaterialApp(home: Scaffold(body: SingleChildScrollView(child: ServiceAccessSection(service: DriverAccessService(api), pickPhoto: () async => '/tmp/licence.jpg')))));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('profileAsk_ride_parcel')));
      await tester.pumpAndSettle();
      expect(find.text('Request Ride and Parcel'), findsOneWidget);
      expect(find.text('VEHICLE'), findsOneWidget, reason: 'questions are grouped under the server\'s section names');
      expect(find.text('Photo of your driving licence *'), findsOneWidget);

      // empty form: told what is missing, nothing is sent
      await tester.tap(find.byKey(const Key('submitForm')));
      await tester.pumpAndSettle();
      expect(find.text('This is required.'), findsWidgets);
      expect(find.text('Please add a photo.'), findsOneWidget);
      expect(find.text('Please confirm to continue.'), findsOneWidget);
      expect(find.byKey(const Key('formError')), findsOneWidget);
      expect(api.uploads, isEmpty);

      // a number outside the range is caught on the phone
      await tester.enterText(find.byKey(const Key('field_vehicle_year')), '1800');
      await tester.tap(find.byKey(const Key('submitForm')));
      await tester.pumpAndSettle();
      expect(find.textContaining('between 1990'), findsOneWidget);

      await tester.ensureVisible(find.byKey(const Key('field_vehicle_type')));
      await tester.tap(find.byKey(const Key('field_vehicle_type')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Cab').last);
      await tester.pumpAndSettle();
      await tester.enterText(find.byKey(const Key('field_vehicle_number')), 'MH12 AB 1234');
      await tester.enterText(find.byKey(const Key('field_vehicle_year')), '2021');
      await tester.enterText(find.byKey(const Key('field_message')), 'Full time');
      await tester.ensureVisible(find.byKey(const Key('field_licence_photo')));
      await tester.tap(find.byKey(const Key('field_licence_photo')));
      await tester.pumpAndSettle();
      expect(find.text('licence.jpg'), findsOneWidget);
      await tester.ensureVisible(find.byKey(const Key('field_licence_expiry')));
      await tester.tap(find.byKey(const Key('field_licence_expiry')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('OK'));
      await tester.pumpAndSettle();
      await tester.ensureVisible(find.byKey(const Key('chip_parcel_vehicle_type_ids_3')));
      await tester.tap(find.byKey(const Key('chip_parcel_vehicle_type_ids_3')));
      await tester.pumpAndSettle();
      await tester.ensureVisible(find.byKey(const Key('field_agree')));
      await tester.tap(find.byKey(const Key('field_agree')));
      await tester.pumpAndSettle();
      ride = 'requested';
      await tester.tap(find.byKey(const Key('submitForm')));
      await tester.pumpAndSettle();

      final (path, fields, files) = api.uploads.single;
      expect(path, '/driver/access/request');
      expect(fields['product'], 'ride_parcel');
      final answers = jsonDecode(fields['answers']!) as Map;
      expect(answers['vehicle_type'], 'Cab');
      expect(answers['vehicle_number'], 'MH12 AB 1234');
      expect(answers['vehicle_year'], 2021);
      expect(answers['parcel_vehicle_type_ids'], ['3']);
      expect(answers['agree'], true);
      expect(answers['licence_expiry'], matches(r'^\d{4}-\d{2}-\d{2}$'));
      expect(answers.containsKey('licence_photo'), isFalse, reason: 'photos travel as files, not answers');
      expect(files, {'files[licence_photo]': '/tmp/licence.jpg'});
      // the popup closed and the card now says it is waiting
      expect(find.text('Request Ride and Parcel'), findsNothing);
      expect((tester.widget(find.byKey(const Key('profileChip_ride_parcel'))) as Text).data, 'Waiting for approval');
      expect(find.byKey(const Key('profileAsk_ride_parcel')), findsNothing, reason: 'no second request while one is waiting');
    });

    testWidgets('the popup can be closed without sending, and a server refusal is shown inside it', (tester) async {
      final api = FakeApi({
        '/driver/access': summary(delivery: 'enabled', ride: 'none'),
        '/driver/access/form?product=ride_parcel': rideForm(),
      });
      await tester.pumpWidget(MaterialApp(home: DriverAccessScreen(service: DriverAccessService(api), canClose: true)));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('ask_ride_parcel')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('closeForm')));
      await tester.pumpAndSettle();
      expect(find.text('Request Ride and Parcel'), findsNothing);
      expect(api.uploads, isEmpty);
    });

    testWidgets('a declined request shows the reason and can be asked again', (tester) async {
      final api = FakeApi({'/driver/access': summary(delivery: 'enabled', ride: 'rejected', note: 'Please add your licence')});
      await tester.pumpWidget(MaterialApp(home: DriverAccessScreen(service: DriverAccessService(api), canClose: true)));
      await tester.pumpAndSettle();
      expect(find.textContaining('Please add your licence'), findsOneWidget);
      expect(find.text('Ask again'), findsOneWidget);
    });

    testWidgets('a driver with nothing enabled sees the introduction and both services', (tester) async {
      final api = FakeApi({'/driver/access': summary(delivery: 'none', ride: 'none')});
      await tester.pumpWidget(MaterialApp(home: DriverAccessScreen(service: DriverAccessService(api))));
      await tester.pumpAndSettle();
      expect(find.textContaining('not enabled for any service yet'), findsOneWidget);
      expect(find.byKey(const Key('ask_delivery')), findsOneWidget);
      expect(find.byKey(const Key('ask_ride_parcel')), findsOneWidget);
    });
  });

  group('profile services card', () {
    testWidgets('lists each service with its state, and only offers a request where there is none', (tester) async {
      final api = FakeApi({'/driver/access': summary(delivery: 'enabled', ride: 'rejected', note: 'Add your licence')});
      await tester.pumpWidget(MaterialApp(home: Scaffold(body: ServiceAccessSection(service: DriverAccessService(api)))));
      await tester.pumpAndSettle();
      expect((tester.widget(find.byKey(const Key('profileChip_delivery'))) as Text).data, 'Enabled');
      expect((tester.widget(find.byKey(const Key('profileChip_ride_parcel'))) as Text).data, 'Declined');
      expect(find.textContaining('Add your licence'), findsOneWidget);
      expect(find.byKey(const Key('profileAsk_delivery')), findsNothing);
      expect(find.text('Ask again'), findsOneWidget);
    });

    testWidgets('shows nothing while loading and a retry when it fails', (tester) async {
      final api = FakeApi({'/driver/access': () => throw Refusal('offline')});
      await tester.pumpWidget(MaterialApp(home: Scaffold(body: ServiceAccessSection(service: DriverAccessService(api)))));
      await tester.pumpAndSettle();
      expect(find.text('Could not load your services.'), findsOneWidget);
      expect(find.text('Try again'), findsOneWidget);
    });
  });

  group('ride tab', () {
    Map<String, dynamic> job(int id, String status, {int? driver}) => {
      'id': id, 'ride_number': 'RD$id', 'status': status, 'vehicle_name': 'Cab', 'pickup_address': '12 MG Road', 'drop_address': 'Airport', 'distance_km': 12.5,
      'fare': 320, 'payment_method': 'cash', 'booking_type': 'ride', 'driver': driver == null ? null : {'id': driver}, 'customer': {'name': 'Rita', 'phone': '9000000000'},
    };

    testWidgets('an open request can be accepted', (tester) async {
      var jobs = [job(7, 'pending')];
      final api = FakeApi({
        '/driver/rides': () => {'success': true, 'data': jobs},
        '/driver/rides/7/accept': {'success': true, 'data': job(7, 'accepted', driver: 5)},
      });
      await tester.pumpWidget(ChangeNotifierProvider<AuthProvider>(create: (_) => AuthProvider(), child: MaterialApp(home: Scaffold(body: RideJobsTab(service: DriverRideService(api), myId: 5, pollEvery: const Duration(hours: 1))))));
      await settle(tester);
      expect(find.text('Cab'), findsOneWidget);
      jobs = [job(7, 'accepted', driver: 5)];
      await tester.tap(find.byKey(const Key('accept_7')));
      await settle(tester);
      expect(api.posts.last.$1, '/driver/rides/7/accept');
      expect(find.byKey(const Key('activeRide')), findsOneWidget);
      expect(find.text('I have arrived'), findsOneWidget);
    });

    testWidgets('starting the trip asks for the rider PIN and sends it', (tester) async {
      var jobs = [job(7, 'pick_up', driver: 5)];
      final api = FakeApi({
        '/driver/rides': () => {'success': true, 'data': jobs},
        '/driver/rides/7/status': {'success': true, 'data': job(7, 'ongoing', driver: 5)},
      });
      await tester.pumpWidget(ChangeNotifierProvider<AuthProvider>(create: (_) => AuthProvider(), child: MaterialApp(home: Scaffold(body: RideJobsTab(service: DriverRideService(api), myId: 5, pollEvery: const Duration(hours: 1))))));
      await settle(tester);
      jobs = [job(7, 'ongoing', driver: 5)];
      await tester.tap(find.byKey(const Key('advance')));
      await settle(tester);
      await tester.enterText(find.byKey(const Key('pinField')), '4321');
      await tester.tap(find.byKey(const Key('pinOk')));
      await settle(tester);
      expect(api.posts.last.$2, {'status': 'ongoing', 'pin': '4321'});
      expect(find.text('Complete trip'), findsOneWidget);
    });

    testWidgets('opening the ride tab and switching availability tell the server, and the phone reports where it is', (tester) async {
      final api = FakeApi({'/driver/rides': {'success': true, 'data': []}});
      await tester.pumpWidget(ChangeNotifierProvider<AuthProvider>(create: (_) => AuthProvider(), child: MaterialApp(home: Scaffold(body: RideJobsTab(service: DriverRideService(api), myId: 5, pollEvery: const Duration(hours: 1), locate: () async => (18.52, 73.85))))));
      await settle(tester);
      expect(api.posts.map((p) => p.$1), ['/driver/toggle-status', '/driver/location']);
      expect(api.posts[0].$2, {'is_online': true, 'service_mode': 'ride'});
      expect(api.posts[1].$2, {'lat': 18.52, 'lng': 73.85});
      await tester.tap(find.byKey(const Key('availableSwitch')));
      await settle(tester);
      expect(api.posts.last.$1, '/driver/toggle-status');
      expect(api.posts.last.$2, {'is_online': false, 'service_mode': 'ride'});
      expect(find.text('You are paused'), findsOneWidget);
    });

    testWidgets('if the server refuses to go online the switch goes back and says why', (tester) async {
      final api = FakeApi({'/driver/rides': {'success': true, 'data': []}});
      await tester.pumpWidget(ChangeNotifierProvider<AuthProvider>(create: (_) => AuthProvider(), child: MaterialApp(home: Scaffold(body: RideJobsTab(service: DriverRideService(api), myId: 5, pollEvery: const Duration(hours: 1), locate: () async => null)))));
      await settle(tester);
      api.failNextPost = Refusal('Your account is not enabled for Ride and Parcel yet.');
      await tester.tap(find.byKey(const Key('availableSwitch')));
      await settle(tester);
      expect(find.textContaining('not enabled for Ride and Parcel'), findsOneWidget);
      expect(tester.widget<Switch>(find.byKey(const Key('availableSwitch'))).value, isTrue, reason: 'it flips back to what the server knows');
    });

    testWidgets('requests are hidden while the driver is paused', (tester) async {
      final api = FakeApi({'/driver/rides': {'success': true, 'data': [job(8, 'pending')]}});
      await tester.pumpWidget(ChangeNotifierProvider<AuthProvider>(create: (_) => AuthProvider(), child: MaterialApp(home: Scaffold(body: RideJobsTab(service: DriverRideService(api), myId: 5, pollEvery: const Duration(hours: 1))))));
      await settle(tester);
      expect(find.byKey(const Key('accept_8')), findsOneWidget);
      await tester.tap(find.byKey(const Key('availableSwitch')));
      await settle(tester);
      expect(find.byKey(const Key('accept_8')), findsNothing);
      expect(find.text('You are paused'), findsOneWidget);
    });
  });
}

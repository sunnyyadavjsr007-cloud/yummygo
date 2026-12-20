import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:food_delivery_driver/providers/access_provider.dart';
import 'package:food_delivery_driver/screens/driver/driver_shell.dart';
import 'package:food_delivery_driver/screens/driver/my_vehicle_screen.dart';
import 'package:food_delivery_driver/services/driver_access_service.dart';
import 'package:food_delivery_driver/services/driver_vehicle_service.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'driver_access_test.dart' show FakeApi;

Map<String, dynamic> doc(int id, String name, String status, {String? reason, int? days, bool expired = false, bool number = false, bool expiry = true, String? date}) => {
  'id': id, 'name': name, 'help': null, 'has_number': number, 'needs_expiry': expiry, 'status': status, 'reason': reason,
  'expiry_date': date, 'expired': expired, 'expires_in_days': days,
};

Map<String, dynamic> vehicle({String status = 'approved', String cls = 'Motorbike / Scooter', bool delivery = true, List<Map<String, dynamic>>? docs, String? reason, bool review = false}) => {
  'id': 7, 'status': status, 'status_label': {'approved': 'Approved', 'pending': 'Waiting', 'rejected': 'Rejected', 'suspended': 'Suspended'}[status], 'reason': reason, 'needs_review': review,
  'class': {'id': 2, 'name': cls}, 'vehicle_number': 'MH12 AB 1234', 'make': 'Hero', 'model': 'Splendor', 'year': 2021,
  'allows': {'delivery': delivery, 'ride_tiers': ['Bike'], 'parcels': [{'id': 1, 'name': '2 Wheeler', 'range': '0 to 20 kg'}]},
  'documents': docs ?? [doc(1, 'Driving licence', 'approved', days: 200, date: '2027-06-01'), doc(2, 'Insurance', 'approved', days: 400)],
};

Map<String, dynamic> classes() => {
  'classes': [
    {'id': 2, 'name': 'Motorbike / Scooter', 'documents': [{'id': 1, 'name': 'Driving licence', 'has_number': true, 'needs_expiry': true}, {'id': 3, 'name': 'Vehicle photo', 'has_number': false, 'needs_expiry': false}], 'allows': {'delivery': true, 'ride_tiers': ['Bike'], 'parcels': []}},
    {'id': 4, 'name': 'Cab', 'documents': [], 'allows': {'delivery': false, 'ride_tiers': ['Sedan', 'SUV'], 'parcels': []}},
  ],
};

Future<void> pumpScreen(WidgetTester t, FakeApi api, {String? blocked}) async {
  await t.binding.setSurfaceSize(const Size(420, 1100));
  await t.pumpWidget(MaterialApp(
    home: MyVehicleScreen(service: DriverVehicleService(api), blockedMessage: blocked, pickPhoto: () async => '/tmp/photo.jpg', pickDate: (_) async => '2028-01-31'),
  ));
  await t.pumpAndSettle();
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  testWidgets('shows the vehicle, what it allows and each document with its state', (t) async {
    final api = FakeApi({
      '/driver/vehicle': {'data': {'current': vehicle(docs: [doc(1, 'Driving licence', 'approved', days: 200, date: '2027-06-01'), doc(2, 'Insurance', 'approved', days: 9, date: '2026-12-07'), doc(3, 'RC', 'rejected', reason: 'Photo is blurred')]), 'submission': null, ...classes()}},
    });
    await pumpScreen(t, api);
    expect(find.text('Motorbike / Scooter'), findsOneWidget);
    expect(find.textContaining('MH12 AB 1234'), findsOneWidget);
    expect(find.text('Food and grocery delivery'), findsOneWidget);
    expect(find.text('Yes'), findsOneWidget);
    expect(find.textContaining('2 Wheeler (0 to 20 kg)'), findsOneWidget);
    expect(find.byKey(const Key('doc_1')), findsOneWidget);
    expect(t.widget<Text>(find.byKey(const Key('doc_1'))).data, 'Approved');
    expect(t.widget<Text>(find.byKey(const Key('doc_2'))).data, 'Expires in 9 days');
    expect(t.widget<Text>(find.byKey(const Key('doc_3'))).data, 'Sent back');
    expect(find.textContaining('Photo is blurred'), findsOneWidget);
    expect(find.byKey(const Key('again_3')), findsOneWidget);
    expect(find.byKey(const Key('again_1')), findsNothing, reason: 'an approved document with time left needs nothing');
  });

  testWidgets('a sent-back document is uploaded again with its number and new expiry', (t) async {
    final api = FakeApi({
      '/driver/vehicle': {'data': {'current': vehicle(docs: [doc(3, 'RC', 'rejected', reason: 'Blurred', number: true)]), 'submission': null, ...classes()}},
      '/driver/vehicle/documents/3': {'data': vehicle()},
    });
    await pumpScreen(t, api);
    await t.tap(find.byKey(const Key('again_3')));
    await t.pumpAndSettle();
    await t.enterText(find.byKey(const Key('askField')), 'rc-998');
    await t.tap(find.byKey(const Key('askOk')));
    await t.pumpAndSettle();

    final up = api.uploads.single;
    expect(up.$1, '/driver/vehicle/documents/3');
    expect(up.$3['document'], '/tmp/photo.jpg');
    expect(up.$2['number'], 'rc-998');
    expect(up.$2['expiry'], '2028-01-31');
  });

  testWidgets('with no vehicle the driver registers one: it must be complete, then it is sent as multipart', (t) async {
    final api = FakeApi({
      '/driver/vehicle': {'data': {'current': null, 'submission': null, ...classes()}},
      '/driver/vehicle/post': {},
    });
    api.answers['/driver/vehicle'] = {'data': {'current': null, 'submission': null, ...classes()}};
    await pumpScreen(t, api);
    expect(find.text('No vehicle yet'), findsOneWidget);
    await t.tap(find.byKey(const Key('registerButton')));
    await t.pumpAndSettle();

    await t.tap(find.byKey(const Key('submitVehicle')));
    await t.pumpAndSettle();
    expect(find.text('Choose your vehicle first.'), findsOneWidget);

    await t.tap(find.byKey(const Key('class_2')));
    await t.pumpAndSettle();
    expect(find.textContaining('Rides: Bike'), findsOneWidget);
    await t.ensureVisible(find.byKey(const Key('submitVehicle')));
    await t.tap(find.byKey(const Key('submitVehicle')));
    await t.pumpAndSettle();
    expect(find.text('Enter the vehicle number.'), findsOneWidget);

    await t.enterText(find.byKey(const Key('vehicleNumber')), 'mh12 zz 1');
    await t.ensureVisible(find.byKey(const Key('submitVehicle')));
    await t.tap(find.byKey(const Key('submitVehicle')));
    await t.pumpAndSettle();
    expect(find.text('Upload your Driving licence.'), findsOneWidget);

    await t.ensureVisible(find.byKey(const Key('pick_1')));
    await t.tap(find.byKey(const Key('pick_1')));
    await t.pumpAndSettle();
    await t.ensureVisible(find.byKey(const Key('pick_3')));
    await t.tap(find.byKey(const Key('pick_3')));
    await t.pumpAndSettle();
    await t.ensureVisible(find.byKey(const Key('submitVehicle')));
    await t.tap(find.byKey(const Key('submitVehicle')));
    await t.pumpAndSettle();
    expect(find.text('Enter the Driving licence number.'), findsOneWidget);

    await t.enterText(find.byKey(const Key('number_1')), 'dl-5');
    await t.ensureVisible(find.byKey(const Key('submitVehicle')));
    await t.tap(find.byKey(const Key('submitVehicle')));
    await t.pumpAndSettle();
    expect(find.text('Choose the expiry date of your Driving licence.'), findsOneWidget);

    await t.ensureVisible(find.byKey(const Key('expiry_1')));
    await t.tap(find.byKey(const Key('expiry_1')));
    await t.pumpAndSettle();
    await t.ensureVisible(find.byKey(const Key('submitVehicle')));
    await t.tap(find.byKey(const Key('submitVehicle')));
    await t.pumpAndSettle();

    final up = api.uploads.single;
    expect(up.$1, '/driver/vehicle');
    expect(up.$2['class_id'], '2');
    expect(up.$2['vehicle_number'], 'mh12 zz 1');
    expect(up.$2['document_numbers[1]'], 'dl-5');
    expect(up.$2['document_expiry[1]'], '2028-01-31');
    expect(up.$3['documents[1]'], '/tmp/photo.jpg');
    expect(up.$3['documents[3]'], '/tmp/photo.jpg');
  });

  testWidgets('a suspended vehicle says why and offers the renewed upload; a waiting replacement shows beside it', (t) async {
    final api = FakeApi({
      '/driver/vehicle': {'data': {
        'current': vehicle(status: 'suspended', reason: 'Insurance expired on 28 Nov 2026', docs: [doc(2, 'Insurance', 'approved', expired: true, days: -1, date: '2026-11-27')]),
        'submission': vehicle(status: 'pending', cls: 'Cab', delivery: false, docs: [doc(9, 'RC', 'pending')]),
        ...classes(),
      }},
    });
    await pumpScreen(t, api, blocked: 'Your vehicle is suspended because a document expired.');
    expect(find.byKey(const Key('blockedBanner')), findsOneWidget);
    expect(find.byKey(const Key('suspendedBanner')), findsOneWidget);
    expect(t.widget<Text>(find.byKey(const Key('doc_2'))).data, 'Expired');
    expect(find.text('Upload renewed copy'), findsOneWidget);
    expect(find.text('Waiting for approval'), findsOneWidget);
    expect(find.byKey(const Key('replaceButton')), findsNothing, reason: 'one change at a time');
  });

  group('access follows the vehicle', () {
    Map<String, dynamic> product(String status, {bool blocked = false, String? msg}) => {'label': 'x', 'enabled': status == 'enabled', 'status': status, 'vehicle_blocked': blocked, 'vehicle_block_message': msg};

    test('a service the vehicle does not allow is not open, and all blocked sends the driver to My vehicle', () {
      final partly = AccessSummary.fromJson({'open': ['delivery', 'ride_parcel'], 'products': {'delivery': product('enabled', blocked: true, msg: 'A Cab cannot be used for food and grocery delivery.'), 'ride_parcel': product('enabled')}});
      expect(partly.open, ['ride_parcel']);
      expect(partly.vehicleMessage, contains('Cab'));
      expect(AccessProvider.resolveShell(partly, null), 'ride_parcel');

      final all = AccessSummary.fromJson({'open': ['delivery'], 'products': {'delivery': product('enabled', blocked: true, msg: 'Register your vehicle first.')}});
      expect(all.allBlockedByVehicle, isTrue);
      expect(AccessProvider.resolveShell(all, null), AccessProvider.needsVehicle);

      final none = AccessSummary.fromJson({'open': [], 'products': {'delivery': product('none')}});
      expect(AccessProvider.resolveShell(none, null), AccessProvider.askForAccess, reason: 'nothing switched on is still the ask-for-access screen');
    });

    testWidgets('the shell opens My vehicle when nothing is allowed, and a note when part is closed', (t) async {
      Future<void> pump(Map<String, dynamic> payload) async {
        final provider = AccessProvider(service: DriverAccessService(FakeApi({'/driver/access': payload})));
        await t.pumpWidget(ChangeNotifierProvider.value(
          key: UniqueKey(),
          value: provider,
          child: const MaterialApp(home: DriverShell(delivery: Text('DELIVERY HOME'), ride: Text('RIDE HOME'), access: Text('ASK HOME'), vehicle: Text('VEHICLE HOME'))),
        ));
        await t.pumpAndSettle();
      }

      await pump({'data': {'open': ['delivery'], 'products': {'delivery': product('enabled', blocked: true, msg: 'Register your vehicle first.')}}});
      expect(find.text('VEHICLE HOME'), findsOneWidget);

      await pump({'data': {'open': ['delivery', 'ride_parcel'], 'products': {'delivery': product('enabled', blocked: true, msg: 'A Cab cannot be used for food and grocery delivery.'), 'ride_parcel': product('enabled')}}});
      expect(find.text('RIDE HOME'), findsOneWidget);
      expect(find.byKey(const Key('vehicleNote')), findsOneWidget);
      expect(find.textContaining('A Cab cannot'), findsOneWidget);
    });
  });
}

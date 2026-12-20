import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:food_delivery_driver/screens/auth/driver_service_form.dart';
import 'package:food_delivery_driver/services/driver_vehicle_service.dart';

ServiceFormData formFor(String product) => ServiceFormData.fromJson({
  'product': product,
  'label': product == 'delivery' ? 'Food & Quick Delivery' : 'Cab & Parcel',
  'intro': 'Intro for $product',
  'classes': product == 'delivery'
      ? [
          {'id': 1, 'name': 'Bicycle', 'documents': [{'id': 10, 'name': 'ID proof', 'has_number': true, 'needs_expiry': false}], 'allows': {'delivery': true, 'ride_tiers': [], 'parcels': []}},
          {'id': 2, 'name': 'Motorbike / Scooter', 'documents': [{'id': 20, 'name': 'Driving licence', 'has_number': true, 'needs_expiry': true}, {'id': 21, 'name': 'Registration certificate (RC)', 'has_number': true, 'needs_expiry': true}], 'allows': {'delivery': true, 'ride_tiers': ['Bike'], 'parcels': [{'name': '2 Wheeler', 'range': '0 to 20 kg'}]}},
        ]
      : [
          {'id': 4, 'name': 'Cab', 'documents': [{'id': 20, 'name': 'Driving licence', 'has_number': true, 'needs_expiry': true}], 'allows': {'delivery': false, 'ride_tiers': ['Sedan', 'SUV'], 'parcels': []}},
        ],
});

void main() {
  testWidgets('the first question is the service, and it asks nothing else', (t) async {
    String? picked;
    await t.pumpWidget(MaterialApp(home: ServiceChoiceView(onPick: (p) => picked = p)));
    expect(find.text('What do you want to do?'), findsOneWidget);
    expect(find.text('Food & Quick Delivery'), findsOneWidget);
    expect(find.text('Cab & Parcel'), findsOneWidget);
    expect(find.byType(TextField), findsNothing);
    await t.tap(find.byKey(const Key('chooseRide')));
    expect(picked, 'ride_parcel');
    await t.tap(find.byKey(const Key('chooseDelivery')));
    expect(picked, 'delivery');
  });

  test('choosing a service loads its own form, and a failure can be retried', () async {
    final asked = <String>[];
    var fail = true;
    final reg = ServiceRegistration(loader: (p) async {
      asked.add(p);
      if (fail) throw Exception('No connection');
      return formFor(p);
    });
    await reg.choose('delivery');
    expect(reg.form, isNull);
    expect(reg.error, 'No connection');
    fail = false;
    await reg.choose('delivery');
    expect(reg.form!.classes.map((c) => c.name), ['Bicycle', 'Motorbike / Scooter']);
    reg.reset();
    expect(reg.product, isNull);
    await reg.choose('ride_parcel');
    expect(reg.form!.classes.map((c) => c.name), ['Cab']);
    expect(asked, ['delivery', 'delivery', 'ride_parcel']);
  });

  testWidgets('the vehicle step lists the vehicles for the service and the details follow the one picked', (t) async {
    final reg = ServiceRegistration(loader: (p) async => formFor(p));
    await reg.choose('delivery');
    await t.binding.setSurfaceSize(const Size(420, 1000));
    await t.pumpWidget(MaterialApp(home: Scaffold(body: SingleChildScrollView(child: ListenableBuilder(listenable: reg, builder: (context, child) => ServiceVehicleStep(reg: reg, onChangeService: reg.reset))))));
    expect(find.byKey(const Key('serviceLabel')), findsOneWidget);
    expect(find.text('Bicycle'), findsOneWidget);
    expect(find.text('Cab'), findsNothing);
    expect(find.byKey(const Key('regNumber')), findsNothing, reason: 'nothing to fill in until a vehicle is chosen');

    await t.tap(find.byKey(const Key('reg_class_2')));
    await t.pumpAndSettle();
    expect(find.textContaining('Rides: Bike'), findsOneWidget);
    expect(find.text('Vehicle number *'), findsOneWidget, reason: 'a vehicle with an RC asks for its number');

    await t.tap(find.byKey(const Key('reg_class_1')));
    await t.pumpAndSettle();
    expect(find.text('Vehicle number (optional)'), findsOneWidget, reason: 'a bicycle has no registration number');
  });

  testWidgets('the documents step asks exactly what the chosen vehicle needs, and the application carries it', (t) async {
    final reg = ServiceRegistration(loader: (p) async => formFor(p));
    await reg.choose('delivery');
    expect(reg.validateVehicle(), 'Choose the vehicle you drive.');
    reg.selectClass(reg.form!.classes.last);
    expect(reg.validateVehicle(), 'Enter the vehicle number.');
    reg.number.text = 'mh12 ab 1';
    expect(reg.validateVehicle(), isNull);

    await t.binding.setSurfaceSize(const Size(420, 1100));
    await t.pumpWidget(MaterialApp(home: Scaffold(body: SingleChildScrollView(child: ListenableBuilder(listenable: reg, builder: (context, child) => ServiceDocumentsStep(reg: reg, pickPath: () async => '/tmp/doc.jpg', pickDate: () async => '2028-02-02'))))));
    expect(find.text('Driving licence'), findsOneWidget);
    expect(find.text('Registration certificate (RC)'), findsOneWidget);
    expect(find.text('ID proof'), findsNothing, reason: 'a bicycle document is not asked of a motorbike');
    expect(reg.validateDocs(), 'Upload your Driving licence.');

    for (final id in [20, 21]) {
      await t.tap(find.byKey(Key('reg_pick_$id')));
      await t.pumpAndSettle();
      await t.tap(find.byKey(Key('reg_expiry_$id')));
      await t.pumpAndSettle();
    }
    expect(reg.validateDocs(), 'Enter the Driving licence number.');
    await t.enterText(find.byKey(const Key('reg_number_20')), 'dl-1');
    await t.enterText(find.byKey(const Key('reg_number_21')), 'rc-1');
    expect(reg.validateDocs(), isNull);

    final f = reg.fields();
    expect(f['service_product'], 'delivery');
    expect(f['vehicle_class_id'], '2');
    expect(f['vehicle_number'], 'mh12 ab 1');
    expect(f['document_numbers[20]'], 'dl-1');
    expect(f['document_expiry[21]'], '2028-02-02');
    expect(reg.files(), {'documents[20]': '/tmp/doc.jpg', 'documents[21]': '/tmp/doc.jpg'});
  });
}

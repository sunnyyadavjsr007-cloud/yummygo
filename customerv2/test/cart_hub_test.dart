import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:customerv2/main.dart' show appNavigatorKey;
import 'package:customerv2/models/catalog_models.dart';
import 'package:customerv2/providers/cart_provider.dart';

void main() {
  ProductItem item(int id, int restaurant, String name) => ProductItem(
    id: id,
    name: name,
    price: 100,
    mrp: 120,
    restaurantId: restaurant,
    restaurantName: 'R$restaurant',
  );

  test('every service has its own cart', () {
    final hub = CartHub();
    final quick = hub.forService('grocery');
    final food = hub.forService('food');
    expect(identical(quick, food), false);
    expect(identical(hub.forService('dining'), food), true); // dining is food

    quick.setQuantity(item(1, 10, 'Milk'), 2, serviceType: 'grocery');
    food.setQuantity(item(2, 20, 'Biryani'), 1, serviceType: 'food');
    food.setQuantity(
      item(4, 20, 'Raita'),
      1,
      serviceType: 'food',
    ); // same restaurant: added

    expect(quick.itemCount, 2);
    expect(food.itemCount, 2);
    expect(quick.quantityOf(2), 0); // the food item is not in the quick cart
    expect(food.quantityOf(1), 0);
    expect(food.groups.length, 1);
    expect(hub.totalItems, 4);

    quick.clear();
    expect(quick.itemCount, 0);
    expect(food.itemCount, 2); // clearing one service leaves the other
    hub.clearAll();
    expect(hub.totalItems, 0);
  });

  testWidgets(
    'adding from another restaurant asks first, and only then clears the cart',
    (tester) async {
      final food = CartProvider(service: 'food');
      await tester.pumpWidget(
        MaterialApp(
          navigatorKey: appNavigatorKey,
          home: const Scaffold(body: SizedBox()),
        ),
      );
      food.setQuantity(item(2, 20, 'Biryani'), 1, serviceType: 'food');
      expect(food.itemCount, 1);

      // A different restaurant: nothing is added until the customer answers.
      food.setQuantity(item(3, 21, 'Pizza'), 1, serviceType: 'food');
      await tester.pumpAndSettle();
      expect(find.text('Replace cart items?'), findsOneWidget);
      expect(food.quantityOf(3), 0);

      await tester.tap(find.text('Keep cart'));
      await tester.pumpAndSettle();
      expect(food.quantityOf(2), 1);
      expect(food.quantityOf(3), 0);

      food.setQuantity(item(3, 21, 'Pizza'), 1, serviceType: 'food');
      await tester.pumpAndSettle();
      await tester.tap(find.text('Clear & add'));
      await tester.pumpAndSettle();
      expect(food.quantityOf(2), 0); // old restaurant's items are gone
      expect(food.quantityOf(3), 1);
      expect(food.groups.length, 1);
    },
  );
}

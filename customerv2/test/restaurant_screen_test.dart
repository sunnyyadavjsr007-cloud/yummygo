import 'package:customerv2/models/catalog_models.dart';
import 'package:customerv2/providers/app_shell_provider.dart';
import 'package:customerv2/providers/cart_provider.dart';
import 'package:customerv2/screens/food/food_screens.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

void main() {
  testWidgets('RestaurantMenuScreen builds cleanly', (tester) async {
    await tester.pumpWidget(
      MultiProvider(
        providers: [
          ChangeNotifierProvider(create: (_) => AppShellProvider()),
          ChangeNotifierProvider(create: (_) => CartProvider()),
        ],
        child: const MaterialApp(
          home: RestaurantMenuScreen(
            store: StoreModel(id: 1, name: "Maria's Kitchen", rating: 5.0),
          ),
        ),
      ),
    );
    await tester.pump();
    expect(find.text("Maria's Kitchen"), findsOneWidget);
  });
}

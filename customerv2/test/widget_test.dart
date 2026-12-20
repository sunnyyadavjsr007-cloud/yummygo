import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:customerv2/main.dart';
import 'package:customerv2/providers/app_shell_provider.dart';
import 'package:customerv2/providers/auth_provider.dart';
import 'package:customerv2/providers/cart_provider.dart';

void main() {
  testWidgets('HyperDash customerv2 renders root shell', (tester) async {
    await tester.pumpWidget(
      MultiProvider(
        providers: [
          ChangeNotifierProvider(create: (_) => AuthProvider()),
          ChangeNotifierProvider(create: (_) => AppShellProvider()),
          ChangeNotifierProvider(create: (_) => CartHub()),
        ],
        child: const HyperDashCustomerV2App(),
      ),
    );
    expect(find.byType(HyperDashCustomerV2App), findsOneWidget);
  });
}

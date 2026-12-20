import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:customerv2/screens/auth/auth_screens.dart';

void main() {
  for (final n in [4, 6, 8]) {
    testWidgets('OtpBoxes draws $n boxes and completes at $n digits', (
      t,
    ) async {
      final c = TextEditingController();
      var done = 0;
      await t.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: OtpBoxes(length: n, controller: c, onCompleted: () => done++),
          ),
        ),
      );
      expect(find.byType(AspectRatio), findsNWidgets(n));
      c.text = '1234567890'.substring(0, n - 1);
      await t.pump();
      expect(done, 0);
      c.text = '1234567890'.substring(0, n);
      await t.pump();
      expect(done, 1);
    });
  }
}

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:hyperdash_technician/screens/job_work_panel.dart';

Widget host(Map<String, dynamic> job) => MaterialApp(
  home: Scaffold(
    body: SingleChildScrollView(
      child: JobWorkSection(job: job, onJob: (_) {}),
    ),
  ),
);

void main() {
  testWidgets('photos can be added while on site and working, not before', (
    tester,
  ) async {
    await tester.pumpWidget(
      host({'id': 1, 'status': 'in_progress', 'evidence': []}),
    );
    expect(find.text('Add photo'), findsOneWidget);
    expect(find.textContaining('No photos yet'), findsOneWidget);

    await tester.pumpWidget(
      host({'id': 1, 'status': 'arrived', 'evidence': []}),
    );
    expect(find.text('Add photo'), findsOneWidget);

    await tester.pumpWidget(
      host({'id': 1, 'status': 'accepted', 'evidence': []}),
    );
    expect(find.text('Add photo'), findsNothing);
    expect(
      find.text('Work & photos'),
      findsNothing,
      reason: 'nothing to show yet',
    );
  });

  testWidgets(
    'after finishing, the technician sees their note and that the customer must confirm',
    (tester) async {
      await tester.pumpWidget(
        host({
          'id': 1,
          'status': 'awaiting_customer_confirmation',
          'completion_summary': 'Cleaned the filters',
          'evidence': [],
        }),
      );
      expect(
        find.text('Waiting for the customer to confirm the work.'),
        findsOneWidget,
      );
      expect(find.textContaining('Cleaned the filters'), findsOneWidget);
      expect(
        find.text('Add photo'),
        findsNothing,
        reason: 'the job is no longer open for photos',
      );
    },
  );

  testWidgets(
    'the customer-not-available option appears only when the server allows it',
    (tester) async {
      await tester.pumpWidget(
        host({
          'id': 1,
          'status': 'arrived',
          'evidence': [],
          'can_report_no_show': false,
        }),
      );
      expect(find.text('Customer not available'), findsNothing);

      await tester.pumpWidget(
        host({
          'id': 1,
          'status': 'arrived',
          'evidence': [],
          'can_report_no_show': true,
        }),
      );
      expect(find.text('Customer not available'), findsOneWidget);
    },
  );

  testWidgets('a photo is labelled with what it shows', (tester) async {
    await tester.pumpWidget(
      host({
        'id': 1,
        'status': 'in_progress',
        'evidence': [
          {
            'id': 1,
            'type': 'before',
            'url': '/api/v1/technician/jobs/1/evidence/1',
          },
          {
            'id': 2,
            'type': 'after',
            'url': '/api/v1/technician/jobs/1/evidence/2',
          },
        ],
      }),
    );
    expect(find.text('Before'), findsOneWidget);
    expect(find.text('After'), findsOneWidget);
    expect(find.textContaining('No photos yet'), findsNothing);
  });
}

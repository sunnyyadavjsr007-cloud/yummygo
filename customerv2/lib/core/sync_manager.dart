import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';

import 'api_client.dart';
import 'local_catalog.dart';

/// Keeps [LocalCatalog] in step with the server without ever blocking the UI.
///
/// * First run downloads a snapshot page by page; after that only changes (and deletions) are fetched, using the
///   durable cursor stored with the data.
/// * One sync at a time (a second request while one runs is ignored).
/// * A failed page is retried with exponential backoff; pages already applied stay applied.
/// * Runs shortly after start, every [interval] while the app is open, and when the app returns to the foreground.
class SyncManager with WidgetsBindingObserver {
  SyncManager._();
  static final SyncManager instance = SyncManager._();

  static const interval = Duration(minutes: 10);
  static const _pageSize = 300;
  static const _maxPagesPerRun = 80;

  bool _running = false;
  DateTime? _lastOk;
  int _failures = 0;
  int get failures => _failures;

  void start() {
    WidgetsBinding.instance.addObserver(this);
    Future.delayed(const Duration(seconds: 4), syncNow);
    Timer.periodic(interval, (_) => syncNow());
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed &&
        (_lastOk == null ||
            DateTime.now().difference(_lastOk!) > const Duration(minutes: 2))) {
      syncNow();
    }
  }

  Future<void> syncNow() async {
    if (_running) return;
    _running = true;
    try {
      var cursor = await LocalCatalog.cursor();
      for (var page = 0; page < _maxPagesPerRun; page++) {
        final res = await _fetchWithBackoff(cursor);
        if (res == null) {
          return; // gave up for now; try again at the next trigger
        }
        final next = (res['next_cursor'] ?? '').toString();
        await LocalCatalog.apply(
          upserts: Map<String, dynamic>.from(
            res['upserts'] as Map? ?? const {},
          ),
          deleted: Map<String, dynamic>.from(
            res['deleted'] as Map? ?? const {},
          ),
          cursor: next,
          reset: res['reset'] == true,
        );
        cursor = next;
        if (res['has_more'] != true) break;
      }
      _lastOk = DateTime.now();
      _failures = 0;
      if (kDebugMode) {
        debugPrint(
          '[sync] done, products=${await LocalCatalog.count('products')}',
        );
      }
    } catch (e) {
      _failures++;
      if (kDebugMode) debugPrint('[sync] failed: $e');
    } finally {
      _running = false;
    }
  }

  Future<Map<String, dynamic>?> _fetchWithBackoff(String cursor) async {
    for (var attempt = 0; attempt < 4; attempt++) {
      try {
        final res = await ApiClient.get(
          '/v1/sync',
          query: {'cursor': cursor, 'limit': '$_pageSize'},
        );
        if (res['success'] == true) return res;
      } catch (_) {}
      if (attempt < 3) {
        await Future.delayed(
          Duration(seconds: math.pow(2, attempt + 1).toInt()),
        ); // 2s, 4s, 8s
      }
    }
    _failures++;
    return null;
  }
}

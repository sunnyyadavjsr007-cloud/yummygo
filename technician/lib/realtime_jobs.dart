import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'core/api.dart';
import 'location_reporter.dart';
import 'format.dart';

class TechNotification {
  TechNotification({
    required this.id,
    required this.title,
    required this.body,
    required this.at,
    this.jobId,
    this.jobData,
    this.unread = true,
  });

  final String id;
  final String title;
  final String body;
  final DateTime at;
  final int? jobId;
  final Map<String, dynamic>? jobData;
  bool unread;
}

/// Realtime job monitor for the Technician App:
/// - Polls GET /v1/technician/jobs?scope=active every 15s while online.
/// - Detects newly assigned jobs and surfaces a full-screen incoming order overlay
///   + haptic/sound alert + notification center entry.
/// - Detects status updates on existing jobs and surfaces a slide-down realtime toast.
class RealtimeJobsController extends ChangeNotifier {
  static const _kOnlineKey = 'tech_duty_online';

  bool online = true;
  bool loading = false;
  String? error;
  List<Map<String, dynamic>> activeJobs = [];
  final List<TechNotification> notifications = [];

  /// Pending full-screen incoming order overlay (null when dismissed).
  Map<String, dynamic>? incomingOverlayJob;

  /// Active slide-down top banner toast (null when hidden).
  TechNotification? activeToast;

  final Map<int, String> _knownStatuses = {};
  bool _initialized = false;
  Timer? _pollTimer;
  Timer? _toastTimer;

  int get unreadCount => notifications.where((n) => n.unread).length;

  Future<void> start() async {
    final prefs = await SharedPreferences.getInstance();
    online = prefs.getBool(_kOnlineKey) ?? true;
    await refresh(initial: true);
    _pollTimer?.cancel();
    _pollTimer = Timer.periodic(const Duration(seconds: 15), (_) {
      if (online && Api.hasToken) {
        refresh(silent: true);
      }
    });
  }

  void stop() {
    _pollTimer?.cancel();
    _toastTimer?.cancel();
    _pollTimer = null;
    _toastTimer = null;
    activeJobs = [];
    _knownStatuses.clear();
    _initialized = false;
    incomingOverlayJob = null;
    activeToast = null;
    notifyListeners();
  }

  Future<void> toggleOnline() async {
    online = !online;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(_kOnlineKey, online);
    notifyListeners();
    if (online) {
      showToast(
        TechNotification(
          id: 'duty-${DateTime.now().millisecondsSinceEpoch}',
          title: 'You are Online',
          body: 'Live job alerts & screen overlay are active.',
          at: DateTime.now(),
          unread: false,
        ),
      );
      await refresh(silent: true);
    }
  }

  Future<void> refresh({bool silent = false, bool initial = false}) async {
    if (!Api.hasToken) return;
    if (!silent) {
      loading = activeJobs.isEmpty;
      error = null;
      notifyListeners();
    }
    try {
      final res = await Api.get(
        '/v1/technician/jobs',
        query: {'scope': 'active'},
      );
      final list = (res['data'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();

      if (_initialized && !initial) {
        for (final job in list) {
          final id = (job['id'] as num?)?.toInt();
          if (id == null) continue;
          final status = '${job['status'] ?? ''}';
          final svcName =
              '${(job['service'] as Map?)?['name'] ?? 'New Service'}';
          final bookingNo = '${job['booking_number'] ?? '#$id'}';

          if (!_knownStatuses.containsKey(id)) {
            // Brand-new order arrived in realtime -> trigger full-screen overlay + sound/haptic!
            _alertSound();
            incomingOverlayJob = job;
            final n = TechNotification(
              id: 'new-$id-${DateTime.now().millisecondsSinceEpoch}',
              title: 'New Order $bookingNo',
              body: svcName,
              at: DateTime.now(),
              jobId: id,
              jobData: job,
            );
            notifications.insert(0, n);
            showToast(n);
          } else if (_knownStatuses[id] != status) {
            // Existing order status updated -> realtime toast!
            final st = statusStyle(status).label;
            final n = TechNotification(
              id: 'upd-$id-$status-${DateTime.now().millisecondsSinceEpoch}',
              title: '$bookingNo · $st',
              body: svcName,
              at: DateTime.now(),
              jobId: id,
              jobData: job,
            );
            notifications.insert(0, n);
            showToast(n);
          }
        }
      }

      _knownStatuses
        ..clear()
        ..addEntries(
          list
              .where((j) => j['id'] is num)
              .map((j) => MapEntry((j['id'] as num).toInt(), '${j['status']}')),
        );
      _initialized = true;
      activeJobs = list;
      // share the position only for a job that is on its way
      final travelling = list
          .where((j) => j['status'] == 'on_the_way' || j['status'] == 'arrived')
          .toList();
      if (travelling.isEmpty) {
        LocationReporter.instance.stop();
      } else {
        LocationReporter.instance.sync(
          (travelling.first['id'] as num).toInt(),
          '${travelling.first['status']}',
        );
      }
      error = null;
    } on ApiException catch (e) {
      if (!silent) error = e.message;
    } catch (_) {
      if (!silent) {
        error = 'Could not load your jobs. Check your connection.';
      }
    } finally {
      if (!silent) loading = false;
      notifyListeners();
    }
  }

  void dismissOverlay() {
    if (incomingOverlayJob == null) return;
    incomingOverlayJob = null;
    notifyListeners();
  }

  void showToast(TechNotification n) {
    activeToast = n;
    notifyListeners();
    _toastTimer?.cancel();
    _toastTimer = Timer(const Duration(seconds: 5), () {
      activeToast = null;
      notifyListeners();
    });
  }

  void dismissToast() {
    _toastTimer?.cancel();
    activeToast = null;
    notifyListeners();
  }

  void markRead(String id) {
    for (final n in notifications) {
      if (n.id == id) n.unread = false;
    }
    notifyListeners();
  }

  void markAllRead() {
    for (final n in notifications) {
      n.unread = false;
    }
    notifyListeners();
  }

  void _alertSound() {
    HapticFeedback.heavyImpact();
    SystemSound.play(SystemSoundType.alert);
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _toastTimer?.cancel();
    super.dispose();
  }
}

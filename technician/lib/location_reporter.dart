import 'dart:async';
import 'package:geolocator/geolocator.dart';
import 'core/api.dart';

/// Tells the server where the technician is, but only while a job is "on the way" or "arrived" (the customer of that job
/// can then see how far away they are). It stops as soon as the job moves on, never runs for jobs that are not travelling,
/// and keeps quiet if the technician has not allowed location.
///
/// It runs while the app is open. Reporting with the screen off needs an Android foreground service, which is not built yet.
class LocationReporter {
  LocationReporter._();
  static final LocationReporter instance = LocationReporter._();

  static const _every = Duration(seconds: 15);

  Timer? _timer;
  int? _jobId;
  bool _sending = false;

  bool get running => _timer != null;

  /// Call whenever a job's status is known. Starts, keeps or stops reporting to match.
  void sync(int jobId, String status) {
    final travelling = status == 'on_the_way' || status == 'arrived';
    if (!travelling) {
      if (_jobId == jobId) stop();
      return;
    }
    if (_jobId == jobId && _timer != null) return;
    stop();
    _jobId = jobId;
    _send();
    _timer = Timer.periodic(_every, (_) => _send());
  }

  void stop() {
    _timer?.cancel();
    _timer = null;
    _jobId = null;
  }

  Future<void> _send() async {
    final job = _jobId;
    if (job == null || _sending) return;
    _sending = true;
    try {
      if (!await Geolocator.isLocationServiceEnabled()) return;
      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied)
        permission = await Geolocator.requestPermission();
      if (permission == LocationPermission.denied ||
          permission == LocationPermission.deniedForever)
        return;

      final p = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(
          accuracy: LocationAccuracy.high,
          timeLimit: Duration(seconds: 10),
        ),
      );
      await Api.post(
        '/v1/technician/jobs/$job/location',
        body: {
          'lat': p.latitude,
          'lng': p.longitude,
          'accuracy': p.accuracy.round(),
        },
      );
    } on ApiException catch (e) {
      // the job is no longer travelling (or is not ours): there is nothing more to report
      if (e.code == 'INVALID_STATE' ||
          e.statusCode == 404 ||
          e.statusCode == 403)
        stop();
    } catch (_) {
      // no signal or no GPS fix this time; the next tick tries again
    } finally {
      _sending = false;
    }
  }
}

import 'dart:async';
import 'dart:math' as math;
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../l10n/tr.dart';

/// While the technician is on the way: how far they are and how fresh that is. It only asks the server while the
/// booking is "on the way" or "arrived"; anyone else's booking is simply not found.
class TrackingCard extends StatefulWidget {
  const TrackingCard({
    super.key,
    required this.bookingId,
    required this.status,
    required this.accent,
  });

  final int bookingId;
  final String status;
  final Color accent;

  @override
  State<TrackingCard> createState() => _TrackingCardState();
}

class _TrackingCardState extends State<TrackingCard> {
  Map<String, dynamic>? _t;
  Timer? _timer;

  bool get _live => widget.status == 'on_the_way' || widget.status == 'arrived';

  @override
  void initState() {
    super.initState();
    _sync();
  }

  @override
  void didUpdateWidget(covariant TrackingCard old) {
    super.didUpdateWidget(old);
    if (old.status != widget.status) _sync();
  }

  /// Polls only while the booking is live; a booking that is not on the way costs nothing.
  void _sync() {
    _timer?.cancel();
    _timer = null;
    if (!_live) return;
    _load();
    _timer = Timer.periodic(const Duration(seconds: 15), (_) => _load());
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    if (!_live) return;
    try {
      final res = await ApiClient.get(
        '/v1/service/bookings/${widget.bookingId}/tracking',
      );
      if (mounted)
        setState(() => _t = Map<String, dynamic>.from(res['data'] as Map));
    } catch (_) {
      // keep showing the last answer: a dropped connection is not "the technician disappeared"
    }
  }

  /// Straight-line distance in kilometres.
  static double _km(double lat1, double lng1, double lat2, double lng2) {
    const r = 6371.0;
    double rad(double d) => d * math.pi / 180;
    final a =
        math.pow(math.sin(rad(lat2 - lat1) / 2), 2) +
        math.cos(rad(lat1)) *
            math.cos(rad(lat2)) *
            math.pow(math.sin(rad(lng2 - lng1) / 2), 2);
    return 2 * r * math.asin(math.sqrt(a));
  }

  @override
  Widget build(BuildContext context) {
    final t = _t;
    if (!_live || t == null || t['live'] != true)
      return const SizedBox.shrink();

    final name = (t['technician'] as Map?)?['name'] ?? tr('Your technician');
    final loc = t['location'] as Map?;
    final dest = t['destination'] as Map?;
    final arrived = widget.status == 'arrived';

    String line;
    if (arrived) {
      line = tr('{0} has arrived.', [name]);
    } else if (loc == null) {
      line = tr('{0} is on the way. Waiting for their location…', [name]);
    } else if (loc['stale'] == true) {
      line = tr('{0} is on the way. Their location has not updated for a few minutes.', [name]);
    } else if (dest != null) {
      final km = _km(
        (loc['lat'] as num).toDouble(),
        (loc['lng'] as num).toDouble(),
        (dest['lat'] as num).toDouble(),
        (dest['lng'] as num).toDouble(),
      );
      line = tr('{0} is about {1} away.', [name, km < 1 ? '${(km * 1000).round()} m' : '${km.toStringAsFixed(1)} km']);
    } else {
      line = tr('{0} is on the way.', [name]);
    }

    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(top: 14),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: widget.accent.withValues(alpha: .07),
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: widget.accent.withValues(alpha: .25)),
      ),
      child: Row(
        children: [
          Icon(
            arrived
                ? Icons.where_to_vote_rounded
                : Icons.directions_car_rounded,
            color: widget.accent,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Text(
              line,
              style: const TextStyle(
                fontWeight: FontWeight.w700,
                color: AppTheme.ink,
                height: 1.35,
              ),
            ),
          ),
          if (loc != null && !arrived && loc['stale'] != true)
            TextButton(
              onPressed: () => launchUrl(
                Uri.parse(
                  'https://www.google.com/maps/search/?api=1&query=${loc['lat']},${loc['lng']}',
                ),
                mode: LaunchMode.externalApplication,
              ),
              child: Text(tr('Map')),
            ),
        ],
      ),
    );
  }
}

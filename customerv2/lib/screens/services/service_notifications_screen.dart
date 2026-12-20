import 'dart:async';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import 'market_booking_screens.dart' show ServiceBookingDetailScreen;
import '../../l10n/tr.dart';

/// The bell in the bookings header: shows how many notifications are unread, and opens the list.
class NotificationBell extends StatefulWidget {
  const NotificationBell({super.key, required this.accent});
  final Color accent;

  @override
  State<NotificationBell> createState() => _NotificationBellState();
}

class _NotificationBellState extends State<NotificationBell> {
  int _unread = 0;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _load();
    _timer = Timer.periodic(const Duration(seconds: 45), (_) => _load());
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    if (!ApiClient.isAuthenticated) return;
    try {
      final res = await ApiClient.get(
        '/v1/service/notifications',
        query: {'per_page': '1'},
      );
      final n = int.tryParse('${(res['meta'] as Map?)?['unread'] ?? 0}') ?? 0;
      if (mounted && n != _unread) setState(() => _unread = n);
    } catch (_) {}
  }

  @override
  Widget build(BuildContext context) {
    return IconButton(
      tooltip: tr('Notifications'),
      onPressed: () async {
        await Navigator.of(context).push(
          MaterialPageRoute(builder: (_) => const ServiceNotificationsScreen()),
        );
        _load();
      },
      icon: Badge(
        isLabelVisible: _unread > 0,
        label: Text(_unread > 99 ? '99+' : '$_unread'),
        backgroundColor: const Color(0xFFDC2626),
        child: const Icon(
          Icons.notifications_none_rounded,
          color: AppTheme.ink,
        ),
      ),
    );
  }
}

/// What the customer has been told about their bookings. Tapping one opens that booking.
class ServiceNotificationsScreen extends StatefulWidget {
  const ServiceNotificationsScreen({super.key});

  @override
  State<ServiceNotificationsScreen> createState() =>
      _ServiceNotificationsScreenState();
}

class _ServiceNotificationsScreenState
    extends State<ServiceNotificationsScreen> {
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _items = [];
  int _unread = 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = _items.isEmpty;
      _error = null;
    });
    try {
      final res = await ApiClient.get(
        '/v1/service/notifications',
        query: {'per_page': '50'},
      );
      final list = (res['data'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      if (mounted) {
        setState(() {
          _items = list;
          _unread =
              int.tryParse('${(res['meta'] as Map?)?['unread'] ?? 0}') ?? 0;
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted)
        setState(() => _error = tr('Could not load your notifications.'));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _open(Map<String, dynamic> n) async {
    if (n['read'] != true) {
      ApiClient.post(
        '/v1/service/notifications/${n['id']}/read',
      ).then((_) => _load(), onError: (_) {});
    }
    final bookingId = (n['booking_id'] as num?)?.toInt();
    if (bookingId != null && mounted) {
      await Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => ServiceBookingDetailScreen(bookingId: bookingId),
        ),
      );
    }
  }

  Future<void> _readAll() async {
    try {
      await ApiClient.post('/v1/service/notifications/read-all');
    } catch (_) {}
    _load();
  }

  String _when(dynamic iso) {
    final d = DateTime.tryParse('$iso')?.toLocal();
    if (d == null) return '';
    final diff = DateTime.now().difference(d);
    if (diff.inMinutes < 1) return tr('Just now');
    if (diff.inHours < 1) return tr('{0} min ago', [diff.inMinutes]);
    if (diff.inDays < 1) return '${diff.inHours} h ago';
    return DateFormat('d MMM, h:mm a').format(d);
  }

  IconData _icon(String type) {
    if (type.startsWith('payment') || type.startsWith('refund'))
      return Icons.payments_rounded;
    if (type.contains('on_the_way') || type.contains('arrived'))
      return Icons.directions_car_rounded;
    if (type.contains('completed') || type.contains('completion'))
      return Icons.check_circle_rounded;
    if (type.contains('cancel')) return Icons.event_busy_rounded;
    if (type.startsWith('review')) return Icons.star_rounded;
    return Icons.notifications_rounded;
  }

  @override
  Widget build(BuildContext context) {
    const accent = AppTheme.servicesViolet;
    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        title: Text(
          tr('Notifications'),
          style: TextStyle(
            fontWeight: FontWeight.w900,
            fontSize: 18,
            color: AppTheme.ink,
          ),
        ),
        actions: [
          if (_unread > 0)
            TextButton(onPressed: _readAll, child: Text(tr('Mark all read'))),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? ListView(
                children: const [
                  SizedBox(height: 160),
                  Center(child: CircularProgressIndicator()),
                ],
              )
            : _error != null
            ? ListView(
                padding: const EdgeInsets.all(32),
                children: [
                  const SizedBox(height: 80),
                  Text(
                    _error!,
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: AppTheme.muted),
                  ),
                  TextButton(onPressed: _load, child: Text(tr('Try again'))),
                ],
              )
            : _items.isEmpty
            ? ListView(
                padding: const EdgeInsets.all(32),
                children: [
                  SizedBox(height: 100),
                  Icon(
                    Icons.notifications_off_outlined,
                    size: 44,
                    color: AppTheme.muted,
                  ),
                  SizedBox(height: 12),
                  Text(
                    tr('Nothing yet.\nWe will tell you here when something happens with a booking.'),
                    textAlign: TextAlign.center,
                    style: TextStyle(color: AppTheme.muted, height: 1.4),
                  ),
                ],
              )
            : ListView.separated(
                padding: const EdgeInsets.all(16),
                itemCount: _items.length,
                separatorBuilder: (_, _) => const SizedBox(height: 10),
                itemBuilder: (_, i) {
                  final n = _items[i];
                  final unread = n['read'] != true;
                  return InkWell(
                    borderRadius: BorderRadius.circular(16),
                    onTap: () => _open(n),
                    child: Ink(
                      padding: const EdgeInsets.all(14),
                      decoration: BoxDecoration(
                        color: unread
                            ? accent.withValues(alpha: .06)
                            : Colors.white,
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(
                          color: unread
                              ? accent.withValues(alpha: .3)
                              : AppTheme.border,
                        ),
                      ),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Icon(_icon('${n['type']}'), color: accent, size: 22),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '${n['title']}',
                                  style: TextStyle(
                                    fontWeight: unread
                                        ? FontWeight.w900
                                        : FontWeight.w700,
                                    color: AppTheme.ink,
                                    fontSize: 14.5,
                                  ),
                                ),
                                if ('${n['body'] ?? ''}'.isNotEmpty)
                                  Padding(
                                    padding: const EdgeInsets.only(top: 3),
                                    child: Text(
                                      '${n['body']}',
                                      style: const TextStyle(
                                        color: AppTheme.muted,
                                        fontSize: 13,
                                        height: 1.35,
                                      ),
                                    ),
                                  ),
                                Padding(
                                  padding: const EdgeInsets.only(top: 6),
                                  child: Text(
                                    _when(n['at']),
                                    style: const TextStyle(
                                      color: AppTheme.muted,
                                      fontSize: 11.5,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                          if (unread)
                            Container(
                              margin: const EdgeInsets.only(top: 4, left: 6),
                              width: 9,
                              height: 9,
                              decoration: const BoxDecoration(
                                color: Color(0xFFDC2626),
                                shape: BoxShape.circle,
                              ),
                            ),
                        ],
                      ),
                    ),
                  );
                },
              ),
      ),
    );
  }
}

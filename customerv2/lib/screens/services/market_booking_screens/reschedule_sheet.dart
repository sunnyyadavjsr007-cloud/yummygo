part of '../market_booking_screens.dart';

/// Pick a new date and time for an existing booking (same professional, so only their free times are shown).
class _RescheduleSheet extends StatefulWidget {
  const _RescheduleSheet({required this.booking, required this.accent});
  final Map<String, dynamic> booking;
  final Color accent;

  @override
  State<_RescheduleSheet> createState() => _RescheduleSheetState();
}

class _RescheduleSheetState extends State<_RescheduleSheet> {
  late final List<DateTime> _dates = List.generate(
    14,
    (i) => DateTime.now().add(Duration(days: i)),
  );
  DateTime _date = DateTime.now();
  List<Map<String, dynamic>> _slots = [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    final b = widget.booking;
    try {
      final res = await ApiClient.get(
        '/v1/service/bookings/${b['id']}/availability',
        query: {'date': _ymd(_date)},
      );
      if (mounted) {
        setState(() => _slots = _maps((res['data'] as Map?)?['slots']));
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = tr('Could not load times.'));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final wd = DateFormat('EEE');
    final accent = widget.accent;
    return Padding(
      padding: EdgeInsets.fromLTRB(
        18,
        14,
        18,
        20 + MediaQuery.of(context).viewInsets.bottom,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Center(
            child: Container(
              width: 40,
              height: 4,
              margin: const EdgeInsets.only(bottom: 14),
              decoration: BoxDecoration(
                color: const Color(0xFFCBD5E1),
                borderRadius: BorderRadius.circular(99),
              ),
            ),
          ),
          Text(
            tr('Choose a new time'),
            style: TextStyle(
              fontWeight: FontWeight.w900,
              fontSize: 17.5,
              color: AppTheme.ink,
            ),
          ),
          const SizedBox(height: 14),
          SizedBox(
            height: 66,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              itemCount: _dates.length,
              separatorBuilder: (_, _) => const SizedBox(width: 8),
              itemBuilder: (_, i) {
                final d = _dates[i];
                final sel = _ymd(d) == _ymd(_date);
                return GestureDetector(
                  onTap: () {
                    setState(() => _date = d);
                    _load();
                  },
                  child: Container(
                    width: 58,
                    decoration: BoxDecoration(
                      color: sel ? accent : Colors.white,
                      borderRadius: BorderRadius.circular(15),
                      border: Border.all(
                        color: sel ? accent : const Color(0xFFE2E8F0),
                      ),
                    ),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Text(
                          i == 0 ? tr('Today') : wd.format(d),
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w700,
                            color: sel ? Colors.white : AppTheme.muted,
                          ),
                        ),
                        Text(
                          '${d.day}',
                          style: TextStyle(
                            fontSize: 18,
                            fontWeight: FontWeight.w900,
                            color: sel ? Colors.white : AppTheme.ink,
                          ),
                        ),
                      ],
                    ),
                  ),
                );
              },
            ),
          ),
          const SizedBox(height: 14),
          if (_loading)
            Padding(
              padding: const EdgeInsets.all(16),
              child: Center(child: CircularProgressIndicator(color: accent)),
            )
          else if (_error != null)
            Text(_error!, style: const TextStyle(color: _red))
          else if (_slots.isEmpty)
            Text(
              tr('No times are free on this day.'),
              style: TextStyle(color: AppTheme.muted),
            )
          else
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final s in _slots)
                  GestureDetector(
                    onTap: () => Navigator.of(context).pop('${s['start']}'),
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 14,
                        vertical: 10,
                      ),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: const Color(0xFFE2E8F0)),
                      ),
                      child: Text(
                        _time(_wall(s['start'])!),
                        style: const TextStyle(
                          fontWeight: FontWeight.w800,
                          fontSize: 12.5,
                          color: AppTheme.ink,
                        ),
                      ),
                    ),
                  ),
              ],
            ),
          const SizedBox(height: 8),
        ],
      ),
    );
  }
}

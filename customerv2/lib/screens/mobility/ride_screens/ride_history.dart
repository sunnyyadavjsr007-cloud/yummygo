part of '../ride_screens.dart';

class _RideHistory extends StatefulWidget {
  const _RideHistory();

  @override
  State<_RideHistory> createState() => _RideHistoryState();
}

class _RideHistoryState extends State<_RideHistory> {
  List<Map<String, dynamic>> _rides = [];
  bool _loading = true;
  String? _error;

  bool? _wasLoggedIn;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // This tab stays alive in the shell, so follow sign-in / sign-out instead of checking once.
    final loggedIn = context.watch<AuthProvider>().isLoggedIn;
    if (_wasLoggedIn != loggedIn) {
      _wasLoggedIn = loggedIn;
      if (loggedIn) {
        _load();
      } else {
        _rides = [];
        _loading = false;
      }
    }
  }

  Future<void> _load() async {
    if (!ApiClient.isAuthenticated) {
      setState(() => _loading = false);
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get('/rides');
      if (mounted) {
        setState(
          () => _rides = (res['data'] as List? ?? const [])
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList(),
        );
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = tr('Could not load your trips.'));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!ApiClient.isAuthenticated) {
      return Center(
        child: FilledButton(
          onPressed: () async {
            if (await _ensureLoggedIn(context)) _load();
          },
          child: Text(tr('Log in to see your trips')),
        ),
      );
    }
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) return Center(child: Text(_error!));
    if (_rides.isEmpty) {
      return Center(
        child: Text(tr('No rides yet. Your trips will show up here.')),
      );
    }
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.separated(
        padding: const EdgeInsets.all(14),
        itemCount: _rides.length,
        separatorBuilder: (_, _) => const SizedBox(height: 8),
        itemBuilder: (_, i) {
          final r = _rides[i];
          final rental = r['booking_type'] == 'rental';
          return ListTile(
            tileColor: Colors.white,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(14),
              side: const BorderSide(color: AppTheme.border),
            ),
            leading: Icon(
              rental ? Icons.schedule_rounded : Icons.local_taxi_rounded,
              color: _amber,
            ),
            title: Text(
              '${r['vehicle_name']} · ${r['ride_number'] ?? ''}',
              style: const TextStyle(fontWeight: FontWeight.w800),
            ),
            subtitle: Text(
              '${r['pickup_address']}\n${r['status_label']}',
              maxLines: 3,
              overflow: TextOverflow.ellipsis,
            ),
            isThreeLine: true,
            trailing: Text(
              _money((r['fare'] as num?) ?? 0),
              style: const TextStyle(fontWeight: FontWeight.w900),
            ),
            onTap: () => Navigator.of(context)
                .push(
                  MaterialPageRoute(
                    builder: (_) =>
                        RideTrackScreen(rideId: (r['id'] as num).toInt()),
                  ),
                )
                .then((_) => _load()),
          );
        },
      ),
    );
  }
}

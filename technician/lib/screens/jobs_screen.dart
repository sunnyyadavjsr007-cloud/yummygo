import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../core/api.dart';
import '../format.dart';
import '../realtime_jobs.dart';
import '../theme.dart';
import 'job_detail_screen.dart';

/// The technician's jobs hub: Upcoming (active) and Past (completed/closed/cancelled).
class JobsScreen extends StatefulWidget {
  const JobsScreen({super.key});

  @override
  State<JobsScreen> createState() => _JobsScreenState();
}

class _JobsScreenState extends State<JobsScreen> {
  bool _past = false;
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _jobs = [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = _jobs.isEmpty;
      _error = null;
    });
    try {
      final res = await Api.get(
        '/v1/technician/jobs',
        query: {'scope': _past ? 'past' : 'active'},
      );
      final list = (res['data'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      if (mounted) setState(() => _jobs = list);
      if (!_past && mounted) {
        context.read<RealtimeJobsController>().refresh(silent: true);
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) {
        setState(
          () => _error = 'Could not load your jobs. Check your connection.',
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _scope(bool past) {
    if (_past == past) return;
    setState(() {
      _past = past;
      _jobs = [];
    });
    _load();
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      bottom: false,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Padding(
            padding: EdgeInsets.fromLTRB(16, 14, 16, 10),
            child: Text(
              'My Jobs',
              style: TextStyle(
                fontSize: 20,
                fontWeight: FontWeight.w900,
                color: Brand.ink,
                letterSpacing: -0.3,
              ),
            ),
          ),
          // Segmented Glass Pill Switcher
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
            child: Container(
              padding: const EdgeInsets.all(4),
              decoration: BoxDecoration(
                color: const Color(0xFFF1F5F9),
                borderRadius: BorderRadius.circular(14),
              ),
              child: Row(
                children: [
                  _segBtn('Upcoming', !_past, () => _scope(false)),
                  _segBtn('Past', _past, () => _scope(true)),
                ],
              ),
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              color: Brand.primary,
              onRefresh: _load,
              child: _loading
                  ? ListView(
                      children: const [
                        SizedBox(height: 160),
                        Center(
                          child: CircularProgressIndicator(
                            color: Brand.primary,
                          ),
                        ),
                      ],
                    )
                  : _error != null
                  ? ListView(
                      padding: const EdgeInsets.all(24),
                      children: [
                        const SizedBox(height: 60),
                        Container(
                          padding: const EdgeInsets.all(20),
                          decoration: glassCard(radius: 20),
                          child: Column(
                            children: [
                              const Icon(
                                Icons.cloud_off_rounded,
                                size: 38,
                                color: Brand.muted,
                              ),
                              const SizedBox(height: 10),
                              Text(
                                _error!,
                                textAlign: TextAlign.center,
                                style: const TextStyle(color: Brand.muted),
                              ),
                              const SizedBox(height: 10),
                              FilledButton(
                                onPressed: _load,
                                style: FilledButton.styleFrom(
                                  backgroundColor: Brand.primary,
                                ),
                                child: const Text('Try again'),
                              ),
                            ],
                          ),
                        ),
                      ],
                    )
                  : _jobs.isEmpty
                  ? ListView(
                      padding: const EdgeInsets.all(28),
                      children: [
                        const SizedBox(height: 70),
                        Center(
                          child: Container(
                            width: 60,
                            height: 60,
                            decoration: const BoxDecoration(
                              color: Brand.primarySoft,
                              shape: BoxShape.circle,
                            ),
                            child: Icon(
                              _past
                                  ? Icons.history_rounded
                                  : Icons.event_available_rounded,
                              size: 28,
                              color: Brand.primary,
                            ),
                          ),
                        ),
                        const SizedBox(height: 12),
                        Text(
                          _past
                              ? 'No finished jobs yet.'
                              : 'No jobs coming up.\nYour provider will assign you a job once they accept one.',
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            color: Brand.muted,
                            height: 1.45,
                            fontWeight: FontWeight.w500,
                          ),
                        ),
                      ],
                    )
                  : ListView.separated(
                      padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
                      itemCount: _jobs.length,
                      separatorBuilder: (_, _) => const SizedBox(height: 11),
                      itemBuilder: (_, i) => JobGlassCard(
                        job: _jobs[i],
                        onTap: () async {
                          await Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => JobDetailScreen(
                                jobId: (_jobs[i]['id'] as num).toInt(),
                                initial: _jobs[i],
                              ),
                            ),
                          );
                          _load();
                        },
                      ),
                    ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _segBtn(String label, bool active, VoidCallback onTap) => Expanded(
    child: GestureDetector(
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 160),
        padding: const EdgeInsets.symmetric(vertical: 9),
        decoration: BoxDecoration(
          color: active ? Colors.white : Colors.transparent,
          borderRadius: BorderRadius.circular(11),
          boxShadow: active
              ? [
                  BoxShadow(
                    color: Brand.ink.withValues(alpha: 0.07),
                    blurRadius: 8,
                    offset: const Offset(0, 2),
                  ),
                ]
              : null,
        ),
        child: Text(
          label,
          textAlign: TextAlign.center,
          style: TextStyle(
            fontWeight: FontWeight.w800,
            fontSize: 13,
            color: active ? Brand.primary : Brand.muted,
          ),
        ),
      ),
    ),
  );
}

class JobGlassCard extends StatelessWidget {
  const JobGlassCard({super.key, required this.job, required this.onTap});
  final Map<String, dynamic> job;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final start = wallTime(job['scheduled_at']);
    final end = wallTime(job['ends_at']);
    final addr = (job['address'] as Map?) ?? const {};
    final cash = (job['collect_cash'] as num?) ?? 0;
    final addrText = [
      addr['address'],
      addr['city'],
    ].where((e) => e != null && '$e'.isNotEmpty).join(', ');

    return GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.all(15),
        decoration: glassCard(radius: 20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                StatusChip('${job['status']}'),
                const Spacer(),
                if (job['booking_number'] != null)
                  Text(
                    '${job['booking_number']}',
                    style: const TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w700,
                      color: Brand.muted,
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 9),
            Text(
              '${(job['service'] as Map?)?['name'] ?? 'Service'}',
              style: const TextStyle(
                fontSize: 15.5,
                fontWeight: FontWeight.w900,
                color: Brand.ink,
              ),
            ),
            if (start != null) ...[
              const SizedBox(height: 6),
              Row(
                children: [
                  const Icon(
                    Icons.schedule_rounded,
                    size: 15,
                    color: Brand.primary,
                  ),
                  const SizedBox(width: 6),
                  Text(
                    '${dayLabel(start)} · ${timeLabel(start)}${end != null ? ' – ${timeLabel(end)}' : ''}',
                    style: const TextStyle(
                      fontWeight: FontWeight.w700,
                      fontSize: 12.5,
                      color: Brand.ink,
                    ),
                  ),
                ],
              ),
            ],
            if (addrText.isNotEmpty) ...[
              const SizedBox(height: 5),
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(
                    Icons.location_on_outlined,
                    size: 15,
                    color: Brand.muted,
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      addrText,
                      style: const TextStyle(
                        color: Brand.muted,
                        fontSize: 12.5,
                      ),
                    ),
                  ),
                ],
              ),
            ],
            const SizedBox(height: 10),
            const Divider(height: 1, color: Color(0xFFF1F5F9)),
            const SizedBox(height: 9),
            Row(
              children: [
                if (cash > 0)
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 9,
                      vertical: 3,
                    ),
                    decoration: BoxDecoration(
                      color: Brand.greenSoft,
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Text(
                      'Cash ${money(cash)}',
                      style: const TextStyle(
                        fontSize: 11.5,
                        fontWeight: FontWeight.w800,
                        color: Color(0xFF15803D),
                      ),
                    ),
                  ),
                const Spacer(),
                const Text(
                  'Open job →',
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w800,
                    color: Brand.primary,
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

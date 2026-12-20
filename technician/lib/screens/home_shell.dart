import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../format.dart';
import '../realtime_jobs.dart';
import '../session.dart';
import '../theme.dart';
import '../widgets/realtime_overlays.dart';
import 'job_detail_screen.dart';
import 'jobs_screen.dart';
import 'notifications_screen.dart';
import 'profile_screen.dart';

/// Signed-in Technician App shell:
/// - Floating frosted white glass bottom navigation (Dashboard, Jobs, Profile)
/// - Live realtime job polling with top slide-down toast & full-screen incoming order overlay
class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _tab = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<RealtimeJobsController>().start();
    });
  }

  void _openJob(Map<String, dynamic> job) {
    final id = (job['id'] as num?)?.toInt();
    if (id == null) return;
    Navigator.of(context)
        .push(
          MaterialPageRoute(
            builder: (_) => JobDetailScreen(jobId: id, initial: job),
          ),
        )
        .then((_) {
          if (mounted) {
            context.read<RealtimeJobsController>().refresh(silent: true);
            context.read<Session>().refresh();
          }
        });
  }

  @override
  Widget build(BuildContext context) {
    final rt = context.watch<RealtimeJobsController>();
    final overlayJob = rt.incomingOverlayJob;
    final toast = rt.activeToast;

    return Stack(
      children: [
        Scaffold(
          backgroundColor: Colors.white,
          body: IndexedStack(
            index: _tab,
            children: [
              _DashboardTab(
                onOpenJob: _openJob,
                onViewAllJobs: () => setState(() => _tab = 1),
              ),
              const JobsScreen(),
              const ProfileScreen(),
            ],
          ),
          bottomNavigationBar: SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
              child: Container(
                height: 64,
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(22),
                  border: Border.all(color: Brand.border, width: 1.3),
                  boxShadow: [
                    BoxShadow(
                      color: Brand.ink.withValues(alpha: 0.10),
                      blurRadius: 24,
                      offset: const Offset(0, 8),
                    ),
                  ],
                ),
                child: Row(
                  children: [
                    _NavPill(
                      icon: Icons.dashboard_rounded,
                      label: 'Dashboard',
                      active: _tab == 0,
                      onTap: () => setState(() => _tab = 0),
                    ),
                    _NavPill(
                      icon: Icons.work_rounded,
                      label: 'Jobs',
                      badge: rt.activeJobs.length,
                      active: _tab == 1,
                      onTap: () => setState(() => _tab = 1),
                    ),
                    _NavPill(
                      icon: Icons.person_rounded,
                      label: 'Profile',
                      active: _tab == 2,
                      onTap: () => setState(() => _tab = 2),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),

        // Realtime Slide-Down Notification Toast
        if (toast != null && overlayJob == null)
          Positioned(
            top: 0,
            left: 0,
            right: 0,
            child: RealtimeToastBanner(
              notification: toast,
              onDismiss: rt.dismissToast,
              onTap: () {
                rt.markRead(toast.id);
                rt.dismissToast();
                if (toast.jobData != null) {
                  _openJob(toast.jobData!);
                } else {
                  Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => const NotificationsScreen(),
                    ),
                  );
                }
              },
            ),
          ),

        // Full-Screen Incoming Order Overlay
        if (overlayJob != null)
          Positioned.fill(
            child: IncomingOrderOverlay(
              job: overlayJob,
              onDismiss: rt.dismissOverlay,
              onOpenJob: () {
                final j = overlayJob;
                rt.dismissOverlay();
                _openJob(j);
              },
            ),
          ),
      ],
    );
  }
}

class _NavPill extends StatelessWidget {
  const _NavPill({
    required this.icon,
    required this.label,
    required this.active,
    required this.onTap,
    this.badge = 0,
  });

  final IconData icon;
  final String label;
  final bool active;
  final VoidCallback onTap;
  final int badge;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: GestureDetector(
        onTap: onTap,
        behavior: HitTestBehavior.opaque,
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 160),
          decoration: BoxDecoration(
            color: active ? Brand.primarySoft : Colors.transparent,
            borderRadius: BorderRadius.circular(15),
          ),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Stack(
                clipBehavior: Clip.none,
                children: [
                  Icon(
                    icon,
                    size: 21,
                    color: active ? Brand.primary : Brand.muted,
                  ),
                  if (badge > 0)
                    Positioned(
                      right: -10,
                      top: -5,
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 5,
                          vertical: 1,
                        ),
                        decoration: BoxDecoration(
                          color: Brand.primary,
                          borderRadius: BorderRadius.circular(99),
                        ),
                        child: Text(
                          '$badge',
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 9.5,
                            fontWeight: FontWeight.w900,
                          ),
                        ),
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 2),
              Text(
                label,
                style: TextStyle(
                  fontSize: 10.5,
                  fontWeight: active ? FontWeight.w800 : FontWeight.w600,
                  color: active ? Brand.primary : Brand.muted,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _DashboardTab extends StatelessWidget {
  const _DashboardTab({required this.onOpenJob, required this.onViewAllJobs});

  final void Function(Map<String, dynamic> job) onOpenJob;
  final VoidCallback onViewAllJobs;

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Session>();
    final rt = context.watch<RealtimeJobsController>();
    final p = s.profile ?? const <String, dynamic>{};
    final name = '${p['name'] ?? 'Technician'}'.trim();
    final initials = name.isEmpty ? 'T' : name[0].toUpperCase();
    final providerName = '${(p['provider'] as Map?)?['name'] ?? ''}'.trim();
    final jobsDone = p['jobs_completed'] ?? 0;
    final expYrs = p['experience_years'] ?? 0;
    final active = rt.activeJobs;
    final spotlight = active.isNotEmpty ? active.first : null;
    final upcoming = active.length > 1 ? active.sublist(1) : const [];

    return SafeArea(
      bottom: false,
      child: RefreshIndicator(
        color: Brand.primary,
        onRefresh: () async {
          await Future.wait([rt.refresh(), s.refresh()]);
        },
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
          children: [
            // Top Technician Header + Online/Offline Duty Pill + Bell
            Row(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: Brand.primary,
                    borderRadius: BorderRadius.circular(15),
                  ),
                  child: Text(
                    initials,
                    style: const TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w900,
                      fontSize: 18,
                    ),
                  ),
                ),
                const SizedBox(width: 11),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontSize: 15.5,
                          fontWeight: FontWeight.w900,
                          color: Brand.ink,
                        ),
                      ),
                      Text(
                        providerName.isNotEmpty
                            ? providerName
                            : 'Verified Technician',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontSize: 11.5,
                          color: Brand.muted,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ],
                  ),
                ),
                GestureDetector(
                  onTap: rt.toggleOnline,
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 180),
                    padding: const EdgeInsets.symmetric(
                      horizontal: 11,
                      vertical: 7,
                    ),
                    decoration: BoxDecoration(
                      color: rt.online ? Brand.greenSoft : Brand.surface,
                      borderRadius: BorderRadius.circular(99),
                      border: Border.all(
                        color: rt.online ? Brand.greenBorder : Brand.border,
                        width: 1.3,
                      ),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Container(
                          width: 9,
                          height: 9,
                          decoration: BoxDecoration(
                            color: rt.online ? Brand.green : Brand.muted,
                            shape: BoxShape.circle,
                          ),
                        ),
                        const SizedBox(width: 6),
                        Text(
                          rt.online ? 'Online' : 'Offline',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w800,
                            color: rt.online
                                ? const Color(0xFF15803D)
                                : Brand.muted,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                GestureDetector(
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => const NotificationsScreen(),
                    ),
                  ),
                  child: Stack(
                    clipBehavior: Clip.none,
                    children: [
                      Container(
                        width: 40,
                        height: 40,
                        decoration: glassCard(radius: 13, elevated: false),
                        child: const Icon(
                          Icons.notifications_outlined,
                          color: Brand.ink,
                          size: 20,
                        ),
                      ),
                      if (rt.unreadCount > 0)
                        Positioned(
                          right: -4,
                          top: -4,
                          child: Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 5,
                              vertical: 2,
                            ),
                            decoration: BoxDecoration(
                              color: Brand.red,
                              borderRadius: BorderRadius.circular(99),
                              border: Border.all(color: Colors.white, width: 2),
                            ),
                            child: Text(
                              '${rt.unreadCount}',
                              style: const TextStyle(
                                color: Colors.white,
                                fontSize: 9.5,
                                fontWeight: FontWeight.w900,
                              ),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
              ],
            ),

            const SizedBox(height: 16),

            // Duty Radar Banner
            Container(
              padding: const EdgeInsets.all(15),
              decoration: glassCard(
                radius: 20,
                tint: rt.online ? Brand.green : null,
                borderColor: rt.online ? Brand.greenBorder : Brand.border,
              ),
              child: Row(
                children: [
                  Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(
                      color: rt.online ? Colors.white : Brand.surface,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(
                        color: rt.online ? Brand.greenBorder : Brand.border,
                      ),
                    ),
                    child: Icon(
                      rt.online
                          ? Icons.sensors_rounded
                          : Icons.pause_circle_outline_rounded,
                      color: rt.online ? Brand.green : Brand.muted,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          rt.online
                              ? 'Receiving Live Job Alerts'
                              : 'Duty Paused (Offline)',
                          style: TextStyle(
                            fontSize: 13.5,
                            fontWeight: FontWeight.w900,
                            color: rt.online
                                ? const Color(0xFF15803D)
                                : Brand.ink,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          rt.online
                              ? 'Realtime polling & full-screen overlay active'
                              : 'Switch Online to receive live order alerts',
                          style: const TextStyle(
                            fontSize: 11.5,
                            color: Brand.muted,
                            fontWeight: FontWeight.w500,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),

            const SizedBox(height: 14),

            // Live KPI Strip (100% wired to /v1/technician/me & active jobs)
            Row(
              children: [
                Expanded(
                  child: _KpiTile(
                    value: '${active.length}',
                    label: 'Active Jobs',
                    color: Brand.primary,
                  ),
                ),
                const SizedBox(width: 9),
                Expanded(
                  child: _KpiTile(
                    value: '$jobsDone',
                    label: 'Jobs Done',
                    color: Brand.green,
                  ),
                ),
                const SizedBox(width: 9),
                Expanded(
                  child: _KpiTile(
                    value: '${expYrs}y',
                    label: 'Experience',
                    color: Brand.ink,
                  ),
                ),
              ],
            ),

            const SizedBox(height: 20),

            // Active Job Spotlight
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                const Text(
                  'Next Assigned Job',
                  style: TextStyle(
                    fontSize: 15.5,
                    fontWeight: FontWeight.w900,
                    color: Brand.ink,
                  ),
                ),
                GestureDetector(
                  onTap: onViewAllJobs,
                  child: const Text(
                    'All jobs →',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w800,
                      color: Brand.primary,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),

            if (rt.loading && active.isEmpty)
              const Padding(
                padding: EdgeInsets.all(28),
                child: Center(
                  child: CircularProgressIndicator(color: Brand.primary),
                ),
              )
            else if (spotlight == null)
              Container(
                padding: const EdgeInsets.all(20),
                decoration: glassCard(radius: 20),
                child: Column(
                  children: [
                    Container(
                      width: 50,
                      height: 50,
                      decoration: const BoxDecoration(
                        color: Brand.primarySoft,
                        shape: BoxShape.circle,
                      ),
                      child: const Icon(
                        Icons.event_available_rounded,
                        color: Brand.primary,
                      ),
                    ),
                    const SizedBox(height: 10),
                    const Text(
                      'No active jobs right now',
                      style: TextStyle(
                        fontWeight: FontWeight.w900,
                        fontSize: 14.5,
                        color: Brand.ink,
                      ),
                    ),
                    const SizedBox(height: 4),
                    const Text(
                      'Stay online — new assigned orders will pop up automatically.',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 12, color: Brand.muted),
                    ),
                  ],
                ),
              )
            else
              _SpotlightJobCard(
                job: spotlight,
                onTap: () => onOpenJob(spotlight),
              ),

            if (upcoming.isNotEmpty) ...[
              const SizedBox(height: 18),
              Text(
                'Upcoming Queue (${upcoming.length})',
                style: const TextStyle(
                  fontSize: 15,
                  fontWeight: FontWeight.w900,
                  color: Brand.ink,
                ),
              ),
              const SizedBox(height: 10),
              for (final job in upcoming)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: JobGlassCard(job: job, onTap: () => onOpenJob(job)),
                ),
            ],
          ],
        ),
      ),
    );
  }
}

class _KpiTile extends StatelessWidget {
  const _KpiTile({
    required this.value,
    required this.label,
    required this.color,
  });

  final String value;
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 13),
      decoration: glassCard(radius: 18),
      child: Column(
        children: [
          Text(
            value,
            style: TextStyle(
              fontSize: 19,
              fontWeight: FontWeight.w900,
              color: color,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            label,
            style: const TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w600,
              color: Brand.muted,
            ),
          ),
        ],
      ),
    );
  }
}

class _SpotlightJobCard extends StatelessWidget {
  const _SpotlightJobCard({required this.job, required this.onTap});

  final Map<String, dynamic> job;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final start = wallTime(job['scheduled_at']);
    final end = wallTime(job['ends_at']);
    final addr = (job['address'] as Map?) ?? const {};
    final cash = (job['collect_cash'] as num?) ?? 0;
    final addrLine = [
      addr['address'],
      addr['city'],
    ].where((e) => e != null && '$e'.isNotEmpty).join(', ');

    return GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.all(16),
        decoration: glassCard(
          radius: 22,
          tint: Brand.primary,
          borderColor: Brand.primaryBorder,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                StatusChip('${job['status']}'),
                const Spacer(),
                if (cash > 0)
                  Text(
                    money(cash),
                    style: const TextStyle(
                      fontSize: 15.5,
                      fontWeight: FontWeight.w900,
                      color: Brand.ink,
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 10),
            Text(
              '${(job['service'] as Map?)?['name'] ?? 'Service'}',
              style: const TextStyle(
                fontSize: 16.5,
                fontWeight: FontWeight.w900,
                color: Brand.ink,
              ),
            ),
            if (start != null) ...[
              const SizedBox(height: 5),
              Text(
                '${dayLabel(start)} · ${timeLabel(start)}${end != null ? ' – ${timeLabel(end)}' : ''}',
                style: const TextStyle(
                  fontSize: 12.5,
                  fontWeight: FontWeight.w700,
                  color: Brand.primary,
                ),
              ),
            ],
            if (addrLine.isNotEmpty) ...[
              const SizedBox(height: 4),
              Text(
                addrLine,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 12, color: Brand.muted),
              ),
            ],
            const SizedBox(height: 14),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: onTap,
                style: FilledButton.styleFrom(
                  backgroundColor: Brand.primary,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(14),
                  ),
                  padding: const EdgeInsets.symmetric(vertical: 12),
                ),
                child: const Text(
                  'Open Job Workflow →',
                  style: TextStyle(fontWeight: FontWeight.w900, fontSize: 13.5),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

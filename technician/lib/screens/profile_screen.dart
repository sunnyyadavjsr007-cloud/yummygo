import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../realtime_jobs.dart';
import '../session.dart';
import '../theme.dart';

const _days = [
  'Sunday',
  'Monday',
  'Tuesday',
  'Wednesday',
  'Thursday',
  'Friday',
  'Saturday',
];

/// Technician profile: verified identity, realtime overlay status, assigned skills, weekly hours, sign out.
class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Session>();
    final rt = context.watch<RealtimeJobsController>();
    final p = s.profile!;
    final services = (p['services'] as List? ?? const [])
        .whereType<Map>()
        .toList();
    final hours = (p['availability'] as List? ?? const [])
        .whereType<Map>()
        .toList();
    final name = '${p['name'] ?? '?'}'.trim();

    return SafeArea(
      bottom: false,
      child: RefreshIndicator(
        color: Brand.primary,
        onRefresh: s.refresh,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 32),
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                const Text(
                  'Pro Profile',
                  style: TextStyle(
                    fontSize: 20,
                    fontWeight: FontWeight.w900,
                    color: Brand.ink,
                    letterSpacing: -0.3,
                  ),
                ),
                OutlinedButton.icon(
                  onPressed: () {
                    rt.stop();
                    s.logout();
                  },
                  icon: const Icon(Icons.logout_rounded, size: 16),
                  label: const Text(
                    'Sign out',
                    style: TextStyle(fontWeight: FontWeight.w800, fontSize: 12),
                  ),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: Brand.red,
                    side: const BorderSide(color: Brand.redBorder),
                    backgroundColor: Brand.redSoft,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(12),
                    ),
                    padding: const EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 8,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 14),

            // Frosted White Glass Identity Card
            Container(
              padding: const EdgeInsets.all(18),
              decoration: glassCard(
                radius: 22,
                tint: Brand.primary,
                borderColor: Brand.primaryBorder,
              ),
              child: Row(
                children: [
                  Container(
                    width: 58,
                    height: 58,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      color: Brand.primary,
                      borderRadius: BorderRadius.circular(18),
                    ),
                    child: Text(
                      name.isEmpty ? '?' : name[0].toUpperCase(),
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 24,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          name,
                          style: const TextStyle(
                            color: Brand.ink,
                            fontSize: 17.5,
                            fontWeight: FontWeight.w900,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          'Works for ${(p['provider'] as Map?)?['name'] ?? 'your provider'}',
                          style: const TextStyle(
                            color: Brand.muted,
                            fontSize: 12.5,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        const SizedBox(height: 6),
                        Wrap(
                          spacing: 6,
                          runSpacing: 4,
                          children: [
                            _pill(
                              '${p['experience_years'] ?? 0} yrs exp',
                              Brand.primary,
                              Brand.primarySoft,
                            ),
                            _pill(
                              '${p['jobs_completed'] ?? 0} jobs done',
                              const Color(0xFF15803D),
                              Brand.greenSoft,
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),

            _title('Realtime Alerts & Overlay'),
            Container(
              padding: const EdgeInsets.all(14),
              decoration: glassCard(radius: 18),
              child: Column(
                children: [
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text(
                      'On Duty (Live Order Overlay)',
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 13.5,
                        color: Brand.ink,
                      ),
                    ),
                    subtitle: const Text(
                      'Shows full-screen alert when a new job arrives',
                      style: TextStyle(fontSize: 11.5, color: Brand.muted),
                    ),
                    value: rt.online,
                    activeThumbColor: Brand.green,
                    onChanged: (_) => rt.toggleOnline(),
                  ),
                ],
              ),
            ),

            _title('Assigned Services'),
            if (services.isEmpty)
              Container(
                padding: const EdgeInsets.all(16),
                decoration: glassCard(radius: 18),
                child: const Text(
                  'No services assigned yet. Ask your provider to add some.',
                  style: TextStyle(color: Brand.muted),
                ),
              )
            else
              Container(
                padding: const EdgeInsets.all(14),
                decoration: glassCard(radius: 18),
                child: Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final sv in services)
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 7,
                        ),
                        decoration: BoxDecoration(
                          color: Brand.primarySoft,
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(color: Brand.primaryBorder),
                        ),
                        child: Text(
                          '${sv['name']}',
                          style: const TextStyle(
                            fontWeight: FontWeight.w700,
                            fontSize: 12.5,
                            color: Brand.primary,
                          ),
                        ),
                      ),
                  ],
                ),
              ),

            _title('Weekly Working Hours'),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
              decoration: glassCard(radius: 18),
              child: hours.isEmpty
                  ? const Padding(
                      padding: EdgeInsets.symmetric(vertical: 12),
                      child: Text(
                        'No working hours set yet.',
                        style: TextStyle(color: Brand.muted),
                      ),
                    )
                  : Column(
                      children: [
                        for (var i = 0; i < hours.length; i++) ...[
                          if (i > 0)
                            const Divider(height: 1, color: Color(0xFFF1F5F9)),
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 11),
                            child: Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    _days[(hours[i]['weekday'] as num).toInt() %
                                        7],
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w800,
                                      fontSize: 13.5,
                                      color: Brand.ink,
                                    ),
                                  ),
                                ),
                                Text(
                                  hours[i]['is_available'] == false
                                      ? 'Off'
                                      : '${hours[i]['start_time']} – ${hours[i]['end_time']}',
                                  style: TextStyle(
                                    fontWeight: FontWeight.w700,
                                    fontSize: 12.5,
                                    color: hours[i]['is_available'] == false
                                        ? Brand.muted
                                        : Brand.primary,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ],
                    ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _pill(String label, Color fg, Color bg) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
    decoration: BoxDecoration(
      color: bg,
      borderRadius: BorderRadius.circular(99),
    ),
    child: Text(
      label,
      style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: fg),
    ),
  );

  Widget _title(String t) => Padding(
    padding: const EdgeInsets.only(top: 20, bottom: 9),
    child: Text(
      t,
      style: const TextStyle(
        fontSize: 15,
        fontWeight: FontWeight.w900,
        color: Brand.ink,
      ),
    ),
  );
}

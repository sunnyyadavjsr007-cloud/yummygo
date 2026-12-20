import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';
import '../realtime_jobs.dart';
import '../theme.dart';
import 'job_detail_screen.dart';

/// Realtime Notification Center for new assigned jobs and live status updates.
class NotificationsScreen extends StatelessWidget {
  const NotificationsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final rt = context.watch<RealtimeJobsController>();
    final items = rt.notifications;

    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        elevation: 0,
        title: const Text(
          'Notifications',
          style: TextStyle(
            fontWeight: FontWeight.w900,
            fontSize: 18,
            color: Brand.ink,
          ),
        ),
        actions: [
          if (rt.unreadCount > 0)
            TextButton(
              onPressed: rt.markAllRead,
              child: const Text(
                'Mark all read',
                style: TextStyle(
                  fontWeight: FontWeight.w800,
                  color: Brand.primary,
                ),
              ),
            ),
        ],
      ),
      body: items.isEmpty
          ? Center(
              child: Padding(
                padding: const EdgeInsets.all(32),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Container(
                      width: 60,
                      height: 60,
                      decoration: const BoxDecoration(
                        color: Brand.primarySoft,
                        shape: BoxShape.circle,
                      ),
                      child: const Icon(
                        Icons.notifications_none_rounded,
                        color: Brand.primary,
                        size: 28,
                      ),
                    ),
                    const SizedBox(height: 12),
                    const Text(
                      'No realtime alerts yet',
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 15,
                        color: Brand.ink,
                      ),
                    ),
                    const SizedBox(height: 4),
                    const Text(
                      'New assigned orders and status updates will appear here automatically.',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: Brand.muted, fontSize: 12.5),
                    ),
                  ],
                ),
              ),
            )
          : ListView.separated(
              padding: const EdgeInsets.fromLTRB(16, 10, 16, 28),
              itemCount: items.length,
              separatorBuilder: (_, _) => const SizedBox(height: 10),
              itemBuilder: (_, i) {
                final n = items[i];
                return GestureDetector(
                  onTap: () {
                    rt.markRead(n.id);
                    if (n.jobId != null) {
                      Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => JobDetailScreen(
                            jobId: n.jobId!,
                            initial: n.jobData,
                          ),
                        ),
                      );
                    }
                  },
                  child: Container(
                    padding: const EdgeInsets.all(14),
                    decoration: glassCard(
                      radius: 18,
                      tint: n.unread ? Brand.primary : null,
                      borderColor: n.unread
                          ? Brand.primaryBorder
                          : Brand.border,
                    ),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Container(
                          width: 40,
                          height: 40,
                          decoration: BoxDecoration(
                            color: Brand.primarySoft,
                            borderRadius: BorderRadius.circular(13),
                          ),
                          child: const Icon(
                            Icons.bolt_rounded,
                            color: Brand.primary,
                            size: 20,
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      n.title,
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w900,
                                        fontSize: 13.5,
                                        color: Brand.ink,
                                      ),
                                    ),
                                  ),
                                  Text(
                                    DateFormat('h:mm a').format(n.at),
                                    style: const TextStyle(
                                      fontSize: 11,
                                      color: Brand.muted,
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 3),
                              Text(
                                n.body,
                                style: const TextStyle(
                                  fontSize: 12.5,
                                  color: Brand.muted,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                );
              },
            ),
    );
  }
}

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import '../core/api.dart';
import '../theme.dart';
import '../widgets/auth_kit.dart';

/// The hands-on part of a job: photos of the work, finishing the job, and reporting a customer who is not there.
/// Each action talks to the server and returns the job as the server now has it (or null when nothing changed).

String _jobPath(Map<String, dynamic> job, [String tail = '']) =>
    '/v1/technician/jobs/${job['id']}$tail';

List<Map<String, dynamic>> _photos(Map<String, dynamic> job) =>
    (job['evidence'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();

bool _canPhoto(Map<String, dynamic> job) =>
    const ['arrived', 'in_progress'].contains('${job['status']}');

void _say(BuildContext context, String message) => ScaffoldMessenger.of(context)
  ..hideCurrentSnackBar()
  ..showSnackBar(SnackBar(content: Text(message)));

/// Asks what the photo shows, opens the camera and uploads the picture.
Future<Map<String, dynamic>?> addPhotoFlow(
  BuildContext context,
  Map<String, dynamic> job, {
  String? type,
}) async {
  final chosen =
      type ??
      await showModalBottomSheet<String>(
        context: context,
        backgroundColor: Colors.white,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
        ),
        builder: (ctx) => SafeArea(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Padding(
                padding: EdgeInsets.fromLTRB(22, 20, 22, 6),
                child: Align(
                  alignment: Alignment.centerLeft,
                  child: Text(
                    'What does the photo show?',
                    style: TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.w800,
                      color: Brand.ink,
                    ),
                  ),
                ),
              ),
              for (final o in const [
                ('before', 'Before the work', Icons.history_toggle_off_rounded),
                (
                  'after',
                  'The finished work',
                  Icons.check_circle_outline_rounded,
                ),
                (
                  'issue',
                  'A problem I found',
                  Icons.report_gmailerrorred_rounded,
                ),
              ])
                ListTile(
                  leading: Icon(o.$3, color: Brand.primary),
                  title: Text(o.$2),
                  onTap: () => Navigator.of(ctx).pop(o.$1),
                ),
              const SizedBox(height: 8),
            ],
          ),
        ),
      );
  if (chosen == null || !context.mounted) return null;

  final XFile? shot;
  try {
    shot = await ImagePicker().pickImage(
      source: ImageSource.camera,
      imageQuality: 80,
      maxWidth: 1600,
    );
  } catch (_) {
    if (context.mounted)
      _say(
        context,
        'Could not open the camera. Check that the app may use it.',
      );
    return null;
  }
  if (shot == null || !context.mounted) return null;

  _say(context, 'Uploading photo…');
  try {
    final res = await Api.postFile(
      _jobPath(job, '/evidence'),
      field: 'photo',
      path: shot.path,
      fields: {'type': chosen},
    );
    if (context.mounted) _say(context, 'Photo added.');
    return Map<String, dynamic>.from(res['data'] as Map);
  } on ApiException catch (e) {
    if (context.mounted) _say(context, e.message);
  } catch (_) {
    if (context.mounted)
      _say(
        context,
        'Could not upload the photo. Check your connection and try again.',
      );
  }
  return null;
}

/// Finishing needs a photo of the finished work (the server says so) and a short note for the customer.
Future<Map<String, dynamic>?> finishJobFlow(
  BuildContext context,
  Map<String, dynamic> job,
) async {
  var current = job;
  final needsPhoto = job['requires_after_photo'] == true;
  if (needsPhoto && !_photos(current).any((p) => p['type'] == 'after')) {
    final add = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Add a photo first'),
        content: const Text(
          'Take a photo of the finished work. The customer sees it when they confirm.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(false),
            child: const Text('Not now'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(ctx).pop(true),
            child: const Text('Take photo'),
          ),
        ],
      ),
    );
    if (add != true || !context.mounted) return null;
    final updated = await addPhotoFlow(context, current, type: 'after');
    if (updated == null || !context.mounted) return null;
    current = updated;
  }

  final note = TextEditingController();
  String? error;
  var busy = false;
  final result = await showModalBottomSheet<Map<String, dynamic>>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.white,
    shape: const RoundedRectangleBorder(
      borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
    ),
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, setSheet) {
        Future<void> send() async {
          if (busy) return;
          if (note.text.trim().length < 3) {
            setSheet(() => error = 'Write a short note of the work you did.');
            return;
          }
          setSheet(() {
            busy = true;
            error = null;
          });
          try {
            final res = await Api.post(
              _jobPath(current, '/complete'),
              body: {'summary': note.text.trim()},
            );
            if (ctx.mounted)
              Navigator.of(
                ctx,
              ).pop(Map<String, dynamic>.from(res['data'] as Map));
          } on ApiException catch (e) {
            setSheet(() {
              busy = false;
              error = e.message;
            });
          } catch (_) {
            setSheet(() {
              busy = false;
              error = 'Could not reach the server. Try again.';
            });
          }
        }

        return Padding(
          padding: EdgeInsets.fromLTRB(
            22,
            22,
            22,
            22 +
                MediaQuery.of(ctx).viewInsets.bottom +
                MediaQuery.of(ctx).viewPadding.bottom,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Finish the job',
                style: TextStyle(
                  fontSize: 18,
                  fontWeight: FontWeight.w800,
                  color: Brand.ink,
                ),
              ),
              const SizedBox(height: 6),
              const Text(
                'Tell the customer what you did. They will be asked to confirm the work.',
                style: TextStyle(color: Brand.muted, height: 1.4),
              ),
              const SizedBox(height: 14),
              TextField(
                controller: note,
                maxLines: 3,
                maxLength: 1000,
                decoration: fieldDecoration('What did you do?'),
              ),
              ErrorText(error),
              SizedBox(
                width: double.infinity,
                child: PrimaryButton(
                  label: 'Send to customer',
                  onTap: send,
                  busy: busy,
                ),
              ),
            ],
          ),
        );
      },
    ),
  );
  note.dispose();
  if (result != null && context.mounted)
    _say(context, 'Finished. The customer has been asked to confirm.');

  return result ?? (identical(current, job) ? null : current);
}

/// The customer is not there once the agreed wait has passed.
Future<Map<String, dynamic>?> reportNoShowFlow(
  BuildContext context,
  Map<String, dynamic> job,
) async {
  final reason = TextEditingController();
  final go = await showDialog<bool>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: const Text('Customer not available?'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Text(
            'Our team will review this. Say what happened (for example, door locked, phone off).',
          ),
          const SizedBox(height: 12),
          TextField(
            controller: reason,
            maxLines: 2,
            decoration: fieldDecoration('What happened?'),
          ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(ctx).pop(false),
          child: const Text('Keep waiting'),
        ),
        FilledButton(
          style: FilledButton.styleFrom(backgroundColor: Brand.red),
          onPressed: () => Navigator.of(ctx).pop(true),
          child: const Text('Report'),
        ),
      ],
    ),
  );
  final text = reason.text.trim();
  reason.dispose();
  if (go != true || !context.mounted) return null;
  try {
    final res = await Api.post(
      _jobPath(job, '/no-show'),
      body: {'reason': text},
    );
    if (context.mounted) _say(context, 'Reported. Our team will review it.');
    return Map<String, dynamic>.from(res['data'] as Map);
  } on ApiException catch (e) {
    if (context.mounted) _say(context, e.message);
  } catch (_) {
    if (context.mounted)
      _say(context, 'Could not reach the server. Try again.');
  }
  return null;
}

/// Photos of the job, the add-photo button while on site, the note sent to the customer, and the no-show option.
class JobWorkSection extends StatelessWidget {
  const JobWorkSection({super.key, required this.job, required this.onJob});

  final Map<String, dynamic> job;
  final void Function(Map<String, dynamic> job) onJob;

  @override
  Widget build(BuildContext context) {
    final status = '${job['status']}';
    final photos = _photos(job);
    final summary = '${job['completion_summary'] ?? ''}'.trim();
    final waiting = status == 'awaiting_customer_confirmation';
    if (!_canPhoto(job) &&
        photos.isEmpty &&
        !waiting &&
        job['can_report_no_show'] != true)
      return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Padding(
          padding: EdgeInsets.only(top: 22, bottom: 8),
          child: Text(
            'Work & photos',
            style: TextStyle(
              fontSize: 14,
              fontWeight: FontWeight.w800,
              color: Brand.ink,
            ),
          ),
        ),
        Container(
          width: double.infinity,
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: Brand.border),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (waiting) ...[
                const Row(
                  children: [
                    Icon(
                      Icons.hourglass_top_rounded,
                      size: 18,
                      color: Color(0xFFD97706),
                    ),
                    SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'Waiting for the customer to confirm the work.',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          color: Brand.ink,
                        ),
                      ),
                    ),
                  ],
                ),
                if (summary.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: Text(
                      'Your note: $summary',
                      style: const TextStyle(color: Brand.muted, fontSize: 13),
                    ),
                  ),
                const SizedBox(height: 10),
              ],
              if (photos.isNotEmpty)
                Wrap(
                  spacing: 10,
                  runSpacing: 10,
                  children: [for (final p in photos) _Thumb(photo: p)],
                )
              else if (_canPhoto(job))
                const Text(
                  'No photos yet. Take a photo of the work as you go; the customer sees them.',
                  style: TextStyle(color: Brand.muted, height: 1.4),
                ),
              if (_canPhoto(job)) ...[
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  icon: const Icon(Icons.photo_camera_rounded, size: 18),
                  label: const Text('Add photo'),
                  onPressed: () async {
                    final updated = await addPhotoFlow(context, job);
                    if (updated != null) onJob(updated);
                  },
                ),
              ],
              if (job['can_report_no_show'] == true) ...[
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(
                    foregroundColor: Brand.red,
                    side: const BorderSide(color: Color(0xFFFECACA)),
                  ),
                  icon: const Icon(Icons.person_off_rounded, size: 18),
                  label: const Text('Customer not available'),
                  onPressed: () async {
                    final updated = await reportNoShowFlow(context, job);
                    if (updated != null) onJob(updated);
                  },
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }
}

class _Thumb extends StatelessWidget {
  const _Thumb({required this.photo});
  final Map<String, dynamic> photo;

  @override
  Widget build(BuildContext context) {
    final url = Api.absolute('${photo['url']}');
    final label =
        {
          'before': 'Before',
          'after': 'After',
          'issue': 'Problem',
        }['${photo['type']}'] ??
        '${photo['type']}';

    return GestureDetector(
      onTap: () => showDialog<void>(
        context: context,
        builder: (_) => Dialog(
          backgroundColor: Colors.black,
          insetPadding: const EdgeInsets.all(12),
          child: InteractiveViewer(
            child: Image.network(
              url,
              headers: Api.authHeaders,
              fit: BoxFit.contain,
            ),
          ),
        ),
      ),
      child: Column(
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(12),
            child: Image.network(
              url,
              headers: Api.authHeaders,
              width: 92,
              height: 92,
              fit: BoxFit.cover,
              errorBuilder: (_, _, _) => Container(
                width: 92,
                height: 92,
                color: Brand.border,
                child: const Icon(
                  Icons.broken_image_outlined,
                  color: Brand.muted,
                ),
              ),
            ),
          ),
          const SizedBox(height: 4),
          Text(
            label,
            style: const TextStyle(
              fontSize: 11.5,
              fontWeight: FontWeight.w700,
              color: Brand.muted,
            ),
          ),
        ],
      ),
    );
  }
}

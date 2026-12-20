import 'package:flutter/material.dart';
import '../../core/api_client.dart';
import '../../core/api_config.dart';
import '../../core/app_theme.dart';
import '../../l10n/tr.dart';

/// What the customer does when the work is done (or goes wrong): see the technician's note and photos, confirm the
/// work, report a problem, or report that nobody came. Everything is decided by the server (`can_confirm_completion`,
/// `can_dispute`, `can_report_no_show`); this widget only shows the matching buttons and sends the answer.
class CompletionSection extends StatefulWidget {
  const CompletionSection({
    super.key,
    required this.booking,
    required this.accent,
    required this.onBooking,
  });

  final Map<String, dynamic> booking;
  final Color accent;

  /// Called with the booking as the server now has it.
  final void Function(Map<String, dynamic> booking) onBooking;

  @override
  State<CompletionSection> createState() => _CompletionSectionState();
}

class _CompletionSectionState extends State<CompletionSection> {
  bool _busy = false;

  Map<String, dynamic> get _b => widget.booking;
  String get _base => '/v1/service/bookings/${_b['id']}';

  void _toast(String message) => ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(message)));

  Future<void> _send(
    String path, {
    Map<String, dynamic>? body,
    String? done,
  }) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final res = await ApiClient.post('$_base/$path', body: body);
      if (!mounted) return;
      widget.onBooking(Map<String, dynamic>.from(res['data'] as Map));
      if (done != null) _toast(done);
    } on ApiException catch (e) {
      if (mounted) _toast(e.message);
    } catch (_) {
      if (mounted)
        _toast(
          tr('Could not reach the server. Check your connection and try again.'),
        );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Asks for a few words and returns them (null when the customer backs out). The controller is not disposed by
  /// hand: the dialog is still animating closed when this returns, and a disposed controller would throw inside it.
  Future<String?> _askReason({
    required String title,
    required String hint,
    required String action,
    bool required = true,
  }) async {
    final ctrl = TextEditingController();
    return showDialog<String>(
      context: context,
      builder: (ctx) {
        String? error;
        return StatefulBuilder(
          builder: (ctx, setDialog) => AlertDialog(
            title: Text(title),
            content: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: ctrl,
                  maxLines: 3,
                  maxLength: 500,
                  decoration: InputDecoration(
                    hintText: hint,
                    errorText: error,
                    border: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(14),
                    ),
                  ),
                ),
              ],
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.of(ctx).pop(),
                child: Text(tr('Back')),
              ),
              FilledButton(
                style: FilledButton.styleFrom(backgroundColor: widget.accent),
                onPressed: () {
                  final text = ctrl.text.trim();
                  if (required && text.length < 5) {
                    setDialog(() => error = tr('Please write a few words.'));
                    return;
                  }
                  Navigator.of(ctx).pop(text);
                },
                child: Text(action),
              ),
            ],
          ),
        );
      },
    );
  }

  Future<void> _confirm() =>
      _send('confirm-completion', done: tr('Thank you. The booking is complete.'));

  Future<void> _dispute() async {
    final why = await _askReason(
      title: tr('What went wrong?'),
      hint: tr('For example: the AC is still not cooling'),
      action: tr('Send report'),
    );
    if (why != null)
      await _send(
        'dispute',
        body: {'reason': why},
        done: tr('We have received your report. Our team will look into it.'),
      );
  }

  Future<void> _noShow() async {
    final why = await _askReason(
      title: tr('Nobody came?'),
      hint: tr('Anything we should know (optional)'),
      action: tr('Report'),
      required: false,
    );
    if (why != null)
      await _send(
        'report-no-show',
        body: {'reason': why},
        done: tr('Reported. Our team will review it.'),
      );
  }

  @override
  Widget build(BuildContext context) {
    final summary = '${_b['completion_summary'] ?? ''}'.trim();
    final photos = (_b['evidence'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final canConfirm = _b['can_confirm_completion'] == true;
    final canDispute = _b['can_dispute'] == true;
    final canNoShow = _b['can_report_no_show'] == true;
    if (summary.isEmpty &&
        photos.isEmpty &&
        !canConfirm &&
        !canDispute &&
        !canNoShow)
      return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const SizedBox(height: 18),
        if (summary.isNotEmpty || photos.isNotEmpty)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: AppTheme.border),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  tr('Work done'),
                  style: TextStyle(
                    fontWeight: FontWeight.w900,
                    fontSize: 14.5,
                    color: AppTheme.ink,
                  ),
                ),
                if (summary.isNotEmpty) ...[
                  const SizedBox(height: 6),
                  Text(
                    summary,
                    style: const TextStyle(color: AppTheme.muted, height: 1.4),
                  ),
                ],
                if (photos.isNotEmpty) ...[
                  const SizedBox(height: 12),
                  Wrap(
                    spacing: 10,
                    runSpacing: 10,
                    children: [for (final p in photos) _Photo(photo: p)],
                  ),
                ],
              ],
            ),
          ),
        if (canConfirm) ...[
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            height: 50,
            child: FilledButton.icon(
              style: FilledButton.styleFrom(
                backgroundColor: widget.accent,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(16),
                ),
              ),
              onPressed: _busy ? null : _confirm,
              icon: const Icon(Icons.check_circle_rounded),
              label: Text(
                tr('Confirm completion'),
                style: TextStyle(fontWeight: FontWeight.w800),
              ),
            ),
          ),
        ],
        if (canDispute) ...[
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            child: OutlinedButton.icon(
              style: OutlinedButton.styleFrom(
                foregroundColor: const Color(0xFFDC2626),
                side: const BorderSide(color: Color(0xFFFECACA)),
                padding: const EdgeInsets.symmetric(vertical: 14),
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(16),
                ),
              ),
              onPressed: _busy ? null : _dispute,
              icon: const Icon(Icons.report_gmailerrorred_rounded),
              label: Text(
                tr('Report a problem'),
                style: TextStyle(fontWeight: FontWeight.w800),
              ),
            ),
          ),
        ],
        if (canNoShow) ...[
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            child: OutlinedButton.icon(
              style: OutlinedButton.styleFrom(
                foregroundColor: const Color(0xFFDC2626),
                side: const BorderSide(color: Color(0xFFFECACA)),
                padding: const EdgeInsets.symmetric(vertical: 14),
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(16),
                ),
              ),
              onPressed: _busy ? null : _noShow,
              icon: const Icon(Icons.person_off_rounded),
              label: Text(
                tr('Nobody came'),
                style: TextStyle(fontWeight: FontWeight.w800),
              ),
            ),
          ),
        ],
      ],
    );
  }
}

/// One job photo. Photos are private, so they are fetched with the customer's sign-in.
class _Photo extends StatelessWidget {
  const _Photo({required this.photo});
  final Map<String, dynamic> photo;

  @override
  Widget build(BuildContext context) {
    final url = ApiConfig.resolveMedia(photo['url']) ?? '';
    final headers = {
      if (ApiClient.token != null) 'Authorization': 'Bearer ${ApiClient.token}',
    };
    final label =
        {
          'before': tr('Before'),
          'after': tr('After'),
          'issue': tr('Problem found'),
        }['${photo['type']}'] ??
        '${photo['type']}';
    return GestureDetector(
      onTap: () => showDialog<void>(
        context: context,
        builder: (_) => Dialog(
          backgroundColor: Colors.black,
          insetPadding: const EdgeInsets.all(12),
          child: InteractiveViewer(
            child: Image.network(url, headers: headers, fit: BoxFit.contain),
          ),
        ),
      ),
      child: Column(
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(12),
            child: Image.network(
              url,
              headers: headers,
              width: 92,
              height: 92,
              fit: BoxFit.cover,
              errorBuilder: (_, _, _) => Container(
                width: 92,
                height: 92,
                color: AppTheme.border,
                child: const Icon(
                  Icons.broken_image_outlined,
                  color: AppTheme.muted,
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
              color: AppTheme.muted,
            ),
          ),
        ],
      ),
    );
  }
}

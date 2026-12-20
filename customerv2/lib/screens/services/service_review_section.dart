import 'package:flutter/material.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../l10n/tr.dart';

/// After a job is complete: rate it (and the technician), say a few words, and later see what the provider replied.
/// The server decides who may review and when (`can_review`); this only shows the right thing.
class ReviewSection extends StatefulWidget {
  const ReviewSection({
    super.key,
    required this.booking,
    required this.accent,
    required this.onBooking,
  });

  final Map<String, dynamic> booking;
  final Color accent;
  final void Function(Map<String, dynamic> booking) onBooking;

  @override
  State<ReviewSection> createState() => _ReviewSectionState();
}

class _ReviewSectionState extends State<ReviewSection> {
  int _rating = 0;
  int _techRating = 0;
  final _comment = TextEditingController();
  bool _busy = false;
  String? _error;

  Map<String, dynamic> get _b => widget.booking;

  Future<void> _submit() async {
    if (_rating == 0) {
      setState(() => _error = tr('Tap the stars to rate your service.'));
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ApiClient.post(
        '/v1/service/bookings/${_b['id']}/review',
        body: {
          'rating': _rating,
          if (_techRating > 0 && _b['technician'] != null)
            'technician_rating': _techRating,
          if (_comment.text.trim().isNotEmpty) 'comment': _comment.text.trim(),
        },
      );
      final fresh = await ApiClient.get('/v1/service/bookings/${_b['id']}');
      if (mounted)
        widget.onBooking(Map<String, dynamic>.from(fresh['data'] as Map));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted)
        setState(
          () => _error =
              tr('Could not send your review. Check your connection and try again.'),
        );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Widget _stars(int value, ValueChanged<int> onTap, {double size = 34}) => Row(
    mainAxisSize: MainAxisSize.min,
    children: [
      for (var i = 1; i <= 5; i++)
        GestureDetector(
          onTap: () => onTap(i),
          child: Padding(
            padding: const EdgeInsets.only(right: 4),
            child: Icon(
              i <= value ? Icons.star_rounded : Icons.star_outline_rounded,
              size: size,
              color: i <= value ? AppTheme.ratingStar : const Color(0xFFCBD5E1),
            ),
          ),
        ),
    ],
  );

  @override
  Widget build(BuildContext context) {
    final review = _b['review'] as Map?;
    if (review != null) {
      final reply = '${review['reply'] ?? ''}'.trim();
      final comment = '${review['comment'] ?? ''}'.trim();
      return _card(
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              tr('Your review'),
              style: TextStyle(
                fontWeight: FontWeight.w900,
                fontSize: 14.5,
                color: AppTheme.ink,
              ),
            ),
            const SizedBox(height: 6),
            Row(
              children: [
                for (var i = 1; i <= 5; i++)
                  Icon(
                    i <= (review['rating'] as num).toInt()
                        ? Icons.star_rounded
                        : Icons.star_outline_rounded,
                    size: 22,
                    color: AppTheme.ratingStar,
                  ),
              ],
            ),
            if (comment.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text(
                  comment,
                  style: const TextStyle(color: AppTheme.muted, height: 1.4),
                ),
              ),
            if (reply.isNotEmpty)
              Container(
                margin: const EdgeInsets.only(top: 10),
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: const Color(0xFFF8FAFC),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Text(
                  tr('Provider replied: {0}', [reply]),
                  style: const TextStyle(
                    fontSize: 12.5,
                    color: AppTheme.ink,
                    height: 1.4,
                  ),
                ),
              ),
          ],
        ),
      );
    }
    if (_b['can_review'] != true) return const SizedBox.shrink();

    final hasTech = _b['technician'] != null;
    return _card(
      Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            tr('How was your service?'),
            style: TextStyle(
              fontWeight: FontWeight.w900,
              fontSize: 15,
              color: AppTheme.ink,
            ),
          ),
          const SizedBox(height: 10),
          _stars(_rating, (v) => setState(() => _rating = v)),
          if (hasTech) ...[
            const SizedBox(height: 12),
            Text(
              tr('And {0}?', [(_b['technician'] as Map)['name']]),
              style: const TextStyle(
                fontWeight: FontWeight.w700,
                color: AppTheme.muted,
                fontSize: 13,
              ),
            ),
            const SizedBox(height: 4),
            _stars(
              _techRating,
              (v) => setState(() => _techRating = v),
              size: 26,
            ),
          ],
          const SizedBox(height: 12),
          TextField(
            controller: _comment,
            maxLines: 3,
            maxLength: 1000,
            decoration: InputDecoration(
              hintText: tr('Tell others what it was like (optional)'),
              border: OutlineInputBorder(
                borderRadius: BorderRadius.circular(14),
              ),
            ),
          ),
          if (_error != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Text(
                _error!,
                style: const TextStyle(
                  color: Color(0xFFDC2626),
                  fontSize: 12.5,
                ),
              ),
            ),
          SizedBox(
            width: double.infinity,
            height: 48,
            child: FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: widget.accent,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(16),
                ),
              ),
              onPressed: _busy ? null : _submit,
              child: _busy
                  ? const SizedBox(
                      width: 20,
                      height: 20,
                      child: CircularProgressIndicator(
                        strokeWidth: 2.2,
                        color: Colors.white,
                      ),
                    )
                  : Text(
                      tr('Submit review'),
                      style: TextStyle(fontWeight: FontWeight.w800),
                    ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _card(Widget child) => Container(
    width: double.infinity,
    margin: const EdgeInsets.only(top: 14),
    padding: const EdgeInsets.all(14),
    decoration: BoxDecoration(
      color: Colors.white,
      borderRadius: BorderRadius.circular(18),
      border: Border.all(color: AppTheme.border),
    ),
    child: child,
  );
}

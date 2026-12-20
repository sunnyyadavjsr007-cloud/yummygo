part of '../market_booking_screens.dart';

/// One booking: where it stands, who is coming, what was ordered, and what you can still do (reschedule / cancel).
class ServiceBookingDetailScreen extends StatefulWidget {
  const ServiceBookingDetailScreen({
    super.key,
    required this.bookingId,
    this.justBooked = false,
  });
  final int bookingId;
  final bool justBooked;

  @override
  State<ServiceBookingDetailScreen> createState() =>
      _ServiceBookingDetailScreenState();
}

class _ServiceBookingDetailScreenState
    extends State<ServiceBookingDetailScreen> {
  Map<String, dynamic>? _b;
  bool _loading = true;
  String? _error;
  bool _busy = false;
  Timer? _poll;

  static const _live = {
    'pending_confirmation',
    'confirmed',
    'provider_assigned',
    'accepted',
    'on_the_way',
    'arrived',
    'in_progress',
  };

  @override
  void initState() {
    super.initState();
    _load();
    // while the job is still moving, keep the screen fresh (a professional accepting appears without a pull)
    _poll = Timer.periodic(const Duration(seconds: 15), (_) {
      if (mounted && _live.contains('${_b?['status']}')) _load(silent: true);
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  Future<void> _load({bool silent = false}) async {
    try {
      final res = await ApiClient.get(
        '/v1/service/bookings/${widget.bookingId}',
      );
      if (!mounted) return;
      setState(() {
        _b = Map<String, dynamic>.from(res['data'] as Map);
        _error = null;
      });
    } on ApiException catch (e) {
      if (mounted && !silent) setState(() => _error = e.message);
    } catch (_) {
      if (mounted && !silent) {
        setState(() => _error = tr('Could not load this booking.'));
      }
    } finally {
      if (mounted && !silent) setState(() => _loading = false);
    }
  }

  /// What leaving now would cost, from the policy saved on this booking.
  String _cancelNote() {
    final b = _b!;
    final p = (b['policy'] as Map?) ?? const {};
    final free = (p['free_cancel_hours'] as num?)?.toInt() ?? 24;
    final pct = num.tryParse('${p['late_cancel_fee_percent'] ?? 0}') ?? 0;
    final start = _wall(b['scheduled_at']);
    if (start == null || '${b['status']}' == 'pending_confirmation') {
      return tr('You can cancel without a charge.');
    }
    final late = start.difference(DateTime.now()).inMinutes < free * 60;
    if (!late || pct <= 0) return tr('You can cancel without a charge.');
    final fee = (b['total'] as num) * pct / 100;
    return tr('This is inside the {0}-hour free window, so a {1}% fee ({2}) applies.', [free, pct.toStringAsFixed(pct % 1 == 0 ? 0 : 1), _money(fee)]);
  }

  Future<void> _cancel() async {
    // Not disposed by hand: the dialog is still animating closed when this method continues, and a disposed
    // controller would throw inside it. A text controller holds no native resources, so it is simply garbage collected.
    final reason = TextEditingController();
    final ok = await showGeneralDialog<bool>(
      context: context,
      barrierDismissible: true,
      barrierLabel: MaterialLocalizations.of(context).modalBarrierDismissLabel,
      barrierColor: const Color(0xFF0F172A).withValues(alpha: 0.45),
      transitionDuration: const Duration(milliseconds: 200),
      pageBuilder: (_, _, _) => const SizedBox.shrink(),
      transitionBuilder: (ctx, anim, _, _) {
        final curved = CurvedAnimation(
          parent: anim,
          curve: Curves.easeOutCubic,
        );
        return FadeTransition(
          opacity: curved,
          child: BackdropFilter(
            filter: ImageFilter.blur(
              sigmaX: 5 * curved.value,
              sigmaY: 5 * curved.value,
            ),
            child: Center(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 22),
                child: Material(
                  color: Colors.transparent,
                  child: Container(
                    constraints: const BoxConstraints(maxWidth: 360),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(26),
                      border: Border.all(
                        color: const Color(0xFFE2E8F0),
                        width: 1.4,
                      ),
                      boxShadow: [
                        BoxShadow(
                          color: const Color(
                            0xFF0F172A,
                          ).withValues(alpha: 0.16),
                          blurRadius: 32,
                          offset: const Offset(0, 14),
                        ),
                      ],
                    ),
                    clipBehavior: Clip.antiAlias,
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.fromLTRB(20, 20, 20, 14),
                          color: const Color(0xFFFEF2F2),
                          child: Column(
                            children: [
                              Container(
                                width: 52,
                                height: 52,
                                decoration: BoxDecoration(
                                  color: Colors.white,
                                  shape: BoxShape.circle,
                                  border: Border.all(
                                    color: const Color(0xFFFECACA),
                                    width: 1.5,
                                  ),
                                ),
                                child: const Icon(
                                  Icons.event_busy_rounded,
                                  color: _red,
                                  size: 26,
                                ),
                              ),
                              const SizedBox(height: 10),
                              Text(
                                tr('Cancel this booking?'),
                                style: TextStyle(
                                  fontWeight: FontWeight.w900,
                                  fontSize: 17,
                                  color: AppTheme.ink,
                                ),
                              ),
                            ],
                          ),
                        ),
                        Padding(
                          padding: const EdgeInsets.fromLTRB(20, 14, 20, 20),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Text(
                                _cancelNote(),
                                textAlign: TextAlign.center,
                                style: const TextStyle(
                                  fontSize: 13,
                                  color: AppTheme.muted,
                                  height: 1.4,
                                ),
                              ),
                              const SizedBox(height: 14),
                              TextField(
                                controller: reason,
                                maxLines: 2,
                                decoration: _glassInput(
                                  tr('Reason (optional)'),
                                  _red,
                                ),
                              ),
                              const SizedBox(height: 16),
                              Row(
                                children: [
                                  Expanded(
                                    child: OutlinedButton(
                                      onPressed: () =>
                                          Navigator.pop(ctx, false),
                                      style: OutlinedButton.styleFrom(
                                        foregroundColor: AppTheme.ink,
                                        side: const BorderSide(
                                          color: Color(0xFFE2E8F0),
                                        ),
                                        shape: RoundedRectangleBorder(
                                          borderRadius: BorderRadius.circular(
                                            14,
                                          ),
                                        ),
                                        padding: const EdgeInsets.symmetric(
                                          vertical: 13,
                                        ),
                                      ),
                                      child: Text(
                                        tr('Keep it'),
                                        style: TextStyle(
                                          fontWeight: FontWeight.w800,
                                        ),
                                      ),
                                    ),
                                  ),
                                  const SizedBox(width: 10),
                                  Expanded(
                                    child: FilledButton(
                                      onPressed: () => Navigator.pop(ctx, true),
                                      style: FilledButton.styleFrom(
                                        backgroundColor: _red,
                                        shape: RoundedRectangleBorder(
                                          borderRadius: BorderRadius.circular(
                                            14,
                                          ),
                                        ),
                                        padding: const EdgeInsets.symmetric(
                                          vertical: 13,
                                        ),
                                      ),
                                      child: Text(
                                        tr('Cancel'),
                                        style: TextStyle(
                                          fontWeight: FontWeight.w900,
                                        ),
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        );
      },
    );
    if (ok != true) {
      return;
    }
    setState(() => _busy = true);
    try {
      final res = await ApiClient.post(
        '/v1/service/bookings/${widget.bookingId}/cancel',
        body: {'reason': reason.text.trim()},
      );
      if (mounted) {
        setState(() => _b = Map<String, dynamic>.from(res['data'] as Map));
      }
    } on ApiException catch (e) {
      if (mounted) _toast(context, e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _reschedule() async {
    final accent = resolveServiceAccent(context);
    final picked = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
      ),
      builder: (_) => _RescheduleSheet(booking: _b!, accent: accent),
    );
    if (picked == null) return;
    setState(() => _busy = true);
    try {
      final res = await ApiClient.post(
        '/v1/service/bookings/${widget.bookingId}/reschedule',
        body: {'scheduled_at': picked},
      );
      if (mounted) {
        setState(() => _b = Map<String, dynamic>.from(res['data'] as Map));
        _toast(context, tr('Booking rescheduled.'));
      }
    } on ApiException catch (e) {
      if (mounted) _toast(context, e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final accent = resolveServiceAccent(context);
    final b = _b;
    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        elevation: 0,
        title: Text(
          b?['booking_number']?.toString() ?? tr('Booking Details'),
          style: const TextStyle(
            fontWeight: FontWeight.w900,
            fontSize: 16.5,
            color: AppTheme.ink,
          ),
        ),
      ),
      body: _loading
          ? Center(child: CircularProgressIndicator(color: accent))
          : _error != null || b == null
          ? Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Container(
                  padding: const EdgeInsets.all(20),
                  decoration: _glassBox(accent: accent, radius: 20),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(_error ?? tr('Not found')),
                      const SizedBox(height: 10),
                      FilledButton(
                        onPressed: _load,
                        style: FilledButton.styleFrom(backgroundColor: accent),
                        child: Text(tr('Retry')),
                      ),
                    ],
                  ),
                ),
              ),
            )
          : RefreshIndicator(
              color: accent,
              onRefresh: _load,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
                children: _content(b, accent),
              ),
            ),
    );
  }

  List<Widget> _content(Map<String, dynamic> b, Color accent) {
    final status = '${b['status']}';
    final start = _wall(b['scheduled_at']);
    final end = _wall(b['ends_at']);
    final provider = b['provider'] as Map?;
    final addr = (b['address'] as Map?) ?? const {};
    final items = _maps(b['items']);
    final timeline = _maps(b['timeline']);
    final cancel = b['cancellation'] as Map?;
    final cancelled = status == 'cancelled';
    final otpRaw =
        '${b['arrival_code'] ?? b['otp'] ?? b['start_otp'] ?? b['verification_code'] ?? ''}'
            .trim();
    final softAccent = Color.alphaBlend(
      accent.withValues(alpha: 0.08),
      Colors.white,
    );
    final serviceImg = '${(b['service'] as Map?)?['image'] ?? ''}'.trim();

    return [
      if (widget.justBooked && !cancelled)
        Container(
          margin: const EdgeInsets.only(bottom: 14),
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: const Color(0xFFF0FDF4),
            borderRadius: BorderRadius.circular(18),
            border: Border.all(color: const Color(0xFFBBF7D0), width: 1.3),
          ),
          child: Row(
            children: [
              Icon(Icons.check_circle_rounded, color: _green, size: 22),
              SizedBox(width: 10),
              Expanded(
                child: Text(
                  tr('Booking placed! We are finding the right professional.'),
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    fontSize: 13,
                    color: Color(0xFF166534),
                  ),
                ),
              ),
            ],
          ),
        ),

      // Hero Booking Summary Glass Card
      Container(
        padding: const EdgeInsets.all(16),
        decoration: _glassBox(accent: accent, radius: 22),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (serviceImg.isNotEmpty) ...[
                  Container(
                    width: 54,
                    height: 54,
                    clipBehavior: Clip.antiAlias,
                    decoration: BoxDecoration(
                      color: softAccent,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(color: const Color(0xFFE2E8F0)),
                    ),
                    child: Image.network(
                      serviceImg,
                      fit: BoxFit.cover,
                      errorBuilder: (_, _, _) => Icon(
                        Icons.home_repair_service_rounded,
                        color: accent,
                      ),
                    ),
                  ),
                  const SizedBox(width: 12),
                ],
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      _StatusChip(status, accent: accent),
                      const SizedBox(height: 6),
                      Text(
                        '${(b['service'] as Map?)?['name'] ?? 'Service'}',
                        style: const TextStyle(
                          fontSize: 18,
                          fontWeight: FontWeight.w900,
                          color: AppTheme.ink,
                          height: 1.2,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            const Divider(height: 1, color: Color(0xFFE2E8F0)),
            const SizedBox(height: 12),
            if (start != null)
              Row(
                children: [
                  Icon(Icons.calendar_today_rounded, size: 15, color: accent),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      '${_day(start)} · ${_time(start)}${end != null ? ' – ${_time(end)}' : ''}',
                      style: const TextStyle(
                        color: AppTheme.ink,
                        fontWeight: FontWeight.w800,
                        fontSize: 13,
                      ),
                    ),
                  ),
                ],
              ),
            const SizedBox(height: 6),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Icon(
                  Icons.location_on_outlined,
                  size: 16,
                  color: AppTheme.muted,
                ),
                const SizedBox(width: 7),
                Expanded(
                  child: Text(
                    [
                      addr['address'],
                      addr['city'],
                    ].where((e) => e != null && '$e'.isNotEmpty).join(', '),
                    style: const TextStyle(
                      color: AppTheme.muted,
                      fontSize: 12.5,
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),

      // Segmented Start-Work OTP Glass Card (only when server provides OTP)
      if (otpRaw.isNotEmpty && !cancelled && status != 'completed') ...[
        const SizedBox(height: 14),
        Container(
          padding: const EdgeInsets.all(16),
          decoration: _glassBox(selected: true, accent: accent, radius: 20),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      tr('START-WORK PIN'),
                      style: TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w900,
                        letterSpacing: 0.8,
                        color: accent,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Text(
                      tr('Share with your pro on arrival'),
                      style: TextStyle(
                        fontSize: 12,
                        color: AppTheme.muted,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ),
              ),
              Row(
                children: [
                  for (final ch in otpRaw.split(''))
                    Container(
                      width: 34,
                      height: 40,
                      margin: const EdgeInsets.only(left: 5),
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(
                          color: accent.withValues(alpha: 0.35),
                          width: 1.4,
                        ),
                      ),
                      child: Text(
                        ch,
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w900,
                          color: accent,
                        ),
                      ),
                    ),
                ],
              ),
            ],
          ),
        ),
      ],

      const SizedBox(height: 14),

      // Assigned Professional Glass Card
      if (provider != null)
        Container(
          padding: const EdgeInsets.all(14),
          decoration: _glassBox(accent: accent, radius: 20),
          child: Row(
            children: [
              CircleAvatar(
                radius: 23,
                backgroundColor: accent,
                child: const Icon(Icons.person_rounded, color: Colors.white),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      '${provider['name']}',
                      style: const TextStyle(
                        fontWeight: FontWeight.w900,
                        fontSize: 15,
                        color: AppTheme.ink,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      (b['technician'] as Map?) != null
                          ? tr('Technician: {0}', [(b['technician'] as Map)['name']])
                          : provider['type'] == 'business'
                          ? tr('Registered business')
                          : tr('Verified independent pro'),
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppTheme.muted,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 10,
                  vertical: 5,
                ),
                decoration: BoxDecoration(
                  color: const Color(0xFFF0FDF4),
                  borderRadius: BorderRadius.circular(99),
                ),
                child: Text(
                  tr('Assigned'),
                  style: TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w800,
                    color: _green,
                  ),
                ),
              ),
            ],
          ),
        )
      else if (!cancelled && _live.contains(status))
        Container(
          padding: const EdgeInsets.all(14),
          decoration: _glassBox(accent: accent, radius: 18),
          child: Row(
            children: [
              SizedBox(
                width: 20,
                height: 20,
                child: CircularProgressIndicator(
                  strokeWidth: 2.2,
                  color: accent,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  tr('A professional will be assigned shortly. You will see them here as soon as one accepts.'),
                  style: TextStyle(
                    color: AppTheme.muted,
                    fontSize: 12.5,
                    height: 1.35,
                  ),
                ),
              ),
            ],
          ),
        ),

      // Vertical Live Progress Timeline
      if (timeline.isNotEmpty) ...[
        _section(tr('Live progress')),
        Container(
          padding: const EdgeInsets.all(16),
          decoration: _glassBox(accent: accent, radius: 20),
          child: Column(
            children: [
              for (var i = 0; i < timeline.length; i++)
                Builder(
                  builder: (_) {
                    final t = timeline[i];
                    final st = _statusStyle('${t['status']}', accent);
                    final isLast = i == timeline.length - 1;
                    return IntrinsicHeight(
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          SizedBox(
                            width: 22,
                            child: Column(
                              children: [
                                Container(
                                  width: 14,
                                  height: 14,
                                  decoration: BoxDecoration(
                                    color: st.color,
                                    shape: BoxShape.circle,
                                    border: Border.all(
                                      color: Color.alphaBlend(
                                        st.color.withValues(alpha: 0.25),
                                        Colors.white,
                                      ),
                                      width: 3,
                                    ),
                                  ),
                                ),
                                if (!isLast)
                                  Expanded(
                                    child: Container(
                                      width: 2,
                                      margin: const EdgeInsets.symmetric(
                                        vertical: 3,
                                      ),
                                      color: const Color(0xFFE2E8F0),
                                    ),
                                  ),
                              ],
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Padding(
                              padding: EdgeInsets.only(bottom: isLast ? 0 : 14),
                              child: Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      st.label,
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w800,
                                        fontSize: 13.5,
                                        color: AppTheme.ink,
                                      ),
                                    ),
                                  ),
                                  Text(
                                    _when(t['at']),
                                    style: const TextStyle(
                                      fontSize: 11.5,
                                      color: AppTheme.muted,
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ],
                      ),
                    );
                  },
                ),
            ],
          ),
        ),
      ],

      _section(tr('Order & payment')),
      Container(
        padding: const EdgeInsets.all(16),
        decoration: _glassBox(accent: accent, radius: 20),
        child: Column(
          children: [
            for (final i in items)
              _line(
                '${i['name']}${(i['quantity'] as num) != 1 ? ' × ${(i['quantity'] as num) % 1 == 0 ? (i['quantity'] as num).toInt() : i['quantity']}' : ''}',
                _money((i['total'] as num)),
              ),
            if (((b['pricing'] as Map?)?['discount'] as num? ?? 0) > 0)
              _line(
                tr('Discount'),
                '− ${_money((b['pricing'] as Map)['discount'] as num)}',
                color: _green,
              ),
            if (((b['pricing'] as Map?)?['tax'] as num? ?? 0) > 0)
              _line(
                (b['pricing'] as Map)['tax_inclusive'] == true
                    ? tr('Includes tax')
                    : 'Tax',
                _money((b['pricing'] as Map)['tax'] as num),
              ),
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 6),
              child: Divider(height: 1, color: Color(0xFFE2E8F0)),
            ),
            _line(tr('Total'), _money((b['total'] as num)), bold: true),
            const SizedBox(height: 4),
            Align(
              alignment: Alignment.centerLeft,
              child: Text(
                b['payment_method'] == 'cod'
                    ? tr('Pay the professional after the service')
                    : tr('Paid online'),
                style: const TextStyle(fontSize: 12, color: AppTheme.muted),
              ),
            ),
          ],
        ),
      ),

      for (final a in _maps(b['answers']))
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Text(
            '${a['question']}: ${a['answer']}',
            style: const TextStyle(fontSize: 12.5, color: AppTheme.muted),
          ),
        ),
      if ('${b['notes'] ?? ''}'.isNotEmpty)
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Text(
            tr('Your note: {0}', [b['notes']]),
            style: const TextStyle(fontSize: 12.5, color: AppTheme.muted),
          ),
        ),

      if (cancelled && cancel != null) ...[
        _section(tr('Cancellation')),
        Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: const Color(0xFFFEF2F2),
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFFECACA)),
          ),
          child: Text(
            tr('Cancelled by {0}.', [cancel['by'] == 'customer' ? tr('you') : tr('us')]) +
            ((cancel['fee'] as num) > 0
                ? ' ' + tr('Cancellation fee: {0}.', [_money((cancel['fee'] as num))])
                : ' ' + tr('No charge.')) +
            ((cancel['refund_amount'] as num) > 0
                ? ' ' + tr('{0} will be returned to you.', [_money((cancel['refund_amount'] as num))])
                : ''),
            style: const TextStyle(
              color: Color(0xFF991B1B),
              fontWeight: FontWeight.w600,
              fontSize: 13,
            ),
          ),
        ),
      ],

      // the technician's note and photos, and confirming, reporting a problem or a no-show
      CompletionSection(
        booking: b,
        accent: accent,
        onBooking: (m) => setState(() => _b = m),
      ),
      // an online booking that is waiting to be paid
      PayNowCard(
        booking: b,
        accent: accent,
        onBooking: (m) => setState(() => _b = m),
      ),
      // where the technician is while they travel, and rating the service once it is done
      TrackingCard(
        bookingId: (b['id'] as num).toInt(),
        status: status,
        accent: accent,
      ),
      ReviewSection(
        booking: b,
        accent: accent,
        onBooking: (m) => setState(() => _b = m),
      ),

      const SizedBox(height: 20),
      if (b['can_reschedule'] == true)
        OutlinedButton.icon(
          onPressed: _busy ? null : _reschedule,
          icon: const Icon(Icons.event_repeat_rounded, size: 19),
          label: Text(
            tr('Reschedule booking'),
            style: TextStyle(fontWeight: FontWeight.w800),
          ),
          style: OutlinedButton.styleFrom(
            foregroundColor: accent,
            side: BorderSide(color: accent.withValues(alpha: 0.45), width: 1.4),
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(16),
            ),
            padding: const EdgeInsets.symmetric(vertical: 14),
          ),
        ),
      if (b['can_cancel'] == true) ...[
        const SizedBox(height: 10),
        OutlinedButton(
          onPressed: _busy ? null : _cancel,
          style: OutlinedButton.styleFrom(
            foregroundColor: _red,
            side: const BorderSide(color: Color(0xFFFECACA), width: 1.4),
            backgroundColor: const Color(0xFFFEF2F2),
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(16),
            ),
            padding: const EdgeInsets.symmetric(vertical: 14),
          ),
          child: Text(
            tr('Cancel booking'),
            style: TextStyle(fontWeight: FontWeight.w800),
          ),
        ),
      ],
    ];
  }

  String _when(dynamic iso) {
    final d = _wall(iso);
    return d == null ? '' : '${DateFormat('d MMM').format(d)}, ${_time(d)}';
  }

  Widget _line(String l, String v, {bool bold = false, Color? color}) =>
      Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Row(
          children: [
            Expanded(
              child: Text(
                l,
                style: TextStyle(
                  fontWeight: bold ? FontWeight.w900 : FontWeight.w600,
                  fontSize: bold ? 15 : 13,
                  color: color ?? AppTheme.ink,
                ),
              ),
            ),
            Text(
              v,
              style: TextStyle(
                fontWeight: bold ? FontWeight.w900 : FontWeight.w700,
                fontSize: bold ? 16 : 13,
                color: color ?? AppTheme.ink,
              ),
            ),
          ],
        ),
      );
}

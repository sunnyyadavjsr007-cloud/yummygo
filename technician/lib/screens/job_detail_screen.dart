import 'dart:async';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../core/api.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets/auth_kit.dart';
import '../location_reporter.dart';
import 'job_work_panel.dart';

/// Active Job Execution Workflow:
/// Preserves every existing technician API step (on-the-way, arrived, start with customer code,
/// call customer, Google Maps directions) inside the solid frosted glassmorphism UI.
class JobDetailScreen extends StatefulWidget {
  const JobDetailScreen({super.key, required this.jobId, this.initial});
  final int jobId;
  final Map<String, dynamic>? initial;

  @override
  State<JobDetailScreen> createState() => _JobDetailScreenState();
}

class _JobDetailScreenState extends State<JobDetailScreen> {
  Map<String, dynamic>? _job;
  String? _error;
  bool _acting = false;
  Timer? _workTimer;
  DateTime _sessionStart = DateTime.now();

  @override
  void initState() {
    super.initState();
    _job = widget.initial;
    _load();
    _workTimer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted && '${_job?['status']}' == 'in_progress') {
        setState(() {});
      }
    });
  }

  @override
  void dispose() {
    _workTimer?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final res = await Api.get('/v1/technician/jobs/${widget.jobId}');
      if (mounted) {
        setState(() {
          _job = Map<String, dynamic>.from(res['data'] as Map);
          _error = null;
        });
      }
    } on ApiException catch (e) {
      if (mounted && _job == null) setState(() => _error = e.message);
    } catch (_) {
      if (mounted && _job == null) {
        setState(() => _error = 'Could not load this job.');
      }
    }
  }

  void _toast(String msg) => ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(msg)));

  /// Takes one step on the job and shows the job as the server now has it.
  Future<bool> _step(
    String step, {
    Map<String, dynamic>? body,
    String? done,
  }) async {
    if (_acting) return false;
    setState(() => _acting = true);
    try {
      final res = await Api.post(
        '/v1/technician/jobs/${widget.jobId}/$step',
        body: body,
      );
      if (!mounted) return true;
      setState(() => _job = Map<String, dynamic>.from(res['data'] as Map));
      LocationReporter.instance.sync(widget.jobId, '${_job?['status']}');
      if (done != null) _toast(done);
      return true;
    } on ApiException catch (e) {
      if (mounted) _toast(e.message);
      if (e.code == 'INVALID_STATE') _load();
      return false;
    } catch (_) {
      if (mounted) {
        _toast(
          'Could not reach the server. Check your connection and try again.',
        );
      }
      return false;
    } finally {
      if (mounted) setState(() => _acting = false);
    }
  }

  /// Asks for the customer's code and starts the job when it matches.
  Future<void> _enterCode() async {
    final len = ((_job?['arrival_code_length'] as num?) ?? 4).toInt();
    final ctrl = TextEditingController();
    String? error;
    var busy = false;
    final started = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) {
          Future<void> submit() async {
            if (busy || ctrl.text.length != len) return;
            setSheet(() {
              busy = true;
              error = null;
            });
            try {
              final res = await Api.post(
                '/v1/technician/jobs/${widget.jobId}/start',
                body: {'code': ctrl.text},
              );
              if (mounted) {
                setState(() {
                  _job = Map<String, dynamic>.from(res['data'] as Map);
                  _sessionStart = DateTime.now();
                });
              }
              if (ctx.mounted) Navigator.of(ctx).pop(true);
            } on ApiException catch (e) {
              setSheet(() {
                busy = false;
                error = e.message;
              });
              ctrl.clear();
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
              14,
              22,
              24 +
                  MediaQuery.of(ctx).viewInsets.bottom +
                  MediaQuery.of(ctx).viewPadding.bottom,
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Center(
                  child: Container(
                    width: 42,
                    height: 4,
                    margin: const EdgeInsets.only(bottom: 16),
                    decoration: BoxDecoration(
                      color: const Color(0xFFCBD5E1),
                      borderRadius: BorderRadius.circular(99),
                    ),
                  ),
                ),
                const Text(
                  "Customer's Start-Work PIN",
                  style: TextStyle(
                    fontSize: 18,
                    fontWeight: FontWeight.w900,
                    color: Brand.ink,
                  ),
                ),
                const SizedBox(height: 6),
                const Text(
                  'Ask the customer for the code shown in their app. The job starts once verified.',
                  style: TextStyle(color: Brand.muted, height: 1.4),
                ),
                const SizedBox(height: 18),
                OtpBoxes(length: len, controller: ctrl, onCompleted: submit),
                const SizedBox(height: 14),
                ErrorText(error),
                SizedBox(
                  width: double.infinity,
                  child: PrimaryButton(
                    label: 'Verify PIN & Start Job',
                    onTap: submit,
                    busy: busy,
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
    ctrl.dispose();
    if (started == true && mounted) {
      _toast('Code verified. The job has started.');
    }
  }

  int _stageIndex(String status) => switch (status) {
    'accepted' => 0,
    'on_the_way' => 1,
    'arrived' => 2,
    'in_progress' => 3,
    'awaiting_customer_confirmation' || 'completed' || 'closed' => 4,
    _ => 0,
  };

  String _elapsedText(Map<String, dynamic> j) {
    // an elapsed time needs the real instant (the timestamp carries its offset), not the business's wall-clock reading
    final startedAt = DateTime.tryParse('${j['started_at']}') ?? _sessionStart;
    final diff = DateTime.now().difference(startedAt);
    final secs = diff.isNegative ? 0 : diff.inSeconds;
    final h = (secs ~/ 3600).toString().padLeft(2, '0');
    final m = ((secs % 3600) ~/ 60).toString().padLeft(2, '0');
    final s = (secs % 60).toString().padLeft(2, '0');
    return '$h:$m:$s';
  }

  /// Photo of the finished work (if needed), a short note, and the customer is asked to confirm.
  Future<void> _finish() async {
    final j = _job;
    if (j == null) return;
    final updated = await finishJobFlow(context, j);
    if (updated != null && mounted) setState(() => _job = updated);
  }

  Widget? _actionBar(Map<String, dynamic> j) {
    final status = '${j['status']}';
    final (String, VoidCallback?)? action = switch (status) {
      'accepted' => (
        "Start Travelling (I'm on my way) →",
        () => _step(
          'on-the-way',
          done: 'You are on your way. The customer can see this.',
        ),
      ),
      'on_the_way' => (
        "I've arrived at location →",
        () => _step(
          'arrived',
          done: 'Marked as arrived. Ask the customer for their code.',
        ),
      ),
      'arrived' => ('Enter customer PIN & start →', _enterCode),
      'in_progress' => ('Finish job →', _finish),
      _ => null,
    };
    if (action == null) return null;

    return SafeArea(
      top: false,
      child: Container(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
        decoration: BoxDecoration(
          color: Colors.white,
          border: const Border(
            top: BorderSide(color: Brand.border, width: 1.2),
          ),
          boxShadow: [
            BoxShadow(
              color: Brand.ink.withValues(alpha: 0.06),
              blurRadius: 18,
              offset: const Offset(0, -6),
            ),
          ],
        ),
        child: action.$2 == null
            ? FilledButton(
                onPressed: null,
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(50),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(16),
                  ),
                ),
                child: Text(action.$1),
              )
            : PrimaryButton(label: action.$1, onTap: action.$2!, busy: _acting),
      ),
    );
  }

  Future<void> _open(Uri uri) async {
    if (!await launchUrl(uri, mode: LaunchMode.externalApplication) &&
        mounted) {
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Could not open that.')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final j = _job;
    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        elevation: 0,
        title: Text(
          j == null ? 'Job Details' : '${j['booking_number']}',
          style: const TextStyle(
            fontWeight: FontWeight.w900,
            fontSize: 17,
            color: Brand.ink,
          ),
        ),
      ),
      body: j == null
          ? Center(
              child: _error == null
                  ? const CircularProgressIndicator(color: Brand.primary)
                  : Padding(
                      padding: const EdgeInsets.all(28),
                      child: Text(
                        _error!,
                        textAlign: TextAlign.center,
                        style: const TextStyle(color: Brand.muted),
                      ),
                    ),
            )
          : RefreshIndicator(
              color: Brand.primary,
              onRefresh: _load,
              child: _body(j),
            ),
      bottomNavigationBar: j == null ? null : _actionBar(j),
    );
  }

  Widget _body(Map<String, dynamic> j) {
    final status = '${j['status']}';
    final stageIdx = _stageIndex(status);
    final start = wallTime(j['scheduled_at']);
    final end = wallTime(j['ends_at']);
    final addr = (j['address'] as Map?) ?? const {};
    final cust = (j['customer'] as Map?) ?? const {};
    final items = (j['items'] as List? ?? const []).whereType<Map>().toList();
    final answers = (j['answers'] as List? ?? const [])
        .whereType<Map>()
        .toList();
    final cash = (j['collect_cash'] as num?) ?? 0;
    final addressText = [
      addr['address'],
      addr['city'],
      addr['state'],
      addr['pincode'],
    ].where((e) => e != null && '$e'.isNotEmpty).join(', ');
    final lat = addr['latitude'];
    final lng = addr['longitude'];
    final phone = '${cust['phone'] ?? ''}'.trim();

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 6, 16, 32),
      children: [
        // 5-Step Connected Progress Bar
        Row(
          children: [
            for (var i = 0; i < 5; i++)
              Expanded(
                child: Container(
                  height: 5,
                  margin: EdgeInsets.only(right: i == 4 ? 0 : 6),
                  decoration: BoxDecoration(
                    color: i < stageIdx
                        ? Brand.green
                        : (i == stageIdx ? Brand.primary : Brand.border),
                    borderRadius: BorderRadius.circular(99),
                  ),
                ),
              ),
          ],
        ),
        const SizedBox(height: 14),

        // Hero Job Summary Glass Card
        Container(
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
                  StatusChip(status),
                  const Spacer(),
                  if (cash > 0)
                    Text(
                      money(cash),
                      style: const TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w900,
                        color: Brand.ink,
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 10),
              Text(
                '${(j['service'] as Map?)?['name'] ?? 'Service'}',
                style: const TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.w900,
                  color: Brand.ink,
                  height: 1.2,
                ),
              ),
              if (start != null) ...[
                const SizedBox(height: 6),
                Row(
                  children: [
                    const Icon(
                      Icons.schedule_rounded,
                      size: 16,
                      color: Brand.primary,
                    ),
                    const SizedBox(width: 6),
                    Text(
                      '${dayLabel(start)} · ${timeLabel(start)}${end != null ? ' – ${timeLabel(end)}' : ''}',
                      style: const TextStyle(
                        fontSize: 13.5,
                        fontWeight: FontWeight.w800,
                        color: Brand.primary,
                      ),
                    ),
                  ],
                ),
              ],
              const SizedBox(height: 14),
              Row(
                children: [
                  if (phone.isNotEmpty) ...[
                    Expanded(
                      child: FilledButton.icon(
                        style: FilledButton.styleFrom(
                          backgroundColor: Brand.green,
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(13),
                          ),
                          padding: const EdgeInsets.symmetric(vertical: 11),
                        ),
                        icon: const Icon(Icons.call_rounded, size: 17),
                        label: const Text(
                          'Call',
                          style: TextStyle(fontWeight: FontWeight.w800),
                        ),
                        onPressed: () => _open(Uri(scheme: 'tel', path: phone)),
                      ),
                    ),
                    const SizedBox(width: 10),
                  ],
                  Expanded(
                    child: OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(
                        foregroundColor: Brand.ink,
                        backgroundColor: Colors.white,
                        side: const BorderSide(color: Brand.border, width: 1.3),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(13),
                        ),
                        padding: const EdgeInsets.symmetric(vertical: 11),
                      ),
                      icon: const Icon(
                        Icons.directions_rounded,
                        size: 17,
                        color: Brand.primary,
                      ),
                      label: const Text(
                        'Directions',
                        style: TextStyle(fontWeight: FontWeight.w800),
                      ),
                      onPressed: () => _open(
                        Uri.parse(
                          lat != null && lng != null
                              ? 'https://www.google.com/maps/dir/?api=1&destination=$lat,$lng'
                              : 'https://www.google.com/maps/search/?api=1&query=${Uri.encodeComponent(addressText)}',
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),

        // Live Work Timer Banner while In Progress
        if (status == 'in_progress') ...[
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.all(15),
            decoration: glassCard(
              radius: 20,
              tint: Brand.green,
              borderColor: Brand.greenBorder,
            ),
            child: Row(
              children: [
                Container(
                  width: 42,
                  height: 42,
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(13),
                    border: Border.all(color: Brand.greenBorder),
                  ),
                  child: const Icon(Icons.timer_rounded, color: Brand.green),
                ),
                const SizedBox(width: 12),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'WORK IN PROGRESS',
                      style: TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w900,
                        color: Color(0xFF15803D),
                        letterSpacing: 0.6,
                      ),
                    ),
                    Text(
                      _elapsedText(j),
                      style: const TextStyle(
                        fontSize: 22,
                        fontWeight: FontWeight.w900,
                        color: Color(0xFF15803D),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],

        _title('Customer & Location'),
        Container(
          padding: const EdgeInsets.all(15),
          decoration: glassCard(radius: 18),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      color: Brand.primarySoft,
                      borderRadius: BorderRadius.circular(11),
                    ),
                    child: const Icon(
                      Icons.person_rounded,
                      color: Brand.primary,
                      size: 19,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      '${cust['name'] ?? 'Customer'}',
                      style: const TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w800,
                        color: Brand.ink,
                      ),
                    ),
                  ),
                ],
              ),
              if (addressText.isNotEmpty) ...[
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 10),
                  child: Divider(height: 1, color: Color(0xFFF1F5F9)),
                ),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Icon(
                      Icons.location_on_rounded,
                      size: 17,
                      color: Brand.primary,
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        addressText,
                        style: const TextStyle(
                          fontSize: 13.5,
                          height: 1.4,
                          color: Brand.ink,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),

        _title('What was booked'),
        Container(
          padding: const EdgeInsets.all(15),
          decoration: glassCard(radius: 18),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final i in items)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 4),
                  child: Row(
                    children: [
                      Container(
                        width: 18,
                        height: 18,
                        decoration: const BoxDecoration(
                          color: Brand.greenSoft,
                          shape: BoxShape.circle,
                        ),
                        child: const Icon(
                          Icons.check_rounded,
                          size: 12,
                          color: Brand.green,
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          '${i['name']}',
                          style: const TextStyle(
                            color: Brand.ink,
                            fontWeight: FontWeight.w700,
                            fontSize: 13.5,
                          ),
                        ),
                      ),
                      if (((i['quantity'] as num?) ?? 1) != 1)
                        Text(
                          '× ${i['quantity']}',
                          style: const TextStyle(
                            color: Brand.muted,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                    ],
                  ),
                ),
              for (final a in answers)
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: Text(
                    '${a['question']}: ${a['answer']}',
                    style: const TextStyle(color: Brand.muted, fontSize: 12.5),
                  ),
                ),
              if ('${j['notes'] ?? ''}'.isNotEmpty) ...[
                const SizedBox(height: 12),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: Brand.amberSoft,
                    borderRadius: BorderRadius.circular(13),
                    border: Border.all(color: Brand.amberBorder),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'Customer note',
                        style: TextStyle(
                          fontWeight: FontWeight.w900,
                          fontSize: 11.5,
                          color: Color(0xFF92400E),
                        ),
                      ),
                      const SizedBox(height: 3),
                      Text(
                        '${j['notes']}',
                        style: const TextStyle(
                          color: Color(0xFF78350F),
                          fontSize: 12.5,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ],
          ),
        ),

        JobWorkSection(job: j, onJob: (m) => setState(() => _job = m)),

        if (cash > 0) ...[
          _title('Payment'),
          Container(
            padding: const EdgeInsets.all(15),
            decoration: glassCard(
              radius: 18,
              tint: Brand.green,
              borderColor: Brand.greenBorder,
            ),
            child: Row(
              children: [
                Container(
                  width: 40,
                  height: 40,
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: Brand.greenBorder),
                  ),
                  child: const Icon(
                    Icons.payments_outlined,
                    color: Brand.green,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    'Collect ${money(cash)} in cash after the service',
                    style: const TextStyle(
                      fontWeight: FontWeight.w800,
                      color: Color(0xFF15803D),
                      fontSize: 13.5,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ],
    );
  }

  Widget _title(String t) => Padding(
    padding: const EdgeInsets.only(top: 20, bottom: 9),
    child: Text(
      t,
      style: const TextStyle(
        fontSize: 14.5,
        fontWeight: FontWeight.w900,
        color: Brand.ink,
      ),
    ),
  );
}

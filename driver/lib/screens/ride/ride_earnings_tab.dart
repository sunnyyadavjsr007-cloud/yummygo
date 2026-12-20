import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import '../../services/ride_earnings_service.dart';
import '../../theme/foodflow_theme.dart';
import '../../utils/currency_utils.dart';

/// Money for a Ride & Parcel driver: today and this week, the balance they can withdraw, cash commission they owe,
/// each trip's split, and the withdrawal requests. Online rides add to the balance; cash rides add a commission due.
class RideEarningsTab extends StatefulWidget {
  const RideEarningsTab({super.key, this.service});

  final RideEarningsService? service;

  @override
  State<RideEarningsTab> createState() => _RideEarningsTabState();
}

class _RideEarningsTabState extends State<RideEarningsTab> {
  late final RideEarningsService _service = widget.service ?? RideEarningsService();
  RideEarnings? _data;
  bool _loading = true;
  bool _busy = false;
  String? _error;

  String _m(double v) {
    final sym = (_data?.currency.isNotEmpty ?? false) ? _data!.currency : getGlobalCurrencySymbol();
    return '$sym${v.toStringAsFixed(getGlobalCurrencyDecimals())}';
  }

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) setState(() { _loading = true; _error = null; });
    try {
      final d = await _service.load();
      if (mounted) setState(() => _data = d);
    } catch (e) {
      if (mounted && !quiet) setState(() => _error = earningsErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _tell(String text, {bool error = false}) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text), backgroundColor: error ? foodflow.danger : foodflow.success));
  }

  Future<void> _withdraw() async {
    final d = _data!;
    if (!d.hasAccount) {
      await _editAccount();
      if (_data?.hasAccount != true) return;
    }
    setState(() => _busy = true);
    try {
      await _service.withdraw();
      _tell('Withdrawal requested. Admin will pay it to your account.');
      await _load(quiet: true);
    } catch (e) {
      _tell(earningsErrorMessage(e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _editAccount() async {
    final a = _data?.account ?? const {};
    final holder = TextEditingController(text: a['account_holder_name']);
    final bank = TextEditingController(text: a['bank_name']);
    final number = TextEditingController();
    final ifsc = TextEditingController(text: a['ifsc_code']);
    final upi = TextEditingController(text: a['upi_id']);
    String? err;
    bool saving = false;
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: foodflow.surfaceColor,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Padding(
          padding: EdgeInsets.fromLTRB(20, 20, 20, 20 + MediaQuery.of(ctx).viewInsets.bottom),
          child: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Where should we pay you?', style: GoogleFonts.poppins(fontSize: 17, fontWeight: FontWeight.w800, color: foodflow.ink)),
              const SizedBox(height: 4),
              Text('Add a UPI ID, or a bank account with its IFSC code.', style: GoogleFonts.poppins(fontSize: 12, color: foodflow.muted)),
              const SizedBox(height: 14),
              _field(holder, 'Account holder name', key: const Key('holder')),
              _field(upi, 'UPI ID (name@bank)', key: const Key('upi')),
              _field(bank, 'Bank name', key: const Key('bank')),
              _field(number, a['account_number'] != null ? 'Account number (${a['account_number']})' : 'Account number', key: const Key('number'), keyboard: TextInputType.number),
              _field(ifsc, 'IFSC code', key: const Key('ifsc'), caps: true),
              if (err != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text(err!, key: const Key('accountError'), style: TextStyle(color: foodflow.danger, fontSize: 12, fontWeight: FontWeight.w600))),
              const SizedBox(height: 14),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  key: const Key('saveAccount'),
                  style: FilledButton.styleFrom(backgroundColor: foodflow.orange, minimumSize: const Size.fromHeight(48)),
                  onPressed: saving
                      ? null
                      : () async {
                          setSheet(() { saving = true; err = null; });
                          try {
                            await _service.saveAccount(holder: holder.text.trim(), bank: bank.text.trim(), accountNumber: number.text.trim(), ifsc: ifsc.text.trim(), upi: upi.text.trim());
                            if (ctx.mounted) Navigator.pop(ctx, true);
                          } catch (e) {
                            setSheet(() { saving = false; err = earningsErrorMessage(e); });
                          }
                        },
                  child: Text(saving ? 'Saving…' : 'Save account'),
                ),
              ),
            ]),
          ),
        ),
      ),
    );
    if (saved == true) await _load(quiet: true);
  }

  Widget _field(TextEditingController c, String label, {Key? key, TextInputType? keyboard, bool caps = false}) => Padding(
    padding: const EdgeInsets.only(bottom: 10),
    child: TextField(key: key, controller: c, keyboardType: keyboard, textCapitalization: caps ? TextCapitalization.characters : TextCapitalization.none, decoration: InputDecoration(labelText: label, border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)), isDense: true)),
  );

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      bottom: false,
      child: RefreshIndicator(
        onRefresh: () => _load(quiet: true),
        child: _loading && _data == null
            ? ListView(children: const [SizedBox(height: 200), Center(child: CircularProgressIndicator())])
            : _error != null && _data == null
                ? ListView(children: [
                    const SizedBox(height: 160),
                    Center(child: Text(_error!, key: const Key('earningsError'), style: TextStyle(color: foodflow.danger))),
                    Center(child: TextButton(onPressed: _load, child: const Text('Try again'))),
                  ])
                : _body(_data!),
      ),
    );
  }

  Widget _body(RideEarnings d) {
    final s = d.summary;
    final canWithdraw = s.withdrawable > 0 && s.requested == 0 && s.withdrawable >= s.minWithdrawal;
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 110),
      children: [
        Text('Earnings', style: GoogleFonts.poppins(fontSize: 22, fontWeight: FontWeight.w800, color: foodflow.ink)),
        const SizedBox(height: 12),
        if (s.blocked)
          Container(
            key: const Key('blockedNote'),
            margin: const EdgeInsets.only(bottom: 12),
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(color: foodflow.danger.withValues(alpha: .1), borderRadius: BorderRadius.circular(14)),
            child: Row(children: [
              Icon(Icons.block, color: foodflow.danger, size: 20),
              const SizedBox(width: 10),
              Expanded(child: Text('You owe ${_m(s.cashDue)} in cash commission, over the ${_m(s.cashDueLimit)} limit. Settle it with admin to take new rides.', style: GoogleFonts.poppins(fontSize: 12, fontWeight: FontWeight.w600, color: foodflow.ink))),
            ]),
          ),
        Container(
          padding: const EdgeInsets.all(18),
          decoration: BoxDecoration(color: foodflow.orange, borderRadius: BorderRadius.circular(22)),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('Available to withdraw', style: GoogleFonts.poppins(fontSize: 12, color: Colors.white.withValues(alpha: .85))),
            Text(_m(s.withdrawable), key: const Key('withdrawable'), style: GoogleFonts.poppins(fontSize: 34, fontWeight: FontWeight.w800, color: Colors.white)),
            if (s.cashDue > 0) Text('after ${_m(s.cashDue)} cash commission you owe', style: GoogleFonts.poppins(fontSize: 12, color: Colors.white.withValues(alpha: .9))),
            const SizedBox(height: 12),
            Row(children: [
              Expanded(
                child: FilledButton(
                  key: const Key('withdrawButton'),
                  style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: foodflow.orange, minimumSize: const Size.fromHeight(44)),
                  onPressed: canWithdraw && !_busy ? _withdraw : null,
                  child: Text(s.requested > 0 ? 'Request pending (${_m(s.requested)})' : 'Withdraw'),
                ),
              ),
              const SizedBox(width: 8),
              OutlinedButton(
                key: const Key('accountButton'),
                style: OutlinedButton.styleFrom(foregroundColor: Colors.white, side: const BorderSide(color: Colors.white70), minimumSize: const Size(0, 44)),
                onPressed: _editAccount,
                child: Text(d.hasAccount ? 'Account' : 'Add account'),
              ),
            ]),
            if (s.minWithdrawal > 0) Padding(padding: const EdgeInsets.only(top: 6), child: Text('Smallest withdrawal ${_m(s.minWithdrawal)}', style: GoogleFonts.poppins(fontSize: 11, color: Colors.white.withValues(alpha: .85)))),
          ]),
        ),
        const SizedBox(height: 12),
        Row(children: [
          _stat('Today', _m(s.todayEarning)),
          const SizedBox(width: 10),
          _stat('This week', _m(s.weekEarning)),
          const SizedBox(width: 10),
          _stat('Paid out', _m(s.paidOut)),
        ]),
        const SizedBox(height: 18),
        if (d.withdrawals.isNotEmpty) ...[
          _title('Withdrawals'),
          for (final w in d.withdrawals.take(5))
            ListTile(
              dense: true,
              contentPadding: EdgeInsets.zero,
              leading: Icon(w.status == 'paid' ? Icons.check_circle : w.status == 'rejected' ? Icons.cancel : Icons.hourglass_top, color: w.status == 'paid' ? foodflow.success : w.status == 'rejected' ? foodflow.danger : foodflow.orange),
              title: Text(_m(w.amount), style: GoogleFonts.poppins(fontWeight: FontWeight.w700, color: foodflow.ink)),
              subtitle: Text(w.status == 'paid' ? 'Paid${w.reference != null ? ' · ${w.reference}' : ''}' : w.status == 'rejected' ? 'Declined${w.adminNote != null ? ': ${w.adminNote}' : ''}' : 'Waiting for admin'),
            ),
          const SizedBox(height: 10),
        ],
        _title('Recent trips'),
        if (d.trips.isEmpty)
          Padding(padding: const EdgeInsets.symmetric(vertical: 24), child: Center(child: Text('Finish a ride and it shows up here.', key: const Key('noTrips'), style: GoogleFonts.poppins(color: foodflow.muted))))
        else
          for (final t in d.trips) _trip(t),
      ],
    );
  }

  Widget _title(String t) => Padding(padding: const EdgeInsets.only(bottom: 6), child: Text(t, style: GoogleFonts.poppins(fontSize: 15, fontWeight: FontWeight.w800, color: foodflow.ink)));

  Widget _stat(String label, String value) => Expanded(
    child: Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(16), border: Border.all(color: foodflow.line)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: GoogleFonts.poppins(fontSize: 11, color: foodflow.muted)),
        Text(value, style: GoogleFonts.poppins(fontSize: 15, fontWeight: FontWeight.w800, color: foodflow.ink)),
      ]),
    ),
  );

  Widget _trip(RideTripEarning t) => Container(
    margin: const EdgeInsets.only(bottom: 8),
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(color: foodflow.surfaceColor, borderRadius: BorderRadius.circular(16), border: Border.all(color: foodflow.line)),
    child: Row(children: [
      Expanded(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(t.rideNumber, style: GoogleFonts.poppins(fontWeight: FontWeight.w700, color: foodflow.ink)),
          Text('${t.isCash ? 'Cash' : 'Online'} · fare ${_m(t.fare)} · commission ${_m(t.commission)}', style: GoogleFonts.poppins(fontSize: 11, color: foodflow.muted)),
        ]),
      ),
      Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
        Text(_m(t.earning), style: GoogleFonts.poppins(fontWeight: FontWeight.w800, color: foodflow.success)),
        if (t.isCash && t.status == 'pending') Text('owe ${_m(t.cashDue)}', style: GoogleFonts.poppins(fontSize: 11, color: foodflow.danger, fontWeight: FontWeight.w600)),
      ]),
    ]),
  );
}

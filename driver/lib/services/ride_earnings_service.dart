import 'api_service.dart';
import 'driver_access_service.dart' show SubscriptionApi, ServerSubscriptionApi;

double _d(dynamic v) => double.tryParse('$v') ?? 0;

/// What a ride driver has earned, owes in cash commission, and can withdraw.
class RideEarningsSummary {
  const RideEarningsSummary({
    this.earned = 0,
    this.cashDue = 0,
    this.balance = 0,
    this.withdrawable = 0,
    this.requested = 0,
    this.paidOut = 0,
    this.trips = 0,
    this.todayEarning = 0,
    this.weekEarning = 0,
    this.cashDueLimit = 0,
    this.blocked = false,
    this.minWithdrawal = 0,
  });

  final double earned;
  final double cashDue;
  final double balance;
  final double withdrawable;
  final double requested;
  final double paidOut;
  final int trips;
  final double todayEarning;
  final double weekEarning;
  final double cashDueLimit;
  final bool blocked;
  final double minWithdrawal;

  factory RideEarningsSummary.fromJson(Map j) => RideEarningsSummary(
    earned: _d(j['earned']),
    cashDue: _d(j['cash_due']),
    balance: _d(j['balance']),
    withdrawable: _d(j['withdrawable']),
    requested: _d(j['requested']),
    paidOut: _d(j['paid_out']),
    trips: int.tryParse('${j['trips']}') ?? 0,
    todayEarning: _d(j['today_earning']),
    weekEarning: _d(j['week_earning']),
    cashDueLimit: _d(j['cash_due_limit']),
    blocked: j['blocked'] == true,
    minWithdrawal: _d(j['min_withdrawal']),
  );
}

class RideTripEarning {
  const RideTripEarning({required this.rideNumber, required this.paymentMethod, required this.fare, required this.commission, required this.earning, required this.cashDue, required this.status, this.drop = ''});

  final String rideNumber;
  final String paymentMethod;
  final double fare;
  final double commission;
  final double earning;
  final double cashDue;
  final String status;
  final String drop;

  bool get isCash => paymentMethod == 'cash';

  factory RideTripEarning.fromJson(Map j) => RideTripEarning(
    rideNumber: '${j['ride_number'] ?? ''}',
    paymentMethod: '${j['payment_method'] ?? ''}',
    fare: _d(j['fare']),
    commission: _d(j['commission']),
    earning: _d(j['earning']),
    cashDue: _d(j['cash_due']),
    status: '${j['status'] ?? ''}',
    drop: '${j['drop'] ?? ''}',
  );
}

class RideWithdrawal {
  const RideWithdrawal({required this.amount, required this.status, this.adminNote, this.reference});

  final double amount;
  final String status;
  final String? adminNote;
  final String? reference;

  factory RideWithdrawal.fromJson(Map j) => RideWithdrawal(
    amount: _d(j['amount']),
    status: '${j['status'] ?? ''}',
    adminNote: j['admin_note']?.toString(),
    reference: j['reference']?.toString(),
  );
}

class RideEarnings {
  const RideEarnings({required this.summary, required this.trips, required this.withdrawals, required this.account, this.currency = ''});

  final RideEarningsSummary summary;
  final List<RideTripEarning> trips;
  final List<RideWithdrawal> withdrawals;
  final Map<String, String> account;
  final String currency;

  bool get hasAccount => (account['upi_id'] ?? '').isNotEmpty || (account['account_number'] ?? '').isNotEmpty;

  factory RideEarnings.fromJson(Map j) => RideEarnings(
    summary: RideEarningsSummary.fromJson(j['summary'] is Map ? j['summary'] as Map : const {}),
    trips: (j['trips'] as List? ?? const []).whereType<Map>().map(RideTripEarning.fromJson).toList(),
    withdrawals: (j['withdrawals'] as List? ?? const []).whereType<Map>().map(RideWithdrawal.fromJson).toList(),
    account: {for (final e in (j['payout_account'] is Map ? j['payout_account'] as Map : const {}).entries) '${e.key}': '${e.value}'},
    currency: '${j['currency_symbol'] ?? ''}',
  );
}

class RideEarningsService {
  RideEarningsService([SubscriptionApi? api]) : _api = api ?? ServerSubscriptionApi();

  final SubscriptionApi _api;

  Future<RideEarnings> load() async {
    final res = await _api.get('/driver/rides/earnings');
    return RideEarnings.fromJson(res['data'] is Map ? res['data'] as Map : res);
  }

  Future<void> withdraw() async {
    await _api.post('/driver/rides/earnings/withdraw', {});
  }

  Future<void> saveAccount({String? holder, String? bank, String? accountNumber, String? ifsc, String? upi}) async {
    await _api.post('/driver/rides/earnings/payout-account', {
      if ((holder ?? '').isNotEmpty) 'account_holder_name': holder,
      if ((bank ?? '').isNotEmpty) 'bank_name': bank,
      if ((accountNumber ?? '').isNotEmpty) 'account_number': accountNumber,
      if ((ifsc ?? '').isNotEmpty) 'ifsc_code': ifsc,
      if ((upi ?? '').isNotEmpty) 'upi_id': upi,
    });
  }
}

String earningsErrorMessage(Object e) => (e is ApiException ? e.message : '$e').replaceFirst('Exception: ', '');

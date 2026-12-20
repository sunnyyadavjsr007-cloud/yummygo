import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../config/api_constants.dart';
import '../../models/user.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../services/wallet_recharge_payment_service.dart';
import '../../theme/foodflow_theme.dart';
import '../../widgets/aurora/aurora.dart';
import '../../utils/currency_utils.dart';

class DriverWalletScreen extends StatefulWidget {
  const DriverWalletScreen({super.key});

  @override
  State<DriverWalletScreen> createState() => _DriverWalletScreenState();
}

class _DriverWalletScreenState extends State<DriverWalletScreen> {
  final ApiService _api = ApiService();
  late final WalletRechargePaymentService _paymentService;
  bool _isLoading = true;
  bool _isRecharging = false;
  bool _isRequestingWithdrawal = false;
  double _balance = 0;
  double _minimumDriverBalance = 0;
  List<dynamic> _transactions = [];
  String _serviceFilter = 'all'; // all | delivery | ride | parcel

  @override
  void initState() {
    super.initState();
    _paymentService = WalletRechargePaymentService(
      onSuccess: () async {
        if (!mounted) return;
        setState(() => _isRecharging = false);
        if (!mounted) return;
        ScaffoldMessenger.of(context).clearSnackBars();
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Wallet recharged successfully')),
        );
        await _loadWallet();
      },
      onFailure: (message) {
        if (!mounted) return;
        setState(() => _isRecharging = false);
        if (!mounted) return;
        ScaffoldMessenger.of(context).clearSnackBars();
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(message),
            backgroundColor: foodflow.danger,
          ),
        );
      },
    );
    _loadWallet();
  }

  @override
  void dispose() {
    _paymentService.dispose();
    super.dispose();
  }

  Future<void> _loadWallet() async {
    if (!mounted) return;
    setState(() => _isLoading = true);
    try {
      final response = await _api.get(ApiConstants.wallet);
      if (!mounted) return;
      if (response['success'] == true) {
        final data = response['data'] ?? {};
        final wallet = data['wallet'] ?? {};
        if (!mounted) return;
        setState(() {
          _balance = double.tryParse('${wallet['balance'] ?? 0}') ?? 0;
          _minimumDriverBalance =
              double.tryParse('${data['minimum_driver_balance'] ?? 0}') ?? 0;
          _transactions = data['transactions'] ?? [];
        });
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).clearSnackBars();
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text('Wallet unavailable: $e')));
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _showRechargeSheet() async {
    final user = context.read<AuthProvider>().currentUser;
    if (!mounted) return;

    final amount = await Navigator.of(context).push<double>(
      MaterialPageRoute(
        fullscreenDialog: true,
        builder: (_) =>
            _WalletRechargePage(minimumDriverBalance: _minimumDriverBalance),
      ),
    );

    if (amount != null && mounted) {
      WidgetsBinding.instance.addPostFrameCallback((_) async {
        if (mounted) {
          await _startRecharge(amount, user);
        }
      });
    }
  }

  Future<void> _requestWithdrawal() async {
    final controller = TextEditingController(
      text: _balance > 0 ? _balance.toStringAsFixed(getGlobalCurrencyDecimals()) : '',
    );
    final amount = await showDialog<double>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Request withdrawal'),
        content: TextField(
          controller: controller,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          decoration: const InputDecoration(
            labelText: 'Amount',
            border: OutlineInputBorder(),
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () {
              Navigator.pop(context, double.tryParse(controller.text.trim()));
            },
            child: const Text('Submit'),
          ),
        ],
      ),
    );
    controller.dispose();

    if (amount == null || amount <= 0) return;
    if (amount > _balance) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Amount exceeds available balance')),
      );
      return;
    }

    if (!mounted) return;
    setState(() => _isRequestingWithdrawal = true);
    try {
      final response = await _api.post(
        ApiConstants.walletWithdraw,
        data: {
          'amount': amount,
          'description': 'Driver manual withdrawal requested',
        },
      );

      if (response['success'] == true) {
        if (!mounted) return;
        ScaffoldMessenger.of(context).clearSnackBars();
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Withdrawal request submitted')),
        );
        await _loadWallet();
      } else {
        throw Exception(response['message'] ?? 'Withdrawal request failed');
      }
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).clearSnackBars();
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Withdrawal unavailable: $e'),
          backgroundColor: foodflow.danger,
        ),
      );
    } finally {
      if (mounted) setState(() => _isRequestingWithdrawal = false);
    }
  }

  Future<void> _startRecharge(double amount, User? user) async {
    if (!mounted) return;

    try {
      if (!mounted) return;
      setState(() => _isRecharging = true);

      if (!mounted) return;
      await _paymentService.start(amount: amount, user: user);
    } catch (e) {
      if (!mounted) return;
      setState(() => _isRecharging = false);
      if (!mounted) return;
      ScaffoldMessenger.of(context).clearSnackBars();
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(_normalizeStartupErrorMessage(e.toString())),
          backgroundColor: foodflow.danger,
        ),
      );
    }
  }

  String _normalizeStartupErrorMessage(String? message) {
    final trimmed = message?.trim();
    if (trimmed == null || trimmed.isEmpty) {
      return 'Payment cancelled or failed';
    }
    final lower = trimmed.toLowerCase();
    if (lower == 'null' || lower == 'undefined') {
      return 'Payment cancelled or failed';
    }
    return trimmed;
  }

  ({String key, String label, Color color, IconData icon}) _serviceTagFor(
    dynamic tx,
  ) {
    final map = tx is Map ? tx : const {};
    final raw = [
      map['service_type'],
      map['service'],
      map['order_type'],
      map['booking_type'],
      map['reference_type'],
      map['category'],
      map['type'],
      map['description'],
    ].where((e) => e != null).map((e) => e.toString().toLowerCase()).join(' ');

    if (raw.contains('parcel') || raw.contains('courier')) {
      return (
        key: 'parcel',
        label: 'Parcel',
        color: const Color(0xFF6D28D9),
        icon: Icons.local_shipping_rounded,
      );
    }
    if (raw.contains('ride') ||
        raw.contains('cab') ||
        raw.contains('taxi') ||
        raw.contains('rental') ||
        raw.contains('trip')) {
      return (
        key: 'ride',
        label: 'Ride',
        color: const Color(0xFF2563EB),
        icon: Icons.local_taxi_rounded,
      );
    }
    if (raw.contains('delivery') ||
        raw.contains('order') ||
        raw.contains('gig') ||
        raw.contains('food') ||
        raw.contains('grocery') ||
        raw.contains('cod') ||
        raw.contains('earning')) {
      return (
        key: 'delivery',
        label: 'Delivery',
        color: const Color(0xFF059669),
        icon: Icons.delivery_dining_rounded,
      );
    }
    return (
      key: 'wallet',
      label: 'Wallet',
      color: foodflow.muted,
      icon: Icons.account_balance_wallet_rounded,
    );
  }

  Widget _serviceFilterChip(String label, String key) {
    final active = _serviceFilter == key;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: GestureDetector(
        onTap: () => setState(() => _serviceFilter = key),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 6.5),
          decoration: BoxDecoration(
            color: active ? foodflow.orange : foodflow.surfaceColor,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: active ? foodflow.orange : foodflow.line,
            ),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w700,
              color: active ? Colors.white : foodflow.ink,
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final filteredTx = _serviceFilter == 'all'
        ? _transactions
        : _transactions
            .where((t) => _serviceTagFor(t).key == _serviceFilter)
            .toList();

    return AuroraScaffold(
      appBar: GlassAppBar(
        title: Text(
          'Wallet',
          style: TextStyle(
            color: foodflow.ink,
            fontSize: 18,
            fontWeight: FontWeight.w800,
          ),
        ),
      ),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
            onRefresh: _loadWallet,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 100),
              children: [
                AuroraEntrance(
                  child: Container(
                  padding: const EdgeInsets.all(20),
                  decoration: BoxDecoration(
                    gradient: foodflow.brandGradient,
                    borderRadius: BorderRadius.circular(20),
                    boxShadow: [
                      BoxShadow(
                        color: foodflow.orange.withOpacity(0.28),
                        blurRadius: 22,
                        offset: const Offset(0, 12),
                      ),
                    ],
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'Available balance',
                        style: TextStyle(color: Colors.white70),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        formatCurrencyWithDecimals(context, _balance),
                        style: const TextStyle(
                          color: Colors.white,
                          fontSize: 32,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      if (_minimumDriverBalance > 0) ...[
                        const SizedBox(height: 8),
                        Text(
                          'Minimum for COD orders: ${formatCurrencyWithDecimals(context, _minimumDriverBalance)}',
                          style: const TextStyle(
                            color: Colors.white70,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ],
                      const SizedBox(height: 16),
                      Row(
                        children: [
                          Expanded(
                            child: ElevatedButton.icon(
                              onPressed:
                                  _isRecharging ? null : _showRechargeSheet,
                              icon: _isRecharging
                                  ? const SizedBox(
                                      width: 18,
                                      height: 18,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2,
                                        color: Colors.white,
                                      ),
                                    )
                                  : const Icon(Icons.add_card_rounded),
                              label: Text(
                                _isRecharging ? 'Opening...' : 'Recharge',
                              ),
                              style: ElevatedButton.styleFrom(
                                backgroundColor: Colors.white,
                                foregroundColor: foodflow.orange,
                                disabledBackgroundColor:
                                    Colors.white.withOpacity(0.35),
                                disabledForegroundColor:
                                    Colors.white.withOpacity(0.85),
                                elevation: 0,
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(12),
                                ),
                              ),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: ElevatedButton.icon(
                              onPressed:
                                  _balance <= 0 || _isRequestingWithdrawal
                                      ? null
                                      : _requestWithdrawal,
                              icon: _isRequestingWithdrawal
                                  ? const SizedBox(
                                      width: 18,
                                      height: 18,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2,
                                      ),
                                    )
                                  : const Icon(Icons.account_balance_rounded),
                              label: Text(
                                _isRequestingWithdrawal
                                    ? 'Submitting...'
                                    : 'Withdraw',
                              ),
                              style: ElevatedButton.styleFrom(
                                backgroundColor: Colors.white,
                                foregroundColor: foodflow.orange,
                                disabledBackgroundColor:
                                    Colors.white.withOpacity(0.35),
                                disabledForegroundColor:
                                    Colors.white.withOpacity(0.85),
                                elevation: 0,
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(12),
                                ),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
                ),
                const SizedBox(height: 18),
                Text(
                  'Wallet activity',
                  style: TextStyle(
                    fontSize: 16,
                    fontWeight: FontWeight.w800,
                    color: foodflow.ink,
                  ),
                ),
                const SizedBox(height: 10),
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: [
                      _serviceFilterChip('All', 'all'),
                      _serviceFilterChip('Delivery', 'delivery'),
                      _serviceFilterChip('Ride', 'ride'),
                      _serviceFilterChip('Parcel', 'parcel'),
                    ],
                  ),
                ),
                const SizedBox(height: 12),
                if (filteredTx.isEmpty)
                  foodflow.emptyState(
                    icon: Icons.account_balance_wallet_outlined,
                    title: _serviceFilter == 'all'
                        ? 'No wallet activity yet'
                        : 'No ${_serviceFilter} wallet activity',
                    subtitle: 'Payout adjustments and credits will show here.',
                  )
                else
                  ...filteredTx.indexed.map((entry) {
                    final transaction = entry.$2;
                    final amount =
                        double.tryParse('${transaction['amount'] ?? 0}') ?? 0;
                    final type = '${transaction['type'] ?? ''}';
                    final isCredit =
                        type.contains('credit') || type.contains('topup');
                    final tint =
                        isCredit ? foodflow.success : foodflow.danger;
                    final tag = _serviceTagFor(transaction);
                    return AuroraEntrance(
                      delay: Duration(
                          milliseconds: (entry.$1 * 35).clamp(0, 200)),
                      child: GlassCard(
                        solid: true,
                        margin: const EdgeInsets.only(bottom: 10),
                        padding: EdgeInsets.zero,
                        radius: 16,
                        child: ListTile(
                          contentPadding: const EdgeInsets.symmetric(
                            horizontal: 14,
                            vertical: 6,
                          ),
                          leading: Container(
                            width: 38,
                            height: 38,
                            alignment: Alignment.center,
                            decoration: BoxDecoration(
                              color: tint.withOpacity(0.14),
                              borderRadius: BorderRadius.circular(11),
                            ),
                            child: Icon(
                              isCredit
                                  ? Icons.arrow_downward_rounded
                                  : Icons.arrow_upward_rounded,
                              color: tint,
                              size: 18,
                            ),
                          ),
                          title: Text(
                            transaction['description']?.toString() ??
                                type.replaceAll('_', ' '),
                            style: const TextStyle(
                              fontWeight: FontWeight.w700,
                              fontSize: 13.5,
                            ),
                          ),
                          subtitle: Padding(
                            padding: const EdgeInsets.only(top: 4),
                            child: Row(
                              children: [
                                Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 7,
                                    vertical: 2,
                                  ),
                                  decoration: BoxDecoration(
                                    color: tag.color.withOpacity(0.10),
                                    borderRadius: BorderRadius.circular(99),
                                    border: Border.all(
                                      color: tag.color.withOpacity(0.22),
                                    ),
                                  ),
                                  child: Row(
                                    mainAxisSize: MainAxisSize.min,
                                    children: [
                                      Icon(
                                        tag.icon,
                                        size: 11,
                                        color: tag.color,
                                      ),
                                      const SizedBox(width: 3.5),
                                      Text(
                                        tag.label,
                                        style: TextStyle(
                                          fontSize: 10,
                                          fontWeight: FontWeight.w800,
                                          color: tag.color,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                                const SizedBox(width: 6),
                                Flexible(
                                  child: Text(
                                    type.replaceAll('_', ' '),
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: TextStyle(
                                      fontSize: 11.5,
                                      color: foodflow.muted,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                          trailing: Text(
                            '${isCredit ? '+' : '-'} ${formatCurrency(context, amount)}',
                            style: TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: 13.5,
                              color: tint,
                            ),
                          ),
                        ),
                      ),
                    );
                  }),
              ],
            ),
          ),
    );
  }
}

class _WalletRechargePage extends StatelessWidget {
  const _WalletRechargePage({required this.minimumDriverBalance});

  final double minimumDriverBalance;

  @override
  Widget build(BuildContext context) {
    return AuroraScaffold(
      appBar: GlassAppBar(
        leading: const BackButton(),
        title: Text(
          'Recharge wallet',
          style: TextStyle(
            color: foodflow.ink,
            fontSize: 18,
            fontWeight: FontWeight.w800,
          ),
        ),
      ),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 560),
          child: _WalletRechargeSheet(
            minimumDriverBalance: minimumDriverBalance,
          ),
        ),
      ),
    );
  }
}

class _WalletRechargeSheet extends StatefulWidget {
  const _WalletRechargeSheet({Key? key, required this.minimumDriverBalance})
      : super(key: key);

  final double minimumDriverBalance;

  @override
  State<_WalletRechargeSheet> createState() => _WalletRechargeSheetState();
}

class _WalletRechargeSheetState extends State<_WalletRechargeSheet> {
  final _formKey = GlobalKey<FormState>();
  final _amountController = TextEditingController();
  final _presets = [200, 500, 1000, 2000];

  @override
  void initState() {
    super.initState();
    _amountController.text = widget.minimumDriverBalance > 0
        ? widget.minimumDriverBalance.toStringAsFixed(0)
        : '500';
  }

  @override
  void dispose() {
    _amountController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: SingleChildScrollView(
        keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 16),
        child: Form(
          key: _formKey,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Recharge wallet',
                style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: _presets.map((amount) {
                  return ChoiceChip(
                    label: Text(formatCurrencyValue(context, amount)),
                    selected: _amountController.text == '$amount',
                    onSelected: (_) {
                      _amountController.text = '$amount';
                      setState(() {});
                    },
                  );
                }).toList(),
              ),
              const SizedBox(height: 14),
              TextFormField(
                controller: _amountController,
                keyboardType: const TextInputType.numberWithOptions(
                  decimal: true,
                ),
                textInputAction: TextInputAction.done,
                onChanged: (_) => setState(() {}),
                decoration: InputDecoration(
                  labelText: 'Amount',
                  prefixText: currencyInputPrefix(context),
                ),
                validator: (value) {
                  final amount = double.tryParse(value?.trim() ?? '');
                  if (amount == null || amount < 1) {
                    return 'Enter an amount of at least ${formatCurrency(context, 1)}';
                  }
                  if (amount > 100000) {
                    return 'Maximum recharge is ${formatCurrency(context, 100000)}';
                  }
                  return null;
                },
              ),
              const SizedBox(height: 16),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton(
                      onPressed: () => Navigator.of(context).pop(),
                      child: const Text('Cancel'),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: ElevatedButton.icon(
                      icon: const Icon(Icons.add_card_rounded),
                      label: const Text('Proceed'),
                      onPressed: () {
                        FocusScope.of(context).unfocus();
                        if (!_formKey.currentState!.validate()) {
                          return;
                        }
                        final parsedAmount = double.tryParse(
                          _amountController.text.trim(),
                        );
                        if (parsedAmount != null && parsedAmount > 0) {
                          Navigator.of(context).pop(parsedAmount);
                        }
                      },
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

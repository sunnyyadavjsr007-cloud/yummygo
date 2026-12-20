import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../providers/auth_provider.dart';
import '../../providers/cart_provider.dart';
import '../../providers/localization_provider.dart';
import '../../widgets/app_confirm_dialog.dart';
import '../auth/auth_screens.dart';
import '../root_shell_screen.dart';
import 'address_book_screen.dart';
import 'language_selection_screen.dart';
import 'orders_tracking_screens.dart';
import '../../l10n/tr.dart';

class AccountWalletScreen extends StatefulWidget {
  const AccountWalletScreen({super.key});

  @override
  State<AccountWalletScreen> createState() => _AccountWalletScreenState();
}

class _AccountWalletScreenState extends State<AccountWalletScreen> {
  double _balance = 0;
  bool _loadingWallet = false;

  @override
  void initState() {
    super.initState();
    _loadWallet();
  }

  Future<void> _loadWallet() async {
    if (!ApiClient.isAuthenticated) return;
    setState(() => _loadingWallet = true);
    try {
      final res = await ApiClient.get('/wallet');
      final data = res['data'] is Map ? res['data'] as Map : res;
      if (mounted) {
        setState(
          () => _balance =
              double.tryParse(
                '${data['balance'] ?? data['wallet_balance'] ?? 0}',
              ) ??
              0,
        );
      }
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loadingWallet = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final l10n = context.watch<LocalizationProvider>();
    final user = auth.isLoggedIn ? auth.user! : null;
    final accent = resolveAppShellAccent(context);

    return AuthFrame(
      title: user == null
          ? l10n.t('account.title', fallback: 'Your account')
          : l10n.t(
              'account.hi',
              fallback: 'Hi, {name}',
              params: {'name': user.name.split(' ').first},
            ),
      subtitle: user == null
          ? l10n.t(
              'account.guest_sub',
              fallback: 'Sign in to sync addresses, orders, wallet & bookings.',
            )
          : (user.phone ??
                l10n.t(
                  'account.user_sub',
                  fallback: 'Profile, wallet & settings',
                )),
      icon: Icons.person_rounded,
      useAppLogo: false,
      showBack:
          Navigator.of(context).canPop() || RootShellScreen.canGoHome(context),
      onBack: () => RootShellScreen.handleBack(context),
      bottomPad: 108,
      children: [
        if (user != null)
          _walletCard(accent, l10n)
        else
          PressScale(
            child: Container(
              height: 50,
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(16),
                boxShadow: [
                  BoxShadow(
                    color: accent.withValues(alpha: 0.28),
                    blurRadius: 14,
                    offset: const Offset(0, 5),
                  ),
                ],
              ),
              child: FilledButton(
                onPressed: () async {
                  await Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => const LoginScreen()),
                  );
                  _loadWallet();
                },
                style: FilledButton.styleFrom(
                  backgroundColor: accent,
                  elevation: 0,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(16),
                  ),
                ),
                child: Text(
                  l10n.t(
                    'account.signin_cta',
                    fallback: tr('Sign in / Create account'),
                  ),
                  style: const TextStyle(
                    fontSize: 14.5,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
            ),
          ),
        const SizedBox(height: 18),
        _tile(
          Icons.translate_rounded,
          l10n.t('lang.account_title', fallback: 'App language'),
          '${l10n.currentLanguage.nativeName} · ${l10n.t('lang.account_sub', fallback: 'Change display language')}',
          () => Navigator.of(context).push(
            MaterialPageRoute(
              builder: (_) => const LanguageSelectionScreen(isOnboarding: false),
            ),
          ),
          accent: accent,
        ),
        _tile(
          Icons.location_on_outlined,
          l10n.t('account.addresses', fallback: 'Saved addresses'),
          l10n.t(
            'account.addresses_sub',
            fallback: 'Manage delivery & pickup pins',
          ),
          () => Navigator.of(
            context,
          ).push(MaterialPageRoute(builder: (_) => const AddressBookScreen())),
          accent: accent,
        ),
        _tile(
          Icons.receipt_long_outlined,
          l10n.t('account.orders', fallback: 'Orders & shipments'),
          l10n.t(
            'account.orders_sub',
            fallback: 'Track live orders & parcel trips',
          ),
          () => Navigator.of(
            context,
          ).push(MaterialPageRoute(builder: (_) => const OrdersScreen())),
          accent: accent,
        ),
        if (user != null)
          _tile(
            Icons.logout_rounded,
            l10n.t('account.signout', fallback: 'Sign out'),
            l10n.t('account.signout_sub', fallback: 'Log out from this device'),
            () async {
              final ok = await showAppConfirmDialog(
                context: context,
                title: l10n.t('account.signout_title', fallback: 'Sign out?'),
                message: l10n.t(
                  'account.signout_msg',
                  fallback:
                      'You will be signed out of this device and your active cart will be cleared.',
                ),
                icon: Icons.logout_rounded,
                cancelLabel: l10n.t(
                  'account.stay_signed_in',
                  fallback: 'Stay signed in',
                ),
                confirmLabel: l10n.t('account.signout', fallback: 'Sign out'),
                destructive: true,
              );
              if (ok != true) return;
              await auth.logout();
              if (context.mounted) {
                context
                    .read<CartHub>()
                    .clearAll(); // no cart outlives the account
              }
            },
            accent: accent,
            danger: true,
          ),
      ],
    );
  }

  Widget _walletCard(Color accent, LocalizationProvider l10n) => Container(
    padding: const EdgeInsets.all(20),
    decoration: BoxDecoration(
      borderRadius: BorderRadius.circular(22),
      gradient: LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [
          Color.lerp(accent, Colors.white, 0.22)!,
          accent,
          Color.lerp(accent, Colors.black, 0.14)!,
        ],
      ),
      boxShadow: [
        BoxShadow(
          color: accent.withValues(alpha: .30),
          blurRadius: 24,
          offset: const Offset(0, 12),
        ),
      ],
    ),
    child: Row(
      children: [
        Container(
          width: 44,
          height: 44,
          decoration: BoxDecoration(
            color: Colors.white.withValues(alpha: 0.20),
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: Colors.white.withValues(alpha: 0.30)),
          ),
          child: const Icon(
            Icons.account_balance_wallet_rounded,
            color: Colors.white,
            size: 23,
          ),
        ),
        const SizedBox(width: 14),
        Expanded(
          child: Text(
            l10n.t('account.wallet', fallback: tr('Wallet balance')),
            style: const TextStyle(
              color: Colors.white70,
              fontSize: 13,
              fontWeight: FontWeight.w600,
            ),
          ),
        ),
        TweenAnimationBuilder<double>(
          tween: Tween(end: _balance),
          duration: const Duration(milliseconds: 800),
          curve: Curves.easeOutCubic,
          builder: (_, v, _) => Text(
            _loadingWallet ? '…' : AppTheme.formatMoney(v),
            style: const TextStyle(
              color: Colors.white,
              fontSize: 22,
              fontWeight: FontWeight.w900,
              letterSpacing: -0.3,
            ),
          ),
        ),
      ],
    ),
  );

  Widget _tile(
    IconData icon,
    String title,
    String sub,
    VoidCallback onTap, {
    required Color accent,
    bool danger = false,
  }) {
    final c = danger ? const Color(0xFFDC2626) : accent;
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: PressScale(
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(18),
            border: Border.all(color: kAuthLine),
            boxShadow: [
              BoxShadow(
                color: c.withValues(alpha: .06),
                blurRadius: 14,
                offset: const Offset(0, 6),
              ),
            ],
          ),
          child: Row(
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(
                  color: c.withValues(alpha: .10),
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Icon(icon, color: c, size: 22),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 14,
                        color: danger ? c : kAuthInk,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      sub,
                      style: const TextStyle(
                        fontSize: 11.5,
                        color: kAuthSub,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                  ],
                ),
              ),
              const Icon(Icons.chevron_right_rounded, color: Color(0xFF94A3B8)),
            ],
          ),
        ),
      ),
    );
  }
}

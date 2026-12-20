import 'screens/shared/yummygo_splash.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'core/app_theme.dart';
import 'core/sync_manager.dart';
import 'providers/app_shell_provider.dart';
import 'providers/auth_provider.dart';
import 'providers/cart_provider.dart';
import 'providers/localization_provider.dart';
import 'screens/root_shell_screen.dart';
import 'screens/shared/language_selection_screen.dart';
import 'screens/shared/location_onboarding_screen.dart';

/// Debug-only startup timing (printed as `[perf]` lines) so changes can be measured on a real device.
/// Lets non-widget code (the cart) show a dialog on top of whatever screen is open.
final GlobalKey<NavigatorState> appNavigatorKey = GlobalKey<NavigatorState>();

final DateTime appStartedAt = DateTime.now();
bool _firstContentLogged = false;
void logFirstContent(String what) {
  if (_firstContentLogged || !kDebugMode) return;
  _firstContentLogged = true;
  debugPrint(
    '[perf] first content ($what) after ${DateTime.now().difference(appStartedAt).inMilliseconds} ms',
  );
}

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final l10n = LocalizationProvider();
  await l10n.hydrate();
  final auth = AuthProvider();
  await auth.hydrate();
  final shell = AppShellProvider();
  shell.bootstrap();

  SyncManager.instance
      .start(); // background catalogue sync; never blocks the UI

  runApp(
    MultiProvider(
      providers: [
        ChangeNotifierProvider<LocalizationProvider>.value(value: l10n),
        ChangeNotifierProvider<AuthProvider>.value(value: auth),
        ChangeNotifierProvider<AppShellProvider>.value(value: shell),
        ChangeNotifierProvider<CartHub>(create: (_) => CartHub()),
      ],
      child: const HyperDashCustomerV2App(),
    ),
  );
}

class HyperDashCustomerV2App extends StatelessWidget {
  const HyperDashCustomerV2App({super.key});

  @override
  Widget build(BuildContext context) {
    final l10n = context.watch<LocalizationProvider>();
    final shell = context.watch<AppShellProvider>();
    // Every service has its own cart. Screens (and the checkout pages they open) read "the" CartProvider, which
    // here is the cart of the service the customer is currently in.
    final hub = context.read<CartHub>();
    return ChangeNotifierProvider<CartProvider>.value(
      value: hub.forService(shell.activeServiceSlug),
      child: MaterialApp(
        navigatorKey: appNavigatorKey,
        title: shell.appName,
        debugShowCheckedModeBanner: false,
        theme: AppTheme.light(),
        builder: (context, child) => Directionality(
          textDirection: l10n.isRtl ? TextDirection.rtl : TextDirection.ltr,
          // A new key on a language change rebuilds every screen, so labels written with tr() switch at once.
          child: KeyedSubtree(
            key: ValueKey(l10n.languageCode),
            child: child ?? const SizedBox.shrink(),
          ),
        ),
        home: YummyGoSplash(
          next: !l10n.hasChosenLanguage
              ? const LanguageSelectionScreen(isOnboarding: true)
              : (shell.hasConfirmedLocation
                    ? const RootShellScreen()
                    : const LocationOnboardingScreen()),
        ),
      ),
    );
  }
}

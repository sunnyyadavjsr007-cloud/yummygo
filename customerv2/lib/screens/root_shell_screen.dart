import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../providers/app_shell_provider.dart';
import '../providers/cart_provider.dart';
import '../providers/localization_provider.dart';
import '../widgets/floating_glass_bottom_nav.dart';
import 'food/food_screens.dart';
import 'mobility/mobility_screens.dart';
import 'mobility/ride_screens.dart';
import 'quick/qc_screens.dart';
import 'services/market_booking_screens.dart';
import 'services/service_booking_screens.dart';
import 'shared/account_wallet_screen.dart';
import 'shared/orders_tracking_screens.dart';

class RootShellScope extends InheritedWidget {
  const RootShellScope({
    super.key,
    required this.isHomeTab,
    required this.goHome,
    required super.child,
  });

  final bool isHomeTab;
  final VoidCallback goHome;

  static RootShellScope? maybeOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<RootShellScope>();

  @override
  bool updateShouldNotify(RootShellScope oldWidget) =>
      isHomeTab != oldWidget.isHomeTab;
}

/// Root Multi-Service Super-App Shell:
/// Each service vertical owns its own Home screen and tailored floating glass bottom navigation.
class RootShellScreen extends StatefulWidget {
  const RootShellScreen({super.key});

  /// Returns true when the current screen sits on a non-Home bottom tab inside RootShellScreen.
  static bool canGoHome(BuildContext context) {
    final scope = RootShellScope.maybeOf(context);
    return scope != null && !scope.isHomeTab;
  }

  /// Universal back handler: pops pushed routes, or switches back to the Home tab
  /// when invoked from a root bottom-nav tab.
  static void handleBack(BuildContext context) {
    final nav = Navigator.of(context);
    if (nav.canPop()) {
      nav.pop();
      return;
    }
    final scope = RootShellScope.maybeOf(context);
    if (scope != null && !scope.isHomeTab) {
      scope.goHome();
    }
  }

  @override
  State<RootShellScreen> createState() => _RootShellScreenState();
}

class _RootShellScreenState extends State<RootShellScreen> {
  final Map<String, int> _tabByService = {};

  /// Pages of every service visited so far stay alive, so going Quick → Food → Quick returns to the same
  /// screen, scroll position and data instead of rebuilding and reloading it.
  final Map<String, List<Widget>> _servicePages = {};

  @override
  Widget build(BuildContext context) {
    final shell = context.watch<AppShellProvider>();
    if (shell.loading && shell.services.isEmpty) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }

    final slug = shell.activeServiceSlug;
    final currentTab = _tabByService[slug] ?? 0;
    final accent = shell.activeService.headerColor;

    final (tabs, pages) = _buildServicePages(
      slug,
      context.watch<LocalizationProvider>(),
    );
    _servicePages.putIfAbsent(slug, () => pages);
    final safeIdx = currentTab.clamp(0, pages.length - 1);
    final visited = _servicePages.keys.toList();

    return PopScope(
      canPop: safeIdx == 0,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop && safeIdx != 0) {
          setState(() => _tabByService[slug] = 0);
        }
      },
      child: RootShellScope(
        isHomeTab: safeIdx == 0,
        goHome: () => setState(() => _tabByService[slug] = 0),
        child: Scaffold(
          backgroundColor: Colors.white,
          body: Stack(
            children: [
              IndexedStack(
                index: visited.indexOf(slug),
                children: [
                  for (final s in visited)
                    // Each service's screens bind to that service's own cart, even while another service is on top.
                    ChangeNotifierProvider<CartProvider>.value(
                      key: ValueKey('service-$s'),
                      value: context.read<CartHub>().forService(s),
                      child: IndexedStack(
                        index: (_tabByService[s] ?? 0).clamp(
                          0,
                          _servicePages[s]!.length - 1,
                        ),
                        children: _servicePages[s]!,
                      ),
                    ),
                ],
              ),
              Positioned(
                left: 0,
                right: 0,
                bottom: 0,
                child: FloatingGlassBottomNav(
                  tabs: tabs,
                  currentIndex: safeIdx,
                  accent: accent,
                  onTap: (idx) => setState(() => _tabByService[slug] = idx),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  (List<GlassNavTab>, List<Widget>) _buildServicePages(
    String slug,
    LocalizationProvider l10n,
  ) {
    if (slug == 'food' || slug == 'dining') {
      return (
        [
          GlassNavTab(
            icon: Icons.home_rounded,
            label: l10n.t('nav.food', fallback: 'Food'),
          ),
          GlassNavTab(
            icon: Icons.local_offer_outlined,
            label: l10n.t('nav.deals', fallback: 'Deals'),
          ),
          GlassNavTab(
            icon: Icons.receipt_long_outlined,
            label: l10n.t('nav.orders', fallback: 'Orders'),
          ),
          GlassNavTab(
            icon: Icons.person_outline_rounded,
            label: l10n.t('nav.account', fallback: 'Account'),
          ),
        ],
        const [
          FoodHomeScreen(),
          FoodDealsScreen(),
          OrdersScreen(serviceFilter: 'food'),
          AccountWalletScreen(),
        ],
      );
    }

    if (slug == 'parcel' || slug == 'ride' || slug == 'mobility') {
      return (
        [
          GlassNavTab(
            icon: Icons.local_taxi_rounded,
            label: l10n.t('nav.ride', fallback: 'Ride & Parcel'),
          ),
          GlassNavTab(
            icon: Icons.local_shipping_outlined,
            label: l10n.t('nav.send', fallback: 'Send'),
          ),
          GlassNavTab(
            icon: Icons.schedule_rounded,
            label: l10n.t('nav.rentals', fallback: 'Rentals'),
          ),
          GlassNavTab(
            icon: Icons.receipt_long_outlined,
            label: l10n.t('nav.trips', fallback: 'Trips'),
          ),
        ],
        const [
          MobilityHomeScreen(),
          ParcelBookingScreen(),
          RideRentalsScreen(),
          RideTripsScreen(),
        ],
      );
    }

    if (slug == 'services') {
      return (
        [
          GlassNavTab(
            icon: Icons.home_repair_service_rounded,
            label: l10n.t('nav.services', fallback: 'Services'),
          ),
          GlassNavTab(
            icon: Icons.calendar_month_outlined,
            label: l10n.t('nav.book', fallback: 'Book'),
          ),
          GlassNavTab(
            icon: Icons.receipt_long_outlined,
            label: l10n.t('nav.bookings', fallback: 'Bookings'),
          ),
          GlassNavTab(
            icon: Icons.person_outline_rounded,
            label: l10n.t('nav.account', fallback: 'Account'),
          ),
        ],
        const [
          ServicesHomeScreen(),
          ServiceCatalogScreen(),
          ServiceBookingsScreen(),
          AccountWalletScreen(),
        ],
      );
    }

    // Default: Quick Commerce (grocery / pharmacy)
    return (
      [
        GlassNavTab(
          icon: Icons.home_rounded,
          label: l10n.t('nav.home', fallback: 'Home'),
        ),
        GlassNavTab(
          icon: Icons.grid_view_rounded,
          label: l10n.t('nav.categories', fallback: 'Categories'),
        ),
        GlassNavTab(
          icon: Icons.verified_outlined,
          label: l10n.t('nav.brands', fallback: 'Brands'),
        ),
        GlassNavTab(
          icon: Icons.person_outline_rounded,
          label: l10n.t('nav.account', fallback: 'Account'),
        ),
      ],
      [
        QcHomeScreen(key: ValueKey('qc-home-$slug'), serviceSlug: slug),
        QcCategoriesScreen(key: ValueKey('qc-cat-$slug'), serviceSlug: slug),
        QcBrandsScreen(key: ValueKey('qc-brand-$slug'), serviceSlug: slug),
        const AccountWalletScreen(),
      ],
    );
  }
}

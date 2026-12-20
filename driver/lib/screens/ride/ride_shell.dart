import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import '../../theme/foodflow_theme.dart';
import '../driver/driver_wallet_screen.dart';
import 'ride_earnings_tab.dart';
import 'ride_jobs_tab.dart';
import 'ride_orders_tab.dart';

/// Complete 4-tab Ride & Parcel shell matching DriverDashboard's layout:
/// - Rides (live requests + active ride/parcel job)
/// - Orders (service-aware Ride & Parcel trips/orders)
/// - Earnings (Ride & Parcel earnings & commission)
/// - Wallet (shared Wallet & Payouts across Delivery, Ride, and Parcel)
class RideShell extends StatefulWidget {
  const RideShell({super.key, this.tabs});

  /// Replaces the tabs (tests only).
  final List<Widget>? tabs;

  @override
  State<RideShell> createState() => _RideShellState();
}

class _RideShellState extends State<RideShell> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final tabs = widget.tabs ??
        [
          RideJobsTab(onSwitchTab: (i) => setState(() => _index = i)),
          const RideOrdersTab(),
          const RideEarningsTab(),
          const DriverWalletScreen(),
        ];
    final safeIndex = _index.clamp(0, tabs.length - 1);

    return Scaffold(
      backgroundColor: foodflow.canvas,
      body: IndexedStack(index: safeIndex, children: tabs),
      bottomNavigationBar: SafeArea(
        top: false,
        child: Container(
          margin: const EdgeInsets.fromLTRB(14, 0, 14, 10),
          decoration: BoxDecoration(
            color: foodflow.surfaceColor,
            borderRadius: BorderRadius.circular(24),
            border: Border.all(color: foodflow.line),
            boxShadow: [
              BoxShadow(
                color: const Color(0xFF0F172A).withOpacity(0.06),
                blurRadius: 18,
                offset: const Offset(0, 8),
              ),
            ],
          ),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(24),
            child: BottomNavigationBar(
              currentIndex: safeIndex,
              onTap: (i) => setState(() => _index = i),
              backgroundColor: Colors.transparent,
              elevation: 0,
              type: BottomNavigationBarType.fixed,
              selectedItemColor: foodflow.orange,
              unselectedItemColor: foodflow.muted,
              selectedLabelStyle: GoogleFonts.poppins(
                fontSize: 11,
                fontWeight: FontWeight.w800,
              ),
              unselectedLabelStyle: GoogleFonts.poppins(
                fontSize: 11,
                fontWeight: FontWeight.w600,
              ),
              items: const [
                BottomNavigationBarItem(
                  icon: Icon(Icons.local_taxi_outlined),
                  activeIcon: Icon(Icons.local_taxi_rounded),
                  label: 'Rides',
                ),
                BottomNavigationBarItem(
                  icon: Icon(Icons.receipt_long_outlined),
                  activeIcon: Icon(Icons.receipt_long_rounded),
                  label: 'Orders',
                ),
                BottomNavigationBarItem(
                  icon: Icon(Icons.bar_chart_outlined),
                  activeIcon: Icon(Icons.bar_chart_rounded),
                  label: 'Earnings',
                ),
                BottomNavigationBarItem(
                  icon: Icon(Icons.account_balance_wallet_outlined),
                  activeIcon: Icon(Icons.account_balance_wallet_rounded),
                  label: 'Wallet',
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

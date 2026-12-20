part of '../ride_screens.dart';

/// "Trips" tab: ride + rental history (live) and parcel orders.
class RideTripsScreen extends StatelessWidget {
  const RideTripsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 2,
      child: Scaffold(
        backgroundColor: AppTheme.surface,
        appBar: AppBar(
          title: Text(tr('Trips')),
          bottom: TabBar(
            tabs: [
              Tab(text: tr('Rides & Rentals')),
              Tab(text: tr('Parcels')),
            ],
          ),
        ),
        body: const TabBarView(
          children: [
            _RideHistory(),
            OrdersScreen(serviceFilter: 'parcel'),
          ],
        ),
      ),
    );
  }
}

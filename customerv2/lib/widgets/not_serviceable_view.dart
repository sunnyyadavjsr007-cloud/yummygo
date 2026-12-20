import 'package:flutter/material.dart';
import '../core/app_theme.dart';
import '../l10n/tr.dart';
import '../screens/shared/address_book_screen.dart';

/// Shown on a service home when no delivery area / store covers the chosen location.
class NotServiceableView extends StatelessWidget {
  const NotServiceableView({super.key, this.noStore = false});

  /// True when the area is covered but no store serves it yet.
  final bool noStore;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(32, 56, 32, 56),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 96,
            height: 96,
            decoration: BoxDecoration(
              color: AppTheme.muted.withValues(alpha: 0.12),
              shape: BoxShape.circle,
            ),
            child: Icon(noStore ? Icons.storefront_outlined : Icons.location_off_rounded, size: 48, color: AppTheme.muted),
          ),
          const SizedBox(height: 20),
          Text(
            noStore ? tr('No store found in this area') : tr('We don\'t deliver here yet'),
            textAlign: TextAlign.center,
            style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: 8),
          Text(
            noStore
                ? tr('There are no stores available in this area yet. Please change your location.')
                : tr('No stores are serving this location right now. Please choose a different delivery address.'),
            textAlign: TextAlign.center,
            style: TextStyle(color: AppTheme.muted, fontSize: 14, height: 1.4),
          ),
          const SizedBox(height: 24),
          FilledButton.icon(
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(builder: (_) => const AddressBookScreen()),
            ),
            icon: const Icon(Icons.edit_location_alt_rounded),
            label: Text(tr('Change location')),
            style: FilledButton.styleFrom(
              minimumSize: const Size(200, 48),
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
            ),
          ),
        ],
      ),
    );
  }
}

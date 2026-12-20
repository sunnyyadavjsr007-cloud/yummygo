import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../models/order_models.dart';
import '../../providers/app_shell_provider.dart';
import '../auth/auth_screens.dart';
import 'location_onboarding_screen.dart';
import '../../l10n/tr.dart';

/// Chunky white Saved Addresses screen opened whenever the user taps Location in the header.
class AddressBookScreen extends StatefulWidget {
  const AddressBookScreen({super.key});

  @override
  State<AddressBookScreen> createState() => _AddressBookScreenState();
}

class _AddressBookScreenState extends State<AddressBookScreen> {
  List<AddressModel> _addresses = [];
  bool _loading = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (!ApiClient.isAuthenticated) {
      setState(() => _loading = false);
      return;
    }
    setState(() => _loading = true);
    try {
      final res = await ApiClient.get('/addresses');
      final list = (res['data'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => AddressModel.fromJson(Map<String, dynamic>.from(e)))
          .toList();
      if (mounted) setState(() => _addresses = list);
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openMapPicker() async {
    final picked = await Navigator.of(context).push<AddressModel>(
      MaterialPageRoute(
        builder: (_) => const LocationOnboardingScreen(canPop: true),
      ),
    );
    if (picked != null && mounted) {
      Navigator.of(context).pop(picked);
    }
  }

  Future<void> _addAddressDialog() async {
    final shell = context.read<AppShellProvider>();
    final labelCtrl = TextEditingController(text: 'Home');
    final addrCtrl = TextEditingController(
      text: shell.selectedAddress?.addressLine ?? '',
    );
    final cityCtrl = TextEditingController(
      text: shell.selectedAddress?.city ?? '',
    );

    final saved = await showModalBottomSheet<AddressModel>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
      ),
      builder: (ctx) => Padding(
        padding: EdgeInsets.fromLTRB(
          18,
          12,
          18,
          MediaQuery.viewInsetsOf(ctx).bottom + 20,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Center(
              child: Container(
                width: 40,
                height: 4,
                margin: const EdgeInsets.only(bottom: 14),
                decoration: BoxDecoration(
                  color: const Color(0xFFCBD5E1),
                  borderRadius: BorderRadius.circular(99),
                ),
              ),
            ),
            Text(
              tr('Save New Address'),
              style: TextStyle(fontSize: 18, fontWeight: FontWeight.w900),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: labelCtrl,
              decoration: InputDecoration(
                labelText: tr('Label (Home / Work / Other)'),
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(14),
                ),
              ),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: addrCtrl,
              maxLines: 2,
              decoration: InputDecoration(
                labelText: tr('House / Flat / Full Address'),
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(14),
                ),
              ),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: cityCtrl,
              decoration: InputDecoration(
                labelText: tr('City'),
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(14),
                ),
              ),
            ),
            const SizedBox(height: 16),
            SizedBox(
              height: 50,
              child: FilledButton(
                onPressed: () async {
                  final label = labelCtrl.text.trim().isEmpty
                      ? 'Home'
                      : labelCtrl.text.trim();
                  final addr = addrCtrl.text.trim();
                  final city = cityCtrl.text.trim();
                  if (addr.isEmpty) return;

                  if (ApiClient.isAuthenticated) {
                    try {
                      await ApiClient.post(
                        '/addresses',
                        body: {
                          'label': label,
                          'address': addr,
                          'city': city,
                          if (shell.selectedAddress?.latitude != null)
                            'latitude': shell.selectedAddress!.latitude,
                          if (shell.selectedAddress?.longitude != null)
                            'longitude': shell.selectedAddress!.longitude,
                        },
                      );
                    } catch (_) {}
                  }

                  final model = AddressModel(
                    id: DateTime.now().millisecondsSinceEpoch,
                    label: label,
                    addressLine: addr,
                    city: city.isEmpty ? null : city,
                    latitude: shell.selectedAddress?.latitude,
                    longitude: shell.selectedAddress?.longitude,
                    isDefault: true,
                  );
                  await shell.confirmLocation(model);
                  if (ctx.mounted) Navigator.of(ctx).pop(model);
                },
                style: FilledButton.styleFrom(
                  backgroundColor: const Color(0xFF111827),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(16),
                  ),
                ),
                child: Text(
                  tr('Save Address'),
                  style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15),
                ),
              ),
            ),
          ],
        ),
      ),
    );
    if (saved != null) {
      await _load();
      if (mounted) Navigator.of(context).pop(saved);
    }
  }

  @override
  Widget build(BuildContext context) {
    final shell = context.watch<AppShellProvider>();
    final active = shell.selectedAddress;

    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        title: Text(
          tr('Saved Addresses'),
          style: TextStyle(fontWeight: FontWeight.w800, fontSize: 18),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
        children: [
          // 1. Chunky Pick on Map / Use Current Location Card
          GestureDetector(
            onTap: _openMapPicker,
            child: Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: const Color(0xFFECFDF5),
                borderRadius: BorderRadius.circular(18),
                border: Border.all(
                  color: AppTheme.qcGreen.withValues(alpha: 0.4),
                  width: 1.8,
                ),
              ),
              child: Row(
                children: [
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      color: AppTheme.qcGreen,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: const Icon(
                      Icons.my_location_rounded,
                      color: Colors.white,
                      size: 20,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          tr('Pick on Map / Use GPS'),
                          style: TextStyle(
                            fontSize: 14.5,
                            fontWeight: FontWeight.w800,
                            color: AppTheme.qcGreen,
                          ),
                        ),
                        Text(
                          tr('Search area or drop pin on the map'),
                          style: TextStyle(
                            fontSize: 11.5,
                            color: AppTheme.muted,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const Icon(
                    Icons.chevron_right_rounded,
                    color: AppTheme.qcGreen,
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 10),

          // 2. Chunky "+ Save New Address" Button
          GestureDetector(
            onTap: _addAddressDialog,
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(18),
                border: Border.all(color: const Color(0xFFE5E7EB), width: 1.8),
              ),
              child: Row(
                children: [
                  Icon(Icons.add_circle_rounded, color: AppTheme.ink, size: 22),
                  SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      tr('Add & Save New Address'),
                      style: TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w800,
                        color: AppTheme.ink,
                      ),
                    ),
                  ),
                  Icon(Icons.chevron_right_rounded, color: AppTheme.muted),
                ],
              ),
            ),
          ),
          const SizedBox(height: 18),

          // 3. Currently Selected Address
          if (active != null) ...[
            Text(
              tr('Current Delivery Location'),
              style: TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w800,
                color: AppTheme.muted,
              ),
            ),
            const SizedBox(height: 8),
            Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(18),
                border: Border.all(color: AppTheme.qcGreen, width: 1.8),
              ),
              child: Row(
                children: [
                  const Icon(
                    Icons.location_on_rounded,
                    color: AppTheme.qcGreen,
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          active.label,
                          style: const TextStyle(
                            fontWeight: FontWeight.w800,
                            fontSize: 14.5,
                          ),
                        ),
                        Text(
                          active.addressLine,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 12,
                            color: AppTheme.muted,
                          ),
                        ),
                      ],
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 9,
                      vertical: 4,
                    ),
                    decoration: BoxDecoration(
                      color: AppTheme.qcGreen.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(99),
                    ),
                    child: Text(
                      tr('Active'),
                      style: TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w800,
                        color: AppTheme.qcGreen,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 18),
          ],

          // 4. Server Saved Addresses (or Sign In prompt)
          Text(
            tr('Your Saved Addresses'),
            style: TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w800,
              color: AppTheme.muted,
            ),
          ),
          const SizedBox(height: 8),
          if (!ApiClient.isAuthenticated)
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: const Color(0xFFF8FAFC),
                borderRadius: BorderRadius.circular(18),
                border: Border.all(color: const Color(0xFFE5E7EB), width: 1.6),
              ),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      tr('Sign in to sync your saved addresses across devices.'),
                      style: TextStyle(
                        fontSize: 12.5,
                        color: AppTheme.muted,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  FilledButton(
                    onPressed: () async {
                      await Navigator.of(context).push(
                        MaterialPageRoute(builder: (_) => const LoginScreen()),
                      );
                      _load();
                    },
                    style: FilledButton.styleFrom(
                      backgroundColor: const Color(0xFF111827),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    child: Text(tr('Sign In')),
                  ),
                ],
              ),
            )
          else if (_loading)
            const Padding(
              padding: EdgeInsets.all(20),
              child: Center(child: CircularProgressIndicator()),
            )
          else if (_addresses.isEmpty)
            Padding(
              padding: EdgeInsets.symmetric(vertical: 16),
              child: Text(
                tr('No saved addresses in your account yet.'),
                style: TextStyle(color: AppTheme.muted, fontSize: 13),
              ),
            )
          else
            for (final a in _addresses)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: ListTile(
                  tileColor: Colors.white,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(16),
                    side: const BorderSide(
                      color: Color(0xFFE5E7EB),
                      width: 1.6,
                    ),
                  ),
                  leading: const Icon(
                    Icons.location_on_rounded,
                    color: AppTheme.qcGreen,
                  ),
                  title: Text(
                    a.label,
                    style: const TextStyle(fontWeight: FontWeight.w800),
                  ),
                  subtitle: Text(a.addressLine),
                  trailing: a.isDefault
                      ? Chip(label: Text(tr('Default')))
                      : null,
                  onTap: () async {
                    await shell.confirmLocation(a);
                    if (context.mounted) Navigator.of(context).pop(a);
                  },
                ),
              ),
        ],
      ),
    );
  }
}

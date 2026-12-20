import 'dart:io';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:image_picker/image_picker.dart';

import '../config/api_constants.dart';
import '../models/order.dart';
import '../services/api_service.dart';
import '../theme/foodflow_theme.dart';
import '../utils/currency_utils.dart';
import 'aurora/aurora.dart';

/// Opens the live Parcel Weight Validation bottom sheet backed by
/// `POST /driver/orders/{orderId}/parcel/verify-weight`.
/// Returns the refreshed [Order] when weight verification succeeds, or null if dismissed.
Future<Order?> showParcelWeightVerificationSheet(
  BuildContext context, {
  required Order order,
}) {
  return showModalBottomSheet<Order>(
    context: context,
    isScrollControlled: true,
    backgroundColor: foodflow.surfaceColor,
    shape: const RoundedRectangleBorder(
      borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
    ),
    builder: (_) => _ParcelWeightSheet(order: order),
  );
}

/// Reusable inline card shown on Parcel Order Details and Ride & Parcel Orders
/// displaying declared weight, vehicle max limit, verification status, and Verify CTA.
class ParcelWeightCard extends StatelessWidget {
  const ParcelWeightCard({
    super.key,
    required this.order,
    required this.onVerified,
  });

  final Order order;
  final ValueChanged<Order> onVerified;

  @override
  Widget build(BuildContext context) {
    if (!order.isParcel) return const SizedBox.shrink();

    final declared = order.parcelDeclaredWeightKg;
    final actual = order.parcelActualWeightKg;
    final maxKg = order.parcelMaxWeightKg;
    final status = order.parcelWeightVerificationStatus;
    final adjustment = order.parcelWeightAdjustmentAmount;

    final (statusLabel, statusColor, statusIcon) = switch (status) {
      'matched' => ('Weight Verified', foodflow.success, Icons.verified_rounded),
      'adjusted' => (
          'Weight Adjusted',
          const Color(0xFFD97706),
          Icons.tune_rounded,
        ),
      'overweight' => (
          'Overweight',
          foodflow.danger,
          Icons.warning_amber_rounded,
        ),
      _ => ('Verification Required', foodflow.orange, Icons.scale_rounded),
    };

    final canVerify =
        order.status == 'ready_for_pickup' || order.status == 'reached_pickup';

    return GlassCard(
      solid: true,
      radius: 20,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 36,
                height: 36,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: statusColor.withOpacity(0.11),
                  borderRadius: BorderRadius.circular(11),
                  border: Border.all(color: statusColor.withOpacity(0.22)),
                ),
                child: Icon(statusIcon, size: 18, color: statusColor),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Parcel Weight Validation',
                      style: GoogleFonts.poppins(
                        fontSize: 14,
                        fontWeight: FontWeight.w800,
                        color: foodflow.ink,
                      ),
                    ),
                    if (order.parcelVehicleTypeName != null)
                      Text(
                        '${order.parcelVehicleTypeName}${maxKg != null && maxKg > 0 ? ' · Max ${maxKg.toStringAsFixed(1)} kg' : ''}',
                        style: GoogleFonts.poppins(
                          fontSize: 11.5,
                          color: foodflow.muted,
                          fontWeight: FontWeight.w500,
                        ),
                      ),
                  ],
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                decoration: BoxDecoration(
                  color: statusColor.withOpacity(0.11),
                  borderRadius: BorderRadius.circular(99),
                ),
                child: Text(
                  statusLabel,
                  style: GoogleFonts.poppins(
                    fontSize: 10.5,
                    fontWeight: FontWeight.w800,
                    color: statusColor,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: foodflow.softSurface(radius: 14),
            child: Row(
              children: [
                Expanded(
                  child: _metric(
                    'Declared',
                    declared != null ? '${declared.toStringAsFixed(1)} kg' : '—',
                  ),
                ),
                Container(width: 1, height: 28, color: foodflow.line),
                Expanded(
                  child: _metric(
                    'Actual',
                    actual != null ? '${actual.toStringAsFixed(1)} kg' : 'Pending',
                    color: actual != null ? statusColor : foodflow.muted,
                  ),
                ),
                if (maxKg != null && maxKg > 0) ...[
                  Container(width: 1, height: 28, color: foodflow.line),
                  Expanded(
                    child: _metric('Vehicle Max', '${maxKg.toStringAsFixed(1)} kg'),
                  ),
                ],
              ],
            ),
          ),
          if (adjustment > 0) ...[
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 8),
              decoration: BoxDecoration(
                color: const Color(0xFFD97706).withOpacity(0.10),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Row(
                children: [
                  const Icon(
                    Icons.info_outline_rounded,
                    size: 16,
                    color: Color(0xFFD97706),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Extra weight adjustment: ${formatCurrency(context, adjustment)}'
                      '${order.paymentStatus == 'pending_adjustment' ? ' (awaiting customer payment)' : ''}',
                      style: GoogleFonts.poppins(
                        fontSize: 11.5,
                        fontWeight: FontWeight.w600,
                        color: foodflow.ink,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],
          if (canVerify) ...[
            const SizedBox(height: 12),
            GlassButton(
              compact: true,
              icon: Icons.scale_rounded,
              label: order.isParcelWeightVerified
                  ? 'Re-verify parcel weight'
                  : 'Verify parcel weight before pickup',
              onPressed: () async {
                final updated = await showParcelWeightVerificationSheet(
                  context,
                  order: order,
                );
                if (updated != null) onVerified(updated);
              },
            ),
          ],
        ],
      ),
    );
  }

  Widget _metric(String label, String value, {Color? color}) {
    return Column(
      children: [
        Text(
          label,
          style: GoogleFonts.poppins(
            fontSize: 10.5,
            color: foodflow.muted,
            fontWeight: FontWeight.w600,
          ),
        ),
        const SizedBox(height: 2),
        Text(
          value,
          style: GoogleFonts.poppins(
            fontSize: 13.5,
            fontWeight: FontWeight.w800,
            color: color ?? foodflow.ink,
          ),
        ),
      ],
    );
  }
}

class _ParcelWeightSheet extends StatefulWidget {
  const _ParcelWeightSheet({required this.order});

  final Order order;

  @override
  State<_ParcelWeightSheet> createState() => _ParcelWeightSheetState();
}

class _ParcelWeightSheetState extends State<_ParcelWeightSheet> {
  final ApiService _api = ApiService();
  final ImagePicker _picker = ImagePicker();
  late final TextEditingController _weightCtrl = TextEditingController(
    text: (widget.order.parcelActualWeightKg ??
            widget.order.parcelDeclaredWeightKg ??
            '')
        .toString(),
  );

  File? _proofPhoto;
  bool _submitting = false;
  String? _error;

  @override
  void dispose() {
    _weightCtrl.dispose();
    super.dispose();
  }

  double? get _parsedWeight => double.tryParse(_weightCtrl.text.trim());

  Future<void> _pickPhoto(ImageSource source) async {
    try {
      final picked = await _picker.pickImage(
        source: source,
        imageQuality: 80,
        maxWidth: 1600,
      );
      if (picked != null && mounted) {
        setState(() => _proofPhoto = File(picked.path));
      }
    } catch (_) {}
  }

  Future<void> _submit() async {
    final w = _parsedWeight;
    if (w == null || w < 0.1 || w > 500) {
      setState(() => _error = 'Enter a valid weight between 0.1 and 500 kg.');
      return;
    }

    setState(() {
      _submitting = true;
      _error = null;
    });

    try {
      final endpoint = ApiConstants.driverVerifyParcelWeight(widget.order.id);
      final dynamic res;
      if (_proofPhoto != null) {
        res = await _api.postMultipart(
          endpoint,
          fields: {'actual_weight_kg': w.toStringAsFixed(2)},
          files: {'proof_image': _proofPhoto!.path},
        );
      } else {
        res = await _api.post(
          endpoint,
          data: {'actual_weight_kg': w},
        );
      }

      if (!mounted) return;
      if (res is Map && res['success'] == true) {
        final data = res['data'];
        final rawOrder = data is Map ? data['order'] : null;
        final updated = rawOrder is Map
            ? Order.fromJson(Map<String, dynamic>.from(rawOrder))
            : widget.order;
        Navigator.of(context).pop(updated);
      } else {
        setState(() {
          _error = (res is Map ? res['message'] : null)?.toString() ??
              'Could not verify parcel weight.';
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = e.toString().replaceFirst('Exception: ', '');
        });
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final declared = widget.order.parcelDeclaredWeightKg ?? 0;
    final maxKg = widget.order.parcelMaxWeightKg ?? 0;
    final entered = _parsedWeight;
    final isOverMax = maxKg > 0 && entered != null && entered > maxKg;
    final isOverDeclared =
        !isOverMax && declared > 0 && entered != null && entered > declared;

    return Padding(
      padding: EdgeInsets.fromLTRB(
        20,
        16,
        20,
        20 + MediaQuery.of(context).viewInsets.bottom,
      ),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Center(
              child: Container(
                width: 42,
                height: 4,
                decoration: BoxDecoration(
                  color: foodflow.line,
                  borderRadius: BorderRadius.circular(99),
                ),
              ),
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                Container(
                  width: 42,
                  height: 42,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: const Color(0xFF6D28D9).withOpacity(0.11),
                    borderRadius: BorderRadius.circular(13),
                  ),
                  child: const Icon(
                    Icons.scale_rounded,
                    color: Color(0xFF6D28D9),
                    size: 22,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Verify Parcel Weight',
                        style: GoogleFonts.poppins(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: foodflow.ink,
                        ),
                      ),
                      Text(
                        'Order #${widget.order.orderNumber} · Declared ${declared.toStringAsFixed(1)} kg'
                        '${maxKg > 0 ? ' · Max ${maxKg.toStringAsFixed(1)} kg' : ''}',
                        style: GoogleFonts.poppins(
                          fontSize: 12,
                          color: foodflow.muted,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            TextField(
              controller: _weightCtrl,
              autofocus: true,
              keyboardType:
                  const TextInputType.numberWithOptions(decimal: true),
              onChanged: (_) => setState(() => _error = null),
              decoration: const InputDecoration(
                labelText: 'Actual parcel weight (kg)',
                hintText: 'e.g. 2.5',
                prefixIcon: Icon(Icons.scale_outlined),
                suffixText: 'kg',
              ),
            ),
            if (isOverMax) ...[
              const SizedBox(height: 10),
              _banner(
                foodflow.danger,
                Icons.warning_amber_rounded,
                'Exceeds vehicle max limit (${maxKg.toStringAsFixed(1)} kg). Submitting will mark parcel as overweight.',
              ),
            ] else if (isOverDeclared) ...[
              const SizedBox(height: 10),
              _banner(
                const Color(0xFFD97706),
                Icons.info_outline_rounded,
                'Heavier than declared (${declared.toStringAsFixed(1)} kg). Extra weight charge will be calculated automatically.',
              ),
            ],
            const SizedBox(height: 14),
            Text(
              'Scale / parcel photo (optional)',
              style: GoogleFonts.poppins(
                fontSize: 12.5,
                fontWeight: FontWeight.w700,
                color: foodflow.ink,
              ),
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: _submitting
                        ? null
                        : () => _pickPhoto(ImageSource.camera),
                    icon: const Icon(Icons.camera_alt_outlined, size: 18),
                    label: const Text('Camera'),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: _submitting
                        ? null
                        : () => _pickPhoto(ImageSource.gallery),
                    icon: const Icon(Icons.photo_library_outlined, size: 18),
                    label: const Text('Gallery'),
                  ),
                ),
              ],
            ),
            if (_proofPhoto != null) ...[
              const SizedBox(height: 10),
              ClipRRect(
                borderRadius: BorderRadius.circular(14),
                child: Stack(
                  children: [
                    Image.file(
                      _proofPhoto!,
                      height: 120,
                      width: double.infinity,
                      fit: BoxFit.cover,
                    ),
                    Positioned(
                      top: 6,
                      right: 6,
                      child: GestureDetector(
                        onTap: () => setState(() => _proofPhoto = null),
                        child: Container(
                          padding: const EdgeInsets.all(4),
                          decoration: const BoxDecoration(
                            color: Colors.black54,
                            shape: BoxShape.circle,
                          ),
                          child: const Icon(
                            Icons.close,
                            size: 16,
                            color: Colors.white,
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
            if (_error != null) ...[
              const SizedBox(height: 12),
              _banner(foodflow.danger, Icons.error_outline_rounded, _error!),
            ],
            const SizedBox(height: 16),
            GlassButton(
              label: _submitting ? 'Verifying…' : 'Confirm Parcel Weight',
              loading: _submitting,
              onPressed: _submitting ? null : _submit,
            ),
          ],
        ),
      ),
    );
  }

  Widget _banner(Color color, IconData icon, String text) {
    return Container(
      padding: const EdgeInsets.all(11),
      decoration: BoxDecoration(
        color: color.withOpacity(0.10),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: color.withOpacity(0.24)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 17, color: color),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              text,
              style: GoogleFonts.poppins(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: foodflow.ink,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

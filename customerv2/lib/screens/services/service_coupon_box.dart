import 'package:flutter/material.dart';
import '../../core/app_theme.dart';
import '../../l10n/tr.dart';

/// A box to type a discount code. The server decides whether it is valid and how much it takes off, so this only sends
/// the code and shows the answer: the saving once applied, or the reason it was refused ("expired", "already used"…).
class CouponBox extends StatefulWidget {
  const CouponBox({
    super.key,
    required this.accent,
    required this.appliedCode,
    required this.onApply,
    required this.onRemove,
    this.saving,
  });

  final Color accent;

  /// The code currently applied to the price (empty when none).
  final String appliedCode;

  /// The amount the code takes off, from the server's quote.
  final num? saving;

  /// Checks and applies a code. Returns the reason it was refused, or null when it was accepted.
  final Future<String?> Function(String code) onApply;
  final VoidCallback onRemove;

  @override
  State<CouponBox> createState() => _CouponBoxState();
}

class _CouponBoxState extends State<CouponBox> {
  final _ctrl = TextEditingController();
  bool _busy = false;
  String? _error;

  Future<void> _apply() async {
    final code = _ctrl.text.trim();
    if (code.isEmpty || _busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    final why = await widget.onApply(code.toUpperCase());
    if (!mounted) return;
    setState(() {
      _busy = false;
      _error = why;
      if (why == null) _ctrl.clear();
    });
  }

  @override
  Widget build(BuildContext context) {
    final applied = widget.appliedCode.isNotEmpty;

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(
          color: applied ? const Color(0xFF16A34A) : AppTheme.border,
        ),
      ),
      child: applied
          ? Row(
              children: [
                const Icon(
                  Icons.local_offer_rounded,
                  color: Color(0xFF16A34A),
                  size: 20,
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        tr('{0} applied', [widget.appliedCode]),
                        style: const TextStyle(
                          fontWeight: FontWeight.w800,
                          color: AppTheme.ink,
                        ),
                      ),
                      if (widget.saving != null && widget.saving! > 0)
                        Text(
                          tr('You save {0}', [AppTheme.formatMoney(widget.saving!)]),
                          style: const TextStyle(
                            color: Color(0xFF16A34A),
                            fontWeight: FontWeight.w700,
                            fontSize: 12.5,
                          ),
                        ),
                    ],
                  ),
                ),
                TextButton(
                  onPressed: widget.onRemove,
                  child: Text(tr('Remove')),
                ),
              ],
            )
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _ctrl,
                        textCapitalization: TextCapitalization.characters,
                        onSubmitted: (_) => _apply(),
                        decoration: InputDecoration(
                          hintText: tr('Have a discount code?'),
                          isDense: true,
                          prefixIcon: Icon(
                            Icons.local_offer_outlined,
                            color: widget.accent,
                            size: 20,
                          ),
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                            borderSide: const BorderSide(
                              color: AppTheme.border,
                            ),
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    FilledButton(
                      style: FilledButton.styleFrom(
                        backgroundColor: widget.accent,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                      onPressed: _busy ? null : _apply,
                      child: _busy
                          ? const SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: Colors.white,
                              ),
                            )
                          : Text(tr('Apply')),
                    ),
                  ],
                ),
                if (_error != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 6, left: 4),
                    child: Text(
                      _error!,
                      style: const TextStyle(
                        color: Color(0xFFDC2626),
                        fontSize: 12.5,
                      ),
                    ),
                  ),
              ],
            ),
    );
  }
}

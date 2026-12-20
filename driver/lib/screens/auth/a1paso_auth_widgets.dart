import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../theme/aurora_theme.dart';
import '../../theme/foodflow_theme.dart';
import '../../widgets/aurora/aurora.dart';

/// Auth color tokens aligned 1:1 with Customer v2 Login Screen palette.
class A1PasoAuthColors {
  static Color get green => foodflow.orange;
  static Color get darkGreen => foodflow.orangeDark;

  static Color get text => foodflow.ink;
  static Color get subtext => foodflow.muted;
  static Color get border => foodflow.line;
  static Color get wash => foodflow.canvas;
  static Color get surface => foodflow.surfaceColor;
  static Color get field => foodflow.elevatedSurface;
}

/// Exact 1:1 mirror of Customer v2 `AuthFrame`:
/// pure crisp canvas, ambient radial accent glow orbs, frosted back button,
/// top-right partner status pill, floating brand emblem, and staggered fade-slide motions.
class DriverAuthFrame extends StatelessWidget {
  const DriverAuthFrame({
    super.key,
    required this.title,
    required this.subtitle,
    required this.children,
    this.showBack = true,
    this.onBack,
    this.bottomPad = 28,
    this.icon = Icons.two_wheeler_rounded,
    this.badgeLabel = 'Driver Partner',
    this.logoUrl,
    this.useAppLogo = true,
  });

  final String title;
  final String subtitle;
  final List<Widget> children;
  final bool showBack;
  final VoidCallback? onBack;
  final double bottomPad;
  final IconData icon;
  final String badgeLabel;
  final String? logoUrl;
  final bool useAppLogo;

  @override
  Widget build(BuildContext context) {
    final accent = foodflow.orange;

    return Scaffold(
      backgroundColor: foodflow.canvas,
      body: Stack(
        children: [
          ...AuroraTheme.auroraBlobs(),
          SafeArea(
            child: ListView(
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              padding: EdgeInsets.fromLTRB(22, 8, 22, bottomPad),
              children: [
                SizedBox(
                  height: 44,
                  child: Row(
                    children: [
                      if (showBack) FrostedBackButton(onTap: onBack),
                      const Spacer(),
                      BrandStatusPill(
                        label: badgeLabel,
                        icon: Icons.bolt_rounded,
                        color: accent,
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                Center(
                  child: FloatBob(
                    child: Image.asset(
                      'assets/images/yummygo_logo.png',
                      height: 64,
                      fit: BoxFit.contain,
                      semanticLabel: 'YummyGo',
                    ),
                  ),
                ),
                const SizedBox(height: 22),
                AuroraEntrance(
                  delay: const Duration(milliseconds: 80),
                  child: Text(
                    title,
                    style: TextStyle(
                      fontSize: 22,
                      height: 1.18,
                      letterSpacing: -0.4,
                      fontWeight: FontWeight.w800,
                      color: foodflow.ink,
                    ),
                  ),
                ),
                const SizedBox(height: 6),
                AuroraEntrance(
                  delay: const Duration(milliseconds: 160),
                  child: Text(
                    subtitle,
                    style: TextStyle(
                      fontSize: 13,
                      height: 1.4,
                      color: foodflow.muted,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ),
                const SizedBox(height: 20),
                for (var i = 0; i < children.length; i++)
                  AuroraEntrance(
                    delay: Duration(milliseconds: 240 + i * 70),
                    child: children[i],
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Exact 1:1 mirror of Customer v2 `_Field` with optional Form validation.
class DriverAuthField extends StatelessWidget {
  const DriverAuthField({
    super.key,
    required this.controller,
    required this.hint,
    required this.icon,
    this.keyboard,
    this.textInputAction,
    this.onFieldSubmitted,
    this.obscure = false,
    this.suffix,
    this.dialCode,
    this.validator,
  });

  final TextEditingController controller;
  final String hint;
  final IconData icon;
  final TextInputType? keyboard;
  final TextInputAction? textInputAction;
  final ValueChanged<String>? onFieldSubmitted;
  final bool obscure;
  final Widget? suffix;
  final String? dialCode;
  final FormFieldValidator<String>? validator;

  @override
  Widget build(BuildContext context) {
    final accent = foodflow.orange;
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: TextFormField(
        controller: controller,
        obscureText: obscure,
        keyboardType: keyboard,
        textInputAction: textInputAction,
        onFieldSubmitted: onFieldSubmitted,
        validator: validator,
        cursorColor: accent,
        style: TextStyle(
          fontSize: 15.5,
          fontWeight: FontWeight.w600,
          color: foodflow.ink,
        ),
        decoration: InputDecoration(
          hintText: hint,
          hintStyle: TextStyle(
            color: foodflow.faint,
            fontWeight: FontWeight.w500,
          ),
          prefixIcon: dialCode == null
              ? Icon(icon, color: accent.withOpacity(0.78), size: 20)
              : Padding(
                  padding: const EdgeInsets.only(left: 14, right: 8),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(icon, color: accent.withOpacity(0.78), size: 20),
                      const SizedBox(width: 8),
                      Text(
                        dialCode!,
                        style: TextStyle(
                          fontSize: 15.5,
                          fontWeight: FontWeight.w800,
                          color: foodflow.ink,
                        ),
                      ),
                      const SizedBox(width: 6),
                      Container(width: 1, height: 20, color: foodflow.line),
                    ],
                  ),
                ),
          suffixIcon: suffix,
          filled: true,
          fillColor: foodflow.elevatedSurface,
          contentPadding: const EdgeInsets.symmetric(
            vertical: 17,
            horizontal: 16,
          ),
          enabledBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: BorderSide(color: foodflow.line),
          ),
          disabledBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: BorderSide(color: foodflow.line),
          ),
          focusedBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: BorderSide(color: accent, width: 1.6),
          ),
          errorBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: BorderSide(color: foodflow.danger),
          ),
          focusedErrorBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: BorderSide(color: foodflow.danger, width: 1.6),
          ),
        ),
      ),
    );
  }
}

/// Exact 1:1 mirror of Customer v2 `OtpBoxes` with blinking accent caret,
/// middle dash for 6-digit codes, soft accent glow on filled digits, and SMS autofill.
class DriverOtpBoxes extends StatefulWidget {
  const DriverOtpBoxes({
    super.key,
    required this.controller,
    required this.focusNode,
    required this.onChanged,
    this.onCompleted,
    this.length = 6,
  });

  final TextEditingController controller;
  final FocusNode focusNode;
  final ValueChanged<String> onChanged;
  final VoidCallback? onCompleted;
  final int length;

  @override
  State<DriverOtpBoxes> createState() => _DriverOtpBoxesState();
}

class _DriverOtpBoxesState extends State<DriverOtpBoxes> {
  bool _fired = false;

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_handleChange);
    widget.focusNode.addListener(_handleFocus);
  }

  @override
  void dispose() {
    widget.controller.removeListener(_handleChange);
    widget.focusNode.removeListener(_handleFocus);
    super.dispose();
  }

  void _handleFocus() {
    if (mounted) setState(() {});
  }

  void _handleChange() {
    if (!mounted) return;
    setState(() {});
    final full = widget.controller.text.length == widget.length;
    if (full && !_fired) {
      widget.onCompleted?.call();
    }
    _fired = full;
  }

  Widget _box(int i) {
    final accent = foodflow.orange;
    final text = widget.controller.text;
    final has = i < text.length;
    final active = widget.focusNode.hasFocus &&
        i == text.length.clamp(0, widget.length - 1);

    return Expanded(
      child: AspectRatio(
        aspectRatio: 0.98,
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 140),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: has ? foodflow.surfaceColor : foodflow.elevatedSurface,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(
              color: active ? accent : foodflow.line,
              width: active ? 1.8 : 1.0,
            ),
            boxShadow: has
                ? [
                    BoxShadow(
                      color: accent.withOpacity(0.12),
                      blurRadius: 10,
                      offset: const Offset(0, 4),
                    ),
                  ]
                : null,
          ),
          child: has
              ? Text(
                  text[i],
                  style: TextStyle(
                    fontSize: 20,
                    fontWeight: FontWeight.w800,
                    color: foodflow.ink,
                  ),
                )
              : (active ? const _OtpCaret() : null),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: () => widget.focusNode.requestFocus(),
      behavior: HitTestBehavior.opaque,
      child: Stack(
        children: [
          Row(
            children: [
              for (var i = 0; i < widget.length; i++) ...[
                _box(i),
                if (widget.length >= 6 &&
                    widget.length.isEven &&
                    i == widget.length ~/ 2 - 1)
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 6),
                    child: Text(
                      '-',
                      style: TextStyle(fontSize: 22, color: foodflow.muted),
                    ),
                  )
                else if (i < widget.length - 1)
                  const SizedBox(width: 8),
              ],
            ],
          ),
          Positioned.fill(
            child: Opacity(
              opacity: 0,
              child: TextField(
                controller: widget.controller,
                focusNode: widget.focusNode,
                keyboardType: TextInputType.number,
                autofillHints: const [AutofillHints.oneTimeCode],
                inputFormatters: [
                  FilteringTextInputFormatter.digitsOnly,
                  LengthLimitingTextInputFormatter(widget.length),
                ],
                showCursor: false,
                enableInteractiveSelection: false,
                onChanged: widget.onChanged,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _OtpCaret extends StatefulWidget {
  const _OtpCaret();
  @override
  State<_OtpCaret> createState() => _OtpCaretState();
}

class _OtpCaretState extends State<_OtpCaret>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 700),
  )..repeat(reverse: true);

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => FadeTransition(
        opacity: _c,
        child: Container(
          width: 2,
          height: 24,
          color: foodflow.orange,
        ),
      );
}

/// Kept for backwards compatibility with any secondary screens.
class A1PasoShieldBadge extends StatelessWidget {
  const A1PasoShieldBadge({super.key, this.size = 72});

  final double size;

  @override
  Widget build(BuildContext context) {
    final accent = foodflow.orange;
    final accentLight = Color.lerp(accent, Colors.white, 0.24)!;
    return FloatBob(
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(size * 0.31),
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [accentLight, accent],
          ),
          boxShadow: [
            BoxShadow(
              color: accent.withOpacity(0.30),
              blurRadius: 22,
              offset: const Offset(0, 10),
            ),
          ],
        ),
        child: Icon(
          Icons.verified_user_rounded,
          color: Colors.white,
          size: size * 0.45,
        ),
      ),
    );
  }
}

class CountryFlagBadge extends StatelessWidget {
  const CountryFlagBadge({
    super.key,
    required this.countryCode,
  });

  final String countryCode;

  @override
  Widget build(BuildContext context) {
    final accent = foodflow.orange;
    return Container(
      width: 22,
      height: 16,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: accent.withOpacity(0.10),
        borderRadius: BorderRadius.circular(4),
        border: Border.all(color: accent.withOpacity(0.22)),
      ),
      child: Icon(
        Icons.phone_iphone_rounded,
        color: accent,
        size: 12,
      ),
    );
  }
}

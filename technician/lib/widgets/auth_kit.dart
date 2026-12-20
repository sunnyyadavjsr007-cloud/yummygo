import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../theme.dart';

// The sign-in look of the customer app: white canvas, soft glow orbs, a floating emblem, staggered entrances.

/// Page frame: ambient glow orbs, optional round back button, floating emblem, title, subtitle and staggered children.
class AuthFrame extends StatelessWidget {
  const AuthFrame({
    super.key,
    required this.title,
    required this.subtitle,
    required this.children,
    this.onBack,
    this.icon = Icons.handyman_rounded,
  });

  final String title;
  final String subtitle;
  final List<Widget> children;
  final VoidCallback? onBack;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    const accent = Brand.primary;
    return Scaffold(
      backgroundColor: Colors.white,
      body: Stack(
        children: [
          Positioned(top: -80, right: -60, child: _orb(280, .18)),
          Positioned(top: 90, left: -75, child: _orb(210, .11)),
          SafeArea(
            child: ListView(
              padding: const EdgeInsets.fromLTRB(22, 8, 22, 28),
              children: [
                SizedBox(
                  height: 44,
                  child: Row(
                    children: [
                      if (onBack != null)
                        GestureDetector(
                          behavior: HitTestBehavior.opaque,
                          onTap: onBack,
                          child: Container(
                            width: 38,
                            height: 38,
                            decoration: BoxDecoration(
                              color: Colors.white.withValues(alpha: .92),
                              borderRadius: BorderRadius.circular(13),
                              border: Border.all(
                                color: accent.withValues(alpha: .20),
                                width: 1.3,
                              ),
                              boxShadow: [
                                BoxShadow(
                                  color: Brand.ink.withValues(alpha: .05),
                                  blurRadius: 10,
                                  offset: const Offset(0, 3),
                                ),
                              ],
                            ),
                            child: const Icon(
                              Icons.arrow_back_rounded,
                              color: Brand.ink,
                              size: 20,
                            ),
                          ),
                        ),
                      const Spacer(),
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 10,
                          vertical: 5,
                        ),
                        decoration: BoxDecoration(
                          color: accent.withValues(alpha: .10),
                          borderRadius: BorderRadius.circular(99),
                          border: Border.all(
                            color: accent.withValues(alpha: .20),
                          ),
                        ),
                        child: const Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(Icons.bolt_rounded, size: 13, color: accent),
                            SizedBox(width: 4),
                            Text(
                              'YummyGo Pro',
                              style: TextStyle(
                                fontSize: 11.5,
                                fontWeight: FontWeight.w800,
                                color: accent,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                Center(
                  child: _Float(
                    child: Image.asset(
                      'assets/images/yummygo_logo.png',
                      height: 64,
                      fit: BoxFit.contain,
                      semanticLabel: 'YummyGo',
                    ),
                  ),
                ),
                const SizedBox(height: 22),
                FadeSlideIn(
                  delay: 80,
                  child: Text(
                    title,
                    style: const TextStyle(
                      fontSize: 22,
                      height: 1.18,
                      letterSpacing: -0.4,
                      fontWeight: FontWeight.w800,
                      color: Brand.ink,
                    ),
                  ),
                ),
                const SizedBox(height: 6),
                FadeSlideIn(
                  delay: 160,
                  child: Text(
                    subtitle,
                    style: const TextStyle(
                      fontSize: 13,
                      height: 1.4,
                      color: Brand.muted,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ),
                const SizedBox(height: 20),
                for (var i = 0; i < children.length; i++)
                  FadeSlideIn(delay: 240 + i * 70, child: children[i]),
              ],
            ),
          ),
        ],
      ),
    );
  }

  static Widget _orb(double size, double alpha) => IgnorePointer(
    child: Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        gradient: RadialGradient(
          colors: [
            Brand.primary.withValues(alpha: alpha),
            Brand.primary.withValues(alpha: 0),
          ],
        ),
      ),
    ),
  );
}

const _field = Color(0xFFF8FAFC);
const _line = Color(0xFFE2E8F0);

class AuthField extends StatelessWidget {
  const AuthField({
    super.key,
    required this.controller,
    required this.hint,
    required this.icon,
    this.keyboard,
    this.obscure = false,
    this.suffix,
    this.dialCode,
  });

  final TextEditingController controller;
  final String hint;
  final IconData icon;
  final TextInputType? keyboard;
  final bool obscure;
  final Widget? suffix;

  /// Shown before the number (the admin's country code) on mobile-number fields.
  final String? dialCode;

  @override
  Widget build(BuildContext context) {
    const accent = Brand.primary;
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: TextField(
        controller: controller,
        obscureText: obscure,
        keyboardType: keyboard,
        cursorColor: accent,
        style: const TextStyle(
          fontSize: 15.5,
          fontWeight: FontWeight.w600,
          color: Brand.ink,
        ),
        decoration: InputDecoration(
          hintText: hint,
          hintStyle: const TextStyle(
            color: Color(0xFF94A3B8),
            fontWeight: FontWeight.w500,
          ),
          prefixIcon: dialCode == null
              ? Icon(icon, color: accent.withValues(alpha: .78), size: 20)
              : Padding(
                  padding: const EdgeInsets.only(left: 14, right: 8),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        icon,
                        color: accent.withValues(alpha: .78),
                        size: 20,
                      ),
                      const SizedBox(width: 8),
                      Text(
                        dialCode!,
                        style: const TextStyle(
                          fontSize: 15.5,
                          fontWeight: FontWeight.w800,
                          color: Brand.ink,
                        ),
                      ),
                      const SizedBox(width: 6),
                      Container(width: 1, height: 20, color: _line),
                    ],
                  ),
                ),
          suffixIcon: suffix,
          filled: true,
          fillColor: _field,
          contentPadding: const EdgeInsets.symmetric(
            vertical: 17,
            horizontal: 16,
          ),
          enabledBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: const BorderSide(color: _line),
          ),
          focusedBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: const BorderSide(color: accent, width: 1.6),
          ),
        ),
      ),
    );
  }
}

class PrimaryButton extends StatelessWidget {
  const PrimaryButton({
    super.key,
    required this.label,
    required this.onTap,
    required this.busy,
  });

  final String label;
  final VoidCallback onTap;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    const accent = Brand.primary;
    return PressScale(
      child: Container(
        height: 50,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(16),
          boxShadow: [
            BoxShadow(
              color: accent.withValues(alpha: .28),
              blurRadius: 14,
              offset: const Offset(0, 5),
            ),
          ],
        ),
        child: FilledButton(
          onPressed: busy ? null : onTap,
          style: FilledButton.styleFrom(
            backgroundColor: accent,
            disabledBackgroundColor: accent.withValues(alpha: .55),
            elevation: 0,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(16),
            ),
          ),
          child: busy
              ? const SizedBox(
                  width: 20,
                  height: 20,
                  child: CircularProgressIndicator(
                    strokeWidth: 2.2,
                    color: Colors.white,
                  ),
                )
              : Text(
                  label,
                  style: const TextStyle(
                    fontSize: 14.5,
                    fontWeight: FontWeight.w800,
                  ),
                ),
        ),
      ),
    );
  }
}

class ErrorText extends StatelessWidget {
  const ErrorText(this.text, {super.key});
  final String? text;

  @override
  Widget build(BuildContext context) {
    if (text == null || text!.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(
            Icons.error_outline_rounded,
            color: Color(0xFFE5484D),
            size: 18,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              text!,
              style: const TextStyle(color: Color(0xFFE5484D), fontSize: 13.5),
            ),
          ),
        ],
      ),
    );
  }
}

/// OTP boxes (4 to 8 digits). One hidden field takes the typing, so paste and SMS autofill work.
class OtpBoxes extends StatefulWidget {
  const OtpBoxes({
    super.key,
    required this.controller,
    this.onCompleted,
    this.length = 6,
  });

  final int length;
  final TextEditingController controller;
  final VoidCallback? onCompleted;

  @override
  State<OtpBoxes> createState() => _OtpBoxesState();
}

class _OtpBoxesState extends State<OtpBoxes> {
  final _focus = FocusNode();
  bool _fired = false;

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_changed);
    _focus.addListener(() => setState(() {}));
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _focus.requestFocus();
    });
  }

  void _changed() {
    setState(() {});
    final full = widget.controller.text.length == widget.length;
    if (full && !_fired) widget.onCompleted?.call(); // once per completed code
    _fired = full;
  }

  @override
  void dispose() {
    widget.controller.removeListener(_changed);
    _focus.dispose();
    super.dispose();
  }

  Widget _box(int i) {
    const accent = Brand.primary;
    final text = widget.controller.text;
    final has = i < text.length;
    final active =
        _focus.hasFocus && i == text.length.clamp(0, widget.length - 1);
    return Expanded(
      child: AspectRatio(
        aspectRatio: .98,
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 140),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: has ? Colors.white : _field,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(
              color: active ? accent : _line,
              width: active ? 1.8 : 1,
            ),
            boxShadow: has
                ? [
                    BoxShadow(
                      color: accent.withValues(alpha: .12),
                      blurRadius: 10,
                      offset: const Offset(0, 4),
                    ),
                  ]
                : null,
          ),
          child: has
              ? Text(
                  text[i],
                  style: const TextStyle(
                    fontSize: 20,
                    fontWeight: FontWeight.w800,
                    color: Brand.ink,
                  ),
                )
              : (active ? const _Caret() : null),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: _focus.requestFocus,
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
                  const Padding(
                    padding: EdgeInsets.symmetric(horizontal: 6),
                    child: Text(
                      '-',
                      style: TextStyle(fontSize: 22, color: Brand.muted),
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
                focusNode: _focus,
                keyboardType: TextInputType.number,
                autofillHints: const [AutofillHints.oneTimeCode],
                inputFormatters: [
                  FilteringTextInputFormatter.digitsOnly,
                  LengthLimitingTextInputFormatter(widget.length),
                ],
                showCursor: false,
                enableInteractiveSelection: false,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _Caret extends StatefulWidget {
  const _Caret();
  @override
  State<_Caret> createState() => _CaretState();
}

class _CaretState extends State<_Caret> with SingleTickerProviderStateMixin {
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
    child: Container(width: 2, height: 24, color: Brand.primary),
  );
}

/// "Re-send code" link with a 30 second cool-down.
class ResendCode extends StatefulWidget {
  const ResendCode({super.key, required this.onResend});
  final Future<void> Function() onResend;
  @override
  State<ResendCode> createState() => _ResendCodeState();
}

class _ResendCodeState extends State<ResendCode> {
  int _left = 30;
  Timer? _t;

  @override
  void initState() {
    super.initState();
    _start();
  }

  void _start() {
    _t?.cancel();
    setState(() => _left = 30);
    _t = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) return t.cancel();
      setState(() => _left--);
      if (_left <= 0) t.cancel();
    });
  }

  @override
  void dispose() {
    _t?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ready = _left <= 0;
    return Center(
      child: TextButton(
        onPressed: ready
            ? () async {
                await widget.onResend();
                if (mounted) _start();
              }
            : null,
        child: Text(
          ready ? 'Re-send code' : 'Re-send code in ${_left}s',
          style: TextStyle(
            fontSize: 13.5,
            fontWeight: FontWeight.w700,
            color: ready ? Brand.primary : Brand.muted,
          ),
        ),
      ),
    );
  }
}

/// Fades and slides its child up a little after [delay] ms: the staggered entrance used on every sign-in page.
class FadeSlideIn extends StatefulWidget {
  const FadeSlideIn({
    super.key,
    required this.child,
    this.delay = 0,
    this.dy = 18,
  });
  final Widget child;
  final int delay;
  final double dy;
  @override
  State<FadeSlideIn> createState() => _FadeSlideInState();
}

class _FadeSlideInState extends State<FadeSlideIn>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 520),
  );
  Timer? _t;

  @override
  void initState() {
    super.initState();
    _t = Timer(Duration(milliseconds: widget.delay), () {
      if (mounted) _c.forward();
    });
  }

  @override
  void dispose() {
    _t?.cancel();
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final curve = CurvedAnimation(parent: _c, curve: Curves.easeOutCubic);
    return AnimatedBuilder(
      animation: curve,
      child: widget.child,
      builder: (_, child) => Opacity(
        opacity: curve.value,
        child: Transform.translate(
          offset: Offset(0, (1 - curve.value) * widget.dy),
          child: child,
        ),
      ),
    );
  }
}

class _Float extends StatefulWidget {
  const _Float({required this.child});
  final Widget child;
  @override
  State<_Float> createState() => _FloatState();
}

class _FloatState extends State<_Float> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 2400),
  )..repeat(reverse: true);

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final t = CurvedAnimation(parent: _c, curve: Curves.easeInOut);
    return AnimatedBuilder(
      animation: t,
      child: widget.child,
      builder: (_, child) =>
          Transform.translate(offset: Offset(0, -6 * t.value), child: child),
    );
  }
}

/// Press feedback: shrinks slightly while a finger is down.
class PressScale extends StatefulWidget {
  const PressScale({super.key, required this.child});
  final Widget child;
  @override
  State<PressScale> createState() => _PressScaleState();
}

class _PressScaleState extends State<PressScale> {
  bool _down = false;
  @override
  Widget build(BuildContext context) => Listener(
    onPointerDown: (_) => setState(() => _down = true),
    onPointerUp: (_) => setState(() => _down = false),
    onPointerCancel: (_) => setState(() => _down = false),
    child: AnimatedScale(
      scale: _down ? .97 : 1,
      duration: const Duration(milliseconds: 120),
      curve: Curves.easeOut,
      child: widget.child,
    ),
  );
}

/// Cross-fades + slides between two steps of a flow (phone number → code).
Widget authStepSwitcher(Widget child) => AnimatedSwitcher(
  duration: const Duration(milliseconds: 380),
  switchInCurve: Curves.easeOutCubic,
  switchOutCurve: Curves.easeIn,
  transitionBuilder: (c, a) => FadeTransition(
    opacity: a,
    child: SlideTransition(
      position: Tween(begin: const Offset(.06, 0), end: Offset.zero).animate(a),
      child: c,
    ),
  ),
  child: child,
);

part of '../auth_screens.dart';

/// Six boxes with a dash after the third. One hidden field takes the typing, so paste and SMS autofill work.
class OtpBoxes extends StatefulWidget {
  const OtpBoxes({
    super.key,
    required this.controller,
    this.onCompleted,
    this.length = 6,
  });

  /// Number of digits (4 to 8), as the server says.
  final int length;

  final TextEditingController controller;
  final VoidCallback? onCompleted;

  @override
  State<OtpBoxes> createState() => _OtpBoxesState();
}

class _OtpBoxesState extends State<OtpBoxes> {
  final _focus = FocusNode();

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

  bool _fired = false;

  @override
  void dispose() {
    widget.controller.removeListener(_changed);
    _focus.dispose();
    super.dispose();
  }

  Widget _box(int i) {
    final accent = resolveAppShellAccent(context);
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
            color: has ? Colors.white : kAuthField,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(
              color: active ? accent : kAuthLine,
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
                    color: kAuthInk,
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
      onTap: () => _focus.requestFocus(),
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
                      style: TextStyle(fontSize: 22, color: kAuthSub),
                    ),
                  )
                else if (i < widget.length - 1)
                  const SizedBox(width: 8),
              ],
            ],
          ),
          // invisible input that actually receives the digits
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

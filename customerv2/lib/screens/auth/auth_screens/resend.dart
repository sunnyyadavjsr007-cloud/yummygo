part of '../auth_screens.dart';

/// "Re-send code" link with a 30 second cool-down.
class _Resend extends StatefulWidget {
  const _Resend({required this.onResend});
  final Future<void> Function() onResend;
  @override
  State<_Resend> createState() => _ResendState();
}

class _ResendState extends State<_Resend> {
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
    final accent = resolveAppShellAccent(context);
    return Center(
      child: TextButton(
        onPressed: ready
            ? () async {
                await widget.onResend();
                if (mounted) _start();
              }
            : null,
        child: Text(
          ready ? tr('Re-send code') : tr('Re-send code in {0}s', [_left]),
          style: TextStyle(
            fontSize: 13.5,
            fontWeight: FontWeight.w700,
            color: ready ? accent : kAuthSub,
          ),
        ),
      ),
    );
  }
}

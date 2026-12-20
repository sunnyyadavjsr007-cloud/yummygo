import 'package:flutter/material.dart';

/// Full-screen YummyGo launch artwork, then hands over to [next].
class YummyGoSplash extends StatefulWidget {
  const YummyGoSplash({super.key, required this.next});

  final Widget next;

  @override
  State<YummyGoSplash> createState() => _YummyGoSplashState();
}

class _YummyGoSplashState extends State<YummyGoSplash> {
  bool _done = false;

  @override
  void initState() {
    super.initState();
    Future<void>.delayed(const Duration(milliseconds: 1800), () {
      if (mounted) setState(() => _done = true);
    });
  }

  @override
  Widget build(BuildContext context) {
    if (_done) return widget.next;
    return const Scaffold(
      backgroundColor: Color(0xFFF1FAEC),
      body: SizedBox.expand(
        child: Image(
          image: AssetImage('assets/images/yummygo_splash.png'),
          fit: BoxFit.cover,
          alignment: Alignment.center,
          gaplessPlayback: true,
        ),
      ),
    );
  }
}

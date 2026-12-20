import 'package:flutter/material.dart';

/// Full-screen YummyGo launch artwork.
class YummyGoSplash extends StatelessWidget {
  const YummyGoSplash({super.key});

  @override
  Widget build(BuildContext context) {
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

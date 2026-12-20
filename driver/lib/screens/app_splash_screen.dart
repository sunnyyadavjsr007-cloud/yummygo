import 'dart:async';

import 'package:flutter/material.dart';

import '../models/app_branding.dart';

class AppSplashScreen extends StatefulWidget {
  const AppSplashScreen({
    super.key,
    this.branding,
    required this.startupFuture,
    required this.builder,
  });

  final AppBranding? branding;
  final Future<void> startupFuture;
  final WidgetBuilder builder;

  @override
  State<AppSplashScreen> createState() => _AppSplashScreenState();
}

class _AppSplashScreenState extends State<AppSplashScreen> {
  late final Future<void> _startup;

  @override
  void initState() {
    super.initState();
    _startup = Future.wait<void>([
      widget.startupFuture,
      Future<void>.delayed(const Duration(milliseconds: 1200)),
    ]);
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<void>(
      future: _startup,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.done) {
          return widget.builder(context);
        }

        return _SplashView(branding: widget.branding);
      },
    );
  }
}

class _SplashView extends StatelessWidget {
  const _SplashView({this.branding});

  final AppBranding? branding;

  // Pale green sky from the artwork, shown while the picture decodes.
  static const Color _skyBlue = Color(0xFFF1FAEC);

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: _skyBlue,
      body: SizedBox.expand(
        child: Image.asset(
          'assets/images/yummygo_splash.png',
          fit: BoxFit.cover,
          alignment: Alignment.center,
          gaplessPlayback: true,
        ),
      ),
    );
  }
}

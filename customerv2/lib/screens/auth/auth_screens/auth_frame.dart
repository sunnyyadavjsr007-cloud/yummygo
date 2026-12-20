part of '../auth_screens.dart';

/// Page frame matching the Home Screen App Shell: pure white canvas, ambient glass glow orbs,
/// rounded frosted back button, floating service-tinted emblem, and staggered fade-slide motions.
class AuthFrame extends StatelessWidget {
  const AuthFrame({
    super.key,
    required this.title,
    required this.subtitle,
    required this.children,
    this.showBack = true,
    this.onBack,
    this.bottomPad = 28,
    this.icon = Icons.shopping_bag_rounded,
    this.useAppLogo = true,
  });

  final double bottomPad;
  final IconData icon;
  final bool useAppLogo;

  final String title;
  final String subtitle;
  final List<Widget> children;
  final bool showBack;
  final VoidCallback? onBack;

  @override
  Widget build(BuildContext context) {
    final accent = resolveAppShellAccent(context);
    String serviceName = 'Express';
    try {
      final shell = context.watch<AppShellProvider>();
      serviceName = shell.activeService.displayLabel;
    } catch (_) {}

    return Scaffold(
      backgroundColor: Colors.white,
      body: Stack(
        children: [
          // App-Shell ambient glassmorphism glow orbs
          Positioned(
            top: -80,
            right: -60,
            child: IgnorePointer(
              child: Container(
                width: 280,
                height: 280,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  gradient: RadialGradient(
                    colors: [
                      accent.withValues(alpha: 0.18),
                      accent.withValues(alpha: 0.0),
                    ],
                  ),
                ),
              ),
            ),
          ),
          Positioned(
            top: 90,
            left: -75,
            child: IgnorePointer(
              child: Container(
                width: 210,
                height: 210,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  gradient: RadialGradient(
                    colors: [
                      accent.withValues(alpha: 0.11),
                      accent.withValues(alpha: 0.0),
                    ],
                  ),
                ),
              ),
            ),
          ),
          SafeArea(
            child: ListView(
              padding: EdgeInsets.fromLTRB(22, 8, 22, bottomPad),
              children: [
                SizedBox(
                  height: 44,
                  child: Row(
                    children: [
                      if (showBack)
                        GestureDetector(
                          behavior: HitTestBehavior.opaque,
                          onTap:
                              onBack ??
                              () => RootShellScreen.handleBack(context),
                          child: Container(
                            width: 38,
                            height: 38,
                            decoration: BoxDecoration(
                              color: Colors.white.withValues(alpha: 0.92),
                              borderRadius: BorderRadius.circular(13),
                              border: Border.all(
                                color: accent.withValues(alpha: 0.20),
                                width: 1.3,
                              ),
                              boxShadow: [
                                BoxShadow(
                                  color: const Color(
                                    0xFF0F172A,
                                  ).withValues(alpha: 0.05),
                                  blurRadius: 10,
                                  offset: const Offset(0, 3),
                                ),
                              ],
                            ),
                            child: const Icon(
                              Icons.arrow_back_rounded,
                              color: kAuthInk,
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
                          color: accent.withValues(alpha: 0.10),
                          borderRadius: BorderRadius.circular(99),
                          border: Border.all(
                            color: accent.withValues(alpha: 0.20),
                          ),
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(Icons.bolt_rounded, size: 13, color: accent),
                            const SizedBox(width: 4),
                            Text(
                              serviceName,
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
                      color: kAuthInk,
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
                      color: kAuthSub,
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
}

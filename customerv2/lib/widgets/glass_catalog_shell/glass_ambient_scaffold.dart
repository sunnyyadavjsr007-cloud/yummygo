part of '../glass_catalog_shell.dart';

/// Ambient glass background for catalog & brand screens.
class GlassAmbientScaffold extends StatelessWidget {
  const GlassAmbientScaffold({
    super.key,
    required this.accent,
    required this.child,
  });

  final Color accent;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Scaffold(backgroundColor: Colors.white, body: child);
  }
}

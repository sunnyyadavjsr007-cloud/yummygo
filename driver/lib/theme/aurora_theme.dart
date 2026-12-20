import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'foodflow_theme.dart';
import 'responsive_theme.dart';

/// Builds the light + dark [ThemeData] for the driver app.
///
/// The neutral palette itself lives on [foodflow] (so the many legacy screens
/// that read `foodflow.ink` etc. stay theme-aware); call
/// [foodflow.applyBrightness] for the target brightness *before* calling
/// [AuroraTheme.build] so the tokens below resolve correctly.
class AuroraTheme {
  static ThemeData build({
    required Brightness brightness,
    required Color primary,
    required Color secondary,
  }) {
    final isDark = brightness == Brightness.dark;

    final colorScheme = ColorScheme.fromSeed(
      seedColor: primary,
      brightness: brightness,
      primary: primary,
      secondary: secondary,
      surface: foodflow.surfaceColor,
      error: foodflow.danger,
    );

    final textTheme = AppTypography.material3(
      base: GoogleFonts.poppinsTextTheme(
        isDark ? ThemeData.dark().textTheme : ThemeData.light().textTheme,
      ),
      textColor: foodflow.ink,
      mutedColor: foodflow.inkSoft,
    );

    final inputFill = isDark
        ? foodflow.elevatedSurface
        : const Color(0xFFF8FAFC);

    return ThemeData(
      brightness: brightness,
      colorScheme: colorScheme,
      primaryColor: primary,
      pageTransitionsTheme: const PageTransitionsTheme(
        builders: {
          TargetPlatform.android: _AuroraPageTransitionsBuilder(),
          TargetPlatform.iOS: _AuroraPageTransitionsBuilder(),
        },
      ),
      scaffoldBackgroundColor: foodflow.canvas,
      canvasColor: foodflow.canvas,
      visualDensity: VisualDensity.standard,
      materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
      fontFamily: GoogleFonts.poppins().fontFamily,
      useMaterial3: true,
      textTheme: textTheme,
      appBarTheme: AppBarTheme(
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        backgroundColor: foodflow.canvas,
        surfaceTintColor: Colors.transparent,
        foregroundColor: foodflow.ink,
        iconTheme: IconThemeData(color: foodflow.ink),
        titleTextStyle: TextStyle(
          fontFamily: GoogleFonts.poppins().fontFamily,
          color: foodflow.ink,
          fontSize: 18,
          fontWeight: FontWeight.w800,
          letterSpacing: -0.3,
        ),
      ),
      tabBarTheme: TabBarThemeData(
        labelColor: primary,
        unselectedLabelColor: foodflow.muted,
        indicatorColor: primary,
        labelStyle: const TextStyle(fontWeight: FontWeight.w700),
        unselectedLabelStyle: const TextStyle(fontWeight: FontWeight.w500),
      ),
      dividerTheme: DividerThemeData(
        color: foodflow.line,
        thickness: 1,
        space: 1,
      ),
      listTileTheme: ListTileThemeData(
        iconColor: primary,
        textColor: foodflow.ink,
        titleTextStyle: TextStyle(
          fontFamily: GoogleFonts.poppins().fontFamily,
          color: foodflow.ink,
          fontSize: 14.5,
          fontWeight: FontWeight.w700,
        ),
        subtitleTextStyle: TextStyle(
          fontFamily: GoogleFonts.poppins().fontFamily,
          color: foodflow.muted,
          fontSize: 12.5,
          fontWeight: FontWeight.w500,
        ),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: foodflow.surfaceColor,
        selectedColor: primary.withOpacity(0.10),
        checkmarkColor: primary,
        labelStyle: TextStyle(
          color: foodflow.ink,
          fontWeight: FontWeight.w700,
          fontSize: 12,
        ),
        side: BorderSide(color: foodflow.line),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
      bottomNavigationBarTheme: BottomNavigationBarThemeData(
        backgroundColor: foodflow.surfaceColor,
        selectedItemColor: primary,
        unselectedItemColor: foodflow.muted,
        selectedLabelStyle: const TextStyle(fontWeight: FontWeight.w700, fontSize: 11.5),
        unselectedLabelStyle: const TextStyle(fontWeight: FontWeight.w500, fontSize: 11.5),
        type: BottomNavigationBarType.fixed,
        showUnselectedLabels: true,
        elevation: 0,
      ),
      inputDecorationTheme: InputDecorationTheme(
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(16),
          borderSide: BorderSide(color: foodflow.line),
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
          borderSide: BorderSide(color: primary, width: 1.6),
        ),
        errorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(16),
          borderSide: BorderSide(color: foodflow.danger),
        ),
        focusedErrorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(16),
          borderSide: BorderSide(color: foodflow.danger, width: 1.6),
        ),
        filled: true,
        fillColor: inputFill,
        contentPadding:
            const EdgeInsets.symmetric(horizontal: 16, vertical: 17),
        prefixIconColor: primary.withOpacity(0.78),
        suffixIconColor: foodflow.muted,
        labelStyle: TextStyle(
          color: foodflow.muted,
          fontWeight: FontWeight.w600,
          fontSize: 14,
        ),
        hintStyle: TextStyle(
          color: foodflow.faint,
          fontWeight: FontWeight.w500,
          fontSize: 14.5,
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: primary,
          foregroundColor: Colors.white,
          disabledBackgroundColor: primary.withOpacity(0.55),
          minimumSize: const Size.fromHeight(50),
          elevation: 0,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(16),
          ),
          textStyle: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w800),
        ),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: primary,
          foregroundColor: Colors.white,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(16),
          ),
          padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 14),
          elevation: 0,
          textStyle: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w800),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: foodflow.ink,
          side: BorderSide(color: foodflow.line, width: 1.2),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(16),
          ),
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
          textStyle: const TextStyle(fontSize: 14, fontWeight: FontWeight.w700),
        ),
      ),
      cardTheme: CardThemeData(
        elevation: 0,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(20),
          side: BorderSide(color: foodflow.line, width: 1.1),
        ),
        margin: EdgeInsets.zero,
        color: foodflow.surfaceColor,
        surfaceTintColor: Colors.transparent,
      ),
      snackBarTheme: SnackBarThemeData(
        backgroundColor: isDark ? foodflow.elevatedSurface : const Color(0xFF0F172A),
        contentTextStyle: const TextStyle(
          color: Colors.white,
          fontWeight: FontWeight.w600,
          fontSize: 13,
        ),
        behavior: SnackBarBehavior.floating,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
      ),
      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: foodflow.surfaceColor,
        surfaceTintColor: Colors.transparent,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
        ),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: foodflow.surfaceColor,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(24),
        ),
      ),
      floatingActionButtonTheme: FloatingActionButtonThemeData(
        backgroundColor: primary,
        foregroundColor: Colors.white,
        elevation: 4,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        extendedTextStyle: const TextStyle(fontWeight: FontWeight.w800),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          foregroundColor: primary,
          textStyle: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5),
        ),
      ),
      popupMenuTheme: PopupMenuThemeData(
        color: foodflow.surfaceColor,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: BorderSide(color: foodflow.line),
        ),
        textStyle: TextStyle(color: foodflow.ink, fontWeight: FontWeight.w600),
      ),
    );
  }

  static const Duration pageTransition = Duration(milliseconds: 220);

  /// Customer-Login-matched ambient glassmorphism radial glow orbs painted behind
  /// every screen canvas so login, dashboard, cards, and modals share one visual language.
  static List<Widget> auroraBlobs() {
    final dark = foodflow.isDark;
    final accent = foodflow.orange;
    return [
      _blob(
        size: 280,
        color: accent,
        opacity: dark ? 0.22 : 0.18,
        top: -80,
        right: -60,
      ),
      _blob(
        size: 210,
        color: accent,
        opacity: dark ? 0.14 : 0.11,
        top: 90,
        left: -75,
      ),
    ];
  }

  static Widget _blob({
    required double size,
    required Color color,
    required double opacity,
    double? top,
    double? left,
    double? right,
    double? bottom,
  }) {
    return Positioned(
      top: top,
      left: left,
      right: right,
      bottom: bottom,
      child: IgnorePointer(
        child: Container(
          width: size,
          height: size,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            gradient: RadialGradient(
              colors: [color.withOpacity(opacity), color.withOpacity(0)],
            ),
          ),
        ),
      ),
    );
  }
}

/// Fade + gentle upward slide page transition used app-wide.
class _AuroraPageTransitionsBuilder extends PageTransitionsBuilder {
  const _AuroraPageTransitionsBuilder();

  @override
  Widget buildTransitions<T>(
    PageRoute<T> route,
    BuildContext context,
    Animation<double> animation,
    Animation<double> secondaryAnimation,
    Widget child,
  ) {
    final curved = CurvedAnimation(
      parent: animation,
      curve: Curves.easeOutCubic,
      reverseCurve: Curves.easeInCubic,
    );
    return FadeTransition(
      opacity: curved,
      child: SlideTransition(
        position: Tween<Offset>(
          begin: const Offset(0, 0.035),
          end: Offset.zero,
        ).animate(curved),
        child: child,
      ),
    );
  }
}

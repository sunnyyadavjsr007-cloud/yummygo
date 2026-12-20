import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

class AppTheme {
  static const Color ink = Color(0xFF0F172A);
  static const Color muted = Color(0xFF64748B);
  static const Color surface = Colors.white;
  static const Color border = Color(0xFFE5E7EB);
  static const Color ratingStar = Color(0xFFF59E0B);

  static const Color qcGreen = Color(0xFF059669);
  static const Color foodCoral = Color(0xFFE54D32);
  static const Color mobilityBlue = Color(0xFF2874F0);
  static const Color servicesViolet = Color(0xFF6D28D9);

  static Color parseColor(dynamic raw, Color fallback) {
    if (raw is! String || raw.trim().isEmpty) return fallback;
    var hex = raw.trim().replaceAll('#', '');
    if (hex.length == 6) hex = 'FF$hex';
    final parsed = int.tryParse(hex, radix: 16);
    return parsed != null ? Color(parsed) : fallback;
  }

  static Color defaultColorForSlug(String slug) => switch (slug) {
    'grocery' || 'pharmacy' || 'quick' => qcGreen,
    'food' || 'dining' => foodCoral,
    'parcel' || 'ride' || 'mobility' => mobilityBlue,
    'services' => servicesViolet,
    _ => qcGreen,
  };

  /// Money in the currency the admin configured (symbol and decimals come from Settings > Currency).
  static String formatMoney(num amount, {String? symbol}) {
    final sym = symbol ?? AppCurrency.symbol;
    if (amount == amount.roundToDouble()) {
      return '$sym${amount.round()}';
    }
    return '$sym${amount.toStringAsFixed(AppCurrency.decimals)}';
  }

  static ThemeData light() {
    final poppinsFamily = GoogleFonts.poppins().fontFamily;
    const baseScale = TextTheme(
      displayLarge: TextStyle(fontSize: 36, fontWeight: FontWeight.w700),
      displayMedium: TextStyle(fontSize: 30, fontWeight: FontWeight.w700),
      displaySmall: TextStyle(fontSize: 26, fontWeight: FontWeight.w700),
      headlineLarge: TextStyle(fontSize: 24, fontWeight: FontWeight.w700),
      headlineMedium: TextStyle(fontSize: 22, fontWeight: FontWeight.w700),
      headlineSmall: TextStyle(fontSize: 20, fontWeight: FontWeight.w700),
      titleLarge: TextStyle(fontSize: 20, fontWeight: FontWeight.w700),
      titleMedium: TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
      titleSmall: TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
      bodyLarge: TextStyle(fontSize: 14),
      bodyMedium: TextStyle(fontSize: 13),
      bodySmall: TextStyle(fontSize: 12),
      labelLarge: TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
      labelMedium: TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
      labelSmall: TextStyle(fontSize: 11, fontWeight: FontWeight.w500),
    );
    final poppinsTheme = GoogleFonts.poppinsTextTheme(
      baseScale,
    ).apply(bodyColor: ink, displayColor: ink);

    return ThemeData(
      useMaterial3: true,
      fontFamily: poppinsFamily,
      scaffoldBackgroundColor: surface,
      colorScheme: ColorScheme.fromSeed(
        seedColor: qcGreen,
        surface: Colors.white,
      ),
      textTheme: poppinsTheme,
      primaryTextTheme: poppinsTheme,
      appBarTheme: AppBarTheme(
        backgroundColor: Colors.white,
        foregroundColor: ink,
        elevation: 0,
        scrolledUnderElevation: 0,
        surfaceTintColor: Colors.transparent,
        titleTextStyle: TextStyle(
          fontFamily: poppinsFamily,
          fontSize: 18,
          fontWeight: FontWeight.w700,
          color: ink,
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          textStyle: TextStyle(
            fontFamily: poppinsFamily,
            fontWeight: FontWeight.w700,
            fontSize: 15,
          ),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          textStyle: TextStyle(
            fontFamily: poppinsFamily,
            fontWeight: FontWeight.w700,
            fontSize: 14,
          ),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          textStyle: TextStyle(
            fontFamily: poppinsFamily,
            fontWeight: FontWeight.w600,
            fontSize: 14,
          ),
        ),
      ),
      chipTheme: ChipThemeData(
        labelStyle: TextStyle(
          fontFamily: poppinsFamily,
          fontSize: 12.5,
          fontWeight: FontWeight.w600,
          color: ink,
        ),
      ),
      bottomSheetTheme: const BottomSheetThemeData(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
        ),
      ),
    );
  }
}

/// The store currency, as set by the admin (served with the app branding). Defaults until the first answer arrives.
class AppCurrency {
  static String symbol = '₹';
  static String code = 'INR';
  static int decimals = 2;

  static void apply(Map data) {
    final sym = '${data['currency_symbol'] ?? ''}'.trim();
    // Ignore a symbol that arrives garbled (mis-encoded) so a bad setting never shows nonsense.
    if (sym.isNotEmpty && !sym.contains('â') && !sym.contains('Ã'))
      symbol = sym;
    final c = '${data['currency_code'] ?? ''}'.trim().toUpperCase();
    if (c.isNotEmpty) code = c;
    final d = int.tryParse('${data['currency_decimals'] ?? ''}');
    if (d != null && d >= 0 && d <= 5) decimals = d;
  }
}

/// The mobile country code the admin set (Settings > Communication > Default Mobile Country Code, served with branding).
class AppRegion {
  static String dialCode = '+91';

  static void apply(Map data) {
    final raw = '${data['default_mobile_country_code'] ?? ''}'.replaceAll(
      RegExp(r'[^0-9]'),
      '',
    );
    if (raw.isNotEmpty) dialCode = '+$raw';
  }

  /// A typed mobile number as "+<code><digits>": leading zeros dropped, an already-typed code kept.
  static String withCode(String input) {
    final raw = input.trim();
    final digits = raw.replaceAll(RegExp(r'[^0-9]'), '');
    if (raw.startsWith('+')) return '+$digits';
    final cc = dialCode.replaceAll('+', '');
    final local = digits.replaceFirst(RegExp(r'^0+'), '');
    if (local.startsWith(cc) && local.length >= cc.length + 8) return '+$local';
    return '$dialCode$local';
  }
}

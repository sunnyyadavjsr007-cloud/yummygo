import 'package:flutter/material.dart';

/// Thin, stable facade kept for the many call sites that predate the aurora
/// redesign. New code should prefer [AuroraTokens] via `context`, but these
/// forwarders stay theme-aware because [foodflow] swaps its palette on
/// [foodflow.applyBrightness].
class FoodFlowTheme {
  static const Color fallbackOrange = foodflow.fallbackOrange;
  static const Color fallbackOrangeDark = foodflow.fallbackOrangeDark;
  static Color get orange => foodflow.orange;
  static Color get primaryColor => foodflow.primaryColor;
  static Color get orangeDark => foodflow.orangeDark;
  static Color get crimson => foodflow.crimson;
  static Color get ink => foodflow.ink;
  static Color get inkSoft => foodflow.inkSoft;
  static Color get muted => foodflow.muted;
  static Color get faint => foodflow.faint;
  static Color get line => foodflow.line;
  static Color get canvas => foodflow.canvas;
  static Color get warmCanvas => foodflow.warmCanvas;
  static Color get success => foodflow.success;
  static Color get danger => foodflow.danger;

  static void applyBrandColors({Color? primary, Color? secondary}) {
    foodflow.applyBrandColors(primary: primary, secondary: secondary);
  }

  static LinearGradient get brandGradient => foodflow.brandGradient;

  static BoxDecoration surface({double radius = 18, Color? color}) =>
      foodflow.surface(radius: radius, color: color);

  static BoxDecoration softSurface({double radius = 14}) =>
      foodflow.softSurface(radius: radius);

  static BoxDecoration orangeBand({double radius = 18}) =>
      foodflow.orangeBand(radius: radius);

  static Widget vegDot(bool isVeg, {double size = 16}) =>
      foodflow.vegDot(isVeg, size: size);

  static Widget ratingBadge(double rating, {bool compact = false}) =>
      foodflow.ratingBadge(rating, compact: compact);

  static Widget emptyState({
    required IconData icon,
    required String title,
    String? subtitle,
  }) =>
      foodflow.emptyState(icon: icon, title: title, subtitle: subtitle);

  static Widget sectionTitle(String title, {String? trailing}) =>
      foodflow.sectionTitle(title, trailing: trailing);
}

/// Global design palette. Colours are mutable so the app can retint on brand
/// load ([applyBrandColors]) and swap the whole neutral ramp when the effective
/// brightness changes ([applyBrightness]). Screens read these statics directly,
/// so flipping them + rebuilding the tree is enough to theme legacy screens.
// ignore: camel_case_types
class foodflow {
  static const Color fallbackOrange = Color(0xFF2563EB);
  static const Color fallbackOrangeDark = Color(0xFF1D4ED8);

  static Color orange = fallbackOrange;
  static Color primaryColor = fallbackOrange;
  static Color orangeDark = fallbackOrangeDark;

  static Brightness brightness = Brightness.light;

  // Neutral ramp + status colours — reassigned by [applyBrightness].
  static Color crimson = const Color(0xFFE5484D);
  static Color ink = const Color(0xFF0F172A);
  static Color inkSoft = const Color(0xFF334155);
  static Color muted = const Color(0xFF64748B);
  static Color faint = const Color(0xFF94A3B8);
  static Color line = const Color(0xFFE2E8F0);
  static Color canvas = Colors.white;
  static Color warmCanvas = const Color(0xFFF8FAFC);
  static Color success = const Color(0xFF059669);
  static Color danger = const Color(0xFFE5484D);

  // Customer-matched crisp glass surface tokens.
  static Color surfaceColor = Colors.white;
  static Color elevatedSurface = const Color(0xFFF8FAFC);
  static Color glassSurface = Colors.white.withOpacity(0.94);
  static Color glassBorder = const Color(0xFFE2E8F0);
  static Color scrim = const Color(0x0D0F172A);

  // Ambient glow orb tints (aligned to Customer Login ambient radial orbs).
  static Color auroraA = const Color(0xFF2563EB);
  static Color auroraB = const Color(0xFF059669);
  static Color auroraC = const Color(0xFF2563EB);

  static bool get isDark => brightness == Brightness.dark;

  static void applyBrandColors({Color? primary, Color? secondary}) {
    orange = primary ?? fallbackOrange;
    primaryColor = orange;
    orangeDark = secondary ?? fallbackOrangeDark;
  }

  /// Swap the neutral ramp + surface tokens for the given brightness. Call this
  /// from the top of the widget tree before building [MaterialApp].
  static void applyBrightness(Brightness value) {
    brightness = value;
    if (value == Brightness.dark) {
      crimson = const Color(0xFFFF5C7A);
      ink = const Color(0xFFF8FAFC);
      inkSoft = const Color(0xFFCBD5E1);
      muted = const Color(0xFF94A3B8);
      faint = const Color(0xFF64748B);
      line = const Color(0xFF283042);
      canvas = const Color(0xFF0C1017);
      warmCanvas = const Color(0xFF141A24);
      success = const Color(0xFF34D399);
      danger = const Color(0xFFFF5C7A);

      surfaceColor = const Color(0xFF141A24);
      elevatedSurface = const Color(0xFF1B2230);
      glassSurface = const Color(0xFF141A24).withOpacity(0.92);
      glassBorder = Colors.white.withOpacity(0.10);
      scrim = const Color(0x33000000);

      auroraA = orange;
      auroraB = orangeDark;
      auroraC = orange;
    } else {
      crimson = const Color(0xFFE5484D);
      ink = const Color(0xFF0F172A);
      inkSoft = const Color(0xFF334155);
      muted = const Color(0xFF64748B);
      faint = const Color(0xFF94A3B8);
      line = const Color(0xFFE2E8F0);
      canvas = Colors.white;
      warmCanvas = const Color(0xFFF8FAFC);
      success = const Color(0xFF059669);
      danger = const Color(0xFFE5484D);

      surfaceColor = Colors.white;
      elevatedSurface = const Color(0xFFF8FAFC);
      glassSurface = Colors.white.withOpacity(0.94);
      glassBorder = const Color(0xFFE2E8F0);
      scrim = const Color(0x0D0F172A);

      auroraA = orange;
      auroraB = orangeDark;
      auroraC = orange;
    }
  }

  static LinearGradient get brandGradient => LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [Color.lerp(orange, Colors.white, 0.22)!, orange],
      );

  static BoxDecoration surface({double radius = 20, Color? color}) {
    return BoxDecoration(
      color: color ?? surfaceColor,
      borderRadius: BorderRadius.circular(radius),
      border: Border.all(
        color: isDark ? glassBorder : line,
        width: 1.1,
      ),
      boxShadow: [
        BoxShadow(
          color: isDark
              ? Colors.black.withOpacity(0.32)
              : const Color(0xFF0F172A).withOpacity(0.05),
          blurRadius: 16,
          offset: const Offset(0, 6),
        ),
      ],
    );
  }

  static BoxDecoration softSurface({double radius = 16}) {
    return BoxDecoration(
      color: elevatedSurface,
      borderRadius: BorderRadius.circular(radius),
      border: Border.all(color: line, width: 1.0),
    );
  }

  static BoxDecoration orangeBand({double radius = 20}) {
    return BoxDecoration(
      gradient: brandGradient,
      borderRadius: BorderRadius.circular(radius),
      boxShadow: [
        BoxShadow(
          color: orange.withOpacity(0.28),
          blurRadius: 18,
          offset: const Offset(0, 8),
        ),
      ],
    );
  }

  static Widget vegDot(bool isVeg, {double size = 16}) {
    final color = isVeg ? success : danger;
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: surfaceColor,
        border: Border.all(color: color, width: 1.4),
        borderRadius: BorderRadius.circular(3),
      ),
      alignment: Alignment.center,
      child: Container(
        width: size * 0.48,
        height: size * 0.48,
        decoration: BoxDecoration(
          color: color,
          borderRadius: BorderRadius.circular(2),
        ),
      ),
    );
  }

  static Widget ratingBadge(double rating, {bool compact = false}) {
    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: compact ? 6 : 8,
        vertical: compact ? 3 : 4,
      ),
      decoration: BoxDecoration(
        color: success,
        borderRadius: BorderRadius.circular(5),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            rating.toStringAsFixed(1),
            style: const TextStyle(
              color: Colors.white,
              fontSize: 12,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(width: 3),
          Icon(Icons.star, size: compact ? 10 : 12, color: Colors.white),
        ],
      ),
    );
  }

  static Widget emptyState({
    required IconData icon,
    required String title,
    String? subtitle,
  }) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(28),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 82,
              height: 82,
              decoration: BoxDecoration(
                color: orange.withOpacity(0.10),
                borderRadius: BorderRadius.circular(18),
              ),
              child: Icon(icon, size: 40, color: orange),
            ),
            const SizedBox(height: 18),
            Text(
              title,
              textAlign: TextAlign.center,
              style: TextStyle(
                color: ink,
                fontSize: 18,
                fontWeight: FontWeight.w800,
              ),
            ),
            if (subtitle != null) ...[
              const SizedBox(height: 8),
              Text(
                subtitle,
                textAlign: TextAlign.center,
                style: TextStyle(
                  color: muted,
                  fontSize: 13,
                  fontWeight: FontWeight.w400,
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  static Widget sectionTitle(String title, {String? trailing}) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 22, 16, 10),
      child: Row(
        children: [
          Expanded(
            child: Text(
              title,
              style: TextStyle(
                color: ink,
                fontSize: 18,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
          if (trailing != null)
            Text(
              trailing,
              style: TextStyle(
                color: muted,
                fontSize: 12,
                fontWeight: FontWeight.w800,
              ),
            ),
        ],
      ),
    );
  }
}

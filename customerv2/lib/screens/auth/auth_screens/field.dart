part of '../auth_screens.dart';

class _Field extends StatelessWidget {
  const _Field({
    required this.controller,
    required this.hint,
    required this.icon,
    this.keyboard,
    this.obscure = false,
    this.suffix,
    this.dialCode,
  });

  /// Shown before the number (the admin's country code) on mobile-number fields.
  final String? dialCode;

  final TextEditingController controller;
  final String hint;
  final IconData icon;
  final TextInputType? keyboard;
  final bool obscure;
  final Widget? suffix;

  @override
  Widget build(BuildContext context) {
    final accent = resolveAppShellAccent(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: TextField(
        controller: controller,
        obscureText: obscure,
        keyboardType: keyboard,
        cursorColor: accent,
        style: const TextStyle(
          fontSize: 15.5,
          fontWeight: FontWeight.w600,
          color: kAuthInk,
        ),
        decoration: InputDecoration(
          hintText: hint,
          hintStyle: const TextStyle(
            color: Color(0xFF94A3B8),
            fontWeight: FontWeight.w500,
          ),
          prefixIcon: dialCode == null
              ? Icon(icon, color: accent.withValues(alpha: 0.78), size: 20)
              : Padding(
                  padding: const EdgeInsets.only(left: 14, right: 8),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        icon,
                        color: accent.withValues(alpha: 0.78),
                        size: 20,
                      ),
                      const SizedBox(width: 8),
                      Text(
                        dialCode!,
                        style: const TextStyle(
                          fontSize: 15.5,
                          fontWeight: FontWeight.w800,
                          color: kAuthInk,
                        ),
                      ),
                      const SizedBox(width: 6),
                      Container(width: 1, height: 20, color: kAuthLine),
                    ],
                  ),
                ),
          suffixIcon: suffix,
          filled: true,
          fillColor: kAuthField,
          contentPadding: const EdgeInsets.symmetric(
            vertical: 17,
            horizontal: 16,
          ),
          enabledBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: const BorderSide(color: kAuthLine),
          ),
          disabledBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: const BorderSide(color: kAuthLine),
          ),
          focusedBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: BorderSide(color: accent, width: 1.6),
          ),
        ),
      ),
    );
  }
}

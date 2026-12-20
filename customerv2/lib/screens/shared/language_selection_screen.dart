import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../providers/localization_provider.dart';
import '../auth/auth_screens.dart';
import '../../l10n/tr.dart';

/// App-Shell-matched language picker used both on first-time app startup
/// (`isOnboarding: true`) and when changing language from the Account screen.
class LanguageSelectionScreen extends StatefulWidget {
  const LanguageSelectionScreen({super.key, this.isOnboarding = false});

  final bool isOnboarding;

  @override
  State<LanguageSelectionScreen> createState() =>
      _LanguageSelectionScreenState();
}

class _LanguageSelectionScreenState extends State<LanguageSelectionScreen> {
  late String _selectedCode;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _selectedCode = context.read<LocalizationProvider>().languageCode;
  }

  Future<void> _confirm() async {
    if (_saving) return;
    setState(() => _saving = true);
    await context.read<LocalizationProvider>().selectLanguage(
      _selectedCode,
      markChosen: true,
    );
    if (!mounted) return;
    setState(() => _saving = false);
    if (!widget.isOnboarding && Navigator.of(context).canPop()) {
      Navigator.of(context).pop(true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.watch<LocalizationProvider>();
    final accent = resolveAppShellAccent(context);
    final languages = l10n.languages;

    return AuthFrame(
      title: l10n.t('lang.title', fallback: 'Choose your language'),
      subtitle: l10n.t(
        'lang.subtitle',
        fallback:
            'Select your preferred language for the app. You can change it anytime from Account.',
      ),
      icon: Icons.translate_rounded,
      useAppLogo: widget.isOnboarding,
      showBack: !widget.isOnboarding && Navigator.of(context).canPop(),
      bottomPad: 32,
      children: [
        for (final lang in languages)
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: PressScale(
              onTap: () => setState(() => _selectedCode = lang.code),
              child: AnimatedContainer(
                duration: const Duration(milliseconds: 180),
                padding: const EdgeInsets.symmetric(
                  horizontal: 15,
                  vertical: 13,
                ),
                decoration: BoxDecoration(
                  color: _selectedCode == lang.code
                      ? accent.withValues(alpha: 0.08)
                      : Colors.white,
                  borderRadius: BorderRadius.circular(18),
                  border: Border.all(
                    color: _selectedCode == lang.code ? accent : kAuthLine,
                    width: _selectedCode == lang.code ? 1.8 : 1.0,
                  ),
                  boxShadow: [
                    BoxShadow(
                      color: (_selectedCode == lang.code ? accent : kAuthInk)
                          .withValues(
                            alpha: _selectedCode == lang.code ? 0.12 : 0.04,
                          ),
                      blurRadius: 12,
                      offset: const Offset(0, 4),
                    ),
                  ],
                ),
                child: Row(
                  children: [
                    Container(
                      width: 42,
                      height: 42,
                      decoration: BoxDecoration(
                        color: _selectedCode == lang.code
                            ? accent.withValues(alpha: 0.14)
                            : kAuthField,
                        borderRadius: BorderRadius.circular(13),
                      ),
                      alignment: Alignment.center,
                      child: Text(
                        _glyphFor(lang.code),
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: _selectedCode == lang.code ? accent : kAuthInk,
                        ),
                      ),
                    ),
                    const SizedBox(width: 13),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            lang.nativeName,
                            style: TextStyle(
                              fontSize: 14.5,
                              fontWeight: FontWeight.w800,
                              color: _selectedCode == lang.code
                                  ? accent
                                  : kAuthInk,
                            ),
                          ),
                          const SizedBox(height: 1),
                          Text(
                            lang.name,
                            style: const TextStyle(
                              fontSize: 11.5,
                              fontWeight: FontWeight.w500,
                              color: kAuthSub,
                            ),
                          ),
                        ],
                      ),
                    ),
                    AnimatedContainer(
                      duration: const Duration(milliseconds: 180),
                      width: 24,
                      height: 24,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color: _selectedCode == lang.code
                            ? accent
                            : Colors.transparent,
                        border: Border.all(
                          color: _selectedCode == lang.code
                              ? accent
                              : const Color(0xFFCBD5E1),
                          width: 1.6,
                        ),
                      ),
                      child: _selectedCode == lang.code
                          ? const Icon(
                              Icons.check_rounded,
                              size: 15,
                              color: Colors.white,
                            )
                          : null,
                    ),
                  ],
                ),
              ),
            ),
          ),
        const SizedBox(height: 12),
        PressScale(
          child: Container(
            height: 50,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(16),
              boxShadow: [
                BoxShadow(
                  color: accent.withValues(alpha: 0.28),
                  blurRadius: 14,
                  offset: const Offset(0, 5),
                ),
              ],
            ),
            child: FilledButton(
              onPressed: _saving ? null : _confirm,
              style: FilledButton.styleFrom(
                backgroundColor: accent,
                elevation: 0,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(16),
                ),
              ),
              child: _saving
                  ? const SizedBox(
                      width: 20,
                      height: 20,
                      child: CircularProgressIndicator(
                        strokeWidth: 2.2,
                        color: Colors.white,
                      ),
                    )
                  : Text(
                      widget.isOnboarding
                          ? l10n.t('lang.continue', fallback: tr('Continue'))
                          : l10n.t('lang.save', fallback: tr('Save language')),
                      style: const TextStyle(
                        fontSize: 14.5,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
            ),
          ),
        ),
      ],
    );
  }

  String _glyphFor(String code) => switch (code) {
    'hi' => 'अ',
    'ur' => 'اُ',
    'ar' => 'ع',
    'es' => 'Ñ',
    _ => 'Aa',
  };
}

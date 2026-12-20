import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../models/app_branding.dart';
import '../../providers/auth_provider.dart';
import '../../services/app_branding_service.dart';
import '../../services/firebase_phone_auth_service.dart';
import '../../theme/foodflow_theme.dart';
import '../../utils/phone_number_utils.dart';
import '../../widgets/aurora/aurora.dart';
import 'a1paso_auth_widgets.dart';
import 'otp_verification_screen.dart';
import 'register_screen.dart';
import '../driver/background_location_disclosure_screen.dart';

String appText(String value) => value;

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _phoneController = TextEditingController();
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();
  final FirebasePhoneAuthService _firebasePhoneAuthService =
      FirebasePhoneAuthService();

  AppBranding _branding = AppBranding.fallback();
  bool _isLoadingBranding = true;
  bool _isSendingOtp = false;
  bool _usePasswordLogin = false;
  bool _isPasswordVisible = false;
  String? _inlineError;

  String get _countryCode => _branding.defaultMobileCountryCode;

  @override
  void initState() {
    super.initState();
    _loadBranding();
  }

  @override
  void dispose() {
    _phoneController.dispose();
    _emailController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _loadBranding() async {
    final branding = await AppBrandingService.instance.loadBranding();
    if (!mounted) return;
    setState(() {
      _branding = branding;
      _isLoadingBranding = false;
    });
  }

  String _normalizedPhone() {
    return PhoneNumberUtils.normalizeMobile(
      _phoneController.text,
      countryCode: _countryCode,
      log: true,
    ).normalizedNumber;
  }

  Future<void> _continueWithPhone() async {
    if (_isSendingOtp) return;
    setState(() => _inlineError = null);
    if (!_formKey.currentState!.validate()) return;

    setState(() => _isSendingOtp = true);
    try {
      final latestBranding = await AppBrandingService.instance.loadBranding(
        forceRefresh: true,
      );
      if (!mounted) return;
      setState(() => _branding = latestBranding);

      final authProvider = context.read<AuthProvider>();
      final phone = _normalizedPhone();
      final status = await authProvider.getPhoneStatus(
        phone: phone,
        role: 'driver',
      );

      if (!mounted) return;

      if (status == null) {
        _showMessage(
          authProvider.error ??
              appText('Unable to validate your mobile number.'),
          isError: true,
        );
        return;
      }

      if (status['exists'] == true) {
        if (status['matches_role'] == false) {
          _showMessage(
            appText(
              'This mobile number is not registered for a driver account.',
            ),
            isError: true,
          );
          return;
        }

        await _sendOtpAndOpenVerification(
          phone: phone,
          flow: 'login',
        );
        return;
      }

      await Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => RegisterScreen(initialPhone: phone),
        ),
      );
    } catch (error) {
      if (!mounted) return;
      _showMessage(
        error.toString().replaceFirst('Exception: ', ''),
        isError: true,
      );
    } finally {
      if (mounted) setState(() => _isSendingOtp = false);
    }
  }

  Future<void> _loginWithPassword() async {
    if (_isSendingOtp) return;
    setState(() => _inlineError = null);
    if (!_formKey.currentState!.validate()) return;

    final authProvider = context.read<AuthProvider>();
    final success = await authProvider.login(
      email: _emailController.text.trim(),
      password: _passwordController.text,
      role: 'driver',
    );
    if (!mounted) return;
    if (!success) {
      _showMessage(
        authProvider.error?.replaceFirst('Exception: ', '') ??
            appText('Login failed'),
        isError: true,
      );
      return;
    }
    if (!await _ensureDriverLocationDisclosureAccepted(authProvider)) return;

    Navigator.pushNamedAndRemoveUntil(
      context,
      '/driver/dashboard',
      (_) => false,
    );
  }

  Future<bool> _ensureDriverLocationDisclosureAccepted(
    AuthProvider authProvider,
  ) async {
    final accepted = await BackgroundLocationDisclosureScreen.ensureAccepted(
      context,
    );
    if (accepted) return true;

    await authProvider.logout();
    if (!mounted) return false;
    _showMessage(
      appText('Background location consent is required for driver deliveries.'),
      isError: true,
    );
    return false;
  }

  void _submitLogin() {
    if (_usePasswordLogin) {
      _loginWithPassword();
    } else {
      _continueWithPhone();
    }
  }

  Future<Map<String, dynamic>?> _sendOtpAndOpenVerification({
    required String phone,
    required String flow,
  }) async {
    final authProvider = context.read<AuthProvider>();
    String? firebaseVerificationId;

    if (_branding.usesFirebasePhoneAuth) {
      firebaseVerificationId = await _firebasePhoneAuthService.sendOtp(
        phone: phone,
        countryCode: _countryCode,
      );
    } else {
      final sent = await authProvider.sendLoginOtp(
        phone: phone,
        flow: flow,
        role: 'driver',
      );

      if (!mounted) return null;

      if (!sent) {
        _showMessage(
          authProvider.error ?? appText('Failed to send OTP'),
          isError: true,
        );
        return null;
      }
    }

    if (!mounted) return null;

    final result = await Navigator.of(context).push<Map<String, dynamic>>(
      MaterialPageRoute(
        builder: (_) => OtpVerificationScreen(
          phoneNumber: phone,
          countryCode: _countryCode,
          appName: _branding.displayName,
          role: 'driver',
          flow: flow,
          useFirebasePhoneAuth: _branding.usesFirebasePhoneAuth,
          otpServiceProvider: _branding.resolvedOtpServiceProvider,
          initialFirebaseVerificationId: firebaseVerificationId,
        ),
      ),
    );

    return result;
  }

  Widget _tab(String label, bool passwordMode) {
    final on = _usePasswordLogin == passwordMode;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() {
          _usePasswordLogin = passwordMode;
          _inlineError = null;
        }),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.symmetric(vertical: 12),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: on ? foodflow.surfaceColor : Colors.transparent,
            borderRadius: BorderRadius.circular(13),
            boxShadow: on
                ? [
                    BoxShadow(
                      color: Colors.black.withOpacity(0.07),
                      blurRadius: 8,
                      offset: const Offset(0, 2),
                    ),
                  ]
                : null,
          ),
          child: Text(
            label,
            style: TextStyle(
              fontWeight: FontWeight.w700,
              fontSize: 13.5,
              color: on ? foodflow.ink : foodflow.muted,
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final accent = foodflow.orange;
    final logoUrl = _branding.preferredLogoUrl;

    return DriverAuthFrame(
      title: 'Welcome back',
      subtitle: 'Sign in to manage your deliveries, shifts and earnings.',
      showBack: Navigator.of(context).canPop(),
      badgeLabel: _branding.displayName.isNotEmpty
          ? '${_branding.displayName} Partner'
          : 'Driver Partner',
      logoUrl: logoUrl,
      icon: Icons.two_wheeler_rounded,
      children: [
        // Customer-Login-matched segmented tab pill
        Container(
          padding: const EdgeInsets.all(4),
          margin: const EdgeInsets.only(bottom: 20),
          decoration: BoxDecoration(
            color: foodflow.elevatedSurface,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: foodflow.line.withOpacity(0.6)),
          ),
          child: Row(
            children: [
              _tab('Phone OTP', false),
              _tab('Email & password', true),
            ],
          ),
        ),
        Form(
          key: _formKey,
          child: driverStepSwitcher(
            _usePasswordLogin
                ? Column(
                    key: const ValueKey('password-login'),
                    children: [
                      DriverAuthField(
                        controller: _emailController,
                        hint: 'Email address',
                        icon: Icons.mail_outline_rounded,
                        keyboard: TextInputType.emailAddress,
                        textInputAction: TextInputAction.next,
                        validator: (value) {
                          final email = value?.trim() ?? '';
                          if (!RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$')
                              .hasMatch(email)) {
                            return 'Enter a valid email address.';
                          }
                          return null;
                        },
                      ),
                      DriverAuthField(
                        controller: _passwordController,
                        hint: 'Password',
                        icon: Icons.lock_outline_rounded,
                        obscure: !_isPasswordVisible,
                        textInputAction: TextInputAction.done,
                        onFieldSubmitted: (_) => _loginWithPassword(),
                        suffix: IconButton(
                          tooltip: _isPasswordVisible
                              ? 'Hide password'
                              : 'Show password',
                          onPressed: () => setState(
                            () => _isPasswordVisible = !_isPasswordVisible,
                          ),
                          icon: Icon(
                            _isPasswordVisible
                                ? Icons.visibility_outlined
                                : Icons.visibility_off_outlined,
                            color: foodflow.faint,
                            size: 21,
                          ),
                        ),
                        validator: (value) => (value ?? '').isEmpty
                            ? 'Enter your password.'
                            : null,
                      ),
                    ],
                  )
                : KeyedSubtree(
                    key: const ValueKey('phone-login'),
                    child: DriverAuthField(
                      controller: _phoneController,
                      hint: 'Mobile number',
                      icon: Icons.phone_iphone_rounded,
                      keyboard: TextInputType.phone,
                      textInputAction: TextInputAction.done,
                      onFieldSubmitted: (_) => _continueWithPhone(),
                      dialCode: _countryCode,
                      validator: (value) => PhoneNumberUtils.validateIndianMobile(
                        value,
                        countryCode: _countryCode,
                      ),
                    ),
                  ),
          ),
        ),
        if (_inlineError != null && _inlineError!.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 14),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(
                  Icons.error_outline_rounded,
                  color: foodflow.danger,
                  size: 18,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    _inlineError!,
                    style: TextStyle(color: foodflow.danger, fontSize: 13),
                  ),
                ),
              ],
            ),
          ),
        const SizedBox(height: 6),
        Consumer<AuthProvider>(
          builder: (context, auth, _) {
            final busy = auth.isLoading || _isLoadingBranding || _isSendingOtp;
            return GlassButton(
              label: _usePasswordLogin ? appText('Sign in') : appText('Send code'),
              loading: busy,
              onPressed: busy ? null : _submitLogin,
            );
          },
        ),
        const SizedBox(height: 18),
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Text(
              'New to the driver portal?',
              style: TextStyle(color: foodflow.muted, fontSize: 13),
            ),
            TextButton(
              onPressed: () => Navigator.pushNamed(context, '/register'),
              child: Text(
                'Create an account',
                style: TextStyle(
                  color: accent,
                  fontWeight: FontWeight.w700,
                  fontSize: 13.5,
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),
        const _TermsText(),
      ],
    );
  }

  void _showMessage(String message, {bool isError = false}) {
    if (isError && mounted) {
      setState(() => _inlineError = message);
    }
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(appText(message)),
        backgroundColor: isError ? foodflow.danger : foodflow.orange,
      ),
    );
  }
}

class _TermsText extends StatelessWidget {
  const _TermsText();

  @override
  Widget build(BuildContext context) {
    return Text.rich(
      TextSpan(
        text: 'By continuing, you agree to our ',
        style: TextStyle(
          color: foodflow.muted,
          fontSize: 12,
          height: 1.5,
        ),
        children: [
          TextSpan(
            text: 'Terms of Service',
            style: TextStyle(
              color: foodflow.orange,
              fontWeight: FontWeight.w700,
            ),
            recognizer: TapGestureRecognizer()
              ..onTap = () => Navigator.pushNamed(context, '/driver/legal'),
          ),
          const TextSpan(text: ' and '),
          TextSpan(
            text: 'Privacy Policy',
            style: TextStyle(
              color: foodflow.orange,
              fontWeight: FontWeight.w700,
            ),
            recognizer: TapGestureRecognizer()
              ..onTap = () => Navigator.pushNamed(context, '/driver/legal'),
          ),
          const TextSpan(text: '.'),
        ],
      ),
      textAlign: TextAlign.center,
    );
  }
}

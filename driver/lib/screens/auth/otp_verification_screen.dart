import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:sms_autofill/sms_autofill.dart';

import '../../providers/auth_provider.dart';
import '../../services/firebase_phone_auth_service.dart';
import '../../theme/foodflow_theme.dart';
import '../../widgets/aurora/aurora.dart';
import 'a1paso_auth_widgets.dart';
import '../driver/background_location_disclosure_screen.dart';

String appText(String value) => value;

class OtpVerificationScreen extends StatefulWidget {
  const OtpVerificationScreen({
    super.key,
    required this.phoneNumber,
    required this.countryCode,
    required this.appName,
    required this.role,
    this.flow = 'login',
    this.useFirebasePhoneAuth = false,
    this.otpServiceProvider = '',
    this.initialFirebaseVerificationId,
  });

  final String phoneNumber;
  final String countryCode;
  final String appName;
  final String role;
  final String flow;
  final bool useFirebasePhoneAuth;
  final String otpServiceProvider;
  final String? initialFirebaseVerificationId;

  @override
  State<OtpVerificationScreen> createState() => _OtpVerificationScreenState();
}

class _OtpVerificationScreenState extends State<OtpVerificationScreen>
    with CodeAutoFill {
  final _otpController = TextEditingController();
  final _otpFocusNode = FocusNode();
  final FirebasePhoneAuthService _firebasePhoneAuthService =
      FirebasePhoneAuthService();

  Timer? _timer;
  int _secondsRemaining = 30;
  String _otp = '';
  String? _firebaseVerificationId;
  bool _autoSubmittedOtp = false;
  String? _inlineError;

  int get _otpLength {
    if (widget.useFirebasePhoneAuth) return 6;
    return widget.otpServiceProvider.trim().toLowerCase() == 'msg91' ? 4 : 6;
  }

  @override
  void initState() {
    super.initState();
    _firebaseVerificationId = widget.initialFirebaseVerificationId;
    _startTimer();
    listenForCode();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _otpFocusNode.requestFocus();
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _otpController.dispose();
    _otpFocusNode.dispose();
    cancel();
    super.dispose();
  }

  @override
  void codeUpdated() {
    final autoFilledOtp = code?.replaceAll(RegExp(r'\D'), '') ?? '';
    if (autoFilledOtp.isEmpty || !mounted) return;

    final normalizedOtp = autoFilledOtp.length > _otpLength
        ? autoFilledOtp.substring(0, _otpLength)
        : autoFilledOtp;
    _setOtp(normalizedOtp);

    if (_otp.length == _otpLength && !_autoSubmittedOtp) {
      _autoSubmittedOtp = true;
      _verifyOtp();
    }
  }

  void _startTimer() {
    _timer?.cancel();
    _secondsRemaining = 30;
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (!mounted) return;
      if (_secondsRemaining == 0) {
        timer.cancel();
        return;
      }
      setState(() => _secondsRemaining -= 1);
    });
  }

  void _setOtp(String value) {
    final digits = value.replaceAll(RegExp(r'\D'), '');
    final normalized =
        digits.length > _otpLength ? digits.substring(0, _otpLength) : digits;
    setState(() {
      _inlineError = null;
      _autoSubmittedOtp = false;
      _otp = normalized;
      if (_otpController.text != normalized) {
        _otpController.value = TextEditingValue(
          text: normalized,
          selection: TextSelection.collapsed(offset: normalized.length),
        );
      }
    });
  }

  Future<void> _verifyOtp() async {
    if (_otp.length < _otpLength) {
      _showMessage(
        appText('Enter the OTP sent to your mobile number.'),
        isError: true,
      );
      return;
    }

    setState(() => _inlineError = null);
    final authProvider = context.read<AuthProvider>();
    Map<String, dynamic>? result;

    if (widget.useFirebasePhoneAuth) {
      if ((_firebaseVerificationId ?? '').isEmpty) {
        _showMessage(
          appText('Please resend the OTP and try again.'),
          isError: true,
        );
        return;
      }

      try {
        final firebaseIdToken = await _firebasePhoneAuthService.verifySmsCode(
          verificationId: _firebaseVerificationId!,
          smsCode: _otp,
        );

        if (widget.flow == 'signup') {
          result = await authProvider.verifyFirebasePhone(
            phone: widget.phoneNumber,
            firebaseIdToken: firebaseIdToken,
            flow: widget.flow,
            role: widget.role,
          );
        } else {
          final success = await authProvider.loginWithPhone(
            phone: widget.phoneNumber,
            firebaseIdToken: firebaseIdToken,
            role: widget.role,
          );

          if (!mounted) return;

          if (!success) {
            _showMessage(
              authProvider.error ?? appText('OTP verification failed'),
              isError: true,
            );
            return;
          }
        }

        if (!mounted) return;

        if (widget.flow == 'signup' && result == null) {
          _showMessage(
            authProvider.error ?? appText('OTP verification failed'),
            isError: true,
          );
          return;
        }
      } catch (error) {
        if (!mounted) return;
        _showMessage(
          error.toString().replaceFirst('Exception: ', ''),
          isError: true,
        );
        return;
      }
    } else {
      result = await authProvider.verifyOtp(
        phone: widget.phoneNumber,
        otp: _otp,
        flow: widget.flow,
        role: widget.role,
      );

      if (!mounted) return;

      if (result == null) {
        _showMessage(
          authProvider.error ?? appText('OTP verification failed'),
          isError: true,
        );
        return;
      }
    }

    if (widget.flow == 'signup') {
      Navigator.of(context).pop(result);
      return;
    }

    if (!authProvider.canUseCurrentApp || !authProvider.isDriver) {
      await authProvider.logout();
      if (!mounted) return;
      _showMessage(
        appText('This mobile number is not linked to a driver account.'),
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
    if (widget.role != 'driver') return true;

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

  Future<void> _resendOtp() async {
    final authProvider = context.read<AuthProvider>();
    if (widget.useFirebasePhoneAuth) {
      try {
        final verificationId = await _firebasePhoneAuthService.sendOtp(
          phone: widget.phoneNumber,
          countryCode: widget.countryCode,
        );

        if (!mounted) return;

        setState(() {
          _firebaseVerificationId = verificationId;
          _autoSubmittedOtp = false;
          _otp = '';
          _otpController.clear();
        });
      } catch (error) {
        if (!mounted) return;
        _showMessage(
          error.toString().replaceFirst('Exception: ', ''),
          isError: true,
        );
        return;
      }
    } else {
      final success = await authProvider.sendLoginOtp(
        phone: widget.phoneNumber,
        flow: widget.flow,
        role: widget.role,
      );

      if (!mounted) return;

      if (!success) {
        _showMessage(
          authProvider.error ?? appText('Failed to resend OTP'),
          isError: true,
        );
        return;
      }

      setState(() {
        _autoSubmittedOtp = false;
        _otp = '';
        _otpController.clear();
      });
    }

    _startTimer();
    listenForCode();
    _otpFocusNode.requestFocus();
    _showMessage(appText('A new OTP has been sent.'));
  }

  String get _formattedPhone {
    final countryDigits = widget.countryCode.replaceAll(RegExp(r'\D'), '');
    final allDigits = widget.phoneNumber.replaceAll(RegExp(r'\D'), '');
    final localDigits = countryDigits.isNotEmpty &&
            allDigits.startsWith(countryDigits) &&
            allDigits.length > countryDigits.length
        ? allDigits.substring(countryDigits.length)
        : allDigits;

    if (localDigits.length == 10) {
      return '${widget.countryCode} ${localDigits.substring(0, 2)} ${localDigits.substring(2, 6)} ${localDigits.substring(6)}';
    }
    if (localDigits.length > 6) {
      return '${widget.countryCode} ${localDigits.substring(0, 3)} ${localDigits.substring(3, 6)} ${localDigits.substring(6)}';
    }
    return '${widget.countryCode} $localDigits'.trim();
  }

  @override
  Widget build(BuildContext context) {
    final accent = foodflow.orange;
    final ready = _secondsRemaining <= 0;

    return DriverAuthFrame(
      title: '$_otpLength-digit code',
      subtitle:
          'To confirm your phone number, enter the OTP we sent to $_formattedPhone',
      badgeLabel: widget.appName.isNotEmpty
          ? '${widget.appName} Partner'
          : 'Driver Partner',
      icon: Icons.verified_user_rounded,
      useAppLogo: false,
      onBack: () => Navigator.pop(context),
      children: [
        Align(
          alignment: Alignment.centerLeft,
          child: TextButton.icon(
            style: TextButton.styleFrom(
              padding: EdgeInsets.zero,
              minimumSize: const Size(0, 30),
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
            ),
            onPressed: () => Navigator.pop(context),
            icon: Icon(Icons.edit_outlined, size: 15, color: accent),
            label: Text(
              'Change number',
              style: TextStyle(
                color: accent,
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ),
        const SizedBox(height: 16),
        DriverOtpBoxes(
          controller: _otpController,
          focusNode: _otpFocusNode,
          length: _otpLength,
          onChanged: _setOtp,
          onCompleted: () {
            if (!context.read<AuthProvider>().isLoading) {
              _verifyOtp();
            }
          },
        ),
        const SizedBox(height: 18),
        if (_inlineError != null && _inlineError!.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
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
        Center(
          child: TextButton(
            onPressed: ready ? _resendOtp : null,
            child: Text(
              ready
                  ? 'Re-send code'
                  : 'Re-send code in ${_secondsRemaining}s',
              style: TextStyle(
                fontSize: 13.5,
                fontWeight: FontWeight.w700,
                color: ready ? accent : foodflow.muted,
              ),
            ),
          ),
        ),
        const SizedBox(height: 10),
        Consumer<AuthProvider>(
          builder: (context, auth, _) {
            return GlassButton(
              label: widget.flow == 'signup'
                  ? appText('Verify & continue')
                  : appText('Verify & sign in'),
              loading: auth.isLoading,
              onPressed: auth.isLoading ? null : _verifyOtp,
            );
          },
        ),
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

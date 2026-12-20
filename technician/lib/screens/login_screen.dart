import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../session.dart';
import '../theme.dart';
import '../widgets/auth_kit.dart';

String _mask(String phone) {
  final p = phone.replaceAll(RegExp(r'\s'), '');
  return p.length <= 5
      ? p
      : '${p.substring(0, 3)}****${p.substring(p.length - 2)}';
}

/// Sign in with email/phone + password, or a code sent to the phone. There is no sign-up here: a technician is
/// added by their service provider, and signs in with the account they already have.
class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _email = TextEditingController();
  final _pass = TextEditingController();
  final _phone = TextEditingController();
  final _otp = TextEditingController();
  bool _useOtp = false;
  bool _otpSent = false;
  bool _hide = true;

  @override
  void dispose() {
    _email.dispose();
    _pass.dispose();
    _phone.dispose();
    _otp.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final s = context.read<Session>();
    if (_useOtp) {
      final phone = s.withCode(_phone.text);
      if (!_otpSent) {
        if (await s.sendOtp(phone) && mounted) setState(() => _otpSent = true);
        return;
      }
      await s.verifyOtp(
        phone,
        _otp.text.trim(),
      ); // success swaps this screen for the home screen
    } else {
      await s.loginWithPassword(_email.text, _pass.text);
    }
  }

  Widget _tab(String label, bool otp) {
    final on = _useOtp == otp;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() {
          _useOtp = otp;
          _otpSent = false;
          _otp.clear();
          context.read<Session>().error = null;
        }),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.symmetric(vertical: 12),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: on ? Colors.white : Colors.transparent,
            borderRadius: BorderRadius.circular(13),
            boxShadow: on
                ? [
                    BoxShadow(
                      color: Colors.black.withValues(alpha: .07),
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
              fontSize: 14,
              color: on ? Brand.ink : Brand.muted,
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Session>();

    if (_useOtp && _otpSent) {
      return authStepSwitcher(
        AuthFrame(
          key: const ValueKey('otp'),
          title: '${s.otpLength}-digit code',
          subtitle:
              'To confirm your phone number, please enter the OTP we sent to ${_mask(s.withCode(_phone.text))}',
          onBack: () => setState(() {
            _otpSent = false;
            _otp.clear();
          }),
          children: [
            OtpBoxes(
              length: s.otpLength,
              controller: _otp,
              onCompleted: s.busy ? null : _submit,
            ),
            const SizedBox(height: 18),
            ErrorText(s.error),
            ResendCode(
              onResend: () async => s.sendOtp(s.withCode(_phone.text)),
            ),
            const SizedBox(height: 10),
            PrimaryButton(
              label: 'Verify & sign in',
              onTap: _submit,
              busy: s.busy,
            ),
          ],
        ),
      );
    }

    return authStepSwitcher(
      AuthFrame(
        key: const ValueKey('form'),
        title: 'Welcome back',
        subtitle:
            'Sign in to see your jobs, update their progress and finish them.',
        children: [
          Container(
            padding: const EdgeInsets.all(4),
            margin: const EdgeInsets.only(bottom: 20),
            decoration: BoxDecoration(
              color: const Color(0xFFF8FAFC),
              borderRadius: BorderRadius.circular(16),
            ),
            child: Row(
              children: [
                _tab('Email & password', false),
                _tab('Phone OTP', true),
              ],
            ),
          ),
          if (!_useOtp) ...[
            AuthField(
              controller: _email,
              hint: 'Email or phone',
              icon: Icons.mail_outline_rounded,
              keyboard: TextInputType.emailAddress,
            ),
            AuthField(
              controller: _pass,
              hint: 'Password',
              icon: Icons.lock_outline_rounded,
              obscure: _hide,
              suffix: IconButton(
                icon: Icon(
                  _hide
                      ? Icons.visibility_off_outlined
                      : Icons.visibility_outlined,
                  color: const Color(0xFF9396B0),
                  size: 21,
                ),
                onPressed: () => setState(() => _hide = !_hide),
              ),
            ),
          ] else
            AuthField(
              controller: _phone,
              hint: 'Mobile number',
              icon: Icons.phone_iphone_rounded,
              keyboard: TextInputType.phone,
              dialCode: s.dialCode,
            ),
          ErrorText(s.error),
          const SizedBox(height: 6),
          PrimaryButton(
            label: _useOtp ? 'Send code' : 'Sign in',
            onTap: _submit,
            busy: s.busy,
          ),
          const SizedBox(height: 18),
          const Center(
            child: Text(
              'New technician? Ask your service provider to add your account.',
              textAlign: TextAlign.center,
              style: TextStyle(color: Brand.muted, fontSize: 12.5),
            ),
          ),
        ],
      ),
    );
  }
}

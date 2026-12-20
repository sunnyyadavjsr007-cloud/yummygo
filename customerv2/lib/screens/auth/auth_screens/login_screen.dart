part of '../auth_screens.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _emailCtrl = TextEditingController();
  final _passCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _otpCtrl = TextEditingController();
  bool _useOtp = false;
  bool _otpSent = false;
  bool _hide = true;

  @override
  void dispose() {
    _emailCtrl.dispose();
    _passCtrl.dispose();
    _phoneCtrl.dispose();
    _otpCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final auth = context.read<AuthProvider>();
    bool ok = false;
    if (_useOtp) {
      if (!_otpSent) {
        final phone = AppRegion.withCode(_phoneCtrl.text);
        // An unknown number goes straight to sign-up instead of getting a login code.
        if (await auth.phoneRegistered(phone) == false) {
          if (!mounted) return;
          final created = await Navigator.of(context).push<bool>(
            MaterialPageRoute(
              builder: (_) => RegisterScreen(initialPhone: _phoneCtrl.text),
            ),
          );
          if (created == true && mounted) Navigator.of(context).pop(true);
          return;
        }
        ok = await auth.sendOtp(phone);
        if (ok && mounted) setState(() => _otpSent = true);
        return;
      }
      ok = await auth.verifyOtp(
        AppRegion.withCode(_phoneCtrl.text),
        _otpCtrl.text.trim(),
      );
    } else {
      ok = await auth.loginWithPassword(_emailCtrl.text.trim(), _passCtrl.text);
    }
    if (ok && mounted) Navigator.of(context).pop(true);
  }

  Widget _tab(String label, bool otp) {
    final on = _useOtp == otp;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() {
          _useOtp = otp;
          _otpSent = false;
          _otpCtrl.clear();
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
              color: on ? kAuthInk : kAuthSub,
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();

    // Step 2 of the phone flow: the 6-digit code.
    if (_useOtp && _otpSent) {
      return authStepSwitcher(
        AuthFrame(
          key: const ValueKey('otp'),
          title: tr('{0}-digit code', [auth.otpLength]),
          subtitle:
              tr('To confirm your phone number, please enter the OTP we sent to {0}', [_mask(AppRegion.withCode(_phoneCtrl.text))]),
          onBack: () => setState(() {
            _otpSent = false;
            _otpCtrl.clear();
          }),
          children: [
            OtpBoxes(
              length: auth.otpLength,
              controller: _otpCtrl,
              onCompleted: auth.loading ? null : _submit,
            ),
            const SizedBox(height: 18),
            _ErrorText(auth.error),
            _Resend(
              onResend: () async {
                await auth.sendOtp(AppRegion.withCode(_phoneCtrl.text));
              },
            ),
            const SizedBox(height: 10),
            _PrimaryButton(
              label: tr('Verify & sign in'),
              onTap: _submit,
              busy: auth.loading,
            ),
          ],
        ),
      );
    }

    return authStepSwitcher(
      AuthFrame(
        key: const ValueKey('form'),
        title: tr('Welcome back'),
        subtitle: tr('Sign in to manage your orders, addresses and wallet.'),
        showBack: Navigator.of(context).canPop(),
        children: [
          Container(
            padding: const EdgeInsets.all(4),
            margin: const EdgeInsets.only(bottom: 20),
            decoration: BoxDecoration(
              color: kAuthField,
              borderRadius: BorderRadius.circular(16),
            ),
            child: Row(
              children: [
                _tab(tr('Email & password'), false),
                _tab(tr('Phone OTP'), true),
              ],
            ),
          ),
          if (!_useOtp) ...[
            _Field(
              controller: _emailCtrl,
              hint: tr('Email or phone'),
              icon: Icons.mail_outline_rounded,
              keyboard: TextInputType.emailAddress,
            ),
            _Field(
              controller: _passCtrl,
              hint: tr('Password'),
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
            _Field(
              controller: _phoneCtrl,
              hint: tr('Mobile number'),
              icon: Icons.phone_iphone_rounded,
              keyboard: TextInputType.phone,
              dialCode: AppRegion.dialCode,
            ),
          _ErrorText(auth.error),
          const SizedBox(height: 6),
          _PrimaryButton(
            label: _useOtp ? tr('Send code') : tr('Sign in'),
            onTap: _submit,
            busy: auth.loading,
          ),
          const SizedBox(height: 18),
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Text(
                tr('New here?'),
                style: TextStyle(color: kAuthSub, fontSize: 13),
              ),
              TextButton(
                onPressed: () async {
                  final created = await Navigator.of(context).push<bool>(
                    MaterialPageRoute(builder: (_) => const RegisterScreen()),
                  );
                  if (created == true && context.mounted) {
                    Navigator.of(context).pop(true);
                  }
                },
                child: Text(
                  tr('Create an account'),
                  style: TextStyle(
                    color: resolveAppShellAccent(context),
                    fontWeight: FontWeight.w700,
                    fontSize: 13.5,
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

part of '../auth_screens.dart';

class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key, this.initialPhone});

  /// Number typed on the login screen, so the user does not type it twice.
  final String? initialPhone;

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _phone = TextEditingController();
  final _pass = TextEditingController();
  final _otp = TextEditingController();
  bool _otpSent = false;
  bool _hide = true;

  @override
  void initState() {
    super.initState();
    _phone.text = widget.initialPhone ?? '';
  }

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    _phone.dispose();
    _pass.dispose();
    _otp.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final auth = context.read<AuthProvider>();
    final phone = AppRegion.withCode(_phone.text);
    if (!_otpSent) {
      if (_name.text.trim().isEmpty ||
          _email.text.trim().isEmpty ||
          phone.isEmpty ||
          _pass.text.length < 6) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              tr('Fill in name, email, phone and a password of at least 6 characters.'),
            ),
          ),
        );
        return;
      }
      final sent = await auth.sendSignupOtp(phone);
      if (sent && mounted) setState(() => _otpSent = true);
      return;
    }
    if (_otp.text.trim().length < auth.otpLength) return;
    final token = await auth.verifySignupOtp(phone, _otp.text.trim());
    if (token == null) return;
    final ok = await auth.register(
      name: _name.text.trim(),
      email: _email.text.trim(),
      phone: phone,
      password: _pass.text,
      verifiedPhoneToken: token,
    );
    if (ok && mounted) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();

    if (_otpSent) {
      return authStepSwitcher(
        AuthFrame(
          key: const ValueKey('otp'),
          title: tr('{0}-digit code', [auth.otpLength]),
          subtitle:
              tr('To confirm your phone number, please enter the OTP we sent to {0}', [_mask(AppRegion.withCode(_phone.text))]),
          onBack: () => setState(() {
            _otpSent = false;
            _otp.clear();
          }),
          children: [
            OtpBoxes(
              length: auth.otpLength,
              controller: _otp,
              onCompleted: auth.loading ? null : _submit,
            ),
            const SizedBox(height: 18),
            _ErrorText(auth.error),
            _Resend(
              onResend: () async {
                await auth.sendSignupOtp(AppRegion.withCode(_phone.text));
              },
            ),
            const SizedBox(height: 10),
            _PrimaryButton(
              label: tr('Verify & create account'),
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
        title: tr('Create account'),
        subtitle:
            tr('A few details and we will text you a code to confirm your number.'),
        children: [
          _Field(
            controller: _name,
            hint: tr('Full name'),
            icon: Icons.person_outline_rounded,
          ),
          _Field(
            controller: _email,
            hint: tr('Email'),
            icon: Icons.mail_outline_rounded,
            keyboard: TextInputType.emailAddress,
          ),
          _Field(
            controller: _phone,
            hint: tr('Mobile number'),
            icon: Icons.phone_iphone_rounded,
            keyboard: TextInputType.phone,
            dialCode: AppRegion.dialCode,
          ),
          _Field(
            controller: _pass,
            hint: tr('Password (6+ characters)'),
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
          _ErrorText(auth.error),
          const SizedBox(height: 6),
          _PrimaryButton(label: tr('Continue'), onTap: _submit, busy: auth.loading),
          const SizedBox(height: 18),
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Text(
                tr('Already have an account?'),
                style: TextStyle(color: kAuthSub, fontSize: 15),
              ),
              TextButton(
                onPressed: () => Navigator.of(context).maybePop(),
                child: Text(
                  tr('Sign in'),
                  style: TextStyle(
                    color: kAuthIndigo,
                    fontWeight: FontWeight.w700,
                    fontSize: 15,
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

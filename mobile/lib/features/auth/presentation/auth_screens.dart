import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/utils/phone.dart';
import 'package:albahar_customer/core/utils/validators.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/core/widgets/app_text_field.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/dirty_form_guard.dart';
import 'package:albahar_customer/core/widgets/language_switch.dart';
import 'package:albahar_customer/core/widgets/otp_code_input.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/auth/data/auth_repository.dart';
import 'package:albahar_customer/features/auth/domain/auth_models.dart';
import 'package:albahar_customer/features/auth/presentation/require_auth.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/profile/presentation/state/profile_providers.dart';
import 'package:albahar_customer/features/support/presentation/cms_page_screen.dart';
import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

@immutable
class OtpArgs {
  const OtpArgs({required this.phone, required this.result, this.from, this.purpose = 'login'});
  final String phone;
  final OtpRequestResult result;
  final String? from;
  final String purpose;
}

@immutable
class RegisterArgs {
  const RegisterArgs({required this.phone, required this.registrationToken, this.from});
  final String phone;
  final String registrationToken;
  final String? from;
}

String _q(String? from) => from == null ? '' : '?from=${Uri.encodeComponent(from)}';

/// Shared frame for the auth flow: brand mark, title, scrollable form, and the language switch (a customer can change the
/// language here, before signing in, without losing what they typed).
class _AuthScaffold extends StatelessWidget {
  const _AuthScaffold({
    required this.title,
    required this.subtitle,
    required this.children,
    this.showBack = true,
    this.guard,
  });

  final String title;
  final String subtitle;
  final List<Widget> children;
  final bool showBack;

  /// Wraps the screen (used to confirm before discarding typed input).
  final Widget Function(Widget child)? guard;

  @override
  Widget build(BuildContext context) {
    final screen = Scaffold(
      appBar: AppBar(automaticallyImplyLeading: showBack, actions: const [LanguageSwitch(), Gap(AppSpace.sm)]),
      body: SafeArea(
        child: LanguageTransition(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.xs, AppSpace.lg, AppSpace.xl),
            child: ContentWidth(
              maxWidth: 480,
              child: AutofillGroup(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Center(child: BrandMark(size: 0.8)),
                    const Gap(AppSpace.xl),
                    Semantics(header: true, child: Text(title, style: context.text.headlineLarge)),
                    const Gap(AppSpace.xs),
                    Text(subtitle, style: context.text.bodyMedium?.copyWith(color: context.palette.muted)),
                    const Gap(AppSpace.lg),
                    ...children,
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
    return guard == null ? screen : guard!(screen);
  }
}

/// Step 1 — phone number. One flow for sign-in and registration.
class PhoneLoginScreen extends ConsumerStatefulWidget {
  const PhoneLoginScreen({super.key, this.from});
  final String? from;

  @override
  ConsumerState<PhoneLoginScreen> createState() => _PhoneLoginScreenState();
}

class _PhoneLoginScreenState extends ConsumerState<PhoneLoginScreen> with ClearsOnLanguageChange<PhoneLoginScreen> {
  final _phone = TextEditingController();
  String? _error;
  bool _busy = false;

  /// WhatsApp could not deliver the code and SMS is set up: offer "Send the code by SMS instead".
  bool _smsInstead = false;

  @override
  void onLanguageChanged() => _error = null;

  @override
  void dispose() {
    _phone.dispose();
    super.dispose();
  }

  Future<void> _submit({String? channel}) async {
    if (_busy) return;
    final l10n = context.l10n;
    final e164 = QatarPhone.toE164(_phone.text);
    if (e164 == null) {
      setState(() => _error = l10n.phoneInvalid);
      Haptics.warning();
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
      _smsInstead = false;
    });
    try {
      final result = await ref.read(authRepositoryProvider).requestOtp(e164, channel: channel);
      if (!mounted) return;
      unawaited(
        context.push(
          '/login/otp${_q(widget.from)}',
          extra: OtpArgs(phone: e164, result: result, from: widget.from),
        ),
      );
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.fieldError('phone') ?? describeError(l10n, e);
        _smsInstead = canAskForSms(e);
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return _AuthScaffold(
      title: l10n.loginTitle,
      subtitle: l10n.loginSubtitle,
      showBack: context.canPop(),
      children: [
        AppTextField(
          controller: _phone,
          label: l10n.phoneLabel,
          hint: l10n.phoneHint,
          prefix: '+974  ',
          forceLtr: true,
          keyboardType: TextInputType.phone,
          textInputAction: TextInputAction.done,
          autofillHints: const [AutofillHints.telephoneNumberNational],
          inputFormatters: [
            FilteringTextInputFormatter.allow(RegExp(r'[0-9٠-٩۰-۹+ ]')),
            LengthLimitingTextInputFormatter(16),
          ],
          errorText: _error,
          onChanged: (_) {
            if (_error != null || _smsInstead) {
              setState(() {
                _error = null;
                _smsInstead = false;
              });
            }
          },
          onSubmitted: (_) => _submit(),
          autofocus: true,
        ),
        const Gap(AppSpace.lg),
        AppButton(label: l10n.sendCode, loading: _busy, onPressed: _submit),
        if (_smsInstead) ...[
          const Gap(AppSpace.sm),
          _SendBySmsButton(
            label: l10n.otpSendBySmsInstead,
            onPressed: _busy ? null : () => _submit(channel: 'sms'),
          ),
        ],
        const Gap(AppSpace.sm),
        AppButton.secondary(
          label: l10n.loginWithPassword,
          onPressed: () => context.push('/login/password${_q(widget.from)}'),
        ),
        const Gap(AppSpace.lg),
        Center(
          child: TextButton(onPressed: () => context.go(widget.from ?? '/home'), child: Text(l10n.continueAsGuest)),
        ),
        const Gap(AppSpace.md),
        const _TermsNote(),
      ],
    );
  }
}

class _TermsNote extends StatelessWidget {
  const _TermsNote();

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Text.rich(
      TextSpan(
        style: context.text.bodySmall,
        children: [
          TextSpan(text: '${l10n.termsAgreementPrefix} '),
          TextSpan(
            text: l10n.termsAndPrivacy,
            style: TextStyle(color: context.palette.brass, decoration: TextDecoration.underline),
            recognizer: TapGestureRecognizer()
              ..onTap = () => unawaited(showCmsPage(context, 'terms', title: l10n.termsAndPrivacy)),
          ),
        ],
      ),
      textAlign: TextAlign.center,
    );
  }
}

/// The server could not deliver the code on WhatsApp, but SMS is set up: the customer can ask for it by SMS at once.
@visibleForTesting
bool canAskForSms(ApiException e) => e.code == 'otp_send_failed' && e.context['can_use_sms'] == true;

/// WhatsApp's own green, for its mark only: the words beside it carry the meaning.
const _whatsAppGreen = Color(0xFF25D366);

/// Where the code went: WhatsApp (with its green mark) or a text message.
class _CodeChannelNote extends StatelessWidget {
  const _CodeChannelNote({required this.whatsApp});
  final bool whatsApp;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final tint = whatsApp ? _whatsAppGreen : context.palette.brass;
    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: DecoratedBox(
        key: ValueKey(whatsApp ? 'otp-channel-whatsapp' : 'otp-channel-sms'),
        decoration: BoxDecoration(
          color: tint.withValues(alpha: 0.10),
          borderRadius: const BorderRadius.all(Radius.circular(AppRadius.pill)),
        ),
        child: Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.xs, AppSpace.xxs + 2, AppSpace.sm, AppSpace.xxs + 2),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              ExcludeSemantics(
                child: whatsApp
                    ? const _WhatsAppMark()
                    : Icon(Icons.sms_outlined, size: 20, color: context.palette.brass),
              ),
              const Gap(AppSpace.xs),
              Flexible(
                child: Text(
                  whatsApp ? l10n.otpSentByWhatsApp : l10n.otpSentBySms,
                  style: context.text.labelLarge?.copyWith(color: context.palette.ink),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// A WhatsApp-style mark (a green speech bubble with a handset) drawn from Material icons: no brand artwork is bundled.
class _WhatsAppMark extends StatelessWidget {
  const _WhatsAppMark();

  @override
  Widget build(BuildContext context) => const SizedBox.square(
    dimension: 22,
    child: Stack(
      alignment: Alignment.center,
      children: [
        Icon(Icons.chat_bubble, size: 22, color: _whatsAppGreen),
        Padding(
          padding: EdgeInsets.only(bottom: 2),
          child: Icon(Icons.call, size: 11, color: Colors.white),
        ),
      ],
    ),
  );
}

/// "Didn't get it? Send by SMS": a quiet full-width text button under the resend row, so the long Arabic wording never crowds it.
class _SendBySmsButton extends StatelessWidget {
  const _SendBySmsButton({required this.label, required this.onPressed});
  final String label;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) => Center(
    child: TextButton.icon(
      key: const ValueKey('otp-send-by-sms'),
      onPressed: onPressed,
      icon: const Icon(Icons.sms_outlined, size: 18),
      label: Text(label, textAlign: TextAlign.center),
    ),
  );
}

/// Step 2 — verify the code (sent on WhatsApp or by SMS).
class OtpScreen extends ConsumerStatefulWidget {
  const OtpScreen({super.key, required this.args});
  final OtpArgs args;

  @override
  ConsumerState<OtpScreen> createState() => _OtpScreenState();
}

class _OtpScreenState extends ConsumerState<OtpScreen> with ClearsOnLanguageChange<OtpScreen> {
  final _code = TextEditingController();
  Timer? _timer;
  late int _resendIn = widget.args.result.resendIn;
  late bool _viaWhatsApp = widget.args.result.viaWhatsApp;
  late bool _canUseSms = widget.args.result.canUseSms;

  /// The owner paused code messages: the server names the default code to type, and nothing was sent.
  late String? _defaultCode = widget.args.result.debugCode;
  String? _error;
  bool _busy = false;
  bool _resending = false;

  @override
  void onLanguageChanged() => _error = null;

  @override
  void initState() {
    super.initState();
    _startTimer();
  }

  void _startTimer() {
    _timer?.cancel();
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) return;
      setState(() => _resendIn = (_resendIn - 1).clamp(0, 9999));
      if (_resendIn == 0) t.cancel();
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _code.dispose();
    super.dispose();
  }

  Future<void> _verify() async {
    if (_busy) return;
    final l10n = context.l10n;
    final code = QatarPhone.normalizeDigits(_code.text);
    if (code.length < 4) {
      setState(() => _error = code.isEmpty ? l10n.fieldRequired : l10n.otpIncomplete);
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final result = await ref.read(authRepositoryProvider).verifyOtp(widget.args.phone, code);
      if (!mounted) return;
      switch (result) {
        case Authenticated():
          Haptics.success();
          await ref.read(sessionControllerProvider.notifier).signIn(result);
          if (mounted) leaveSignIn(context, widget.args.from);
        case RegistrationRequired(:final registrationToken):
          unawaited(
            context.push(
              '/login/register${_q(widget.args.from)}',
              extra: RegisterArgs(
                phone: widget.args.phone,
                registrationToken: registrationToken,
                from: widget.args.from,
              ),
            ),
          );
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      Haptics.warning();
      setState(() => _error = e.fieldError('code') ?? describeError(l10n, e));
      // A wrong code is typed again from the first box (the message stays until the next digit).
      if (e.fieldError('code') != null) _code.clear();
      if (e.retryAfter != null) {
        setState(() => _resendIn = e.retryAfter!.inSeconds);
        _startTimer();
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// A new code, the same way as before; with [channel] `sms`, by SMS instead of WhatsApp.
  Future<void> _resend({String? channel}) async {
    setState(() => _resending = true);
    try {
      final r = await ref
          .read(authRepositoryProvider)
          .requestOtp(widget.args.phone, purpose: widget.args.purpose, channel: channel);
      if (!mounted) return;
      setState(() {
        _resendIn = r.resendIn;
        _viaWhatsApp = r.viaWhatsApp;
        _canUseSms = r.canUseSms;
        _defaultCode = r.debugCode;
      });
      _startTimer();
      if (r.debugCode == null) {
        showInfoSnack(context, r.viaWhatsApp ? context.l10n.codeSent : context.l10n.codeSentBySms);
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      if (canAskForSms(e)) setState(() => _canUseSms = true);
      if (e.retryAfter != null) {
        setState(() => _resendIn = e.retryAfter!.inSeconds);
        _startTimer();
      }
      showErrorSnack(context, e);
    } finally {
      if (mounted) setState(() => _resending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final defaultCode = _defaultCode;
    final phone = '\u2066${QatarPhone.display(widget.args.phone)}\u2069';
    return _AuthScaffold(
      title: l10n.otpTitle,
      subtitle: defaultCode != null
          ? l10n.debugCodeHint(defaultCode)
          : _viaWhatsApp
          ? l10n.otpSubtitleWhatsApp(phone)
          : l10n.otpSubtitle(phone),
      children: [
        if (defaultCode == null) ...[_CodeChannelNote(whatsApp: _viaWhatsApp), const Gap(AppSpace.md)],
        OtpCodeInput(
          key: const ValueKey('otp-code'),
          controller: _code,
          label: l10n.otpCodeLabel,
          pasteLabel: l10n.otpPasteCode,
          pasteEmptyText: l10n.otpPasteEmpty,
          errorText: _error,
          onChanged: (_) {
            if (_error != null) setState(() => _error = null);
          },
          onCompleted: (_) {
            if (!_busy) unawaited(_verify());
          },
        ),
        const Gap(AppSpace.lg),
        AppButton(label: l10n.verify, loading: _busy, onPressed: _verify),
        const Gap(AppSpace.sm),
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            TextButton(onPressed: () => context.pop(), child: Text(l10n.changeNumber)),
            TextButton(
              onPressed: _resendIn > 0 || _resending ? null : _resend,
              child: Text(_resendIn > 0 ? l10n.resendIn(_resendIn) : l10n.resendCode),
            ),
          ],
        ),
        // Offered once the timer ends, so the customer first gives WhatsApp a fair chance.
        if (_canUseSms && _resendIn == 0)
          _SendBySmsButton(
            label: l10n.otpSendBySms,
            onPressed: _resending ? null : () => _resend(channel: 'sms'),
          ),
      ],
    );
  }
}

/// Step 3 (new customers) — profile details.
class RegisterScreen extends ConsumerStatefulWidget {
  const RegisterScreen({super.key, required this.args});
  final RegisterArgs args;

  @override
  ConsumerState<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends ConsumerState<RegisterScreen> with ClearsOnLanguageChange<RegisterScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _referral = TextEditingController();
  bool _marketing = false;
  bool _busy = false;
  bool _checked = false;
  ApiException? _error;

  @override
  void onLanguageChanged() {
    _error = null;
    // Field errors are kept by the form: check the fields again so any error shown is worded in the new language.
    if (_checked) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _form.currentState?.validate();
      });
    }
  }

  @override
  void dispose() {
    for (final c in [_name, _email, _password, _referral]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (_busy) return;
    _checked = true;
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final result = await ref
          .read(authRepositoryProvider)
          .register(
            RegistrationRequest(
              registrationToken: widget.args.registrationToken,
              name: _name.text.trim(),
              email: _email.text.trim(),
              password: _password.text,
              locale: ref.read(localeCodeProvider),
              referralCode: _referral.text.trim(),
              marketingConsent: _marketing,
            ),
          );
      Haptics.success();
      await ref.read(sessionControllerProvider.notifier).signIn(result);
      if (mounted) leaveSignIn(context, widget.args.from);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e);
      _form.currentState!.validate();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final generalError = _error != null && _error!.errors.isEmpty ? describeError(l10n, _error) : null;
    return _AuthScaffold(
      title: l10n.registerTitle,
      subtitle: l10n.registerSubtitle,
      guard: (child) => DirtyFormGuard(
        controllers: [_name, _email, _password, _referral],
        enabled: !_busy,
        isDirty: () => [_name, _email, _password, _referral].any((c) => c.text.trim().isNotEmpty),
        child: child,
      ),
      children: [
        Form(
          key: _form,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              AppTextField(
                controller: _name,
                label: l10n.nameLabel,
                autofillHints: const [AutofillHints.name],
                textCapitalization: TextCapitalization.words,
                textInputAction: TextInputAction.next,
                inputFormatters: [LengthLimitingTextInputFormatter(120)],
                errorText: _error?.fieldError('name'),
                // Empty is "required"; a word too short says how long it must be ("required" next to typed text reads as a bug).
                validator: (v) {
                  final text = v?.trim() ?? '';
                  if (text.isEmpty) return l10n.fieldRequired;
                  return text.length < 2 ? l10n.minLengthError('2') : null;
                },
              ),
              const Gap(AppSpace.md),
              AppTextField(
                controller: _email,
                label: '${l10n.emailLabel} (${l10n.optional})',
                forceLtr: true,
                keyboardType: TextInputType.emailAddress,
                autofillHints: const [AutofillHints.email],
                textInputAction: TextInputAction.next,
                inputFormatters: [LengthLimitingTextInputFormatter(191)],
                errorText: _error?.fieldError('email'),
                validator: (v) =>
                    (v != null && v.trim().isNotEmpty && !Validators.isEmail(v)) ? l10n.emailInvalid : null,
              ),
              const Gap(AppSpace.md),
              AppTextField(
                controller: _password,
                label: '${l10n.passwordLabel} (${l10n.optional})',
                helper: l10n.passwordOptionalHint,
                obscure: true,
                autofillHints: const [AutofillHints.newPassword],
                textInputAction: TextInputAction.next,
                inputFormatters: [LengthLimitingTextInputFormatter(200)],
                errorText: _error?.fieldError('password'),
                validator: (v) =>
                    (v != null && v.isNotEmpty && !Validators.isStrongPassword(v)) ? l10n.passwordTooShort : null,
              ),
              const Gap(AppSpace.md),
              if (ref.watch(referralEnabledProvider).value ?? false) ...[
                AppTextField(
                  controller: _referral,
                  label: '${l10n.referralCodeLabel} (${l10n.optional})',
                  forceLtr: true,
                  textCapitalization: TextCapitalization.characters,
                  textInputAction: TextInputAction.done,
                  inputFormatters: [LengthLimitingTextInputFormatter(16)],
                  onSubmitted: (_) => _submit(),
                  errorText: _error?.fieldError('referral_code'),
                ),
                const Gap(AppSpace.sm),
              ],
              CheckboxListTile(
                value: _marketing,
                onChanged: (v) => setState(() => _marketing = v ?? false),
                title: Text(l10n.marketingConsent, style: context.text.bodyMedium),
                controlAffinity: ListTileControlAffinity.leading,
                contentPadding: EdgeInsets.zero,
              ),
              if (generalError != null) ...[
                const Gap(AppSpace.xs),
                Text(generalError, style: context.text.bodySmall?.copyWith(color: context.palette.danger)),
              ],
              const Gap(AppSpace.lg),
              AppButton(label: l10n.createAccount, loading: _busy, onPressed: _submit),
              const Gap(AppSpace.md),
              const _TermsNote(),
            ],
          ),
        ),
      ],
    );
  }
}

/// Password sign-in (phone or email).
class PasswordLoginScreen extends ConsumerStatefulWidget {
  const PasswordLoginScreen({super.key, this.from});
  final String? from;

  @override
  ConsumerState<PasswordLoginScreen> createState() => _PasswordLoginScreenState();
}

class _PasswordLoginScreenState extends ConsumerState<PasswordLoginScreen>
    with ClearsOnLanguageChange<PasswordLoginScreen> {
  final _id = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  String? _error;
  String? _idError;

  @override
  void onLanguageChanged() {
    _error = null;
    _idError = null;
  }

  @override
  void dispose() {
    _id.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_busy) return;
    final l10n = context.l10n;
    final raw = _id.text.trim();
    final identifier = raw.contains('@') ? raw : (QatarPhone.toE164(raw) ?? '');
    if (identifier.isEmpty || _password.text.isEmpty) {
      setState(() {
        _idError = identifier.isEmpty ? l10n.phoneInvalid : null;
        _error = _password.text.isEmpty ? l10n.fieldRequired : null;
      });
      Haptics.warning();
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
      _idError = null;
    });
    try {
      final result = await ref.read(authRepositoryProvider).login(identifier, _password.text);
      Haptics.success();
      await ref.read(sessionControllerProvider.notifier).signIn(result);
      if (mounted) leaveSignIn(context, widget.from);
    } on ApiException catch (e) {
      if (!mounted) return;
      Haptics.warning();
      setState(() => _error = describeError(l10n, e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return _AuthScaffold(
      title: l10n.loginWithPassword,
      subtitle: l10n.loginSubtitle,
      children: [
        AppTextField(
          controller: _id,
          label: l10n.emailOrPhoneLabel,
          forceLtr: true,
          keyboardType: TextInputType.emailAddress,
          autofillHints: const [AutofillHints.username],
          textInputAction: TextInputAction.next,
          inputFormatters: [LengthLimitingTextInputFormatter(191)],
          errorText: _idError,
        ),
        const Gap(AppSpace.md),
        AppTextField(
          controller: _password,
          label: l10n.passwordLabel,
          obscure: true,
          autofillHints: const [AutofillHints.password],
          textInputAction: TextInputAction.done,
          inputFormatters: [LengthLimitingTextInputFormatter(200)],
          errorText: _error,
          onSubmitted: (_) => _submit(),
        ),
        Align(
          alignment: AlignmentDirectional.centerEnd,
          child: TextButton(onPressed: () => context.push('/login/reset'), child: Text(l10n.forgotPassword)),
        ),
        const Gap(AppSpace.sm),
        AppButton(label: l10n.signIn, loading: _busy, onPressed: _submit),
        const Gap(AppSpace.sm),
        AppButton.ghost(label: l10n.loginWithOtp, expand: true, onPressed: () => context.pop()),
      ],
    );
  }
}

/// Password reset: request code (purpose=password_reset) → code + new password.
class PasswordResetScreen extends ConsumerStatefulWidget {
  const PasswordResetScreen({super.key});

  @override
  ConsumerState<PasswordResetScreen> createState() => _PasswordResetScreenState();
}

class _PasswordResetScreenState extends ConsumerState<PasswordResetScreen>
    with ClearsOnLanguageChange<PasswordResetScreen> {
  final _phone = TextEditingController();
  final _code = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  final _passwordFocus = FocusNode();
  Timer? _timer;
  int _resendIn = 0;
  String? _e164;
  String? _debugCode;
  bool _viaWhatsApp = false;
  bool _canUseSms = false;
  bool _busy = false;
  ApiException? _error;
  String? _localError;

  @override
  void onLanguageChanged() {
    _error = null;
    _localError = null;
  }

  @override
  void dispose() {
    _timer?.cancel();
    for (final c in [_phone, _code, _password, _confirm]) {
      c.dispose();
    }
    _passwordFocus.dispose();
    super.dispose();
  }

  void _startTimer(int seconds) {
    _timer?.cancel();
    setState(() => _resendIn = seconds);
    if (seconds <= 0) return;
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) return t.cancel();
      setState(() => _resendIn = (_resendIn - 1).clamp(0, 9999));
      if (_resendIn == 0) t.cancel();
    });
  }

  /// Asks for the code; with [channel] `sms`, by SMS instead of WhatsApp.
  Future<void> _requestCode({String? channel}) async {
    if (_busy) return;
    final l10n = context.l10n;
    final resend = _e164 != null;
    final e164 = QatarPhone.toE164(_phone.text);
    if (e164 == null) {
      setState(() => _localError = l10n.phoneInvalid);
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
      _localError = null;
    });
    try {
      final r = await ref.read(authRepositoryProvider).requestOtp(e164, purpose: 'password_reset', channel: channel);
      if (!mounted) return;
      setState(() {
        _e164 = e164;
        _debugCode = r.debugCode;
        _viaWhatsApp = r.viaWhatsApp;
        _canUseSms = r.canUseSms;
      });
      _startTimer(r.resendIn);
      if (resend && r.debugCode == null) showInfoSnack(context, r.viaWhatsApp ? l10n.codeSent : l10n.codeSentBySms);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e;
        // A failed resend keeps an SMS offer already made; a first request offers it only when WhatsApp failed.
        _canUseSms = canAskForSms(e) || (resend && _canUseSms);
      });
      if (e.retryAfter != null) _startTimer(e.retryAfter!.inSeconds);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _reset() async {
    if (_busy) return;
    final l10n = context.l10n;
    if (_code.text.trim().isEmpty) {
      setState(() => _localError = l10n.fieldRequired);
      return;
    }
    if (!Validators.isStrongPassword(_password.text)) {
      setState(() => _localError = l10n.passwordTooShort);
      return;
    }
    if (_password.text != _confirm.text) {
      setState(() => _localError = l10n.passwordsDoNotMatch);
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
      _localError = null;
    });
    try {
      await ref
          .read(authRepositoryProvider)
          .resetPassword(phone: _e164!, code: QatarPhone.normalizeDigits(_code.text), password: _password.text);
      if (!mounted) return;
      Haptics.success();
      showInfoSnack(context, l10n.passwordResetSuccess);
      context.pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final general = _localError ?? (_error != null && _error!.errors.isEmpty ? describeError(l10n, _error) : null);
    final step2 = _e164 != null;
    return _AuthScaffold(
      title: l10n.resetPasswordTitle,
      subtitle: l10n.resetPasswordSubtitle,
      guard: (child) => DirtyFormGuard(
        controllers: [_phone, _code, _password, _confirm],
        enabled: !_busy,
        isDirty: () => step2 && [_code, _password, _confirm].any((c) => c.text.isNotEmpty),
        child: child,
      ),
      children: [
        AppTextField(
          controller: _phone,
          label: l10n.phoneLabel,
          hint: l10n.phoneHint,
          prefix: '+974  ',
          forceLtr: true,
          enabled: !step2,
          keyboardType: TextInputType.phone,
          textInputAction: TextInputAction.done,
          autofillHints: const [AutofillHints.telephoneNumberNational],
          inputFormatters: [
            FilteringTextInputFormatter.allow(RegExp(r'[0-9٠-٩۰-۹+ ]')),
            LengthLimitingTextInputFormatter(16),
          ],
          errorText: _error?.fieldError('phone'),
          onSubmitted: (_) => step2 ? null : _requestCode(),
        ),
        if (step2) ...[
          const Gap(AppSpace.md),
          if (_debugCode case final code?)
            Text(l10n.debugCodeHint(code), key: const ValueKey('reset-default-code'), style: context.text.bodyMedium)
          else
            _CodeChannelNote(whatsApp: _viaWhatsApp),
          const Gap(AppSpace.sm),
          OtpCodeInput(
            key: const ValueKey('reset-otp-code'),
            controller: _code,
            label: l10n.otpCodeLabel,
            showLabel: true,
            pasteLabel: l10n.otpPasteCode,
            pasteEmptyText: l10n.otpPasteEmpty,
            errorText: _error?.fieldError('code'),
            // Straight to the new password (the next control in reading order, "Paste code", goes away once the code is complete).
            onCompleted: (_) => _passwordFocus.requestFocus(),
          ),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              TextButton(
                onPressed: _busy
                    ? null
                    : () => setState(() {
                        _timer?.cancel();
                        _e164 = null;
                        _resendIn = 0;
                        _canUseSms = false;
                        _code.clear();
                        _error = null;
                        _localError = null;
                      }),
                child: Text(l10n.changeNumber),
              ),
              TextButton(
                onPressed: _resendIn > 0 || _busy ? null : _requestCode,
                child: Text(_resendIn > 0 ? l10n.resendIn(_resendIn) : l10n.resendCode),
              ),
            ],
          ),
          if (_canUseSms && _viaWhatsApp && _resendIn == 0)
            _SendBySmsButton(
              label: l10n.otpSendBySms,
              onPressed: _busy ? null : () => _requestCode(channel: 'sms'),
            ),
          AppTextField(
            controller: _password,
            focusNode: _passwordFocus,
            label: l10n.newPasswordLabel,
            helper: l10n.passwordTooShort,
            obscure: true,
            autofillHints: const [AutofillHints.newPassword],
            textInputAction: TextInputAction.next,
            inputFormatters: [LengthLimitingTextInputFormatter(200)],
            errorText: _error?.fieldError('password'),
          ),
          const Gap(AppSpace.md),
          AppTextField(
            controller: _confirm,
            label: l10n.passwordConfirmLabel,
            obscure: true,
            autofillHints: const [AutofillHints.newPassword],
            textInputAction: TextInputAction.done,
            inputFormatters: [LengthLimitingTextInputFormatter(200)],
            onSubmitted: (_) => _reset(),
          ),
        ],
        if (general != null) ...[
          const Gap(AppSpace.sm),
          Text(general, style: context.text.bodySmall?.copyWith(color: context.palette.danger)),
        ],
        const Gap(AppSpace.lg),
        AppButton(
          label: step2 ? l10n.resetPassword : l10n.sendResetCode,
          loading: _busy,
          onPressed: step2 ? _reset : _requestCode,
        ),
        // WhatsApp could not deliver the first code and SMS is set up.
        if (!step2 && _canUseSms) ...[
          const Gap(AppSpace.sm),
          _SendBySmsButton(
            label: l10n.otpSendBySmsInstead,
            onPressed: _busy ? null : () => _requestCode(channel: 'sms'),
          ),
        ],
      ],
    );
  }
}

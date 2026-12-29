import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/validators.dart';
import 'package:albahar_customer/ops/ops_account.dart';
import 'package:albahar_customer/ops/ops_account_screens.dart';
import 'package:albahar_customer/ops/ops_repository.dart';
import 'package:albahar_customer/ops/ops_reset_strings.dart';
import 'package:albahar_customer/ops/ops_session.dart';
import 'package:albahar_customer/ops/ops_strings.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// The steps of "Forgot password?".
enum OpsResetStep { identify, code, email, password, done }

/// Opens "Forgot password?" over the sign-in screen. Resolves to the identifier to fill in on the sign-in screen (the one the person
/// typed here), or null when they came back without finishing.
Future<String?> openOpsPasswordReset(BuildContext context, {String initialIdentifier = ''}) =>
    Navigator.of(context)
        .push<String>(MaterialPageRoute(builder: (_) => OpsPasswordResetScreen(initialIdentifier: initialIdentifier)));

/// "Forgot password?" for the driver and branch staff apps (docs: `POST /admin/auth/password/forgot|verify|reset`):
/// 1. the mobile number or e-mail of the staff account; 2. the 6-digit code sent to the number (a new one after a countdown), or for
/// an e-mail a "check your e-mail" page (the link opens the dashboard's reset page); 3. the new password with the staff rules ticked as
/// they are met; 4. done, back to sign-in with the identifier filled in. The words never say whether an account exists.
class OpsPasswordResetScreen extends ConsumerStatefulWidget {
  const OpsPasswordResetScreen({super.key, this.initialIdentifier = ''});

  final String initialIdentifier;

  @override
  ConsumerState<OpsPasswordResetScreen> createState() => _OpsPasswordResetScreenState();
}

class _OpsPasswordResetScreenState extends ConsumerState<OpsPasswordResetScreen> {
  late final _identifier = TextEditingController(text: widget.initialIdentifier.trim());
  final _code = TextEditingController();
  final _password = TextEditingController();
  final _repeat = TextEditingController();
  final _passwordFocus = FocusNode();
  final _repeatFocus = FocusNode();

  OpsResetStep _step = OpsResetStep.identify;
  OpsResetRequest? _request;
  String? _ticket;
  bool _busy = false;
  bool _showPassword = false;
  bool _showRepeat = false;
  bool _ticketExpired = false;

  /// The problem to show on the current step (plain words), and a short good news line ("a new code is on its way").
  String? _error;
  String? _info;

  /// Seconds before another code may be asked for.
  int _resendLeft = 0;
  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    for (final c in [_identifier, _code, _password, _repeat]) {
      c.dispose();
    }
    _passwordFocus.dispose();
    _repeatFocus.dispose();
    super.dispose();
  }

  OpsRepository get _repo => ref.read(opsRepositoryProvider);

  String get _typed => normalizeLoginName(_identifier.text);

  PasswordRules get _rules => PasswordRules.check(current: '', password: _password.text, repeat: _repeat.text);

  void _startCountdown(int seconds) {
    _timer?.cancel();
    setState(() => _resendLeft = seconds);
    if (seconds <= 0) return;
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (!mounted) return timer.cancel();
      setState(() => _resendLeft = _resendLeft - 1);
      if (_resendLeft <= 0) timer.cancel();
    });
  }

  Future<void> _run(Future<void> Function() action) async {
    if (_busy) return;
    final t = OpsStrings.of(context);
    final l10n = context.l10n;
    setState(() {
      _busy = true;
      _error = null;
      _info = null;
    });
    try {
      await action();
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = t.resetError(l10n, e);
          // The ticket is used up or too old: only starting again helps (typing a password again would be refused the same way).
          _ticketExpired = e is ApiException && e.code == 'reset_ticket_invalid';
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Step 1: ask for a code (number) or a link (e-mail).
  Future<void> _send({bool again = false}) async {
    final t = OpsStrings.of(context);
    if (!resetIdentifierLooksValid(_identifier.text)) {
      setState(() => _error = t.resetIdentifierInvalid);
      return;
    }
    FocusScope.of(context).unfocus();
    await _run(() async {
      final r = await _repo.forgotPassword(_typed);
      if (!mounted) return;
      setState(() {
        _request = r;
        _step = r.byEmail ? OpsResetStep.email : OpsResetStep.code;
        if (again) _info = t.resetResent;
        _code.clear();
      });
      if (!r.byEmail) _startCountdown(r.resendIn);
    });
  }

  /// Step 2: the code for a ticket.
  Future<void> _verify() async {
    final t = OpsStrings.of(context);
    final code = _code.text.trim();
    if (code.length != 6) {
      setState(() => _error = t.resetCodeIncomplete);
      return;
    }
    await _run(() async {
      final ticket = await _repo.verifyResetCode(phone: _request?.phone ?? _typed, code: code);
      if (!mounted) return;
      setState(() {
        _ticket = ticket;
        _step = OpsResetStep.password;
      });
      _timer?.cancel();
      _passwordFocus.requestFocus();
    });
  }

  /// Step 3: the new password.
  Future<void> _save() async {
    if (!_rules.valid || _ticket == null) return;
    FocusScope.of(context).unfocus();
    await _run(() async {
      await _repo.resetPassword(ticket: _ticket!, password: _password.text, confirmation: _repeat.text);
      TextInput.finishAutofillContext();
      if (!mounted) return;
      setState(() {
        _step = OpsResetStep.done;
        _ticket = null;
      });
    });
  }

  /// Back to step 1 (another identifier, or a ticket that took too long).
  void _restart() {
    _timer?.cancel();
    setState(() {
      _step = OpsResetStep.identify;
      _request = null;
      _ticket = null;
      _ticketExpired = false;
      _error = null;
      _info = null;
      _resendLeft = 0;
      _code.clear();
      _password.clear();
      _repeat.clear();
    });
  }

  void _finish() => Navigator.of(context).pop(_typed.trim());

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final role = ref.watch(opsRoleProvider);
    // Back inside the flow goes one step back (to the start); from the start it leaves.
    return PopScope(
      canPop: _step == OpsResetStep.identify || _step == OpsResetStep.done,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop && !_busy) _restart();
      },
      child: Scaffold(
        appBar: AppBar(title: Text(t.resetTitle), actions: const [OpsLanguageButton()]),
        body: SafeArea(
          child: Center(
            child: SingleChildScrollView(
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              padding: const EdgeInsets.all(AppSpace.lg),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 420),
                child: AutofillGroup(
                  child: AnimatedSwitcher(
                    duration: const Duration(milliseconds: 200),
                    child: KeyedSubtree(
                      key: ValueKey(_step),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Center(
                            child: OpsAccountEmblem(role: role, icon: _icon),
                          ),
                          const Gap(AppSpace.md),
                          ..._body(context, t),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  IconData get _icon => switch (_step) {
    OpsResetStep.identify => Icons.lock_reset_rounded,
    OpsResetStep.code => Icons.sms_outlined,
    OpsResetStep.email => Icons.mark_email_read_outlined,
    OpsResetStep.password => Icons.password_rounded,
    OpsResetStep.done => Icons.verified_rounded,
  };

  Widget _title(String text) => Semantics(
    header: true,
    child: Text(text, textAlign: TextAlign.center, style: context.text.headlineSmall),
  );

  Widget _stepLabel(OpsStrings t, int n) => Text(
    t.resetStep(n),
    textAlign: TextAlign.center,
    style: context.text.labelMedium?.copyWith(color: context.palette.muted),
  );

  Widget _button(String label, VoidCallback? onPressed) =>
      FilledButton(onPressed: _busy ? null : onPressed, child: _busy ? const OpsButtonSpinner() : Text(label));

  List<Widget> _messages() => [
    if (_info != null) ...[
      const Gap(AppSpace.sm),
      Semantics(
        liveRegion: true,
        child: Text(
          _info!,
          textAlign: TextAlign.center,
          style: context.text.bodyMedium?.copyWith(color: context.palette.success),
        ),
      ),
    ],
    if (_error != null) ...[const Gap(AppSpace.sm), OpsNotice(message: _error!)],
  ];

  List<Widget> _body(BuildContext context, OpsStrings t) {
    switch (_step) {
      case OpsResetStep.identify:
        return [
          _stepLabel(t, 1),
          _title(t.resetTitle),
          const Gap(AppSpace.xs),
          Text(t.resetIdentifyIntro, textAlign: TextAlign.center, style: context.text.bodyMedium),
          const Gap(AppSpace.md),
          TextField(
            key: const ValueKey('reset-identifier'),
            controller: _identifier,
            enabled: !_busy,
            autofocus: widget.initialIdentifier.trim().isEmpty,
            keyboardType: TextInputType.emailAddress,
            autofillHints: const [AutofillHints.username, AutofillHints.email],
            autocorrect: false,
            enableSuggestions: false,
            textInputAction: TextInputAction.send,
            inputFormatters: [FilteringTextInputFormatter.deny(RegExp(r'\s'))],
            onChanged: (_) => setState(() => _error = null),
            onSubmitted: (_) => unawaited(_send()),
            decoration: InputDecoration(
              labelText: t.resetIdentifierLabel,
              prefixIcon: const Icon(Icons.person_outline_rounded),
            ),
          ),
          ..._messages(),
          const Gap(AppSpace.lg),
          _button(t.resetContinue, () => unawaited(_send())),
        ];
      case OpsResetStep.code:
        final phone = _request?.phone ?? _typed;
        return [
          _stepLabel(t, 2),
          _title(t.resetCodeTitle),
          const Gap(AppSpace.xs),
          Text(t.resetCodeSent(phone), textAlign: TextAlign.center, style: context.text.bodyMedium),
          const Gap(AppSpace.md),
          Directionality(
            textDirection: TextDirection.ltr,
            child: TextField(
              key: const ValueKey('reset-code'),
              controller: _code,
              enabled: !_busy,
              autofocus: true,
              maxLength: 6,
              textAlign: TextAlign.center,
              keyboardType: TextInputType.number,
              autofillHints: const [AutofillHints.oneTimeCode],
              textInputAction: TextInputAction.done,
              style: context.text.headlineSmall?.copyWith(letterSpacing: 8),
              inputFormatters: [const AsciiDigitsFormatter(), FilteringTextInputFormatter.digitsOnly],
              onChanged: (v) {
                setState(() => _error = null);
                // Six digits: checked at once (a pasted or auto-filled code needs no extra tap).
                if (v.length == 6) unawaited(_verify());
              },
              onSubmitted: (_) => unawaited(_verify()),
              decoration: InputDecoration(labelText: t.resetCodeLabel, counterText: ''),
            ),
          ),
          ..._messages(),
          const Gap(AppSpace.lg),
          _button(t.resetCheckCode, () => unawaited(_verify())),
          const Gap(AppSpace.xs),
          Center(
            child: TextButton(
              key: const ValueKey('reset-resend'),
              onPressed: _busy || _resendLeft > 0 ? null : () => unawaited(_send(again: true)),
              child: Text(_resendLeft > 0 ? t.resetResendIn(_resendLeft) : t.resetResend),
            ),
          ),
          Center(
            child: TextButton(onPressed: _busy ? null : _restart, child: Text(t.resetUseAnother)),
          ),
        ];
      case OpsResetStep.email:
        final minutes = ((_request?.expiresIn ?? 3600) / 60).ceil();
        return [
          _title(t.resetEmailTitle),
          const Gap(AppSpace.xs),
          Text(t.resetEmailSent(_typed, minutes), textAlign: TextAlign.center, style: context.text.bodyMedium),
          const Gap(AppSpace.xs),
          Text(
            t.resetEmailHint,
            textAlign: TextAlign.center,
            style: context.text.bodySmall?.copyWith(color: context.palette.muted),
          ),
          ..._messages(),
          const Gap(AppSpace.lg),
          _button(t.resetBackToSignIn, _finish),
          const Gap(AppSpace.xs),
          Center(
            child: TextButton(onPressed: _busy ? null : _restart, child: Text(t.resetUseAnother)),
          ),
        ];
      case OpsResetStep.password:
        final rules = _rules;
        final repeatDiffers = _repeat.text.isNotEmpty && !_password.text.startsWith(_repeat.text);
        final expired = _ticketExpired;
        return [
          _stepLabel(t, 3),
          _title(t.resetNewTitle),
          const Gap(AppSpace.xs),
          Text(t.resetNewIntro, textAlign: TextAlign.center, style: context.text.bodyMedium),
          const Gap(AppSpace.md),
          OpsPasswordField(
            key: const ValueKey('reset-password'),
            controller: _password,
            focusNode: _passwordFocus,
            label: t.resetNewLabel,
            name: t.resetNewName,
            show: _showPassword,
            enabled: !_busy,
            autofillHints: const [AutofillHints.newPassword],
            textInputAction: TextInputAction.next,
            onToggle: () => setState(() => _showPassword = !_showPassword),
            onChanged: (_) => setState(() => _error = _ticketExpired ? _error : null),
          ),
          const Gap(AppSpace.sm),
          OpsPasswordRulesCard(rules: rules, showDifferent: false),
          const Gap(AppSpace.sm),
          OpsPasswordField(
            key: const ValueKey('reset-repeat'),
            controller: _repeat,
            focusNode: _repeatFocus,
            label: t.resetRepeatLabel,
            name: t.resetRepeatName,
            show: _showRepeat,
            enabled: !_busy,
            errorText: repeatDiffers ? t.resetPasswordsDiffer : null,
            autofillHints: const [AutofillHints.newPassword],
            textInputAction: TextInputAction.done,
            onToggle: () => setState(() => _showRepeat = !_showRepeat),
            onChanged: (_) => setState(() => _error = _ticketExpired ? _error : null),
            onSubmitted: (_) => unawaited(_save()),
          ),
          ..._messages(),
          const Gap(AppSpace.lg),
          if (expired)
            _button(t.resetStartAgain, _restart)
          else
            FilledButton(
              onPressed: _busy || !rules.valid ? null : () => unawaited(_save()),
              child: _busy ? const OpsButtonSpinner() : Text(t.resetSave),
            ),
        ];
      case OpsResetStep.done:
        return [
          _title(t.resetDoneTitle),
          const Gap(AppSpace.xs),
          Semantics(
            liveRegion: true,
            child: Text(t.resetDoneText, textAlign: TextAlign.center, style: context.text.bodyMedium),
          ),
          const Gap(AppSpace.lg),
          FilledButton(onPressed: _finish, child: Text(t.resetBackToSignIn)),
        ];
    }
  }
}

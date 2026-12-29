import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/network/interceptors.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/utils/validators.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/core/widgets/app_text_field.dart';
import 'package:albahar_customer/core/widgets/dirty_form_guard.dart';
import 'package:albahar_customer/core/widgets/side_panel.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/fawran/domain/fawran_models.dart';
import 'package:albahar_customer/features/fawran/domain/fawran_rules.dart';
import 'package:albahar_customer/features/orders/data/order_repository.dart';
import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_providers.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_refresh.dart';
import 'package:albahar_customer/features/orders/presentation/widgets/claim_photo_source.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// How the report form ended: the order as the server now has it (the report was taken), or a sentence for the page (the server no longer
/// takes a report for this order, and the screen re-reads it).
typedef FawranReportResult = ({Order? order, String? message});

/// Opens the report form in a full-height sheet (a side window on a wide screen). Resolves when it closes; null when the customer backed out.
Future<FawranReportResult?> showFawranReportForm(
  BuildContext context, {
  required Order order,
  required FawranInfo info,
}) {
  return showSidePanel<FawranReportResult>(
    context: context,
    title: context.l10n.fawranReportTitle,
    scrollable: false,
    isForm: true,
    builder: (ctx) => FawranReportForm(order: order, info: info, onDone: (r) => Navigator.of(ctx).pop(r)),
  );
}

/// "Tell us about your transfer": who sent it, the last 4 digits of the account it came from, the amount, and the receipt screenshot, so a
/// person at the branch can find it in the bank account. The checks run when the customer sends (then as they correct), the server's own
/// field errors land under the same fields, and the details stay put after a failed send. One send at a time; a retry after a lost answer
/// is the same report (same key).
class FawranReportForm extends ConsumerStatefulWidget {
  const FawranReportForm({super.key, required this.order, required this.info, required this.onDone});

  final Order order;
  final FawranInfo info;
  final void Function(FawranReportResult result) onDone;

  @override
  ConsumerState<FawranReportForm> createState() => _FawranReportFormState();
}

class _FawranReportFormState extends ConsumerState<FawranReportForm> {
  final _name = TextEditingController();
  final _hint = TextEditingController();
  late final _amount = TextEditingController(text: _expected?.amount ?? '');
  final _bank = TextEditingController();
  final _reference = TextEditingController();
  DateTime? _sentAt;
  PickedPhoto? _receipt;

  /// The receipt that was picked but cannot be sent (too big, wrong kind): said under the picker, never kept.
  String? _receiptPickProblem;
  Map<String, String> _server = const {};
  bool _tried = false;
  bool _busy = false;
  bool _picking = false;
  String? _key;

  /// Too many tries: the send button rests until the server's `retry_after` has passed.
  bool _resting = false;
  Timer? _coolDown;

  /// The amount the order asks for.
  Money? get _expected => widget.info.amount ?? widget.order.totals?.grandTotal;

  @override
  void initState() {
    super.initState();
    for (final c in [_name, _hint, _amount, _bank, _reference]) {
      c.addListener(_onEdit);
    }
  }

  @override
  void dispose() {
    _coolDown?.cancel();
    for (final c in [_name, _hint, _amount, _bank, _reference]) {
      c.dispose();
    }
    super.dispose();
  }

  /// A correction clears the server's word on that field and re-checks (after the first send).
  void _onEdit() {
    if (!mounted) return;
    if (_server.isNotEmpty || _tried) setState(() => _server = const {});
  }

  bool get _dirty =>
      _name.text.trim().isNotEmpty ||
      _hint.text.trim().isNotEmpty ||
      _bank.text.trim().isNotEmpty ||
      _reference.text.trim().isNotEmpty ||
      _receipt != null ||
      _sentAt != null;

  String? _nameError(AppLocalizations l10n) =>
      _server['sender_name'] ?? (_tried && !FawranRules.isValidSenderName(_name.text) ? l10n.fawranNameError : null);

  String? _hintError(AppLocalizations l10n) =>
      _server['sender_account_hint'] ??
      (_tried && !FawranRules.isValidAccountHint(_hint.text) ? l10n.fawranHintError : null);

  String? _amountError(AppLocalizations l10n) =>
      _server['reported_amount'] ??
      (_tried && FawranRules.normalizeAmount(_amount.text) == null ? l10n.fawranAmountError : null);

  String? _referenceError(AppLocalizations l10n) =>
      _server['bank_reference'] ??
      (!FawranRules.isValidBankReference(_reference.text) ? l10n.fawranReferenceError : null);

  String? _receiptError(AppLocalizations l10n) {
    final server = _server['receipt'];
    if (server != null) return server;
    if (_receiptPickProblem != null) return _receiptPickProblem;
    if (!_tried) return null;
    return switch (FawranRules.receiptProblem(_receipt, required: widget.info.requireReceipt)) {
      'missing' => l10n.fawranReceiptMissing,
      'type' => l10n.fawranReceiptWrongType,
      'size' => l10n.fawranReceiptTooBig,
      _ => null,
    };
  }

  bool _valid(AppLocalizations l10n) =>
      FawranRules.isValidSenderName(_name.text) &&
      FawranRules.isValidAccountHint(_hint.text) &&
      FawranRules.normalizeAmount(_amount.text) != null &&
      FawranRules.isValidBankReference(_reference.text) &&
      FawranRules.receiptProblem(_receipt, required: widget.info.requireReceipt) == null;

  Future<void> _pick(Future<List<PickedPhoto>> Function(ClaimPhotoSource source) take) async {
    if (_picking || _busy) return;
    final l10n = context.l10n;
    setState(() => _picking = true);
    try {
      final picked = await take(ref.read(claimPhotoSourceProvider));
      if (!mounted || picked.isEmpty) return;
      final photo = picked.first;
      final problem = FawranRules.receiptProblem(photo, required: false);
      Haptics.tap();
      setState(() {
        _server = Map.of(_server)..remove('receipt');
        if (problem == null) {
          _receipt = photo;
          _receiptPickProblem = null;
        } else {
          _receiptPickProblem = problem == 'size' ? l10n.fawranReceiptTooBig : l10n.fawranReceiptWrongType;
        }
      });
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
    } finally {
      if (mounted) setState(() => _picking = false);
    }
  }

  Future<void> _pickTime() async {
    final now = QatarTime.toQatar(DateTime.now());
    final initial = _sentAt == null
        ? TimeOfDay(hour: now.hour, minute: now.minute)
        : TimeOfDay.fromDateTime(QatarTime.toQatar(_sentAt!));
    final picked = await showTimePicker(context: context, initialTime: initial);
    if (picked == null || !mounted) return;
    setState(() {
      _sentAt = FawranRules.sentAtFromClock(picked.hour, picked.minute);
      _server = Map.of(_server)..remove('sent_at');
    });
  }

  Future<void> _submit() async {
    if (_busy) return;
    final l10n = context.l10n;
    FocusScope.of(context).unfocus();
    setState(() {
      _tried = true;
      _server = const {};
    });
    if (!_valid(l10n)) {
      Haptics.warning();
      showInfoSnack(context, l10n.fawranCheckFields);
      return;
    }
    setState(() => _busy = true);
    final key = _key ??= Idempotency.newKey();
    try {
      final updated = await ref
          .read(orderRepositoryProvider)
          .reportFawranTransfer(
            widget.order.id,
            senderName: _name.text,
            accountHint: FawranRules.digits(_hint.text),
            reportedAmount: FawranRules.normalizeAmount(_amount.text)!,
            senderBank: _bank.text,
            bankReference: FawranRules.digits(_reference.text),
            sentAt: _sentAt,
            receipt: _receipt,
            idempotencyKey: key,
          );
      _key = null;
      _refreshOrder();
      if (!mounted) return;
      Haptics.success();
      widget.onDone((order: updated, message: null));
    } on ApiException catch (e) {
      if (!mounted) return;
      _onRefused(l10n, e);
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _refreshOrder() {
    ref.invalidate(orderDetailProvider(widget.order.id));
    ref.read(orderScreensRefreshProvider).changed(settled: true);
  }

  /// The server said no: field errors go under their fields; a report the order no longer takes closes the form with the reason; too many
  /// tries and a lost connection keep everything typed, ready to send again.
  void _onRefused(AppLocalizations l10n, ApiException e) {
    switch (e.kind) {
      case ApiErrorKind.validation:
        _key = null;
        const fields = [
          'sender_name',
          'sender_account_hint',
          'sender_bank',
          'bank_reference',
          'reported_amount',
          'sent_at',
          'receipt',
        ];
        final found = <String, String>{for (final f in fields) f: ?e.fieldError(f)};
        Haptics.warning();
        setState(() => _server = found);
        showInfoSnack(context, found.isEmpty ? (e.message ?? l10n.fawranCheckFields) : l10n.fawranCheckFields);
      case ApiErrorKind.conflict:
        _key = null;
        _refreshOrder();
        widget.onDone((
          order: null,
          message: e.code == 'fawran_report_window_passed'
              ? l10n.fawranReportWindowPassed
              : l10n.fawranReportNotAllowed,
        ));
      case ApiErrorKind.rateLimited:
        // The server says how long to wait (`retry_after`): the button rests until then.
        final wait = e.retryAfter;
        if (wait != null && wait > Duration.zero) {
          _coolDown?.cancel();
          setState(() => _resting = true);
          _coolDown = Timer(wait, () {
            if (mounted) setState(() => _resting = false);
          });
          showInfoSnack(context, l10n.fawranTooManyTriesIn((wait.inSeconds / 60).ceil().clamp(1, 1440)));
        } else {
          showInfoSnack(context, l10n.fawranTooManyTries);
        }
      case ApiErrorKind.offline:
      case ApiErrorKind.timeout:
        // The same key: if the report did reach the server, sending again is the same report.
        showInfoSnack(context, l10n.fawranOfflineKept);
      case ApiErrorKind.unauthorized:
      case ApiErrorKind.forbidden:
      case ApiErrorKind.notFound:
      case ApiErrorKind.server:
      case ApiErrorKind.cancelled:
      case ApiErrorKind.unknown:
        showErrorSnack(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final expected = _expected;
    final differs = expected != null && FawranRules.amountDiffers(_amount.text, expected);
    final digitsOnly = [const AsciiDigitsFormatter(), FilteringTextInputFormatter.digitsOnly];
    return DirtyFormGuard(
      controllers: [_name, _hint, _amount, _bank, _reference],
      isDirty: () => _dirty && !_busy,
      child: SidePanelLayout(
        footer: AppButton.accent(
          key: const ValueKey('fawran-report-submit'),
          label: l10n.fawranSubmit,
          icon: Icons.verified_user_outlined,
          loading: _busy,
          onPressed: _busy || _resting ? null : _submit,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(l10n.fawranReportIntro, style: context.text.bodyMedium?.copyWith(color: p.muted)),
            const Gap(AppSpace.md),
            AppTextField(
              key: const ValueKey('fawran-sender-name'),
              controller: _name,
              label: l10n.fawranSenderName,
              textCapitalization: TextCapitalization.words,
              textInputAction: TextInputAction.next,
              autofillHints: const [AutofillHints.name],
              maxLength: 120,
              errorText: _nameError(l10n),
            ),
            const Gap(AppSpace.sm),
            AppTextField(
              key: const ValueKey('fawran-account-hint'),
              controller: _hint,
              label: l10n.fawranAccountHint,
              helper: l10n.fawranAccountHintHelp,
              keyboardType: TextInputType.number,
              textInputAction: TextInputAction.next,
              forceLtr: true,
              inputFormatters: [...digitsOnly, LengthLimitingTextInputFormatter(4)],
              errorText: _hintError(l10n),
            ),
            const Gap(AppSpace.sm),
            AppTextField(
              key: const ValueKey('fawran-amount'),
              controller: _amount,
              label: l10n.fawranAmountSent,
              prefix: '${expected?.currency ?? 'QAR'} ',
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              textInputAction: TextInputAction.next,
              forceLtr: true,
              inputFormatters: [
                const AsciiDigitsFormatter(),
                FilteringTextInputFormatter.allow(RegExp(r'^\d*\.?\d{0,2}')),
              ],
              errorText: _amountError(l10n),
            ),
            if (differs && _amountError(l10n) == null)
              Padding(
                padding: const EdgeInsetsDirectional.only(top: AppSpace.xxs, start: AppSpace.sm),
                child: Row(
                  key: const ValueKey('fawran-amount-differs'),
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Icon(Icons.info_outline_rounded, size: 16, color: p.warning),
                    const Gap(AppSpace.xxs),
                    Expanded(
                      child: Text(
                        l10n.fawranAmountDiffers(expected.formatted),
                        style: context.text.bodySmall?.copyWith(color: p.warning),
                      ),
                    ),
                  ],
                ),
              ),
            const Gap(AppSpace.md),
            _ReceiptPicker(
              receipt: _receipt,
              required: widget.info.requireReceipt,
              error: _receiptError(l10n),
              busy: _picking || _busy,
              onCamera: () => unawaited(_pick((s) => s.camera())),
              onGallery: () => unawaited(_pick((s) => s.gallery(1))),
              onRemove: () => setState(() {
                _receipt = null;
                _receiptPickProblem = null;
              }),
            ),
            const Gap(AppSpace.md),
            AppTextField(
              key: const ValueKey('fawran-sender-bank'),
              controller: _bank,
              label: l10n.fawranSenderBank,
              textCapitalization: TextCapitalization.words,
              textInputAction: TextInputAction.next,
              maxLength: 60,
              errorText: _server['sender_bank'],
            ),
            const Gap(AppSpace.sm),
            AppTextField(
              key: const ValueKey('fawran-bank-reference'),
              controller: _reference,
              label: l10n.fawranBankReference,
              helper: l10n.fawranBankReferenceHelp,
              forceLtr: true,
              textCapitalization: TextCapitalization.characters,
              textInputAction: TextInputAction.done,
              maxLength: 64,
              inputFormatters: [const AsciiDigitsFormatter()],
              errorText: _referenceError(l10n),
            ),
            const Gap(AppSpace.sm),
            _SentAtField(
              value: _sentAt,
              error: _server['sent_at'],
              onPick: _busy ? null : () => unawaited(_pickTime()),
              onClear: _busy || _sentAt == null ? null : () => setState(() => _sentAt = null),
            ),
          ],
        ),
      ),
    );
  }
}

/// The receipt screenshot: take a photo or choose one, then a preview to replace or remove. Says whether it is required.
class _ReceiptPicker extends StatelessWidget {
  const _ReceiptPicker({
    required this.receipt,
    required this.required,
    required this.error,
    required this.busy,
    required this.onCamera,
    required this.onGallery,
    required this.onRemove,
  });

  final PickedPhoto? receipt;
  final bool required;
  final String? error;
  final bool busy;
  final VoidCallback onCamera;
  final VoidCallback onGallery;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final photo = receipt;
    final edge = error != null ? p.danger : p.line;
    return Semantics(
      container: true,
      label: l10n.fawranReceipt,
      child: Container(
        key: const ValueKey('fawran-receipt'),
        padding: const EdgeInsets.all(AppSpace.sm),
        decoration: BoxDecoration(
          color: p.surfaceMuted,
          borderRadius: AppRadius.inputAll,
          border: Border.all(color: edge, width: error != null ? 1.5 : 1),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(l10n.fawranReceipt, style: context.text.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
            const Gap(AppSpace.xxs),
            Text(
              required ? l10n.fawranReceiptRequired : l10n.fawranReceiptOptional,
              style: context.text.bodySmall?.copyWith(color: p.muted),
            ),
            const Gap(AppSpace.sm),
            if (photo != null)
              Row(
                children: [
                  ClipRRect(
                    borderRadius: AppRadius.imageAll,
                    child: Image.memory(
                      photo.bytes,
                      key: const ValueKey('fawran-receipt-preview'),
                      width: 84,
                      height: 112,
                      fit: BoxFit.cover,
                      gaplessPlayback: true,
                      errorBuilder: (_, _, _) => Container(
                        width: 84,
                        height: 112,
                        color: p.tint,
                        child: Icon(Icons.image_outlined, color: p.muted),
                      ),
                    ),
                  ),
                  const Gap(AppSpace.sm),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        AppButton.secondary(
                          key: const ValueKey('fawran-receipt-replace'),
                          label: l10n.fawranReceiptReplace,
                          icon: Icons.photo_library_outlined,
                          onPressed: busy ? null : onGallery,
                        ),
                        const Gap(AppSpace.xs),
                        AppButton.ghost(
                          key: const ValueKey('fawran-receipt-remove'),
                          label: l10n.fawranReceiptRemove,
                          icon: Icons.delete_outline_rounded,
                          onPressed: busy ? null : onRemove,
                        ),
                      ],
                    ),
                  ),
                ],
              )
            else
              Row(
                children: [
                  Expanded(
                    child: AppButton.secondary(
                      key: const ValueKey('fawran-receipt-gallery'),
                      label: l10n.fawranReceiptGallery,
                      icon: Icons.photo_library_outlined,
                      labelMaxLines: 2,
                      onPressed: busy ? null : onGallery,
                    ),
                  ),
                  const Gap(AppSpace.xs),
                  Expanded(
                    child: AppButton.secondary(
                      key: const ValueKey('fawran-receipt-camera'),
                      label: l10n.fawranReceiptCamera,
                      icon: Icons.photo_camera_outlined,
                      labelMaxLines: 2,
                      onPressed: busy ? null : onCamera,
                    ),
                  ),
                ],
              ),
            if (error != null) ...[
              const Gap(AppSpace.xs),
              Text(
                error!,
                key: const ValueKey('fawran-receipt-error'),
                style: context.text.bodySmall?.copyWith(color: p.danger),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// "Time sent (optional)": a time on today's Qatar clock (yesterday when that time is still ahead), with a way to clear it.
class _SentAtField extends StatelessWidget {
  const _SentAtField({required this.value, required this.error, required this.onPick, required this.onClear});
  final DateTime? value;
  final String? error;
  final VoidCallback? onPick;
  final VoidCallback? onClear;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final shown = value == null ? l10n.fawranSentAtPick : QatarTime.dateTime(value, context.localeCode);
    return InputDecorator(
      decoration: InputDecoration(
        labelText: l10n.fawranSentAt,
        errorText: error,
        suffixIcon: onClear == null
            ? const Icon(Icons.schedule_rounded)
            : IconButton(tooltip: l10n.fawranClear, icon: const Icon(Icons.close_rounded), onPressed: onClear),
      ),
      child: InkWell(
        key: const ValueKey('fawran-sent-at'),
        onTap: onPick,
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 2),
          child: Text(shown, style: context.text.bodyLarge?.copyWith(color: value == null ? p.muted : null)),
        ),
      ),
    );
  }
}

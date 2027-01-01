import 'dart:async';

import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/side_panel.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/ops/ops_input.dart';
import 'package:albahar_customer/ops/ops_models.dart';
import 'package:albahar_customer/ops/ops_repository.dart';
import 'package:albahar_customer/ops/ops_status_style.dart';
import 'package:albahar_customer/ops/ops_strings.dart';
import 'package:albahar_customer/ops/ops_widgets.dart';
import 'package:albahar_customer/ops/slide_to_confirm.dart';
import 'package:albahar_customer/ops/staff/fawran/fawran_payment_models.dart';
import 'package:albahar_customer/ops/staff/fawran/fawran_staff_strings.dart';
import 'package:albahar_customer/ops/staff/fawran/fawran_transfer_models.dart';
import 'package:albahar_customer/ops/staff/fawran/staff_fawran.dart';
import 'package:albahar_customer/ops/staff/staff_errors.dart';
import 'package:albahar_customer/ops/staff/staff_offline.dart';
import 'package:albahar_customer/ops/staff/staff_providers.dart';
import 'package:albahar_customer/ops/staff/staff_strings.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

// The payment actions staff take on an order (docs/api/FAWRAN.md, "Staff payment actions on the order"): the orders that wait for a
// Fawran payment, confirming a Fawran payment the customer did not report, and switching an order between Fawran and cash. Each flow
// refreshes through the app's provider container, because the card that opened it may be gone (paid, switched) by the time it ends.

/// The order number as people say it, without a leading "#".
String _plain(String number) => number.startsWith('#') ? number.substring(1) : number;

// ── The flows ─────────────────────────────────────────────────────────────────────────────────────────────────────────────────

/// How the "Confirm Fawran payment" form ended.
enum FawranPayEnd {
  /// Confirmed: the order is paid.
  paid,

  /// The order no longer waits for payment (cancelled or paid meanwhile): nothing was recorded.
  closed,

  /// The customer already reported a transfer: that report is the one to decide.
  reportWaiting,
}

typedef FawranPayOutcome = ({FawranPayEnd end, String message, String? transferId});

/// "Confirm Fawran payment for order #X?": the form, then the lists read again and a short message. When the customer already reported a
/// transfer, offers to open that report instead.
Future<void> confirmFawranPaymentFlow(
  BuildContext context, {
  required String orderId,
  required String number,
  String? amountDue,
}) async {
  final t = OpsStrings.of(context);
  final container = ProviderScope.containerOf(context, listen: false);
  final outcome = await showSidePanel<FawranPayOutcome>(
    context: context,
    title: t.fawranPayTitle(_plain(number)),
    scrollable: false,
    isForm: true,
    builder: (ctx) =>
        FawranPayForm(orderId: orderId, number: number, amountDue: amountDue, onDone: (o) => Navigator.of(ctx).pop(o)),
  );
  if (outcome == null) return;
  // Whatever happened, the lists show the real state now.
  refreshStaffPayments(container, orderId: orderId);
  if (!context.mounted) return;
  if (outcome.end == FawranPayEnd.reportWaiting) {
    await _offerReport(context, number: number, transferId: outcome.transferId, message: outcome.message);
  } else {
    showInfoSnack(context, outcome.message);
  }
}

/// The customer reported a transfer for the order: says so, and offers to open that report (Cancel stays the default).
Future<void> _offerReport(
  BuildContext context, {
  required String number,
  required String? transferId,
  required String message,
}) async {
  final t = OpsStrings.of(context);
  if (transferId == null) {
    showInfoSnack(context, message.isEmpty ? t.fawranReportWaitingHint : message);
    return;
  }
  final open = await opsConfirm(
    context,
    title: t.fawranReportWaitingTitle,
    body: t.fawranReportWaitingBody(_plain(number)),
    verb: t.fawranOpenReport,
  );
  if (open && context.mounted) await openFawranReport(context, transferId);
}

/// Opens a customer's transfer report on its own page (read first, so the page has something to show).
Future<void> openFawranReport(BuildContext context, String transferId) async {
  final repo = ProviderScope.containerOf(context, listen: false).read(opsRepositoryProvider);
  FawranTransfer? report;
  final ok = await staffGuarded(context, () async => report = await repo.fawranTransfer(transferId));
  final found = report;
  if (!ok || found == null || !context.mounted) return;
  await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => StaffFawranDetailScreen(transfer: found)));
}

/// What the payment window asked for when it closed.
enum StaffPaymentNext {
  /// The method was switched (or already was what was asked).
  changed,

  /// "Confirm payment": the Fawran form opens next.
  confirmFawran,

  /// The customer's transfer report opens next.
  openReport,
}

typedef StaffPaymentOutcome = ({StaffPaymentNext next, String? message, String? transferId, String? amountDue});

/// The order's payment window: how it pays and what is due, "Confirm payment" for an unpaid Fawran order, and the methods it can switch to
/// ([preselect] picks one to start with, as "Cash on delivery" on a card does). Read from the server when it opens.
Future<void> openOrderPayment(
  BuildContext context, {
  required String orderId,
  required String number,
  String? preselect,
}) async {
  final t = OpsStrings.of(context);
  final container = ProviderScope.containerOf(context, listen: false);
  final outcome = await showSidePanel<StaffPaymentOutcome>(
    context: context,
    title: preselect == null ? t.fawranPaymentOptions : t.fawranChangeMethod,
    subtitle: t.fawranPaymentOf(_plain(number)),
    scrollable: false,
    isForm: true,
    builder: (ctx) => StaffPaymentSheet(
      orderId: orderId,
      number: number,
      preselect: preselect,
      onDone: (o) => Navigator.of(ctx).pop(o),
    ),
  );
  if (outcome == null) return;
  switch (outcome.next) {
    case StaffPaymentNext.changed:
      refreshStaffPayments(container, orderId: orderId);
      if (context.mounted && outcome.message != null) showInfoSnack(context, outcome.message!);
    case StaffPaymentNext.confirmFawran:
      if (context.mounted) {
        await confirmFawranPaymentFlow(context, orderId: orderId, number: number, amountDue: outcome.amountDue);
      }
    case StaffPaymentNext.openReport:
      if (context.mounted && outcome.transferId != null) await openFawranReport(context, outcome.transferId!);
  }
}

/// After a transfer is marked not received: one question, "Switch order #X to cash on delivery?" (or pay at pickup, as the order's kind
/// allows; Keep Fawran is the default). Yes switches it at once, with the reason as its note, and the order goes to New. Nothing is asked
/// when the server offers no cash method for the order (it is paid, closed, or a colleague changed it); the order page still has the switch.
Future<void> offerCashAfterNotReceived(BuildContext context, {required String orderId, required String number}) async {
  final t = OpsStrings.of(context);
  final container = ProviderScope.containerOf(context, listen: false);
  final repo = container.read(opsRepositoryProvider);
  final OrderPayment pay;
  try {
    pay = await repo.orderPayment(orderId);
  } catch (_) {
    return;
  }
  final cash = pay.changeTo.where((o) => o.available && (o.method == 'cod' || o.method == 'pay_at_pickup')).firstOrNull;
  if (cash == null || !context.mounted) return;
  final n = _plain(pay.number.isEmpty ? number : pay.number);
  final yes = await opsConfirm(
    context,
    title: t.fawranNotReceivedQ(n, cash.method),
    body: t.fawranNotReceivedBody(cash.method),
    verb: t.fawranSwitchTo(cash.method),
    cancel: t.fawranKeepFawran,
  );
  if (!yes || !context.mounted) return;
  try {
    final change = await repo.changePaymentMethod(orderId, method: cash.method, note: t.fawranNotReceivedNote);
    Haptics.success();
    refreshStaffPayments(container, orderId: orderId);
    if (!context.mounted) return;
    final name = t.paymentMethodName(change.payment.paymentMethod.isEmpty ? cash.method : change.payment.paymentMethod);
    showInfoSnack(context, change.changed ? t.fawranSwitched(n, name) : t.fawranAlreadyMethod(n, name));
  } catch (e) {
    if (context.mounted) showStaffError(context, e);
  }
}

// ── The list of orders awaiting payment ───────────────────────────────────────────────────────────────────────────────────────

/// "Awaiting payment": the orders that wait for a Fawran payment with no transfer reported, oldest first. Each says what is due, how long
/// it has waited and until when it can be paid, and offers "Confirm payment" (the money is in the bank) and the cash method of its kind.
class FawranAwaitingList extends ConsumerWidget {
  const FawranAwaitingList({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final t = OpsStrings.of(context);
    final value = ref.watch(staffFawranOrdersProvider);
    final now = ref.watch(staffTickProvider);
    final paging = fawranOrdersPaging(value);
    // Opening the next page reads the open ones again: the rows stay on screen meanwhile.
    final shown = value.isLoading && value.hasValue && !value.hasError
        ? AsyncData<List<FawranAwaitingOrder>>(value.requireValue)
        : value;
    return OpsAsyncList<FawranAwaitingOrder>(
      value: shown,
      onRefresh: () async {
        ref.invalidate(staffFawranOrdersProvider);
        try {
          await ref.read(staffFawranOrdersProvider.future);
        } catch (_) {
          // The list shows the error with a retry.
        }
      },
      onRetry: () => ref.invalidate(staffFawranOrdersProvider),
      emptyIcon: Icons.hourglass_empty_rounded,
      emptyTitle: t.fawranEmptyAwaiting,
      emptyMessage: t.fawranEmptyAwaitingBody,
      footer: paging.more
          ? OutlinedButton(
              key: const ValueKey('fawran-awaiting-more'),
              style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
              onPressed: value.isLoading ? null : () => ref.read(staffFawranOrdersDepthProvider.notifier).more(),
              child: value.isLoading
                  ? Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2)),
                        const Gap(AppSpace.xs),
                        Text(t.loadingMore),
                      ],
                    )
                  : Text(t.loadMore),
            )
          : null,
      itemBuilder: (context, item) =>
          FawranAwaitingCard(key: ValueKey('fawran-await-${item.id}'), order: item, now: now),
    );
  }
}

/// One order awaiting a Fawran payment: its number and how long it has waited, the customer (with a call button) and the branch, the
/// amount due, until when it can be paid, the reason the last transfer was not confirmed, and the two ways forward.
class FawranAwaitingCard extends StatefulWidget {
  const FawranAwaitingCard({super.key, required this.order, required this.now});
  final FawranAwaitingOrder order;
  final DateTime now;

  @override
  State<FawranAwaitingCard> createState() => _FawranAwaitingCardState();
}

class _FawranAwaitingCardState extends State<FawranAwaitingCard> {
  bool _busy = false;

  /// One flow at a time from a card (a second tap while one is open does nothing).
  Future<void> _run(Future<void> Function() flow) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await flow();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _confirm() => unawaited(
    _run(
      () => confirmFawranPaymentFlow(
        context,
        orderId: widget.order.id,
        number: widget.order.number,
        amountDue: widget.order.amountDue,
      ),
    ),
  );

  void _cash() => unawaited(
    _run(
      () => openOrderPayment(
        context,
        orderId: widget.order.id,
        number: widget.order.number,
        preselect: widget.order.cashMethod,
      ),
    ),
  );

  void _options() =>
      unawaited(_run(() => openOrderPayment(context, orderId: widget.order.id, number: widget.order.number)));

  String _when(DateTime at, OpsStrings t) {
    final today = QatarTime.toQatar(widget.now);
    final day = QatarTime.toQatar(at);
    final sameDay = today.year == day.year && today.month == day.month && today.day == day.day;
    return sameDay ? QatarTime.time(at, t.code) : QatarTime.dateTime(at, t.code);
  }

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final p = context.palette;
    final o = widget.order;
    final minutes = o.waitedMinutes(widget.now);
    final waitColor = fawranWaitColor(context, minutes);
    final branch = o.branchCode ?? o.branchName;
    final who = o.customerName ?? o.customerPhone;
    final due = o.paymentDueAt;
    final passed = o.payTimePassed(widget.now);
    final rejection = o.lastRejection;
    final scale = MediaQuery.textScalerOf(context).scale(1);

    final wait = Semantics(
      label: t.fawranWaitedWords(minutes),
      excludeSemantics: true,
      child: Row(
        key: ValueKey('fawran-await-wait-${o.id}'),
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.schedule_rounded, size: 16, color: waitColor),
          const Gap(AppSpace.xxs),
          Flexible(
            child: Text(
              t.fawranWaited(minutes),
              style: context.text.labelMedium?.copyWith(
                color: waitColor,
                fontWeight: FawranWait.of(minutes) == FawranWait.calm ? null : FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    );

    final confirm = FilledButton.icon(
      key: ValueKey('fawran-await-confirm-${o.id}'),
      style: FilledButton.styleFrom(
        backgroundColor: p.success,
        foregroundColor: Colors.white,
        minimumSize: const Size.fromHeight(48),
      ),
      onPressed: _busy ? null : _confirm,
      icon: const Icon(Icons.verified_outlined, size: 18),
      label: Text(t.fawranVerify, textAlign: TextAlign.center),
    );
    final cash = OutlinedButton.icon(
      key: ValueKey('fawran-await-cash-${o.id}'),
      style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
      onPressed: _busy ? null : _cash,
      icon: const Icon(Icons.payments_outlined, size: 18),
      label: Text(t.fawranCashAction(o.cashMethod), textAlign: TextAlign.center),
    );

    return SurfaceCard(
      onTap: _busy ? null : _options,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // The order and how long it waited on one line when they fit; the wait moves under the order when they do not.
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: AppSpace.sm,
            runSpacing: AppSpace.xxs,
            children: [
              Wrap(
                spacing: AppSpace.xs,
                runSpacing: AppSpace.xxs,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Directionality(
                    textDirection: TextDirection.ltr,
                    child: Text(
                      '#${_plain(o.number)}',
                      style: context.text.titleMedium?.copyWith(fontWeight: FontWeight.w800),
                    ),
                  ),
                  if (o.inPreparation) StatusChip(label: t.fawranInPreparation, tone: StatusTone.info, dense: true),
                ],
              ),
              wait,
            ],
          ),
          if (who != null || branch != null) ...[
            const Gap(AppSpace.xs),
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (o.customerName != null)
                        Text(
                          o.customerName!,
                          style: context.text.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                      if (o.customerPhone != null)
                        Directionality(
                          textDirection: TextDirection.ltr,
                          child: Text(o.customerPhone!, style: context.text.bodyMedium?.copyWith(color: p.muted)),
                        ),
                      if (branch != null)
                        Row(
                          children: [
                            Icon(Icons.storefront_outlined, size: 16, color: p.muted),
                            const Gap(AppSpace.xxs),
                            Expanded(
                              child: Text(
                                branch,
                                style: context.text.bodySmall?.copyWith(color: p.muted),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                          ],
                        ),
                    ],
                  ),
                ),
                if (o.customerPhone != null)
                  IconButton.filledTonal(
                    key: ValueKey('fawran-await-call-${o.id}'),
                    tooltip: t.fawranCallCustomer(who!),
                    onPressed: () => unawaited(dial(context, o.customerPhone)),
                    icon: const Icon(Icons.call_rounded),
                  ),
              ],
            ),
          ],
          const Gap(AppSpace.sm),
          Wrap(
            spacing: AppSpace.md,
            runSpacing: AppSpace.xs,
            crossAxisAlignment: WrapCrossAlignment.end,
            children: [
              FawranAmountText(label: t.fawranAmountDue, amount: o.amountDue, strong: true),
              if (due != null)
                Row(
                  key: ValueKey('fawran-await-due-${o.id}'),
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(Icons.timer_outlined, size: 16, color: passed ? p.danger : p.muted),
                    const Gap(AppSpace.xxs),
                    Flexible(
                      child: Text(
                        passed ? t.fawranPayTimePassed : t.fawranPayBy(_when(due, t)),
                        style: context.text.labelMedium?.copyWith(
                          color: passed ? p.danger : p.muted,
                          fontWeight: passed ? FontWeight.w700 : null,
                        ),
                      ),
                    ),
                  ],
                ),
            ],
          ),
          if (rejection != null) ...[
            const Gap(AppSpace.xs),
            Container(
              key: ValueKey('fawran-await-rejection-${o.id}'),
              padding: const EdgeInsets.all(AppSpace.xs),
              decoration: BoxDecoration(color: p.warning.withValues(alpha: 0.12), borderRadius: AppRadius.inputAll),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(Icons.info_outline_rounded, size: 16, color: p.warning),
                  const Gap(AppSpace.xs),
                  Expanded(
                    child: Text(
                      t.fawranLastRejected(rejection.reasonLabel ?? t.fawranReason(rejection.reason)),
                      style: context.text.bodySmall?.copyWith(color: p.ink),
                    ),
                  ),
                ],
              ),
            ),
          ],
          const Gap(AppSpace.sm),
          StaffOnlineGate(
            label: t.fawranVerify,
            icon: Icons.verified_outlined,
            child: LayoutBuilder(
              // Side by side when both fit at the reader's text size; the main one first, on top, when they do not.
              builder: (context, c) => c.maxWidth / scale >= 300
                  ? Row(
                      children: [
                        Expanded(child: cash),
                        const Gap(AppSpace.sm),
                        Expanded(child: confirm),
                      ],
                    )
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [confirm, const Gap(AppSpace.xs), cash],
                    ),
            ),
          ),
        ],
      ),
    );
  }
}

// ── Confirm a Fawran payment on the order ─────────────────────────────────────────────────────────────────────────────────────

/// "Confirm Fawran payment for order #X?": the amount due, the box "I checked the bank account and the money arrived" (nothing can be
/// sent before it is ticked), the amount that arrived (the amount due to start with; less cannot be confirmed, more is confirmed for the
/// order and the difference raised for the office), the bank reference and a note, both optional. A slide or a button, as the person chose
/// for order steps.
class FawranPayForm extends ConsumerStatefulWidget {
  const FawranPayForm({super.key, required this.orderId, required this.number, this.amountDue, required this.onDone});
  final String orderId;
  final String number;

  /// "39.00", as the list or the order's payment said.
  final String? amountDue;
  final void Function(FawranPayOutcome outcome) onDone;

  @override
  ConsumerState<FawranPayForm> createState() => _FawranPayFormState();
}

class _FawranPayFormState extends ConsumerState<FawranPayForm> {
  late final _amount = TextEditingController(text: widget.amountDue ?? '');
  final _reference = TextEditingController();
  final _note = TextEditingController();
  bool _checked = false;
  bool _busy = false;
  String? _serverAmountError;
  String? _referenceError;
  String? _noteError;

  /// The amount due as the server last said it (a short answer names it).
  String? _expected;

  @override
  void initState() {
    super.initState();
    _expected = widget.amountDue;
    _amount.addListener(() {
      if (mounted && _serverAmountError != null) setState(() => _serverAmountError = null);
    });
  }

  @override
  void dispose() {
    _amount.dispose();
    _reference.dispose();
    _note.dispose();
    super.dispose();
  }

  double? get _due => double.tryParse(_expected ?? '');
  double? get _received => parseAmount(_amount.text);
  bool get _short {
    final e = _due;
    final r = _received;
    return e != null && r != null && r + 0.005 < e;
  }

  bool get _over {
    final e = _due;
    final r = _received;
    return e != null && r != null && r > e + 0.005;
  }

  bool get _ready => _checked && _received != null && _received! > 0 && !_short && !_busy;

  Future<void> _submit() async {
    if (!_ready) return;
    final t = OpsStrings.of(context);
    setState(() {
      _busy = true;
      _referenceError = null;
      _noteError = null;
    });
    try {
      await ref
          .read(opsRepositoryProvider)
          .confirmFawranPayment(
            widget.orderId,
            receivedAmount: _received!.toStringAsFixed(2),
            bankReference: normalizeDigits(_reference.text),
            note: _note.text,
          );
      Haptics.success();
      if (mounted) widget.onDone((end: FawranPayEnd.paid, message: t.fawranPaid, transferId: null));
    } on ApiException catch (e) {
      if (!mounted) return;
      switch (e.code) {
        case 'fawran_amount_short':
          Haptics.warning();
          final expected = fawranAmount(e.context['expected']) ?? _expected;
          setState(() {
            _expected = expected;
            _serverAmountError = t.fawranPayShort(t.money(expected ?? ''));
          });
        case 'fawran_report_waiting':
          widget.onDone((
            end: FawranPayEnd.reportWaiting,
            message: t.errorFor(e) ?? t.fawranReportWaitingHint,
            transferId: asStringOrNull(e.context['transfer_id']),
          ));
        case 'fawran_order_closed':
          widget.onDone((end: FawranPayEnd.closed, message: t.fawranOrderClosed, transferId: null));
        default:
          final amount = e.fieldError('received_amount');
          final reference = e.fieldError('bank_reference');
          final note = e.fieldError('note');
          if (amount == null && reference == null && note == null) {
            showStaffError(context, e);
          } else {
            setState(() {
              _serverAmountError = amount;
              _referenceError = reference;
              _noteError = note;
            });
          }
      }
    } catch (e) {
      if (mounted) showStaffError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final p = context.palette;
    final slide = ref.watch(opsStatusStyleProvider) == OpsStatusStyle.slide;
    final amountNote =
        _serverAmountError ??
        (_short
            ? t.fawranPayShort(t.money(_expected ?? ''))
            : (_amount.text.isNotEmpty && _received == null ? t.fawranAmountInvalid : null));
    final Widget action = slide
        ? SlideToConfirm(
            key: const ValueKey('fawran-pay-slide'),
            label: t.fawranVerifySlide,
            busyLabel: t.updating,
            loading: _busy,
            enabled: _ready,
            onConfirmed: _submit,
          )
        : FilledButton.icon(
            key: const ValueKey('fawran-pay-submit'),
            style: FilledButton.styleFrom(
              backgroundColor: p.success,
              foregroundColor: Colors.white,
              minimumSize: const Size.fromHeight(52),
            ),
            onPressed: _ready ? () => unawaited(_submit()) : null,
            icon: _busy
                ? const SizedBox(
                    width: 18,
                    height: 18,
                    child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                  )
                : const Icon(Icons.verified_outlined, size: 18),
            label: Text(t.fawranVerify),
          );
    return SidePanelLayout(
      footer: StaffOnlineGate(label: t.fawranVerify, icon: Icons.verified_outlined, child: action),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(t.fawranPayIntro, style: context.text.bodyMedium?.copyWith(color: p.muted)),
          const Gap(AppSpace.md),
          FawranAmountText(label: t.fawranAmountDue, amount: _expected, strong: true),
          const Gap(AppSpace.md),
          FawranCheckedBankBox(
            key: const ValueKey('fawran-pay-checked-bank'),
            checked: _checked,
            onChanged: _busy ? null : (v) => setState(() => _checked = v),
          ),
          const Gap(AppSpace.md),
          TextField(
            key: const ValueKey('fawran-pay-amount'),
            controller: _amount,
            enabled: !_busy,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            inputFormatters: const [AmountInputFormatter()],
            textDirection: TextDirection.ltr,
            onChanged: (_) => setState(() {}),
            decoration: InputDecoration(
              labelText: t.fawranReceivedLabel,
              prefixText: '${t.currency} ',
              errorText: amountNote,
              errorMaxLines: 4,
              helperText: _over ? t.fawranPayOver : null,
              helperMaxLines: 4,
            ),
          ),
          const Gap(AppSpace.sm),
          TextField(
            key: const ValueKey('fawran-pay-reference'),
            controller: _reference,
            enabled: !_busy,
            maxLength: 64,
            textDirection: TextDirection.ltr,
            decoration: InputDecoration(labelText: t.fawranBankReferenceOptional, errorText: _referenceError),
          ),
          const Gap(AppSpace.xs),
          TextField(
            key: const ValueKey('fawran-pay-note'),
            controller: _note,
            enabled: !_busy,
            maxLength: 500,
            minLines: 1,
            maxLines: 3,
            textCapitalization: TextCapitalization.sentences,
            decoration: InputDecoration(labelText: t.fawranNoteOptional, errorText: _noteError),
          ),
        ],
      ),
    );
  }
}

// ── The order's payment, and switching the method ──────────────────────────────────────────────────────────────────────────────

/// The order's payment as the server says it now: how it pays, what is due and paid; for an unpaid Fawran order "Confirm payment" (or why
/// it cannot be confirmed here); and the methods it can switch to, those that are not open shown switched off with the reason. Switching
/// asks first, with Cancel as the default.
class StaffPaymentSheet extends ConsumerStatefulWidget {
  const StaffPaymentSheet({
    super.key,
    required this.orderId,
    required this.number,
    this.preselect,
    required this.onDone,
  });
  final String orderId;
  final String number;

  /// The method chosen to start with ("cod" from a card's "Cash on delivery"), when it is open.
  final String? preselect;
  final void Function(StaffPaymentOutcome outcome) onDone;

  @override
  ConsumerState<StaffPaymentSheet> createState() => _StaffPaymentSheetState();
}

class _StaffPaymentSheetState extends ConsumerState<StaffPaymentSheet> {
  final _note = TextEditingController();
  String? _method;
  bool _picked = false;
  bool _busy = false;

  /// Why the server refused the last switch, in its words.
  String? _refusal;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  /// The method selected: the person's choice, else [StaffPaymentSheet.preselect] when it is open, else the only open one.
  String? _selected(OrderPayment pay) {
    if (_picked) return _method;
    final open = pay.changeTo.where((o) => o.available).toList();
    final pre = widget.preselect;
    if (pre != null && open.any((o) => o.method == pre)) return pre;
    return open.length == 1 ? open.single.method : null;
  }

  Future<void> _switch(OrderPayment pay, String method) async {
    if (_busy) return;
    final t = OpsStrings.of(context);
    final number = _plain(pay.number.isEmpty ? widget.number : pay.number);
    final yes = await opsConfirm(
      context,
      title: t.fawranSwitchQ(number, method),
      body: t.fawranSwitchBody(method),
      verb: t.fawranSwitchTo(method),
    );
    if (!yes || !mounted) return;
    setState(() {
      _busy = true;
      _refusal = null;
    });
    try {
      final change = await ref
          .read(opsRepositoryProvider)
          .changePaymentMethod(widget.orderId, method: method, note: _note.text);
      Haptics.success();
      if (!mounted) return;
      final name = t.paymentMethodName(change.payment.paymentMethod.isEmpty ? method : change.payment.paymentMethod);
      widget.onDone((
        next: StaffPaymentNext.changed,
        message: change.changed ? t.fawranSwitched(number, name) : t.fawranAlreadyMethod(number, name),
        transferId: null,
        amountDue: change.payment.amountDue,
      ));
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == 'payment_change_not_allowed') {
        Haptics.warning();
        final label = asStringOrNull(e.context['reason_label'])?.trim();
        final reason = asStringOrNull(e.context['reason']);
        setState(() {
          _refusal = t.fawranChangeRefused(label != null && label.isNotEmpty ? label : t.fawranPaymentReason(reason));
          _picked = false;
          _method = null;
        });
        // The options are read again, so what is open now is what is shown.
        ref.invalidate(staffOrderPaymentProvider(widget.orderId));
      } else {
        showStaffError(context, e);
      }
    } catch (e) {
      if (mounted) showStaffError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final provider = staffOrderPaymentProvider(widget.orderId);
    final read = ref.watch(provider);
    final pay = read.value;
    if (pay == null) {
      return SidePanelLayout(
        child: read.hasError
            ? ErrorState(error: read.error, onRetry: () => ref.invalidate(provider), compact: true)
            : const Padding(
                padding: EdgeInsets.all(AppSpace.xl),
                child: Center(child: CircularProgressIndicator()),
              ),
      );
    }
    final p = context.palette;
    final selected = _selected(pay);
    final options = pay.changeTo;
    final anyOpen = options.any((o) => o.available);
    final chosen = selected == null ? null : pay.optionFor(selected);
    final canSwitch = chosen != null && chosen.available && !_busy;
    final showConfirm = pay.isFawran && !pay.isPaid;
    final confirmReason = pay.confirm.reasonLabel ?? t.fawranPaymentReason(pay.confirm.reason);
    final paid = double.tryParse(pay.paidTotal ?? '') ?? 0;

    return SidePanelLayout(
      footer: anyOpen
          ? StaffOnlineGate(
              label: t.fawranChangeMethod,
              icon: Icons.swap_horiz_rounded,
              child: FilledButton.icon(
                key: const ValueKey('payment-change-submit'),
                style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52)),
                onPressed: canSwitch ? () => unawaited(_switch(pay, chosen.method)) : null,
                icon: _busy
                    ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                    : const Icon(Icons.swap_horiz_rounded, size: 18),
                label: Text(selected == null ? t.fawranChangeMethod : t.fawranSwitchTo(selected)),
              ),
            )
          : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (read.hasError) StaleBanner(onRetry: () => ref.invalidate(provider)),
          PanelSection(
            title: t.payment,
            children: [
              FawranField(label: t.fawranPaysBy, value: t.paymentMethodName(pay.paymentMethod)),
              FawranField(label: t.payment, value: pay.isPaid ? t.fawranStatusPaid : t.fawranStatusUnpaid),
              if (pay.amountDue != null)
                FawranField(label: t.fawranAmountDue, value: t.money(pay.amountDue!), emphasize: true),
              if (paid > 0) FawranField(label: t.fawranPaidSoFar, value: t.money(pay.paidTotal!)),
            ],
          ),
          if (showConfirm) ...[
            if (pay.confirm.allowed)
              StaffOnlineGate(
                label: t.fawranVerify,
                icon: Icons.verified_outlined,
                child: FilledButton.icon(
                  key: const ValueKey('payment-confirm-fawran'),
                  style: FilledButton.styleFrom(
                    backgroundColor: p.success,
                    foregroundColor: Colors.white,
                    minimumSize: const Size.fromHeight(48),
                  ),
                  onPressed: _busy
                      ? null
                      : () => widget.onDone((
                          next: StaffPaymentNext.confirmFawran,
                          message: null,
                          transferId: null,
                          amountDue: pay.amountDue,
                        )),
                  icon: const Icon(Icons.verified_outlined, size: 18),
                  label: Text(t.fawranVerify),
                ),
              )
            else
              _Notice(key: const ValueKey('payment-confirm-reason'), text: confirmReason),
            if (pay.waitingTransferId != null) ...[
              const Gap(AppSpace.xs),
              OutlinedButton.icon(
                key: const ValueKey('payment-open-report'),
                style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                onPressed: _busy
                    ? null
                    : () => widget.onDone((
                        next: StaffPaymentNext.openReport,
                        message: null,
                        transferId: pay.waitingTransferId,
                        amountDue: pay.amountDue,
                      )),
                icon: const Icon(Icons.receipt_long_outlined, size: 18),
                label: Text(t.fawranOpenReport),
              ),
            ],
            const Gap(AppSpace.md),
          ],
          if (pay.payTo != null && pay.isFawran && !pay.isPaid) _PayTo(to: pay.payTo!),
          Semantics(
            header: true,
            child: Text(t.fawranChangeMethod, style: context.text.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
          ),
          const Gap(AppSpace.xxs),
          Text(
            options.isEmpty || !anyOpen ? t.fawranNothingToChange : t.fawranChooseMethod,
            style: context.text.bodyMedium?.copyWith(color: p.muted),
          ),
          if (_refusal != null) ...[
            const Gap(AppSpace.xs),
            _Notice(key: const ValueKey('payment-change-refused'), text: _refusal!, danger: true),
          ],
          if (options.isNotEmpty)
            RadioGroup<String>(
              groupValue: selected,
              onChanged: (v) {
                if (_busy || v == null) return;
                Haptics.tap();
                setState(() {
                  _picked = true;
                  _method = v;
                  _refusal = null;
                });
              },
              child: Column(
                children: [
                  for (final o in options)
                    RadioListTile<String>(
                      key: ValueKey('payment-option-${o.method}'),
                      value: o.method,
                      enabled: o.available && !_busy,
                      contentPadding: EdgeInsets.zero,
                      title: Text(o.label ?? t.paymentMethodName(o.method)),
                      subtitle: o.available
                          ? null
                          : Text(
                              o.reasonLabel ?? t.fawranPaymentReason(o.reason),
                              key: ValueKey('payment-option-reason-${o.method}'),
                              style: context.text.bodySmall?.copyWith(color: p.muted),
                            ),
                    ),
                ],
              ),
            ),
          if (anyOpen) ...[
            const Gap(AppSpace.xs),
            TextField(
              key: const ValueKey('payment-change-note'),
              controller: _note,
              enabled: !_busy,
              maxLength: 300,
              minLines: 1,
              maxLines: 3,
              textCapitalization: TextCapitalization.sentences,
              decoration: InputDecoration(labelText: t.fawranNoteOptional),
            ),
          ],
        ],
      ),
    );
  }
}

/// Where the customer sends a Fawran transfer, so staff know which account to look in.
class _PayTo extends StatelessWidget {
  const _PayTo({required this.to});
  final FawranPayTo to;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    return PanelSection(
      title: t.fawranPayToTitle,
      children: [
        for (final m in to.methods)
          FawranField(
            key: ValueKey('payment-pay-to-${m.type}'),
            label: m.label.isNotEmpty
                ? m.label
                : switch (m.type) {
                    'mobile' => t.fawranPayToMobile,
                    'iban' => t.fawranPayToIban,
                    _ => m.type.toUpperCase(),
                  },
            value: m.value,
            copyValue: m.copy,
            copy: true,
            ltr: true,
          ),
        if (to.accountName != null) FawranField(label: t.fawranPayToAccount, value: to.accountName!),
        if (to.bankName != null) FawranField(label: t.fawranPayToBank, value: to.bankName!),
      ],
    );
  }
}

/// A short tinted line: why something cannot be done (amber), or why it was refused (red).
class _Notice extends StatelessWidget {
  const _Notice({super.key, required this.text, this.danger = false});
  final String text;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    final color = danger ? p.danger : p.warning;
    return Container(
      padding: const EdgeInsets.all(AppSpace.sm),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.12), borderRadius: AppRadius.inputAll),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(danger ? Icons.error_outline_rounded : Icons.info_outline_rounded, size: 18, color: color),
          const Gap(AppSpace.xs),
          Expanded(
            child: Text(text, style: context.text.bodyMedium?.copyWith(color: p.ink)),
          ),
        ],
      ),
    );
  }
}

// ── The way in from an order ──────────────────────────────────────────────────────────────────────────────────────────────────

/// "Payment options" in an order's window, for a person who may confirm Fawran payments, on an unpaid order that pays by Fawran or cash.
/// What can be done is read from the server when it is tapped.
class StaffPaymentEntry extends ConsumerStatefulWidget {
  const StaffPaymentEntry({super.key, required this.order});
  final QueueOrder order;

  /// Only orders that pay by Fawran or cash and are not paid yet.
  static bool appliesTo(QueueOrder o) =>
      o.orderId.isNotEmpty && kStaffPaymentMethods.contains(o.paymentMethod) && o.paymentStatus != 'paid';

  @override
  ConsumerState<StaffPaymentEntry> createState() => _StaffPaymentEntryState();
}

class _StaffPaymentEntryState extends ConsumerState<StaffPaymentEntry> {
  bool _busy = false;

  Future<void> _open() async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await openOrderPayment(context, orderId: widget.order.orderId, number: widget.order.number);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!ref.watch(staffCanVerifyFawranProvider)) return const SizedBox.shrink();
    final t = OpsStrings.of(context);
    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.xs),
      child: SizedBox(
        width: double.infinity,
        child: OutlinedButton.icon(
          key: const ValueKey('order-payment-options'),
          style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          onPressed: _busy ? null : () => unawaited(_open()),
          icon: _busy
              ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
              : const Icon(Icons.payments_outlined, size: 20),
          label: Text(t.fawranPaymentOptions, maxLines: 1, overflow: TextOverflow.ellipsis),
        ),
      ),
    );
  }
}

import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/fresh.dart';
import 'package:albahar_customer/core/widgets/skeleton.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/fawran/domain/fawran_models.dart';
import 'package:albahar_customer/features/fawran/presentation/fawran_order_card.dart';
import 'package:albahar_customer/features/fawran/presentation/fawran_report_form.dart';
import 'package:albahar_customer/features/fawran/presentation/fawran_words.dart';
import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/features/orders/presentation/order_detail_screen.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_live.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_providers.dart';
import 'package:albahar_customer/features/support/presentation/support_screens.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

/// Paying an order by Fawran (`/orders/{id}/fawran`): everything follows `order.fawran.state` and changes by itself when the branch decides
/// (the order's real-time messages, then a re-read).
///
///  - Waiting for the transfer: the amount, a live countdown to the deadline (and what happens at the end of it), where to send the money with
///    a copy button on every line, the order reference for the transfer note, and "I've sent it", which opens the report form.
///  - Being checked: a calm "we're checking it" with the steps so far. The customer may leave: a notification follows.
///  - Confirmed: a short celebration when it happens in front of the customer.
///  - Not confirmed: the branch's reason and note, the new deadline, "Send the details again" or another way to pay when allowed.
///  - Time ran out: what happened to the order, and a way to reach us.
class FawranPaymentScreen extends ConsumerStatefulWidget {
  const FawranPaymentScreen({super.key, required this.orderId, this.justPlaced = false});
  final String orderId;

  /// Arrived straight from checkout.
  final bool justPlaced;

  @override
  ConsumerState<FawranPaymentScreen> createState() => _FawranPaymentScreenState();
}

class _FawranPaymentScreenState extends ConsumerState<FawranPaymentScreen> with OrderActionsMixin<FawranPaymentScreen> {
  /// While the branch checks a transfer the order is read again now and then, in case a real-time message was missed.
  static const _checkEvery = Duration(seconds: 45);

  ProviderSubscription<AsyncValue<Order>>? _sub;
  Timer? _poll;

  /// The order as the report's answer returned it, shown until the next read of the order arrives (no flash of the old state).
  Order? _fresh;
  bool _celebrate = false;
  bool _reporting = false;

  @override
  void initState() {
    super.initState();
    _sub = ref.listenManual<AsyncValue<Order>>(orderDetailViewProvider(widget.orderId), (prev, next) {
      final before = prev?.value?.fawran?.state;
      final now = next.value?.fawran?.state;
      if (_fresh != null && next.hasValue && !next.isLoading) setState(() => _fresh = null);
      if (before != null && before != now) {
        if (now == FawranState.verified) {
          Haptics.success();
          setState(() => _celebrate = true);
        } else if (now == FawranState.rejected) {
          Haptics.warning();
        }
      }
      _syncPoll(now);
    }, fireImmediately: true);
  }

  @override
  void dispose() {
    _poll?.cancel();
    _sub?.close();
    super.dispose();
  }

  void _syncPoll(FawranState? state) {
    final want = state == FawranState.awaitingVerification;
    if (want && _poll == null) {
      _poll = Timer.periodic(_checkEvery, (_) {
        if (mounted) ref.invalidate(orderDetailProvider(widget.orderId));
      });
    } else if (!want) {
      _poll?.cancel();
      _poll = null;
    }
  }

  Future<void> _reload() async {
    ref.invalidate(orderDetailProvider(widget.orderId));
    try {
      await ref.read(orderDetailProvider(widget.orderId).future);
    } catch (_) {
      // The screen shows the error with a retry.
    }
  }

  Future<void> _report(Order o, FawranInfo info) async {
    if (_reporting) return;
    _reporting = true;
    try {
      final result = await showFawranReportForm(context, order: o, info: info);
      if (result == null || !mounted) return;
      final l10n = context.l10n;
      if (result.order != null) {
        setState(() => _fresh = result.order);
        // The next read replaces it (and brings anything that changed since).
        ref.invalidate(orderDetailProvider(widget.orderId));
        showInfoSnack(context, l10n.fawranSubmitted);
      } else if (result.message != null) {
        showInfoSnack(context, result.message!);
      }
    } finally {
      _reporting = false;
    }
  }

  void _viewOrder() {
    final router = GoRouter.of(context);
    if (router.canPop()) {
      router.pop();
    } else {
      router.go('/orders/${widget.orderId}');
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final async = ref.watch(orderDetailViewProvider(widget.orderId));
    final order = _fresh ?? async.value;
    final title = l10n.fawranScreenTitle;
    final tagline = order == null ? null : l10n.orderNumber(order.number);
    final info = order?.fawran;
    final canReport = info != null && info.state.needsCustomer && info.canReport;
    return FreshScaffold(
      header: FreshHeader(title: title, tagline: tagline),
      appBar: AppBar(title: Text(title)),
      bottomNavigationBar: order == null || info == null || !canReport
          ? null
          : _PinnedAction(
              label: info.state == FawranState.rejected ? l10n.fawranSendAgain : l10n.fawranSentIt,
              busy: runningAction != null,
              onPressed: () => unawaited(_report(order, info)),
            ),
      body: order != null
          ? RefreshIndicator(
              onRefresh: _reload,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(AppSpace.gutter, AppSpace.sm, AppSpace.gutter, AppSpace.xxl),
                children: [ContentWidth(child: _body(order))],
              ),
            )
          : async.hasError
          ? ErrorState(error: async.error, onRetry: () => ref.invalidate(orderDetailProvider(widget.orderId)))
          : const ListSkeleton(count: 4, leading: false),
    );
  }

  Widget _body(Order o) {
    final l10n = context.l10n;
    final info = o.fawran;
    if (info == null) {
      return _Outcome(
        icon: Icons.receipt_long_outlined,
        state: FawranState.unknown,
        title: l10n.fawranNotFawranTitle,
        body: l10n.fawranUnknownBody,
        actions: [AppButton.accent(label: l10n.fawranViewOrder, onPressed: _viewOrder)],
      );
    }
    final busy = runningAction;
    final children = <Widget>[];
    switch (info.state) {
      case FawranState.awaitingTransfer:
      case FawranState.rejected:
        if (info.state == FawranState.rejected) children.add(_RejectedBanner(info: info));
        children.add(
          _AmountHero(
            info: info,
            fallback: o.totals?.grandTotal.formatted ?? '',
            onElapsed: () => ref.invalidate(orderDetailProvider(o.id)),
          ),
        );
        if (!info.canReport) {
          children.add(
            AppButton.ghost(
              label: l10n.contactSupport,
              icon: Icons.support_agent_outlined,
              onPressed: () => unawaited(showNewTicketPanel(context, orderId: o.id)),
            ),
          );
        }
        children
          ..add(const _Steps())
          ..add(_PayTo(payTo: info.payTo))
          ..add(_Reference(reference: info.reference.isEmpty ? o.number : info.reference));
        if (info.canSwitchTo.isNotEmpty) {
          children.add(
            _OtherWays(methods: info.canSwitchTo, busy: busy, onSwitch: (m) => unawaited(switchPaymentTo(o, m))),
          );
        }
      case FawranState.awaitingVerification:
        children
          ..add(
            _Outcome(
              icon: Icons.hourglass_top_rounded,
              state: info.state,
              title: l10n.fawranVerifyingTitle,
              body: l10n.fawranVerifyingBody,
              pulse: true,
              footnote: info.lastReport?.submittedAt == null
                  ? null
                  : l10n.fawranReportedAt(QatarTime.dateTime(info.lastReport!.submittedAt, context.localeCode)),
            ),
          )
          ..add(const _Stages(done: 1))
          ..add(_Summary(info: info, order: o))
          ..add(_LiveNote(text: l10n.fawranLiveUpdates))
          ..add(
            AppButton.secondary(label: l10n.fawranViewOrder, icon: Icons.receipt_long_outlined, onPressed: _viewOrder),
          );
      case FawranState.verified:
        children
          ..add(
            _Outcome(
              icon: Icons.verified_rounded,
              state: info.state,
              title: l10n.fawranVerifiedTitle,
              body: l10n.fawranVerifiedBody,
              celebrate: _celebrate,
            ),
          )
          ..add(const _Stages(done: 3))
          ..add(_Summary(info: info, order: o))
          ..add(
            AppButton.accent(label: l10n.fawranViewOrder, icon: Icons.receipt_long_outlined, onPressed: _viewOrder),
          );
      case FawranState.expired:
        children.add(
          _Outcome(
            icon: Icons.timer_off_outlined,
            state: info.state,
            title: l10n.fawranExpiredTitle,
            body: l10n.fawranExpiredBody,
            actions: [
              AppButton.secondary(label: l10n.fawranViewOrder, onPressed: _viewOrder),
              AppButton.ghost(
                label: l10n.contactSupport,
                icon: Icons.support_agent_outlined,
                onPressed: () => unawaited(showNewTicketPanel(context, orderId: o.id)),
              ),
            ],
          ),
        );
      case FawranState.unknown:
        children.add(
          _Outcome(
            icon: Icons.receipt_long_outlined,
            state: info.state,
            title: paymentStatusLabel(l10n, o.paymentStatus, method: o.paymentMethod, fawran: info),
            body: l10n.fawranUnknownBody,
            actions: [AppButton.accent(label: l10n.fawranViewOrder, onPressed: _viewOrder)],
          ),
        );
    }
    return Column(
      key: ValueKey('fawran-state-${info.state.code}'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (var i = 0; i < children.length; i++) ...[if (i > 0) const Gap(AppSpace.md), children[i]],
      ],
    );
  }
}

/// "I've sent it" pinned at the bottom, above the keyboard-safe area.
class _PinnedAction extends StatelessWidget {
  const _PinnedAction({required this.label, required this.busy, required this.onPressed});
  final String label;
  final bool busy;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    return Material(
      color: Theme.of(context).colorScheme.surface,
      child: Container(
        decoration: BoxDecoration(
          border: Border(top: BorderSide(color: p.line)),
        ),
        child: SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(AppSpace.gutter, AppSpace.sm, AppSpace.gutter, AppSpace.sm),
            child: ContentWidth(
              child: AppButton.accent(
                key: const ValueKey('fawran-sent-it'),
                label: label,
                icon: Icons.task_alt_rounded,
                onPressed: busy ? null : onPressed,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The amount to send, big, with the time left to send it (or that the time is up).
class _AmountHero extends StatelessWidget {
  const _AmountHero({required this.info, required this.fallback, required this.onElapsed});
  final FawranInfo info;
  final String fallback;
  final VoidCallback onElapsed;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final due = info.reportDueAt;
    final amount = info.amount?.formatted ?? fallback;
    return SurfaceCard(
      padding: const EdgeInsets.all(AppSpace.lg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(l10n.fawranAmountLabel, style: context.text.labelLarge?.copyWith(color: p.muted)),
          const Gap(AppSpace.xxs),
          Semantics(
            label: '${l10n.fawranAmountLabel}: $amount',
            excludeSemantics: true,
            child: FittedBox(
              fit: BoxFit.scaleDown,
              alignment: AlignmentDirectional.centerStart,
              child: Text(
                amount,
                key: const ValueKey('fawran-amount-value'),
                style: context.text.displaySmall?.copyWith(fontWeight: FontWeight.w800, color: p.brassDeep),
              ),
            ),
          ),
          const Gap(AppSpace.xxs),
          Text(l10n.fawranExactAmount, style: context.text.bodySmall?.copyWith(color: p.muted)),
          if (info.canReport && due != null) ...[
            const Gap(AppSpace.md),
            FawranCountdown(dueAt: due, onElapsed: onElapsed, clockOffset: info.clockOffset),
            const Gap(AppSpace.xs),
            Text(
              l10n.fawranDueBy(QatarTime.time(due, context.localeCode)),
              style: context.text.bodySmall?.copyWith(color: p.muted),
            ),
          ] else if (!info.canReport) ...[
            const Gap(AppSpace.md),
            Container(
              key: const ValueKey('fawran-time-up'),
              padding: const EdgeInsets.all(AppSpace.sm),
              decoration: BoxDecoration(color: p.surfaceMuted, borderRadius: AppRadius.inputAll),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(Icons.timer_off_outlined, color: p.muted, size: 20),
                  const Gap(AppSpace.xs),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(l10n.fawranTimeUp, style: context.text.titleSmall),
                        Text(l10n.fawranTimeUpBody, style: context.text.bodySmall?.copyWith(color: p.muted)),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

/// The time left to report the transfer, counting down each second. Amber under five minutes, red under one; when it reaches zero the
/// order is read again (the server decides what happens to it).
class FawranCountdown extends StatefulWidget {
  const FawranCountdown({
    super.key,
    required this.dueAt,
    required this.onElapsed,
    this.clockOffset = Duration.zero,
    this.now,
  });
  final DateTime dueAt;
  final VoidCallback onElapsed;

  /// How far ahead of this phone's clock the server's clock is (`fawran.server_now`): the deadline is the server's.
  final Duration clockOffset;

  /// The clock (tests).
  final DateTime Function()? now;

  @override
  State<FawranCountdown> createState() => _FawranCountdownState();
}

class _FawranCountdownState extends State<FawranCountdown> {
  Timer? _tick;
  bool _told = false;

  DateTime _now() => (widget.now ?? DateTime.now)();
  Duration get _left => widget.dueAt.difference(_now().add(widget.clockOffset));

  @override
  void initState() {
    super.initState();
    _tick = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      setState(() {});
      if (!_told && _left <= Duration.zero) {
        _told = true;
        _tick?.cancel();
        widget.onElapsed();
      }
    });
  }

  @override
  void didUpdateWidget(FawranCountdown old) {
    super.didUpdateWidget(old);
    if (old.dueAt != widget.dueAt) _told = false;
  }

  @override
  void dispose() {
    _tick?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final left = _left;
    final color = left <= const Duration(minutes: 1)
        ? p.danger
        : left <= const Duration(minutes: 5)
        ? p.warning
        : p.brassDeep;
    final text = fawranTimeLeft(l10n, left);
    return Semantics(
      label: '${l10n.fawranTimeLeft}: $text',
      excludeSemantics: true,
      child: Container(
        key: const ValueKey('fawran-countdown'),
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.xs),
        decoration: BoxDecoration(color: color.withValues(alpha: 0.1), borderRadius: AppRadius.inputAll),
        child: Row(
          children: [
            Icon(Icons.timer_outlined, color: color, size: 20),
            const Gap(AppSpace.xs),
            Expanded(
              child: Text(l10n.fawranTimeLeft, style: context.text.bodyMedium?.copyWith(color: color)),
            ),
            Directionality(
              textDirection: TextDirection.ltr,
              child: Text(
                text,
                style: context.text.titleMedium?.copyWith(
                  color: color,
                  fontWeight: FontWeight.w800,
                  fontFeatures: const [FontFeature.tabularFigures()],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The three steps of paying by Fawran.
class _Steps extends StatelessWidget {
  const _Steps();

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final steps = [l10n.fawranStep1, l10n.fawranStep2, l10n.fawranStep3];
    return SurfaceCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(header: true, child: Text(l10n.fawranStepsTitle, style: context.text.titleMedium)),
          const Gap(AppSpace.sm),
          for (var i = 0; i < steps.length; i++)
            Padding(
              padding: EdgeInsets.only(top: i == 0 ? 0 : AppSpace.xs),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    width: 24,
                    height: 24,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(shape: BoxShape.circle, color: p.brassTint),
                    child: Text(
                      '${i + 1}',
                      style: context.text.labelMedium?.copyWith(color: p.brassDeep, fontWeight: FontWeight.w800),
                    ),
                  ),
                  const Gap(AppSpace.sm),
                  Expanded(child: Text(steps[i], style: context.text.bodyMedium)),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// Where to send the money: every way to reach the account, the account name and the bank, each with a copy button.
class _PayTo extends StatelessWidget {
  const _PayTo({required this.payTo});
  final FawranPayTo payTo;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    return SurfaceCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(header: true, child: Text(l10n.fawranPayToTitle, style: context.text.titleMedium)),
          const Gap(AppSpace.xs),
          if (!payTo.hasMethods)
            Text(
              l10n.fawranNoPayTo,
              key: const ValueKey('fawran-no-pay-to'),
              style: context.text.bodyMedium?.copyWith(color: p.danger),
            ),
          FawranPayToRows(payTo: payTo),
        ],
      ),
    );
  }
}

/// The shop's account, line by line (the payment page and the company account page): every way to reach it (the mobile number, the alias,
/// the IBAN; for a company the CR, ER or CL number) with a copy button and where to type it in the bank app, then the account name and the
/// bank. The steps are shown once under the list when every way shares them (an individual account: one field takes them all), else under
/// each line (a corporate account: one tab each), so the customer knows which tab to open.
class FawranPayToRows extends StatelessWidget {
  const FawranPayToRows({super.key, required this.payTo});
  final FawranPayTo payTo;

  /// Lines the steps up with the copy row's label (its icon and the gap after it).
  static const _labelInset = 20.0 + AppSpace.sm;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final methods = payTo.methods;
    final shared = payTo.sharedSteps;
    final rows = <Widget>[
      for (var i = 0; i < methods.length; i++)
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            FawranCopyRow(
              key: ValueKey('fawran-copy-${methods[i].type}'),
              label: fawranMethodLabel(l10n, methods[i]),
              value: methods[i].value,
              copyValue: methods[i].copy,
              icon: fawranMethodIcon(methods[i].type),
              ltr: true,
            ),
            if (shared == null && methods[i].steps.isNotEmpty)
              Padding(
                padding: const EdgeInsetsDirectional.only(start: _labelInset, bottom: AppSpace.sm),
                child: FawranBankSteps(key: ValueKey('fawran-steps-${methods[i].type}'), steps: methods[i].steps),
              ),
            if (shared != null && i == methods.length - 1)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpace.sm),
                child: FawranBankSteps(key: const ValueKey('fawran-steps'), steps: shared),
              ),
          ],
        ),
      if (payTo.accountName.isNotEmpty)
        FawranCopyRow(
          key: const ValueKey('fawran-copy-name'),
          label: l10n.fawranAccountNameLabel,
          value: payTo.accountName,
          copyValue: payTo.accountName,
          icon: Icons.badge_outlined,
        ),
      if (payTo.bankName case final bank? when bank.isNotEmpty)
        FawranCopyRow(
          key: const ValueKey('fawran-copy-bank'),
          label: l10n.fawranBankLabel,
          value: bank,
          copyValue: bank,
          icon: Icons.apartment_rounded,
        ),
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (methods.length > 1)
          Text(
            l10n.fawranAnyOneOfThese,
            key: const ValueKey('fawran-any-one'),
            style: context.text.bodySmall?.copyWith(color: p.muted),
          ),
        for (var i = 0; i < rows.length; i++) ...[if (i > 0) Divider(height: 1, color: p.line), rows[i]],
      ],
    );
  }
}

/// Where to type a detail in the bank app, as one small muted line: "In your bank app: Fawran › New beneficiary › Corporate › CR". The
/// chevrons point the way the language reads (mirrored in Arabic), and the steps follow it; read aloud as one sentence.
class FawranBankSteps extends StatelessWidget {
  const FawranBankSteps({super.key, required this.steps});
  final List<String> steps;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final muted = context.text.bodySmall?.copyWith(color: p.muted);
    final step = muted?.copyWith(color: p.ink, fontWeight: FontWeight.w600);
    return Semantics(
      container: true,
      label: '${l10n.fawranInYourBankApp} ${steps.join(', ')}',
      child: ExcludeSemantics(
        child: Wrap(
          crossAxisAlignment: WrapCrossAlignment.center,
          spacing: AppSpace.xxs,
          runSpacing: 2,
          children: [
            Text(l10n.fawranInYourBankApp, style: muted),
            for (var i = 0; i < steps.length; i++) ...[
              // Icons.chevron_right follows the reading direction: it points left in Arabic, where the steps run right to left.
              if (i > 0) Icon(Icons.chevron_right_rounded, size: 16, color: p.muted),
              Text(steps[i], style: step),
            ],
          ],
        ),
      ),
    );
  }
}

/// One detail to copy: its label, its value (left to right for numbers), and a copy button that says "Copied" where the finger is, with a
/// light tap and a message.
class FawranCopyRow extends StatefulWidget {
  const FawranCopyRow({
    super.key,
    required this.label,
    required this.value,
    required this.copyValue,
    required this.icon,
    this.ltr = false,
    this.emphasize = false,
  });

  final String label;
  final String value;

  /// What lands on the clipboard (the IBAN without spaces, the number without spaces).
  final String copyValue;
  final IconData icon;
  final bool ltr;
  final bool emphasize;

  @override
  State<FawranCopyRow> createState() => _FawranCopyRowState();
}

class _FawranCopyRowState extends State<FawranCopyRow> {
  Timer? _reset;
  bool _copied = false;

  @override
  void dispose() {
    _reset?.cancel();
    super.dispose();
  }

  Future<void> _copy() async {
    final l10n = context.l10n;
    await Clipboard.setData(ClipboardData(text: widget.copyValue));
    Haptics.tap();
    if (!mounted) return;
    setState(() => _copied = true);
    showInfoSnack(context, l10n.fawranCopiedValue(widget.label));
    _reset?.cancel();
    _reset = Timer(const Duration(seconds: 2), () {
      if (mounted) setState(() => _copied = false);
    });
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final valueStyle = (widget.emphasize ? context.text.headlineSmall : context.text.titleMedium)?.copyWith(
      fontWeight: FontWeight.w700,
      letterSpacing: widget.ltr ? 0.6 : null,
    );
    Widget value = Text(widget.value, style: valueStyle);
    if (widget.ltr) value = Directionality(textDirection: TextDirection.ltr, child: value);
    return InkWell(
      onTap: _copy,
      borderRadius: AppRadius.inputAll,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpace.sm),
        child: Row(
          children: [
            ExcludeSemantics(child: Icon(widget.icon, size: 20, color: p.muted)),
            const Gap(AppSpace.sm),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(widget.label, style: context.text.bodySmall?.copyWith(color: p.muted)),
                  const Gap(2),
                  Align(alignment: AlignmentDirectional.centerStart, child: value),
                ],
              ),
            ),
            Semantics(
              liveRegion: true,
              child: IconButton.filledTonal(
                tooltip: l10n.fawranCopyValue(widget.label),
                onPressed: _copy,
                icon: AnimatedSwitcher(
                  duration: AppDurations.fast,
                  child: Icon(
                    _copied ? Icons.check_rounded : Icons.copy_rounded,
                    key: ValueKey(_copied),
                    size: 20,
                    color: _copied ? p.success : null,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The order reference to write in the transfer note.
class _Reference extends StatelessWidget {
  const _Reference({required this.reference});
  final String reference;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    return Container(
      padding: const EdgeInsets.all(AppSpace.md),
      decoration: BoxDecoration(
        color: p.tint,
        borderRadius: AppRadius.cardAll,
        border: Border.all(color: p.brass.withValues(alpha: 0.28)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FawranCopyRow(
            key: const ValueKey('fawran-copy-reference'),
            label: l10n.fawranReferenceTitle,
            value: reference,
            copyValue: reference,
            icon: Icons.tag_rounded,
            ltr: true,
            emphasize: true,
          ),
          Text(l10n.fawranReferenceHint, style: context.text.bodySmall?.copyWith(color: p.brassDeep)),
        ],
      ),
    );
  }
}

/// What the branch decided after the last report, and the new deadline.
class _RejectedBanner extends StatelessWidget {
  const _RejectedBanner({required this.info});
  final FawranInfo info;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final colors = fawranStateColors(context, FawranState.rejected);
    final report = info.lastReport;
    final due = info.reportDueAt == null ? null : QatarTime.dateTime(info.reportDueAt, context.localeCode);
    final reason = report?.rejectReasonLabel;
    final note = report?.reviewNote;
    return Semantics(
      container: true,
      liveRegion: true,
      child: Container(
        key: const ValueKey('fawran-rejected'),
        padding: const EdgeInsets.all(AppSpace.md),
        decoration: BoxDecoration(
          color: colors.fill,
          borderRadius: AppRadius.cardAll,
          border: Border.all(color: colors.edge),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(Icons.error_outline_rounded, color: colors.accent),
            const Gap(AppSpace.sm),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    l10n.paymentStatusFawranRejected,
                    style: context.text.titleSmall?.copyWith(fontWeight: FontWeight.w700, color: colors.accent),
                  ),
                  if (reason != null && reason.isNotEmpty) ...[
                    const Gap(AppSpace.xxs),
                    Text(
                      l10n.fawranReasonLabel(reason),
                      style: context.text.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
                    ),
                  ],
                  if (note != null && note.isNotEmpty) ...[
                    const Gap(AppSpace.xxs),
                    Text(l10n.fawranReviewNote(note), style: context.text.bodyMedium),
                  ],
                  const Gap(AppSpace.xxs),
                  Text(
                    due == null ? l10n.fawranRejectedBodyNoTime : l10n.fawranRejectedBody(due),
                    style: context.text.bodySmall,
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Paying another way instead (cash on delivery / at the branch), when the server allows it.
class _OtherWays extends StatelessWidget {
  const _OtherWays({required this.methods, required this.busy, required this.onSwitch});
  final List<String> methods;
  final String? busy;
  final void Function(String method) onSwitch;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(l10n.fawranOtherWays, style: context.text.titleSmall?.copyWith(color: context.palette.muted)),
        for (final m in methods) ...[
          const Gap(AppSpace.xs),
          AppButton.secondary(
            key: ValueKey('fawran-switch-$m'),
            label: m == 'pay_at_pickup' ? l10n.payAtShowroomInstead : l10n.payOnDeliveryInstead,
            icon: m == 'pay_at_pickup' ? Icons.storefront_outlined : Icons.payments_outlined,
            labelMaxLines: 2,
            loading: busy == 'switch',
            onPressed: busy == null ? () => onSwitch(m) : null,
          ),
        ],
      ],
    );
  }
}

/// A state told in one card: a round icon (pulsing while the branch checks, popping in when confirmed), a title, the explanation, and its
/// buttons.
class _Outcome extends StatefulWidget {
  const _Outcome({
    required this.icon,
    required this.state,
    required this.title,
    required this.body,
    this.footnote,
    this.actions = const [],
    this.pulse = false,
    this.celebrate = false,
  });

  final IconData icon;
  final FawranState state;
  final String title;
  final String body;
  final String? footnote;
  final List<Widget> actions;
  final bool pulse;
  final bool celebrate;

  @override
  State<_Outcome> createState() => _OutcomeState();
}

class _OutcomeState extends State<_Outcome> with SingleTickerProviderStateMixin {
  late final AnimationController _anim = AnimationController(vsync: this, duration: const Duration(milliseconds: 900));
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    final reduce = MediaQuery.disableAnimationsOf(context);
    if (reduce) {
      _anim.value = 1;
    } else if (widget.celebrate) {
      unawaited(_anim.forward());
    } else if (widget.pulse) {
      // A few calm breaths, then it rests: never an endless animation.
      unawaited(_anim.repeat(reverse: true, count: 6));
    } else {
      _anim.value = 1;
    }
  }

  @override
  void dispose() {
    _anim.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final colors = fawranStateColors(context, widget.state);
    final p = context.palette;
    Widget badge = Container(
      width: 72,
      height: 72,
      decoration: BoxDecoration(shape: BoxShape.circle, color: colors.accent.withValues(alpha: 0.14)),
      child: Icon(widget.icon, size: 38, color: colors.accent),
    );
    if (widget.celebrate) {
      badge = ScaleTransition(
        scale: CurvedAnimation(parent: _anim, curve: Curves.elasticOut),
        child: badge,
      );
    } else if (widget.pulse) {
      badge = FadeTransition(opacity: Tween<double>(begin: 0.55, end: 1).animate(_anim), child: badge);
    }
    return Container(
      padding: const EdgeInsets.all(AppSpace.lg),
      decoration: BoxDecoration(
        color: colors.fill,
        borderRadius: AppRadius.cardAll,
        border: Border.all(color: colors.edge),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Center(child: ExcludeSemantics(child: badge)),
          const Gap(AppSpace.md),
          Semantics(
            header: true,
            liveRegion: true,
            child: Text(
              widget.title,
              textAlign: TextAlign.center,
              style: context.text.titleLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
          ),
          const Gap(AppSpace.xs),
          Text(
            widget.body,
            textAlign: TextAlign.center,
            style: context.text.bodyMedium?.copyWith(color: p.ink),
          ),
          if (widget.footnote != null) ...[
            const Gap(AppSpace.xs),
            Text(
              widget.footnote!,
              textAlign: TextAlign.center,
              style: context.text.bodySmall?.copyWith(color: p.muted),
            ),
          ],
          for (final a in widget.actions) ...[const Gap(AppSpace.sm), a],
        ],
      ),
    );
  }
}

/// How far the payment has come: transfer sent → being verified → order confirmed.
class _Stages extends StatelessWidget {
  const _Stages({required this.done});

  /// How many stages are complete (1: sent; 3: all).
  final int done;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final names = [l10n.fawranStageSent, l10n.fawranStageChecking, l10n.fawranStageConfirmed];
    return SurfaceCard(
      child: Column(
        children: [
          for (var i = 0; i < names.length; i++)
            Padding(
              padding: EdgeInsets.only(top: i == 0 ? 0 : AppSpace.xs),
              child: Row(
                children: [
                  Icon(
                    i < done
                        ? Icons.check_circle_rounded
                        : i == done
                        ? Icons.radio_button_checked_rounded
                        : Icons.radio_button_unchecked_rounded,
                    size: 22,
                    color: i < done
                        ? p.success
                        : i == done
                        ? p.info
                        : p.line,
                  ),
                  const Gap(AppSpace.sm),
                  Expanded(
                    child: Text(
                      names[i],
                      style: context.text.bodyMedium?.copyWith(
                        fontWeight: i == done ? FontWeight.w700 : null,
                        color: i > done ? p.muted : null,
                      ),
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// The amount and the reference of a reported transfer, and what the customer told us about it (`fawran.last_report`): the
/// amount sent, the account it came from, the bank reference, the time and whether a receipt went with it.
class _Summary extends StatelessWidget {
  const _Summary({required this.info, required this.order});
  final FawranInfo info;
  final Order order;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final report = info.lastReport;
    Widget row(String label, String value, {Key? key, bool ltr = true}) => Padding(
      key: key,
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Text(label, style: context.text.bodyMedium?.copyWith(color: p.muted)),
          ),
          const Gap(AppSpace.sm),
          Flexible(
            child: Directionality(
              textDirection: ltr ? TextDirection.ltr : Directionality.of(context),
              child: Text(
                value,
                textAlign: TextAlign.end,
                style: context.text.titleSmall?.copyWith(fontWeight: FontWeight.w700),
              ),
            ),
          ),
        ],
      ),
    );
    final from = [
      ?report?.senderName,
      if (report?.senderAccountHint != null) '••${report!.senderAccountHint}',
    ].join(' · ');
    final sent = report?.reportedAmount ?? info.amount ?? order.totals?.grandTotal;
    return SurfaceCard(
      key: const ValueKey('fawran-summary'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (report != null) ...[Text(l10n.fawranYouSent, style: context.text.titleSmall), const Gap(AppSpace.xxs)],
          row(report == null ? l10n.fawranAmountLabel : l10n.fawranAmountSent, sent?.formatted ?? ''),
          row(l10n.fawranReferenceTitle, info.reference.isEmpty ? order.number : info.reference),
          if (from.isNotEmpty) row(l10n.fawranSentFrom, from, key: const ValueKey('fawran-summary-from'), ltr: false),
          if (report?.senderBank != null) row(l10n.fawranBankLabel, report!.senderBank!, ltr: false),
          if (report?.bankReference != null) row(l10n.fawranSentReference, report!.bankReference!),
          if (report?.sentAt != null) row(l10n.fawranSentTime, QatarTime.time(report!.sentAt!, context.localeCode)),
          if (report?.hasReceipt ?? false) ...[
            const Gap(AppSpace.xxs),
            Row(
              children: [
                Icon(Icons.receipt_long_outlined, size: 18, color: p.success),
                const Gap(AppSpace.xs),
                Expanded(
                  child: Text(l10n.fawranReceiptAttached, style: context.text.bodySmall?.copyWith(color: p.muted)),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// "This page updates by itself", with a quiet live dot.
class _LiveNote extends StatelessWidget {
  const _LiveNote({required this.text});
  final String text;

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Container(
          width: 8,
          height: 8,
          decoration: BoxDecoration(shape: BoxShape.circle, color: p.success),
        ),
        const Gap(AppSpace.xs),
        Flexible(
          child: Text(text, style: context.text.bodySmall?.copyWith(color: p.muted)),
        ),
      ],
    );
  }
}

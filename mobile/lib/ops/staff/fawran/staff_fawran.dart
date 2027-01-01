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
import 'package:albahar_customer/ops/staff/fawran/fawran_staff_strings.dart';
import 'package:albahar_customer/ops/staff/fawran/fawran_transfer_models.dart';
import 'package:albahar_customer/ops/staff/fawran/staff_fawran_payment.dart';
import 'package:albahar_customer/ops/staff/staff_errors.dart';
import 'package:albahar_customer/ops/staff/staff_offline.dart';
import 'package:albahar_customer/ops/staff/staff_providers.dart';
import 'package:albahar_customer/ops/staff/staff_strings.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// The way in to the Fawran transfer checks, beside the branch's other counts: how many reports wait for a check (lit amber while any
/// wait), and a tap opens the lists. Shown only to people who may check transfers (`payments.verify_transfer`); the driver app has none of
/// this.
class StaffFawranPill extends ConsumerWidget {
  const StaffFawranPill({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final t = OpsStrings.of(context);
    final waiting = ref.watch(staffFawranWaitingProvider) ?? 0;
    final p = context.palette;
    final lit = waiting > 0;
    final dark = Theme.of(context).brightness == Brightness.dark;
    final bg = lit ? (dark ? p.warning.withValues(alpha: 0.16) : AppPalette.warningTint) : context.colors.surface;
    return Semantics(
      button: true,
      label: t.fawranWaitingTooltip(waiting),
      excludeSemantics: true,
      child: Material(
        key: const ValueKey('staff-fawran'),
        color: bg,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.inputAll,
          side: BorderSide(color: lit ? Colors.transparent : p.line),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () => unawaited(openStaffFawran(context)),
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: kMinInteractiveDimension),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.xs),
              child: Row(
                children: [
                  Icon(Icons.account_balance_outlined, size: 18, color: lit ? p.warning : p.muted),
                  const Gap(AppSpace.xs),
                  Text(
                    '$waiting',
                    key: const ValueKey('staff-fawran-count'),
                    style: context.text.titleMedium?.copyWith(color: p.ink, fontWeight: FontWeight.w700),
                  ),
                  const Gap(AppSpace.xs),
                  Expanded(
                    child: Text(
                      t.fawranPill,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: context.text.bodySmall?.copyWith(color: p.ink),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// At the top of the orders screen: how many Fawran orders of the branch wait for their payment, so nobody thinks an order is missing.
/// Those orders are not in the lists until the money is confirmed (or the order is switched to cash). A person who may confirm payments
/// taps it to open the Fawran lists; anyone else reads that the orders join New once paid. Nothing is shown when none wait.
class StaffAwaitingPaymentBanner extends ConsumerWidget {
  const StaffAwaitingPaymentBanner({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final n = ref.watch(staffOverviewProvider.select((o) => o.value?.awaitingPayment ?? 0));
    if (n <= 0) return const SizedBox.shrink();
    final t = OpsStrings.of(context);
    final canConfirm = ref.watch(staffCanVerifyFawranProvider);
    final p = context.palette;
    final dark = Theme.of(context).brightness == Brightness.dark;
    final title = t.fawranAwaitingBanner(n);
    final hint = t.fawranAwaitingBannerHint(canConfirm);
    return Padding(
      padding: const EdgeInsets.fromLTRB(AppSpace.gutter, AppSpace.sm, AppSpace.gutter, 0),
      child: Semantics(
        button: canConfirm,
        label: '$title. $hint',
        excludeSemantics: true,
        child: Material(
          key: const ValueKey('staff-awaiting-payment'),
          color: dark ? p.warning.withValues(alpha: 0.16) : AppPalette.warningTint,
          shape: const RoundedRectangleBorder(borderRadius: AppRadius.inputAll),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: canConfirm ? () => unawaited(openStaffFawran(context)) : null,
            child: Padding(
              padding: const EdgeInsets.all(AppSpace.sm),
              child: Row(
                children: [
                  Icon(Icons.hourglass_top_rounded, size: 22, color: p.warning),
                  const Gap(AppSpace.sm),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          title,
                          key: const ValueKey('staff-awaiting-payment-title'),
                          style: context.text.titleSmall?.copyWith(color: p.ink, fontWeight: FontWeight.w700),
                        ),
                        const Gap(AppSpace.xxs),
                        Text(hint, style: context.text.bodySmall?.copyWith(color: p.ink)),
                      ],
                    ),
                  ),
                  if (canConfirm) ...[
                    const Gap(AppSpace.xs),
                    Icon(
                      Directionality.of(context) == TextDirection.rtl
                          ? Icons.chevron_left_rounded
                          : Icons.chevron_right_rounded,
                      color: p.muted,
                    ),
                  ],
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Opens the transfer lists (the list of reports to check first).
Future<void> openStaffFawran(BuildContext context) =>
    Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const StaffFawranScreen()));

/// The Fawran payments of the branch in four lists: transfers to check (oldest first, with how long each has waited), orders awaiting
/// payment (no transfer reported yet: confirm the payment or switch to cash), confirmed, not confirmed. Each report opens its page: the
/// amounts, the sender, the receipt, and "Confirm payment" / "Reject transfer".
class StaffFawranScreen extends ConsumerWidget {
  const StaffFawranScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final t = OpsStrings.of(context);
    final waiting = ref.watch(staffFawranWaitingProvider);
    final awaiting = fawranOrdersPaging(ref.watch(staffFawranOrdersProvider)).total;
    // The ages move on with the staff clock, which also reads the lists again every two minutes.
    ref.watch(staffTickProvider);
    String counted(String label, int? n) => n == null || n == 0 ? label : '$label ($n)';
    return DefaultTabController(
      length: FawranTransferStatus.values.length + 1,
      child: Scaffold(
        appBar: AppBar(
          title: Text(t.fawranTransfers),
          actions: [
            IconButton(
              tooltip: t.refresh,
              icon: const Icon(Icons.refresh_rounded),
              onPressed: () => ref
                ..invalidate(staffFawranProvider)
                ..invalidate(staffFawranOrdersProvider),
            ),
          ],
          bottom: TabBar(
            // Four lists do not fit side by side on a phone in every language: the bar scrolls, starting at the first.
            isScrollable: true,
            tabAlignment: TabAlignment.start,
            tabs: [
              Tab(key: const ValueKey('fawran-tab-submitted'), text: counted(t.fawranTabWaiting, waiting)),
              Tab(key: const ValueKey('fawran-tab-awaiting'), text: counted(t.fawranTabAwaiting, awaiting)),
              Tab(key: const ValueKey('fawran-tab-verified'), text: t.fawranTabVerified),
              Tab(key: const ValueKey('fawran-tab-rejected'), text: t.fawranTabRejected),
            ],
          ),
        ),
        body: const TabBarView(
          children: [
            _TransferList(status: FawranTransferStatus.submitted),
            FawranAwaitingList(),
            _TransferList(status: FawranTransferStatus.verified),
            _TransferList(status: FawranTransferStatus.rejected),
          ],
        ),
      ),
    );
  }
}

class _TransferList extends ConsumerWidget {
  const _TransferList({required this.status});
  final FawranTransferStatus status;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final t = OpsStrings.of(context);
    final value = ref.watch(staffFawranProvider(status));
    final now = ref.watch(staffTickProvider);
    return OpsAsyncList<FawranTransfer>(
      value: value,
      onRefresh: () async {
        ref.invalidate(staffFawranProvider(status));
        try {
          await ref.read(staffFawranProvider(status).future);
        } catch (_) {
          // The list shows the error with a retry.
        }
      },
      onRetry: () => ref.invalidate(staffFawranProvider(status)),
      emptyIcon: status == FawranTransferStatus.submitted ? Icons.task_alt_rounded : Icons.account_balance_outlined,
      emptyTitle: switch (status) {
        FawranTransferStatus.submitted => t.fawranEmptyWaiting,
        FawranTransferStatus.verified => t.fawranEmptyVerified,
        FawranTransferStatus.rejected => t.fawranEmptyRejected,
      },
      emptyMessage: status == FawranTransferStatus.submitted ? t.fawranEmptyWaitingBody : '',
      itemBuilder: (context, item) => FawranTransferCard(
        transfer: item,
        now: now,
        onTap: () => unawaited(
          Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => StaffFawranDetailScreen(transfer: item))),
        ),
      ),
    );
  }
}

/// The tone of a waiting time: calm, amber after half an hour, red after two hours.
Color fawranWaitColor(BuildContext context, int minutes) => switch (FawranWait.of(minutes)) {
  FawranWait.alert => context.palette.danger,
  FawranWait.warn => context.palette.warning,
  FawranWait.calm => context.palette.muted,
};

/// Whether the amounts agree, as a chip: matches, differs, or less than the total.
class FawranMatchChip extends StatelessWidget {
  const FawranMatchChip({super.key, required this.transfer});
  final FawranTransfer transfer;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    if (transfer.reportedAmount == null || transfer.expectedAmount == null) return const SizedBox.shrink();
    final (label, tone, icon) = transfer.matches
        ? (t.fawranMatches, StatusTone.success, Icons.check_circle_outline_rounded)
        : transfer.reportedShort
        ? (t.fawranShort, StatusTone.danger, Icons.error_outline_rounded)
        : (t.fawranDiffers, StatusTone.warning, Icons.warning_amber_rounded);
    return StatusChip(key: ValueKey('fawran-match-${transfer.id}'), label: label, tone: tone, icon: icon, dense: true);
  }
}

/// One report in a list: order number, customer and branch, the two amounts with whether they match, the sender, how long it has
/// waited, and a warning when the same bank reference was used on another order.
class FawranTransferCard extends StatelessWidget {
  const FawranTransferCard({super.key, required this.transfer, required this.now, required this.onTap});
  final FawranTransfer transfer;
  final DateTime now;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final p = context.palette;
    final tr = transfer;
    final minutes = tr.waitedMinutes(now);
    final where = [tr.customerName, tr.branchCode ?? tr.branchName].whereType<String>().join(' · ');
    final sender = [
      if (tr.senderName.isNotEmpty) tr.senderName,
      if (tr.senderAccountHint.isNotEmpty) '••${tr.senderAccountHint}',
      ?tr.senderBank,
    ].join(' · ');
    final age = Semantics(
      label: t.fawranWaitedWords(minutes),
      excludeSemantics: true,
      child: Row(
        key: ValueKey('fawran-wait-${tr.id}'),
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.schedule_rounded, size: 16, color: fawranWaitColor(context, minutes)),
          const Gap(AppSpace.xxs),
          Flexible(
            child: Text(
              t.fawranWaited(minutes),
              style: context.text.labelMedium?.copyWith(
                color: fawranWaitColor(context, minutes),
                fontWeight: FawranWait.of(minutes) == FawranWait.calm ? null : FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    );
    return SurfaceCard(
      key: ValueKey('fawran-transfer-${tr.id}'),
      onTap: onTap,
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
                    child: Text(tr.orderNumber, style: context.text.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
                  ),
                  if (tr.attempt > 1)
                    StatusChip(label: t.fawranAttempt(tr.attempt), tone: StatusTone.info, dense: true),
                ],
              ),
              if (tr.waiting)
                age
              else
                StatusChip(
                  label: t.fawranStatus(tr.status),
                  tone: tr.status == 'verified' ? StatusTone.success : StatusTone.danger,
                  dense: true,
                ),
            ],
          ),
          if (where.isNotEmpty) ...[
            const Gap(2),
            Text(
              where,
              style: context.text.bodySmall?.copyWith(color: p.muted),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ],
          const Gap(AppSpace.sm),
          Wrap(
            spacing: AppSpace.md,
            runSpacing: AppSpace.xs,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              FawranAmountText(label: t.fawranExpected, amount: tr.expectedAmount),
              FawranAmountText(label: t.fawranReported, amount: tr.reportedAmount, strong: true),
              FawranMatchChip(transfer: tr),
            ],
          ),
          if (sender.isNotEmpty) ...[
            const Gap(AppSpace.xs),
            Row(
              children: [
                Icon(Icons.person_outline_rounded, size: 16, color: p.muted),
                const Gap(AppSpace.xxs),
                Expanded(
                  child: Text(sender, style: context.text.bodySmall, maxLines: 1, overflow: TextOverflow.ellipsis),
                ),
                if (tr.receiptUrl != null) Icon(Icons.receipt_long_outlined, size: 16, color: p.muted),
              ],
            ),
          ],
          if (tr.duplicate != null) ...[const Gap(AppSpace.xs), FawranDuplicateWarning(duplicate: tr.duplicate!)],
        ],
      ),
    );
  }
}

/// A small label over an amount ("Order total" / "QAR 39.00"); [strong] for the one that matters most.
class FawranAmountText extends StatelessWidget {
  const FawranAmountText({super.key, required this.label, required this.amount, this.strong = false});
  final String label;
  final String? amount;
  final bool strong;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(label, style: context.text.labelSmall?.copyWith(color: context.palette.muted)),
        Text(
          amount == null ? '—' : t.money(amount!),
          style: (strong ? context.text.titleSmall : context.text.bodyMedium)?.copyWith(
            fontWeight: strong ? FontWeight.w800 : FontWeight.w600,
          ),
        ),
      ],
    );
  }
}

/// "This bank reference was already used on order …": the same transfer may be reported twice.
class FawranDuplicateWarning extends StatelessWidget {
  const FawranDuplicateWarning({super.key, required this.duplicate});
  final FawranDuplicate duplicate;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final p = context.palette;
    final dark = Theme.of(context).brightness == Brightness.dark;
    return Container(
      key: const ValueKey('fawran-duplicate'),
      padding: const EdgeInsets.all(AppSpace.xs),
      decoration: BoxDecoration(
        color: dark ? p.danger.withValues(alpha: 0.16) : AppPalette.dangerTint,
        borderRadius: AppRadius.inputAll,
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(Icons.content_copy_rounded, size: 16, color: p.danger),
          const Gap(AppSpace.xs),
          Expanded(
            child: Text(
              t.fawranDuplicate(duplicate.orderNumber),
              style: context.text.bodySmall?.copyWith(color: p.ink),
            ),
          ),
        ],
      ),
    );
  }
}

/// One report on its own page: the amounts, the order, the transfer as the customer described it, the receipt (tap to zoom), the decision
/// once there is one, the order's earlier reports, and while it waits "Reject transfer" and "Confirm payment".
class StaffFawranDetailScreen extends ConsumerStatefulWidget {
  const StaffFawranDetailScreen({super.key, required this.transfer});

  /// The report as the list showed it (shown at once; the page then reads the full one).
  final FawranTransfer transfer;

  @override
  ConsumerState<StaffFawranDetailScreen> createState() => _StaffFawranDetailScreenState();
}

class _StaffFawranDetailScreenState extends ConsumerState<StaffFawranDetailScreen> {
  bool _deciding = false;

  Future<void> _reload() async {
    ref.invalidate(staffFawranDetailProvider(widget.transfer.id));
    try {
      await ref.read(staffFawranDetailProvider(widget.transfer.id).future);
    } catch (_) {
      // The list item stays shown.
    }
  }

  Future<void> _decide(FawranTransfer tr, {required bool verify}) async {
    if (_deciding) return;
    final t = OpsStrings.of(context);
    _deciding = true;
    try {
      final outcome = await showSidePanel<FawranDecisionOutcome>(
        context: context,
        title: verify ? t.fawranVerifyTitle : t.fawranRejectTitle,
        subtitle: tr.orderNumber,
        scrollable: false,
        isForm: true,
        builder: (ctx) => verify
            ? FawranVerifyForm(transfer: tr, onDone: (o) => Navigator.of(ctx).pop(o))
            : FawranRejectForm(transfer: tr, onDone: (o) => Navigator.of(ctx).pop(o)),
      );
      if (outcome == null || !mounted) return;
      // Whatever happened, the lists and this page show the real state now.
      refreshStaff(ref);
      ref.invalidate(staffFawranDetailProvider(tr.id));
      showInfoSnack(context, outcome.message);
      // Not received: the next step is usually cash, so it is offered here, in one question, before the page closes.
      if (outcome.decided && !verify) {
        await offerCashAfterNotReceived(context, orderId: tr.orderId, number: tr.orderNumber);
        if (!mounted) return;
      }
      if (outcome.decided && Navigator.of(context).canPop()) Navigator.of(context).pop();
    } finally {
      _deciding = false;
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final detail = ref.watch(staffFawranDetailProvider(widget.transfer.id));
    final tr = detail.value ?? widget.transfer;
    final now = ref.watch(staffTickProvider);
    final canDecide = tr.waiting && ref.watch(staffCanVerifyFawranProvider);
    final minutes = tr.waitedMinutes(now);
    return Scaffold(
      appBar: AppBar(
        title: Text(tr.orderNumber.isEmpty ? t.fawranTransfers : tr.orderNumber),
        actions: [IconButton(tooltip: t.refresh, icon: const Icon(Icons.refresh_rounded), onPressed: _reload)],
      ),
      bottomNavigationBar: canDecide
          ? _DecisionBar(onVerify: () => _decide(tr, verify: true), onReject: () => _decide(tr, verify: false))
          : null,
      body: RefreshIndicator(
        onRefresh: _reload,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(AppSpace.gutter, AppSpace.md, AppSpace.gutter, AppSpace.xxl),
          children: [
            if (detail.hasError && !detail.hasValue) StaleBanner(onRetry: _reload),
            SurfaceCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: FawranAmountText(label: t.fawranExpected, amount: tr.expectedAmount),
                      ),
                      Expanded(
                        child: FawranAmountText(label: t.fawranReported, amount: tr.reportedAmount, strong: true),
                      ),
                    ],
                  ),
                  const Gap(AppSpace.sm),
                  Wrap(
                    spacing: AppSpace.xs,
                    runSpacing: AppSpace.xs,
                    children: [
                      FawranMatchChip(transfer: tr),
                      if (tr.attempt > 1)
                        StatusChip(label: t.fawranAttempt(tr.attempt), tone: StatusTone.info, dense: true),
                      if (tr.waiting)
                        StatusChip(
                          label: t.fawranWaited(minutes),
                          icon: Icons.schedule_rounded,
                          tone: switch (FawranWait.of(minutes)) {
                            FawranWait.alert => StatusTone.danger,
                            FawranWait.warn => StatusTone.warning,
                            FawranWait.calm => StatusTone.neutral,
                          },
                          dense: true,
                        )
                      else
                        StatusChip(
                          label: t.fawranStatus(tr.status),
                          tone: tr.status == 'verified' ? StatusTone.success : StatusTone.danger,
                          dense: true,
                        ),
                    ],
                  ),
                  if (tr.duplicate != null) ...[
                    const Gap(AppSpace.sm),
                    FawranDuplicateWarning(duplicate: tr.duplicate!),
                  ],
                ],
              ),
            ),
            const Gap(AppSpace.md),
            if (!tr.waiting) _Decision(transfer: tr),
            PanelSection(
              title: t.fawranTransferTitle,
              children: [
                if (tr.senderName.isNotEmpty) FawranField(label: t.fawranSender, value: tr.senderName, emphasize: true),
                if (tr.senderAccountHint.isNotEmpty)
                  FawranField(label: t.fawranAccountHint, value: '••${tr.senderAccountHint}'),
                if (tr.senderBank != null) FawranField(label: t.fawranSenderBank, value: tr.senderBank!),
                if (tr.bankReference != null)
                  FawranField(label: t.fawranBankReference, value: tr.bankReference!, copy: true),
                if (tr.sentAt != null) FawranField(label: t.fawranSentAt, value: QatarTime.dateTime(tr.sentAt, t.code)),
                if (tr.submittedAt != null)
                  FawranField(label: t.fawranReportedAt, value: QatarTime.dateTime(tr.submittedAt, t.code)),
              ],
            ),
            PanelSection(
              title: t.fawranOrder,
              children: [
                FawranField(label: t.fawranOrder, value: tr.orderNumber),
                if (tr.customerName != null) FawranField(label: t.fawranCustomer, value: tr.customerName!),
                if (tr.customerPhone != null) FawranField(label: t.fawranPhone, value: tr.customerPhone!, copy: true),
                if (tr.branchName != null || tr.branchCode != null)
                  FawranField(label: t.fawranBranch, value: tr.branchName ?? tr.branchCode!),
              ],
            ),
            PanelSection(
              title: t.fawranReceipt,
              children: [FawranReceiptView(url: tr.receiptUrl, loading: detail.isLoading && !detail.hasValue)],
            ),
            if (tr.earlier.isNotEmpty)
              PanelSection(
                title: t.fawranEarlier,
                children: [for (final e in tr.earlier) _EarlierReport(report: e)],
              ),
          ],
        ),
      ),
    );
  }
}

/// "Reject transfer" and "Confirm payment" pinned at the bottom of a waiting report, switched off while offline.
class _DecisionBar extends StatelessWidget {
  const _DecisionBar({required this.onVerify, required this.onReject});
  final VoidCallback onVerify;
  final VoidCallback onReject;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final p = context.palette;
    return Material(
      color: Theme.of(context).colorScheme.surface,
      child: DecoratedBox(
        decoration: BoxDecoration(
          border: Border(top: BorderSide(color: p.line)),
        ),
        child: SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(AppSpace.gutter, AppSpace.sm, AppSpace.gutter, AppSpace.sm),
            child: StaffOnlineGate(
              label: t.fawranVerify,
              icon: Icons.verified_outlined,
              child: Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      key: const ValueKey('fawran-open-reject'),
                      style: OutlinedButton.styleFrom(
                        foregroundColor: p.danger,
                        side: BorderSide(color: p.danger.withValues(alpha: 0.5)),
                        minimumSize: const Size.fromHeight(48),
                      ),
                      onPressed: onReject,
                      icon: const Icon(Icons.block_rounded, size: 18),
                      label: Text(t.fawranReject, maxLines: 1, overflow: TextOverflow.ellipsis),
                    ),
                  ),
                  const Gap(AppSpace.sm),
                  Expanded(
                    child: FilledButton.icon(
                      key: const ValueKey('fawran-open-verify'),
                      style: FilledButton.styleFrom(
                        backgroundColor: p.success,
                        foregroundColor: Colors.white,
                        minimumSize: const Size.fromHeight(48),
                      ),
                      onPressed: onVerify,
                      icon: const Icon(Icons.verified_outlined, size: 18),
                      label: Text(t.fawranVerify, maxLines: 1, overflow: TextOverflow.ellipsis),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The decision on a report: confirmed (with what arrived) or not (with the reason), the note, who and when.
class _Decision extends StatelessWidget {
  const _Decision({required this.transfer});
  final FawranTransfer transfer;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final tr = transfer;
    final when = tr.reviewedAt == null ? null : QatarTime.dateTime(tr.reviewedAt, t.code);
    return PanelSection(
      title: t.fawranDecision,
      children: [
        FawranField(label: t.fawranDecision, value: t.fawranStatus(tr.status), emphasize: true),
        if (tr.status == 'verified' && tr.receivedAmount != null)
          FawranField(label: t.fawranReceived, value: t.money(tr.receivedAmount!)),
        if (tr.status == 'rejected') FawranField(label: t.fawranRejectReason, value: t.fawranReason(tr.rejectReason)),
        if (tr.reviewNote != null) FawranField(label: t.fawranNote, value: tr.reviewNote!),
        if (when != null)
          Text(
            tr.reviewedBy == null ? t.fawranDecidedAt(when) : t.fawranDecidedBy(tr.reviewedBy!, when),
            style: context.text.bodySmall?.copyWith(color: context.palette.muted),
          ),
      ],
    );
  }
}

class _EarlierReport extends StatelessWidget {
  const _EarlierReport({required this.report});
  final FawranTransfer report;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final p = context.palette;
    final r = report;
    final lines = [
      if (r.reportedAmount != null) t.money(r.reportedAmount!),
      if (r.senderName.isNotEmpty) r.senderName,
      if (r.submittedAt != null) QatarTime.dateTime(r.submittedAt, t.code),
    ].join(' · ');
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.xxs),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(
            r.status == 'verified' ? Icons.check_circle_outline_rounded : Icons.cancel_outlined,
            size: 18,
            color: r.status == 'verified' ? p.success : p.danger,
          ),
          const Gap(AppSpace.xs),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('${t.fawranAttempt(r.attempt)} · ${t.fawranStatus(r.status)}', style: context.text.bodyMedium),
                if (lines.isNotEmpty) Text(lines, style: context.text.bodySmall?.copyWith(color: p.muted)),
                if (r.status == 'rejected')
                  Text(
                    [t.fawranReason(r.rejectReason), ?r.reviewNote].join(' — '),
                    style: context.text.bodySmall?.copyWith(color: p.muted),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// The receipt picture from its short-lived link, kept in memory only (never written to the phone's storage). A tap opens it full screen
/// to zoom in; a link that expired says so, and pulling down reads a fresh one.
class FawranReceiptView extends StatelessWidget {
  const FawranReceiptView({super.key, required this.url, this.loading = false});
  final String? url;
  final bool loading;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final p = context.palette;
    final link = url;
    if (link == null) {
      if (loading) {
        return const Center(
          child: Padding(padding: EdgeInsets.all(AppSpace.md), child: CircularProgressIndicator()),
        );
      }
      return Text(t.fawranNoReceipt, key: const ValueKey('fawran-no-receipt'), style: context.text.bodyMedium);
    }
    Widget failed() => Container(
      height: 120,
      alignment: Alignment.center,
      padding: const EdgeInsets.all(AppSpace.md),
      color: p.surfaceMuted,
      child: Text(t.fawranReceiptFailed, textAlign: TextAlign.center, style: context.text.bodySmall),
    );
    return Semantics(
      button: true,
      label: '${t.fawranReceipt}. ${t.fawranTapToZoom}',
      child: InkWell(
        key: const ValueKey('fawran-receipt'),
        borderRadius: AppRadius.imageAll,
        onTap: () => unawaited(
          Navigator.of(context)
              .push(MaterialPageRoute<void>(fullscreenDialog: true, builder: (_) => _ReceiptZoom(url: link))),
        ),
        child: ClipRRect(
          borderRadius: AppRadius.imageAll,
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxHeight: 360),
            child: Stack(
              alignment: Alignment.bottomRight,
              children: [
                Image.network(
                  link,
                  fit: BoxFit.contain,
                  width: double.infinity,
                  loadingBuilder: (context, child, progress) => progress == null
                      ? child
                      : const SizedBox(height: 160, child: Center(child: CircularProgressIndicator())),
                  errorBuilder: (_, _, _) => failed(),
                ),
                Padding(
                  padding: const EdgeInsets.all(AppSpace.xs),
                  child: DecoratedBox(
                    decoration: BoxDecoration(color: Colors.black54, borderRadius: BorderRadius.circular(20)),
                    child: const Padding(
                      padding: EdgeInsets.all(6),
                      child: Icon(Icons.zoom_in_rounded, color: Colors.white, size: 20),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _ReceiptZoom extends StatelessWidget {
  const _ReceiptZoom({required this.url});
  final String url;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(backgroundColor: Colors.black, foregroundColor: Colors.white, title: Text(t.fawranReceipt)),
      body: InteractiveViewer(
        maxScale: 6,
        child: Center(
          child: Image.network(
            url,
            fit: BoxFit.contain,
            errorBuilder: (_, _, _) => Text(
              t.fawranReceiptFailed,
              style: const TextStyle(color: Colors.white),
              textAlign: TextAlign.center,
            ),
          ),
        ),
      ),
    );
  }
}

/// How a decision form ended: [decided] when this person's decision was taken (the page closes), false when a colleague decided first
/// (the page shows theirs); [message] for the person in both cases.
typedef FawranDecisionOutcome = ({bool decided, String message});

/// Who decided first, from a `fawran_already_decided` answer (when the server names them).
String? _decidedBy(ApiException e) {
  for (final key in ['reviewed_by', 'decided_by', 'by']) {
    final v = e.context[key];
    if (v is Map) {
      final name = asStringOrNull(v['name']);
      if (name != null && name.trim().isNotEmpty) return name.trim();
    } else if (v is String && v.trim().isNotEmpty) {
      return v.trim();
    }
  }
  return null;
}

FawranDecisionOutcome _alreadyDecided(OpsStrings t, ApiException e) {
  final by = _decidedBy(e);
  return (decided: false, message: by == null ? (t.errorFor(e) ?? e.message ?? '') : t.fawranAlreadyDecidedBy(by));
}

/// "Confirm payment": the order total, the box "I checked the bank account and the money arrived" (nothing can be sent before it is
/// ticked), the amount that arrived (the reported one to start with; less than the total cannot be confirmed, more raises a refund for
/// the office) and an optional note. A slide or a button, as the person chose for order steps.
class FawranVerifyForm extends ConsumerStatefulWidget {
  const FawranVerifyForm({super.key, required this.transfer, required this.onDone});
  final FawranTransfer transfer;
  final void Function(FawranDecisionOutcome outcome) onDone;

  @override
  ConsumerState<FawranVerifyForm> createState() => _FawranVerifyFormState();
}

class _FawranVerifyFormState extends ConsumerState<FawranVerifyForm> {
  late final _amount = TextEditingController(
    text: widget.transfer.reportedAmount ?? widget.transfer.expectedAmount ?? '',
  );
  final _note = TextEditingController();
  bool _checked = false;
  bool _busy = false;
  String? _serverAmountError;

  @override
  void initState() {
    super.initState();
    _amount.addListener(() {
      if (mounted) setState(() => _serverAmountError = null);
    });
  }

  @override
  void dispose() {
    _amount.dispose();
    _note.dispose();
    super.dispose();
  }

  double? get _expected => double.tryParse(widget.transfer.expectedAmount ?? '');
  double? get _received => parseAmount(_amount.text);
  bool get _short {
    final e = _expected;
    final r = _received;
    return e != null && r != null && r + 0.005 < e;
  }

  bool get _over {
    final e = _expected;
    final r = _received;
    return e != null && r != null && r > e + 0.005;
  }

  bool get _ready => _checked && _received != null && _received! > 0 && !_short && !_busy;

  Future<void> _submit() async {
    if (!_ready) return;
    final t = OpsStrings.of(context);
    setState(() => _busy = true);
    try {
      await ref
          .read(opsRepositoryProvider)
          .verifyFawranTransfer(widget.transfer.id, receivedAmount: _received!.toStringAsFixed(2), note: _note.text);
      Haptics.success();
      if (mounted) widget.onDone((decided: true, message: t.fawranVerified));
    } on ApiException catch (e) {
      if (!mounted) return;
      switch (e.code) {
        case 'fawran_amount_short':
          Haptics.warning();
          setState(() => _serverAmountError = t.fawranReceivedShort(t.money(widget.transfer.expectedAmount ?? '')));
        case 'fawran_already_decided':
          widget.onDone(_alreadyDecided(t, e));
        default:
          final field = e.fieldError('received_amount');
          if (field != null) {
            setState(() => _serverAmountError = field);
          } else {
            showStaffError(context, e);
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
    final expected = widget.transfer.expectedAmount;
    final amountNote =
        _serverAmountError ??
        (_short
            ? t.fawranReceivedShort(t.money(expected ?? ''))
            : (_amount.text.isNotEmpty && _received == null ? t.fawranAmountInvalid : null));
    final Widget action = slide
        ? SlideToConfirm(
            key: const ValueKey('fawran-verify-slide'),
            label: t.fawranVerifySlide,
            busyLabel: t.updating,
            loading: _busy,
            enabled: _ready,
            onConfirmed: _submit,
          )
        : FilledButton.icon(
            key: const ValueKey('fawran-verify-submit'),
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
          Text(t.fawranVerifyIntro, style: context.text.bodyMedium?.copyWith(color: p.muted)),
          const Gap(AppSpace.md),
          Row(
            children: [
              Expanded(
                child: FawranAmountText(label: t.fawranExpected, amount: expected, strong: true),
              ),
              Expanded(
                child: FawranAmountText(label: t.fawranReported, amount: widget.transfer.reportedAmount),
              ),
            ],
          ),
          const Gap(AppSpace.md),
          FawranCheckedBankBox(
            key: const ValueKey('fawran-checked-bank'),
            checked: _checked,
            onChanged: _busy ? null : (v) => setState(() => _checked = v),
          ),
          const Gap(AppSpace.md),
          TextField(
            key: const ValueKey('fawran-received-amount'),
            controller: _amount,
            enabled: !_busy,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            inputFormatters: const [AmountInputFormatter()],
            textDirection: TextDirection.ltr,
            decoration: InputDecoration(
              labelText: t.fawranReceivedLabel,
              prefixText: '${t.currency} ',
              errorText: amountNote,
              errorMaxLines: 4,
              helperText: _over ? t.fawranReceivedOver : null,
              helperMaxLines: 3,
            ),
          ),
          const Gap(AppSpace.sm),
          TextField(
            key: const ValueKey('fawran-verify-note'),
            controller: _note,
            enabled: !_busy,
            maxLength: 500,
            minLines: 1,
            maxLines: 3,
            textCapitalization: TextCapitalization.sentences,
            decoration: InputDecoration(labelText: t.fawranNoteOptional),
          ),
        ],
      ),
    );
  }
}

/// "I checked the bank account and the money arrived": the safety catch of every confirmation of a Fawran payment (nothing can be sent
/// before it is ticked). Tinted green once ticked; until then it says when to tick it.
class FawranCheckedBankBox extends StatelessWidget {
  const FawranCheckedBankBox({super.key, required this.checked, required this.onChanged});
  final bool checked;

  /// Null while the form is sending.
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final p = context.palette;
    final change = onChanged;
    return Material(
      color: checked ? p.success.withValues(alpha: 0.1) : p.surfaceMuted,
      borderRadius: AppRadius.inputAll,
      child: CheckboxListTile(
        value: checked,
        onChanged: change == null
            ? null
            : (v) {
                Haptics.tap();
                change(v ?? false);
              },
        controlAffinity: ListTileControlAffinity.leading,
        title: Text(t.fawranCheckedBank, style: context.text.bodyLarge?.copyWith(fontWeight: FontWeight.w600)),
        subtitle: checked ? null : Text(t.fawranCheckedBankNeeded),
        shape: const RoundedRectangleBorder(borderRadius: AppRadius.inputAll),
      ),
    );
  }
}

/// "Reject transfer": the reason (the money did not arrive, wrong amount, wrong reference, receipt cannot be read, other) and a note for
/// the customer (required for "Other reason"). The order is not cancelled: the customer may send the details again or pay another way.
class FawranRejectForm extends ConsumerStatefulWidget {
  const FawranRejectForm({super.key, required this.transfer, required this.onDone});
  final FawranTransfer transfer;
  final void Function(FawranDecisionOutcome outcome) onDone;

  @override
  ConsumerState<FawranRejectForm> createState() => _FawranRejectFormState();
}

class _FawranRejectFormState extends ConsumerState<FawranRejectForm> {
  final _note = TextEditingController();
  String? _reason;
  bool _busy = false;
  bool _tried = false;

  @override
  void initState() {
    super.initState();
    // The likely reason, chosen for the person: a short amount is "Wrong amount".
    if (widget.transfer.reportedShort) _reason = 'wrong_amount';
    _note.addListener(() {
      if (mounted && _tried) setState(() {});
    });
  }

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  bool get _noteMissing => _reason == 'other' && _note.text.trim().isEmpty;
  bool get _ready => _reason != null && !_noteMissing && !_busy;

  Future<void> _submit() async {
    if (_busy) return;
    setState(() => _tried = true);
    if (!_ready) {
      Haptics.warning();
      return;
    }
    final t = OpsStrings.of(context);
    setState(() => _busy = true);
    try {
      await ref
          .read(opsRepositoryProvider)
          .rejectFawranTransfer(widget.transfer.id, reason: _reason!, note: _note.text);
      Haptics.heavy();
      if (mounted) widget.onDone((decided: true, message: t.fawranRejected));
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == 'fawran_already_decided') {
        widget.onDone(_alreadyDecided(t, e));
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
    final p = context.palette;
    final slide = ref.watch(opsStatusStyleProvider) == OpsStatusStyle.slide;
    final Widget action = slide
        ? SlideToConfirm(
            key: const ValueKey('fawran-reject-slide'),
            label: t.fawranRejectSlide,
            busyLabel: t.updating,
            loading: _busy,
            enabled: _reason != null && !_noteMissing,
            onConfirmed: _submit,
          )
        : FilledButton.icon(
            key: const ValueKey('fawran-reject-submit'),
            style: FilledButton.styleFrom(
              backgroundColor: p.danger,
              foregroundColor: Colors.white,
              minimumSize: const Size.fromHeight(52),
            ),
            onPressed: _busy || _reason == null ? null : () => unawaited(_submit()),
            icon: _busy
                ? const SizedBox(
                    width: 18,
                    height: 18,
                    child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                  )
                : const Icon(Icons.block_rounded, size: 18),
            label: Text(t.fawranReject),
          );
    return SidePanelLayout(
      footer: StaffOnlineGate(label: t.fawranReject, icon: Icons.block_rounded, child: action),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(t.fawranRejectIntro, style: context.text.bodyMedium?.copyWith(color: p.muted)),
          const Gap(AppSpace.sm),
          Text(t.fawranRejectReason, style: context.text.titleSmall),
          RadioGroup<String>(
            groupValue: _reason,
            onChanged: (v) {
              if (_busy) return;
              Haptics.tap();
              setState(() => _reason = v);
            },
            child: Column(
              children: [
                for (final code in kFawranRejectReasons)
                  RadioListTile<String>(
                    key: ValueKey('fawran-reason-$code'),
                    value: code,
                    title: Text(t.fawranReason(code)),
                    contentPadding: EdgeInsets.zero,
                  ),
              ],
            ),
          ),
          TextField(
            key: const ValueKey('fawran-reject-note'),
            controller: _note,
            enabled: !_busy,
            maxLength: 500,
            minLines: 1,
            maxLines: 3,
            textCapitalization: TextCapitalization.sentences,
            decoration: InputDecoration(
              labelText: _reason == 'other' ? t.fawranNoteRequired : t.fawranNoteOptional,
              errorText: _tried && _noteMissing ? t.fawranNoteNeeded : null,
            ),
          ),
        ],
      ),
    );
  }
}

/// A label and its value on one line of a report's page, sharing the line so neither ever runs off it (large text, Arabic); the value
/// wraps. With [copy], a copy button at the end (the bank reference, the phone number).
class FawranField extends StatefulWidget {
  const FawranField({
    super.key,
    required this.label,
    required this.value,
    this.emphasize = false,
    this.copy = false,
    this.copyValue,
    this.ltr = false,
  });
  final String label;
  final String value;
  final bool emphasize;
  final bool copy;

  /// What the copy button puts on the clipboard when it differs from what is shown (a number without its spaces); [value] otherwise.
  final String? copyValue;

  /// The value reads left to right in Arabic too (a number, an IBAN), still at the end of the line.
  final bool ltr;

  @override
  State<FawranField> createState() => _FawranFieldState();
}

class _FawranFieldState extends State<FawranField> {
  Timer? _reset;
  bool _copied = false;

  @override
  void dispose() {
    _reset?.cancel();
    super.dispose();
  }

  Future<void> _copy() async {
    await Clipboard.setData(ClipboardData(text: widget.copyValue ?? widget.value));
    Haptics.tap();
    if (!mounted) return;
    setState(() => _copied = true);
    _reset?.cancel();
    _reset = Timer(const Duration(seconds: 2), () {
      if (mounted) setState(() => _copied = false);
    });
  }

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final style = widget.emphasize ? context.text.titleMedium : context.text.bodyMedium;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: widget.copy ? CrossAxisAlignment.center : CrossAxisAlignment.start,
        children: [
          Expanded(
            flex: 2,
            child: Text(widget.label, style: style?.copyWith(color: widget.emphasize ? null : context.palette.muted)),
          ),
          const Gap(AppSpace.sm),
          Expanded(
            flex: 3,
            child: Text(
              widget.value,
              textDirection: widget.ltr ? TextDirection.ltr : null,
              // The end of the line in the page's direction, whichever way the value itself reads.
              textAlign: widget.ltr
                  ? (Directionality.of(context) == TextDirection.rtl ? TextAlign.left : TextAlign.right)
                  : TextAlign.end,
              style: style?.copyWith(fontWeight: widget.emphasize ? FontWeight.w700 : FontWeight.w500),
            ),
          ),
          if (widget.copy)
            Semantics(
              liveRegion: true,
              child: IconButton(
                key: ValueKey('fawran-copy-${widget.label}'),
                tooltip: _copied ? t.copied : t.fawranCopy(widget.label),
                onPressed: _copy,
                icon: Icon(_copied ? Icons.check_rounded : Icons.copy_rounded, size: 20),
              ),
            ),
        ],
      ),
    );
  }
}

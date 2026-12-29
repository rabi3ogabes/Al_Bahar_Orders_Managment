import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/features/fawran/domain/fawran_models.dart';
import 'package:albahar_customer/features/fawran/presentation/fawran_words.dart';
import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:flutter/material.dart';

/// The colours of a Fawran state: rose while it waits for the customer, blue while the branch checks it, red after a rejection, quiet
/// once the time ran out, green once confirmed. Light and dark.
({Color fill, Color edge, Color accent}) fawranStateColors(BuildContext context, FawranState state) {
  final p = context.palette;
  final dark = Theme.of(context).brightness == Brightness.dark;
  Color soft(Color c, Color lightTint) => dark ? c.withValues(alpha: 0.14) : lightTint;
  return switch (state) {
    FawranState.awaitingTransfer ||
    FawranState.unknown => (fill: p.tint, edge: p.brass.withValues(alpha: 0.28), accent: p.brassDeep),
    FawranState.awaitingVerification => (
      fill: soft(p.info, AppPalette.infoTint.withValues(alpha: 0.6)),
      edge: p.info.withValues(alpha: 0.28),
      accent: p.info,
    ),
    FawranState.verified => (
      fill: soft(p.success, AppPalette.successTint.withValues(alpha: 0.6)),
      edge: p.success.withValues(alpha: 0.28),
      accent: p.success,
    ),
    FawranState.rejected => (
      fill: soft(p.danger, AppPalette.dangerTint.withValues(alpha: 0.6)),
      edge: p.danger.withValues(alpha: 0.3),
      accent: p.danger,
    ),
    FawranState.expired => (fill: p.surfaceMuted, edge: p.line, accent: p.muted),
  };
}

/// The Fawran part of the order page, near the top: what to send and by when, the check in progress, what the branch decided, or that the
/// time ran out. Its main button opens the Fawran screen (account details and the report form); paying another way is offered when the
/// server allows it. Every button is off while one of them runs.
class FawranOrderCard extends StatelessWidget {
  const FawranOrderCard({
    super.key,
    required this.order,
    required this.info,
    required this.busy,
    required this.onOpen,
    required this.onSwitch,
    this.showOpen = true,
  });

  final Order order;
  final FawranInfo info;

  /// The order action running now, or null.
  final String? busy;

  /// False in the order window, which pins the same button at its bottom.
  final bool showOpen;
  final VoidCallback onOpen;
  final void Function(String method) onSwitch;

  /// Whether the card has anything to say: a confirmed payment is shown by the "Paid" label alone.
  static bool shows(FawranInfo info) => info.state != FawranState.verified && info.state != FawranState.unknown;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final locale = context.localeCode;
    final state = info.state;
    final colors = fawranStateColors(context, state);
    final due = info.reportDueAt == null ? null : QatarTime.dateTime(info.reportDueAt, locale);
    final amount = info.amount?.formatted ?? order.totals?.grandTotal.formatted ?? '';
    final idle = busy == null;
    final report = info.lastReport;

    final lines = <String>[
      switch (state) {
        FawranState.awaitingTransfer =>
          due == null ? l10n.fawranCardWaitingBodyNoTime(amount) : l10n.fawranCardWaitingBody(amount, due),
        FawranState.awaitingVerification => l10n.fawranCardVerifyingBody,
        FawranState.rejected => due == null ? l10n.fawranRejectedBodyNoTime : l10n.fawranRejectedBody(due),
        FawranState.expired => l10n.fawranExpiredBody,
        FawranState.verified || FawranState.unknown => l10n.fawranUnknownBody,
      },
    ];
    final reason = report?.rejectReasonLabel;
    final note = report?.reviewNote;

    final needsCustomer = state.needsCustomer;
    final canOpen = showOpen && state != FawranState.expired;
    final primary = needsCustomer && info.canReport;
    final switches = needsCustomer ? info.canSwitchTo : const <String>[];

    return Semantics(
      container: true,
      explicitChildNodes: true,
      child: AnimatedContainer(
        key: const ValueKey('fawran-order-card'),
        duration: AppDurations.medium,
        padding: const EdgeInsetsDirectional.all(AppSpace.md),
        decoration: BoxDecoration(
          color: colors.fill,
          borderRadius: AppRadius.cardAll,
          border: Border.all(color: colors.edge),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                ExcludeSemantics(
                  child: Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(shape: BoxShape.circle, color: colors.accent.withValues(alpha: 0.14)),
                    child: Icon(fawranStateIcon(state), size: 20, color: colors.accent),
                  ),
                ),
                const Gap(AppSpace.sm),
                Expanded(
                  child: Padding(
                    padding: const EdgeInsetsDirectional.only(top: AppSpace.xxs),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Semantics(
                          header: true,
                          child: Text(
                            fawranStateTitle(l10n, state),
                            style: context.text.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                          ),
                        ),
                        const Gap(AppSpace.xxs),
                        for (final line in lines) Text(line, style: context.text.bodySmall?.copyWith(color: p.muted)),
                        if (state == FawranState.rejected && reason != null && reason.isNotEmpty) ...[
                          const Gap(AppSpace.xxs),
                          Text(
                            l10n.fawranReasonLabel(reason),
                            style: context.text.bodySmall?.copyWith(fontWeight: FontWeight.w600, color: colors.accent),
                          ),
                        ],
                        if (state == FawranState.rejected && note != null && note.isNotEmpty) ...[
                          const Gap(AppSpace.xxs),
                          Text(l10n.fawranReviewNote(note), style: context.text.bodySmall),
                        ],
                      ],
                    ),
                  ),
                ),
              ],
            ),
            if (canOpen) ...[
              const Gap(AppSpace.md),
              if (primary)
                AppButton.accent(
                  key: const ValueKey('fawran-open'),
                  label: state == FawranState.rejected ? l10n.fawranSendAgain : l10n.fawranCardOpen,
                  icon: Icons.account_balance_outlined,
                  onPressed: idle ? onOpen : null,
                )
              else
                AppButton.secondary(
                  key: const ValueKey('fawran-open'),
                  label: l10n.fawranCardDetails,
                  icon: Icons.receipt_long_outlined,
                  onPressed: idle ? onOpen : null,
                ),
            ],
            for (final method in switches) ...[
              const Gap(AppSpace.sm),
              AppButton.secondary(
                key: ValueKey('fawran-switch-$method'),
                label: method == 'pay_at_pickup' ? l10n.payAtShowroomInstead : l10n.payOnDeliveryInstead,
                icon: method == 'pay_at_pickup' ? Icons.storefront_outlined : Icons.payments_outlined,
                loading: busy == 'switch',
                labelMaxLines: 2,
                onPressed: idle ? () => onSwitch(method) : null,
              ),
            ],
          ],
        ),
      ),
    );
  }
}

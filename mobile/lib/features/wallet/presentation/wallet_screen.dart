import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/skeleton.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/wallet/data/wallet_repository.dart';
import 'package:albahar_customer/features/wallet/domain/wallet_models.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

/// The words of one wallet line: the app's own sentence for a known source, else what the server sent, else "Al Bahar wallet".
String walletSourceText(AppLocalizations l10n, WalletEntry e) => switch (e.source) {
  'refund' => l10n.walletSourceRefund,
  'order_payment' => l10n.walletSourceOrderPayment,
  'order_payment_reversal' => l10n.walletSourceOrderReversal,
  'referral_reward' => l10n.walletSourceReferral,
  'goodwill' => l10n.walletSourceGoodwill,
  'correction' => l10n.walletSourceCorrection,
  'expiry' => l10n.walletSourceExpiry,
  'fawran_overpayment' => l10n.walletSourceFawranOverpayment,
  _ => (e.title?.trim().isNotEmpty ?? false) ? e.title!.trim() : l10n.walletTitle,
};

/// «محفظة البحار»: the balance, how the wallet works and every movement (docs/api/WALLET.md).
class WalletScreen extends ConsumerWidget {
  const WalletScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final wallet = ref.watch(walletProvider);
    return Scaffold(
      appBar: AppBar(title: Text(l10n.walletTitle)),
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(walletProvider);
          await ref.read(walletProvider.future);
        },
        child: ListView(
          padding: const EdgeInsets.all(AppSpace.gutter),
          children: [
            ContentWidth(
              child: wallet.when(
                loading: () => const Skeleton(height: 220, radius: AppRadius.card),
                error: (e, _) => ErrorState(error: e, compact: true, onRetry: () => ref.invalidate(walletProvider)),
                data: (w) => w.enabled
                    ? WalletBody(summary: w)
                    : EmptyState(
                        icon: Icons.account_balance_wallet_outlined,
                        title: l10n.walletOffTitle,
                        message: l10n.walletOffBody,
                      ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class WalletBody extends StatelessWidget {
  const WalletBody({super.key, required this.summary});

  final WalletSummary summary;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final locale = context.localeCode;
    final w = summary;
    final expiry = w.expiryDays == null
        ? null
        : w.nextExpiryAt != null
        ? l10n.walletExpiryNext(w.expiryDays!, QatarTime.date(w.nextExpiryAt, locale))
        : l10n.walletExpiry(w.expiryDays!);
    final how = [
      (Icons.undo_rounded, l10n.walletHowRefunds, l10n.walletHowRefundsBody),
      (Icons.shopping_bag_outlined, l10n.walletHowPay, l10n.walletHowPayBody),
      (Icons.card_giftcard_rounded, l10n.walletHowRewards, l10n.walletHowRewardsBody),
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Container(
          key: const ValueKey('wallet-balance'),
          padding: const EdgeInsets.all(AppSpace.lg),
          decoration: BoxDecoration(
            borderRadius: AppRadius.lgAll,
            gradient: LinearGradient(colors: [context.colors.primary, context.palette.primarySoft]),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                l10n.walletTitle.toUpperCase(),
                style: context.text.labelSmall?.copyWith(color: context.palette.brass, letterSpacing: 2),
              ),
              const Gap(AppSpace.sm),
              Text(w.balance.formatted, style: context.text.displaySmall?.copyWith(color: Colors.white)),
              const Gap(AppSpace.xs),
              Text(l10n.walletLead, style: context.text.bodyMedium?.copyWith(color: Colors.white70)),
              if (expiry != null) ...[
                const Gap(AppSpace.xs),
                Row(
                  children: [
                    const Icon(Icons.schedule_rounded, size: 16, color: Colors.white60),
                    const Gap(AppSpace.xxs),
                    Expanded(
                      child: Text(expiry, style: context.text.bodySmall?.copyWith(color: Colors.white60)),
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),
        const Gap(AppSpace.md),
        for (final (icon, title, body) in how)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpace.xs),
            child: SurfaceCard(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  CircleAvatar(
                    radius: 18,
                    backgroundColor: context.palette.brassTint,
                    child: Icon(icon, size: 18, color: context.palette.brassDeep),
                  ),
                  const Gap(AppSpace.sm),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(title, style: context.text.titleSmall),
                        Text(body, style: context.text.bodySmall),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        const Gap(AppSpace.md),
        Text(l10n.walletHistory, style: context.text.titleLarge),
        if (w.entries.isEmpty)
          Padding(
            padding: const EdgeInsets.all(AppSpace.md),
            child: Text(l10n.walletNoHistory, style: context.text.bodySmall),
          )
        else
          for (final e in w.entries)
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: Icon(
                e.credit ? Icons.south_west_rounded : Icons.north_east_rounded,
                color: e.credit ? context.palette.success : context.palette.muted,
              ),
              title: Text(walletSourceText(l10n, e)),
              subtitle: Text(
                [
                  QatarTime.date(e.createdAt, locale),
                  if (e.orderNumber != null) e.orderNumber!,
                  if (e.credit && e.expiresAt != null) l10n.walletUsableUntil(QatarTime.date(e.expiresAt, locale)),
                ].join(' · '),
              ),
              trailing: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(
                    '${e.credit ? '+' : '−'} ${e.amount.formatted}',
                    style: context.text.titleSmall?.copyWith(color: e.credit ? context.palette.success : null),
                  ),
                  Text(l10n.walletBalanceAfter(e.balanceAfter.formatted), style: context.text.bodySmall),
                ],
              ),
              onTap: e.orderId == null ? null : () => context.push('/orders/${e.orderId}'),
            ),
      ],
    );
  }
}

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/features/wallet/domain/wallet_models.dart';
import 'package:flutter/material.dart';

/// Checkout: "Use my wallet balance (QAR X)". Shown only while the wallet is on and holds money (docs/api/WALLET.md). The wallet pays
/// first; whatever is left goes through the way to pay chosen below, and when it covers everything the order is paid at once.
class WalletCheckoutToggle extends StatelessWidget {
  const WalletCheckoutToggle({super.key, required this.view, required this.on, required this.onChanged});

  final WalletAtCheckout view;
  final bool on;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) {
    if (!view.offer || view.balance == null) return const SizedBox.shrink();
    final l10n = context.l10n;
    final note = !on
        ? l10n.walletCheckoutHint(view.balance!.formatted)
        : view.coversAll
        ? l10n.walletCheckoutCoversAll
        : (view.applied != null && view.due != null)
        ? l10n.walletCheckoutPartial(view.applied!.formatted, view.due!.formatted)
        : null;
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.sm),
      child: SurfaceCard(
        key: const ValueKey('wallet-toggle'),
        color: on ? context.palette.brassTint : null,
        padding: EdgeInsets.zero,
        child: SwitchListTile(
          value: on,
          onChanged: (v) {
            Haptics.tap();
            onChanged(v);
          },
          secondary: Icon(Icons.account_balance_wallet_outlined, color: context.palette.brassDeep),
          title: Text(l10n.walletCheckoutUse(view.balance!.formatted), style: context.text.titleSmall),
          subtitle: note == null ? null : Text(note, style: context.text.bodySmall),
        ),
      ),
    );
  }
}

/// The order summary: what the wallet pays and what is left to pay. Nothing while the wallet is not used.
class WalletSummaryRows extends StatelessWidget {
  const WalletSummaryRows({super.key, required this.view});

  final WalletAtCheckout view;

  @override
  Widget build(BuildContext context) {
    final applied = view.applied;
    if (applied == null) return const SizedBox.shrink();
    final l10n = context.l10n;
    return Padding(
      key: const ValueKey('wallet-rows'),
      padding: const EdgeInsets.only(top: AppSpace.xs),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SummaryRow(label: l10n.walletPaidFrom, value: '− ${applied.formatted}', valueColor: context.palette.success),
          if (view.due != null) SummaryRow(label: l10n.walletLeftToPay, value: view.due!.formatted, emphasize: true),
        ],
      ),
    );
  }
}

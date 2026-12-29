import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/auth/presentation/require_auth.dart';
import 'package:albahar_customer/features/cart/presentation/state/cart_controller.dart';
import 'package:albahar_customer/features/kits/domain/kit_models.dart';
import 'package:albahar_customer/features/kits/presentation/kit_providers.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

/// Adds kits to the cart from anywhere (a card, the kit page): a signed-out visitor is sent to sign in first, then comes back here.
Future<bool> addKitToCart(BuildContext context, WidgetRef ref, Kit kit, {int quantity = 1}) async {
  if (!requireAuth(context, ref)) return false;
  final l10n = context.l10n;
  try {
    await ref.read(cartControllerProvider.notifier).addKit(kit.id, quantity: quantity);
    if (context.mounted) {
      showInfoSnack(
        context,
        l10n.kitAdded,
        action: SnackBarAction(label: l10n.cartTitle, onPressed: () => GoRouter.of(context).go('/cart')),
      );
    }
    return true;
  } catch (e) {
    if (context.mounted) showErrorSnack(context, e);
    return false;
  }
}

/// The saving as the badge says it: "Save 12%" or "Save QAR 40"; nothing when the kit saves nothing.
class KitSavingBadge extends StatelessWidget {
  const KitSavingBadge({super.key, required this.kit});
  final Kit kit;

  @override
  Widget build(BuildContext context) {
    if (!kit.saves) return const SizedBox.shrink();
    final l10n = context.l10n;
    final percent = kit.savingBadgePercent;
    return StatusChip(
      label: percent != null ? l10n.kitSavePercent(percent) : l10n.kitSaveMoney(kit.saving.formatted),
      tone: StatusTone.danger,
      dense: true,
    );
  }
}

/// How tall a kit card of [width] has to be: the picture (4:3), then the text, which grows with the reader's text size.
double kitCardHeight(BuildContext context, double width) {
  final scale = MediaQuery.textScalerOf(context).scale(14) / 14;
  return (width - 16) * 0.75 + 40 + 132 * scale;
}

/// A kit in a shelf: its picture, how many items, the price against the products bought one by one, and one tap to add it.
class KitCard extends ConsumerStatefulWidget {
  const KitCard({super.key, required this.kit, this.width = 220});
  final Kit kit;
  final double width;

  @override
  ConsumerState<KitCard> createState() => _KitCardState();
}

class _KitCardState extends ConsumerState<KitCard> {
  bool _busy = false;

  Future<void> _add() async {
    if (_busy) return;
    setState(() => _busy = true);
    await addKitToCart(context, ref, widget.kit);
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    final k = widget.kit;
    final l10n = context.l10n;
    final palette = context.palette;
    final inCart = ref.watch(cartControllerProvider.select((c) => c.value?.kitQuantity(k.id) ?? 0));
    final state = k.state(inCart);
    return SizedBox(
      width: widget.width,
      child: SurfaceCard(
        padding: const EdgeInsets.all(8),
        onTap: () => unawaited(context.push('/kits/${k.slug.isEmpty ? k.id : k.slug}')),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Stack(
              children: [
                AspectRatio(
                  aspectRatio: 4 / 3,
                  child: AppNetworkImage(url: k.imageUrl, borderRadius: AppRadius.imageAll, semanticLabel: k.name),
                ),
                PositionedDirectional(
                  top: 6,
                  start: 6,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      StatusChip(
                        label: l10n.kitsEyebrow,
                        tone: StatusTone.accent,
                        icon: Icons.redeem_rounded,
                        dense: true,
                      ),
                      const Gap(4),
                      KitSavingBadge(kit: k),
                    ],
                  ),
                ),
              ],
            ),
            const Gap(AppSpace.xs),
            Text(k.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: context.text.titleSmall),
            Text(l10n.kitItemsCount(k.itemsCount), style: context.text.bodySmall?.copyWith(color: palette.muted)),
            const Spacer(),
            Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        k.price.formatted,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: context.text.titleMedium?.copyWith(color: palette.danger, fontWeight: FontWeight.w800),
                      ),
                      if (k.saves)
                        Text(
                          k.componentsTotal.formatted,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: context.text.bodySmall?.copyWith(
                            color: palette.muted,
                            decoration: TextDecoration.lineThrough,
                          ),
                        ),
                    ],
                  ),
                ),
                Semantics(
                  button: true,
                  label: '${l10n.kitAdd} · ${k.name}',
                  child: Material(
                    color: state == KitState.available ? context.colors.primary : palette.muted.withValues(alpha: 0.3),
                    shape: const CircleBorder(),
                    child: InkWell(
                      customBorder: const CircleBorder(),
                      onTap: state == KitState.available && !_busy ? _add : null,
                      child: SizedBox(
                        width: kMinTouchTarget,
                        height: kMinTouchTarget,
                        child: _busy
                            ? const Padding(
                                padding: EdgeInsets.all(12),
                                child: CircularProgressIndicator(strokeWidth: 2),
                              )
                            : Icon(Icons.add_shopping_cart_rounded, size: 20, color: context.colors.onPrimary),
                      ),
                    ),
                  ),
                ),
              ],
            ),
            if (state != KitState.available)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  state == KitState.limitReached ? l10n.kitLimitReached : l10n.kitSoldOut,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: context.text.labelSmall?.copyWith(color: palette.warning),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// A shelf of kits (home page, a category, a product's page). Draws nothing while loading fails or when there are none: never a hole.
class KitsShelf extends ConsumerWidget {
  const KitsShelf({super.key, this.where = KitsWhere.homePage, this.title});
  final KitsWhere where;
  final String? title;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final kits = ref.watch(kitsProvider(where)).value ?? const <Kit>[];
    if (kits.isEmpty) return const SizedBox.shrink();
    final l10n = context.l10n;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionHeader(
          title: title ?? l10n.kitsHomeTitle,
          subtitle: l10n.kitsEyebrow,
          actionLabel: l10n.kitsSeeAll,
          onAction: () => unawaited(context.push('/kits')),
        ),
        SizedBox(
          height: kitCardHeight(context, 220) + 24,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            clipBehavior: Clip.none,
            padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.gutter, 4, AppSpace.gutter, 20),
            itemCount: kits.length,
            separatorBuilder: (_, _) => const Gap(AppSpace.sm),
            itemBuilder: (_, i) => KitCard(kit: kits[i]),
          ),
        ),
      ],
    );
  }
}

/// A kit line of the cart: one line per kit, what it saves, the products inside in small print, its number and a way to remove it.
class CartKitLine extends ConsumerWidget {
  const CartKitLine({super.key, required this.line});
  final CartKit line;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final palette = context.palette;
    final k = line.kit;
    final issue = switch (line.issue) {
      'unavailable' => l10n.kitIssueUnavailable,
      'limit' => l10n.kitIssueLimit,
      'insufficient_stock' => l10n.kitIssueStock,
      _ => line.available ? null : l10n.kitIssueUnavailable,
    };
    final max = k == null ? line.quantity : (k.maxToAdd() > line.quantity ? k.maxToAdd() : line.quantity);
    Future<void> run(Future<void> Function() action) async {
      try {
        await action();
      } catch (e) {
        if (context.mounted) showErrorSnack(context, e);
      }
    }

    final controller = ref.read(cartControllerProvider.notifier);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: SurfaceCard(
        padding: const EdgeInsets.all(10),
        onTap: k == null ? null : () => unawaited(context.push('/kits/${k.slug.isEmpty ? k.id : k.slug}')),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SizedBox(
              width: 80,
              height: 80,
              child: AppNetworkImage(url: k?.imageUrl, borderRadius: AppRadius.imageAll, semanticLabel: k?.name),
            ),
            const Gap(AppSpace.sm),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  StatusChip(
                    label: l10n.kitCartLabel,
                    tone: StatusTone.accent,
                    icon: Icons.redeem_rounded,
                    dense: true,
                  ),
                  const Gap(4),
                  Text(
                    k?.name ?? l10n.kitNotFound,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: context.text.titleSmall,
                  ),
                  if (k != null)
                    Text(
                      k.items.map((i) => '${i.quantity} × ${i.name}').join(' · '),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: context.text.bodySmall?.copyWith(color: palette.muted),
                    ),
                  const Gap(AppSpace.xxs),
                  Text(line.lineTotal.formatted, style: context.text.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                  if (line.saving != null && line.saving!.displayValue > 0 && line.available)
                    Text(
                      l10n.kitCartSaving(line.saving!.formatted),
                      style: context.text.bodySmall?.copyWith(color: palette.success, fontWeight: FontWeight.w600),
                    ),
                  if (line.priceChanged)
                    Text(l10n.kitPriceChanged, style: context.text.bodySmall?.copyWith(color: palette.warning)),
                  if (issue != null) Text(issue, style: context.text.bodySmall?.copyWith(color: palette.danger)),
                  const Gap(AppSpace.xs),
                  Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    spacing: AppSpace.sm,
                    runSpacing: AppSpace.xs,
                    children: [
                      QuantityStepper(
                        value: line.quantity,
                        max: max < 1 ? 1 : max,
                        compact: true,
                        onChanged: (n) => run(() => controller.setKitQuantity(line.id, n)),
                      ),
                      TextButton.icon(
                        onPressed: () => run(() => controller.removeKit(line.id)),
                        icon: Icon(Icons.delete_outline_rounded, size: 18, color: palette.danger),
                        label: Text(l10n.kitRemove, style: TextStyle(color: palette.danger)),
                      ),
                    ],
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

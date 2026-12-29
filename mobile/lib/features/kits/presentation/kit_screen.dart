import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/skeleton.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/cart/presentation/state/cart_controller.dart';
import 'package:albahar_customer/features/kits/domain/kit_models.dart';
import 'package:albahar_customer/features/kits/presentation/kit_providers.dart';
import 'package:albahar_customer/features/kits/presentation/kit_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

/// `/kits`: every ready-made kit on sale, priced at the chosen branch.
class KitsScreen extends ConsumerWidget {
  const KitsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final kits = ref.watch(kitsProvider(KitsWhere.all));
    return Scaffold(
      appBar: AppBar(title: Text(l10n.kitsTitle)),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(kitsProvider(KitsWhere.all).future),
        child: kits.when(
          skipLoadingOnRefresh: true,
          loading: () => const ListSkeleton(count: 3),
          error: (e, _) => ErrorState(error: e, onRetry: () => ref.invalidate(kitsProvider(KitsWhere.all))),
          data: (list) => list.isEmpty
              ? EmptyState(
                  icon: Icons.redeem_rounded,
                  title: l10n.kitsEmpty,
                  message: l10n.kitsEmptyMessage,
                  actionLabel: l10n.startShopping,
                  onAction: () => context.go('/home'),
                )
              : LayoutBuilder(
                  builder: (context, box) {
                    final columns = box.maxWidth >= 900 ? 4 : (box.maxWidth >= 600 ? 3 : 2);
                    final cardWidth = (box.maxWidth - AppSpace.gutter * 2 - AppSpace.sm * (columns - 1)) / columns;
                    return CustomScrollView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      slivers: [
                        SliverPadding(
                          padding: const EdgeInsets.fromLTRB(
                            AppSpace.gutter,
                            AppSpace.sm,
                            AppSpace.gutter,
                            AppSpace.sm,
                          ),
                          sliver: SliverToBoxAdapter(child: Text(l10n.kitsSubtitle, style: context.text.bodyMedium)),
                        ),
                        SliverPadding(
                          padding: const EdgeInsets.fromLTRB(AppSpace.gutter, 0, AppSpace.gutter, AppSpace.xxl),
                          sliver: SliverGrid.builder(
                            gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                              crossAxisCount: columns,
                              mainAxisSpacing: AppSpace.sm,
                              crossAxisSpacing: AppSpace.sm,
                              mainAxisExtent: kitCardHeight(context, cardWidth),
                            ),
                            itemCount: list.length,
                            itemBuilder: (_, i) => KitCard(kit: list[i], width: double.infinity),
                          ),
                        ),
                      ],
                    );
                  },
                ),
        ),
      ),
    );
  }
}

/// `/kits/{slug}`: one kit, what is inside, the saving, and how many to add.
class KitScreen extends ConsumerStatefulWidget {
  const KitScreen({super.key, required this.slug});
  final String slug;

  @override
  ConsumerState<KitScreen> createState() => _KitScreenState();
}

class _KitScreenState extends ConsumerState<KitScreen> {
  int _qty = 1;
  bool _busy = false;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final kit = ref.watch(kitProvider(widget.slug));
    return Scaffold(
      appBar: AppBar(title: Text(kit.value?.name ?? l10n.kitsTitle)),
      body: kit.when(
        skipLoadingOnRefresh: true,
        loading: () => const ListSkeleton(count: 3),
        error: (e, _) => e is ApiException && e.statusCode == 404
            ? EmptyState(
                icon: Icons.redeem_rounded,
                title: l10n.kitNotFound,
                actionLabel: l10n.kitsSeeAll,
                onAction: () => context.pushReplacement('/kits'),
              )
            : ErrorState(error: e, onRetry: () => ref.invalidate(kitProvider(widget.slug))),
        data: _body,
      ),
    );
  }

  Widget _body(Kit k) {
    final l10n = context.l10n;
    final palette = context.palette;
    final inCart = ref.watch(cartControllerProvider.select((c) => c.value?.kitQuantity(k.id) ?? 0));
    final state = k.state(inCart);
    final max = k.maxToAdd(inCart);
    final qty = _qty.clamp(1, max < 1 ? 1 : max);
    final pics = k.gallery;
    return RefreshIndicator(
      onRefresh: () => ref.refresh(kitProvider(widget.slug).future),
      child: ListView(
        padding: const EdgeInsets.fromLTRB(AppSpace.gutter, AppSpace.sm, AppSpace.gutter, AppSpace.xxl),
        children: [
          ContentWidth(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                AspectRatio(
                  aspectRatio: 4 / 3,
                  child: pics.length > 1
                      ? PageView(
                          children: [
                            for (final p in pics)
                              AppNetworkImage(url: p, borderRadius: AppRadius.cardAll, semanticLabel: k.name),
                          ],
                        )
                      : AppNetworkImage(url: pics.firstOrNull, borderRadius: AppRadius.cardAll, semanticLabel: k.name),
                ),
                const Gap(AppSpace.md),
                Wrap(
                  spacing: AppSpace.xs,
                  runSpacing: AppSpace.xs,
                  children: [
                    StatusChip(
                      label: l10n.kitsEyebrow,
                      tone: StatusTone.accent,
                      icon: Icons.redeem_rounded,
                      dense: true,
                    ),
                    KitSavingBadge(kit: k),
                  ],
                ),
                const Gap(AppSpace.xs),
                Text(k.name, style: context.text.headlineSmall),
                if (k.description != null && k.description!.trim().isNotEmpty) ...[
                  const Gap(AppSpace.xs),
                  Text(k.description!, style: context.text.bodyMedium),
                ],
                const Gap(AppSpace.md),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text(
                      k.price.formatted,
                      style: context.text.headlineSmall?.copyWith(color: palette.danger, fontWeight: FontWeight.w800),
                    ),
                    const Gap(AppSpace.sm),
                    if (k.saves)
                      Flexible(
                        child: Text(
                          k.componentsTotal.formatted,
                          style: context.text.bodyMedium?.copyWith(
                            color: palette.muted,
                            decoration: TextDecoration.lineThrough,
                          ),
                        ),
                      ),
                  ],
                ),
                if (k.saves)
                  Text(
                    '${l10n.kitSaveMoney(k.saving.formatted)} · ${l10n.kitInsteadOf(k.componentsTotal.formatted)}',
                    style: context.text.bodySmall?.copyWith(color: palette.success, fontWeight: FontWeight.w600),
                  ),
                if (k.perCustomer != null)
                  Text(l10n.kitLimitPerCustomer(k.perCustomer!), style: context.text.bodySmall),
                if (k.endsAt != null)
                  Text(l10n.kitEnds(QatarTime.date(k.endsAt, context.localeCode)), style: context.text.bodySmall),
                const Gap(AppSpace.md),
                if (state == KitState.available && max > 1) ...[
                  Row(
                    children: [
                      Expanded(child: Text(l10n.kitQuantity, style: context.text.titleSmall)),
                      QuantityStepper(value: qty, max: max, onChanged: (n) => setState(() => _qty = n)),
                    ],
                  ),
                  const Gap(AppSpace.sm),
                ],
                AppButton(
                  label: l10n.kitAdd,
                  icon: Icons.add_shopping_cart_rounded,
                  loading: _busy,
                  onPressed: state == KitState.available && !_busy
                      ? () async {
                          setState(() => _busy = true);
                          final added = await addKitToCart(context, ref, k, quantity: qty);
                          if (mounted) setState(() => _busy = false);
                          if (added && mounted) setState(() => _qty = 1);
                        }
                      : null,
                ),
                if (state != KitState.available)
                  Padding(
                    padding: const EdgeInsets.only(top: AppSpace.xs),
                    child: Text(
                      state == KitState.limitReached ? l10n.kitLimitReached : l10n.kitSoldOut,
                      style: context.text.bodySmall?.copyWith(color: palette.warning),
                    ),
                  ),
                const Gap(AppSpace.lg),
                Text(l10n.kitInside, style: context.text.titleLarge),
                const Gap(AppSpace.xs),
                for (final i in k.items)
                  SurfaceCard(
                    padding: const EdgeInsets.all(AppSpace.xs),
                    onTap: () => unawaited(context.push('/products/${i.productId}')),
                    child: Row(
                      children: [
                        SizedBox(
                          width: 56,
                          height: 56,
                          child: AppNetworkImage(
                            url: i.imageUrl,
                            borderRadius: AppRadius.imageAll,
                            fit: BoxFit.contain,
                          ),
                        ),
                        const Gap(AppSpace.sm),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                i.name,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: context.text.titleSmall,
                              ),
                              if (i.variantName != null)
                                Text(i.variantName!, style: context.text.bodySmall?.copyWith(color: palette.muted)),
                              if (i.ratingCount > 0 && i.ratingAverage != null)
                                Row(
                                  children: [
                                    Icon(Icons.star_rounded, size: 14, color: palette.brass),
                                    const Gap(2),
                                    Text(
                                      '${i.ratingAverage!.toStringAsFixed(1)} (${i.ratingCount})',
                                      style: context.text.labelSmall,
                                    ),
                                  ],
                                ),
                            ],
                          ),
                        ),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: [
                            Directionality(
                              textDirection: TextDirection.ltr,
                              child: Text('× ${i.quantity}', style: context.text.titleSmall),
                            ),
                            if (i.unitPrice != null)
                              Text(
                                i.unitPrice!.formatted,
                                style: context.text.labelSmall?.copyWith(color: palette.muted),
                              ),
                          ],
                        ),
                      ],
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

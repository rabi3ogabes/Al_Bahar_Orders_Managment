import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/skeleton.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/cart/presentation/cart_panel.dart';
import 'package:albahar_customer/features/cart/presentation/state/cart_controller.dart';
import 'package:albahar_customer/features/repeat_orders/data/repeat_orders_repository.dart';
import 'package:albahar_customer/features/repeat_orders/presentation/repeat_orders_screen.dart';
import 'package:albahar_customer/features/running_low/data/running_low_repository.dart';
import 'package:albahar_customer/features/running_low/domain/running_low_models.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

/// "Running low?" («قرب يخلص؟»): what the customer probably needs again soon, ticked and ready, and one tap to put it in the bag. What cannot
/// be bought right now is shown but not ticked, and skipped with a note. Opened from the reminder (`albahar://running-low?r=…`) or the account.
class RunningLowScreen extends ConsumerStatefulWidget {
  const RunningLowScreen({super.key, this.reminderId});

  final String? reminderId;

  @override
  ConsumerState<RunningLowScreen> createState() => _RunningLowScreenState();
}

class _RunningLowScreenState extends ConsumerState<RunningLowScreen> {
  Map<String, int>? _picks;
  bool _busy = false;

  Map<String, int> _chosen(LowScreen s) => _picks ?? initialPicks(s.items);

  Future<void> _reorder(LowScreen s) async {
    final l10n = context.l10n;
    setState(() => _busy = true);
    try {
      final out = await ref.read(runningLowRepositoryProvider).reorder(reorderBody(_chosen(s), widget.reminderId));
      if (out.cart != null) {
        ref.read(cartControllerProvider.notifier).replace(out.cart!);
      } else {
        ref.invalidate(cartControllerProvider);
      }
      if (!mounted) return;
      final r = out.result;
      final notice = r.added == 0
          ? l10n.lowAddedNone
          : r.skipped.isEmpty
          ? l10n.lowAddedAll(r.added)
          : l10n.lowAddedSome(r.added, r.skipped.join(l10n.listSeparator));
      if (r.added > 0) {
        Haptics.success();
        unawaited(showCartPanel(context, notice: notice));
      } else {
        showInfoSnack(context, notice);
      }
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _mute(LowItem item) async {
    final l10n = context.l10n;
    try {
      await ref.read(lowPreferencesProvider.notifier).mute(item.product.id);
      if (mounted) showInfoSnack(context, l10n.lowMuted(item.product.name));
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final enabled = ref.watch(runningLowEnabledProvider);
    final screen = ref.watch(runningLowScreenProvider(widget.reminderId));
    final Widget body;
    if (enabled.isLoading && !enabled.hasValue) {
      body = const ListSkeleton(count: 3);
    } else if (!(enabled.value ?? false)) {
      body = EmptyState(icon: Icons.hourglass_bottom_rounded, title: l10n.lowTitle, message: l10n.lowOff);
    } else {
      body = screen.when(
        skipLoadingOnRefresh: true,
        loading: () => const ListSkeleton(count: 3),
        error: (e, _) => ErrorState(error: e, onRetry: () => ref.invalidate(runningLowScreenProvider(widget.reminderId))),
        data: (s) => RefreshIndicator(
          onRefresh: () => ref.refresh(runningLowScreenProvider(widget.reminderId).future),
          child: ListView(
            padding: const EdgeInsets.all(AppSpace.gutter),
            children: [
              ContentWidth(child: Text(l10n.lowIntro, style: context.text.bodyMedium)),
              if (s.allMuted) ...[
                const Gap(AppSpace.sm),
                ContentWidth(
                  child: SurfaceCard(
                    child: Row(
                      children: [
                        Expanded(child: Text(l10n.lowAllMuted, style: context.text.bodyMedium)),
                        TextButton(
                          onPressed: () => unawaited(ref.read(lowPreferencesProvider.notifier).muteAll(false)),
                          child: Text(l10n.lowTurnOn),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
              const Gap(AppSpace.md),
              if (s.items.isEmpty)
                ContentWidth(
                  child: EmptyState(
                    compact: true,
                    icon: Icons.hourglass_empty_rounded,
                    title: l10n.lowNone,
                    message: l10n.lowNoneText,
                    actionLabel: l10n.startShopping,
                    onAction: () => context.go('/home'),
                  ),
                )
              else
                for (final item in s.items)
                  ContentWidth(
                    child: _LowRow(
                      key: ValueKey('low-${item.product.id}'),
                      item: item,
                      quantity: item.variantId == null ? 0 : _chosen(s)[item.variantId] ?? 0,
                      onChanged: (q) => setState(() => _picks = {..._chosen(s), item.variantId!: q}),
                      onMute: () => unawaited(_mute(item)),
                    ),
                  ),
              const Gap(AppSpace.md),
              const ContentWidth(child: RunningLowSettingsCard()),
            ],
          ),
        ),
      );
    }
    final data = screen.value;
    final count = data == null ? 0 : _chosen(data).values.where((q) => q > 0).length;
    return Scaffold(
      appBar: AppBar(title: Text(l10n.lowTitle)),
      body: body,
      bottomNavigationBar: data == null || data.items.isEmpty || !(enabled.value ?? false)
          ? null
          : SafeArea(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(AppSpace.gutter, AppSpace.xs, AppSpace.gutter, AppSpace.sm),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    AppButton(
                      key: const ValueKey('low-reorder'),
                      label: l10n.lowReorder(count),
                      icon: Icons.shopping_bag_outlined,
                      loading: _busy,
                      onPressed: count == 0 || _busy ? null : () => unawaited(_reorder(data)),
                    ),
                    if (data.canRepeat && count > 0) ...[
                      const Gap(AppSpace.xs),
                      RepeatOrderButton(
                        label: l10n.lowMakeRepeat,
                        source: () => FromItems({
                          for (final e in _chosen(data).entries)
                            if (e.value > 0) e.key: e.value,
                        }),
                      ),
                    ],
                  ],
                ),
              ),
            ),
    );
  }
}

class _LowRow extends StatelessWidget {
  const _LowRow({super.key, required this.item, required this.quantity, required this.onChanged, required this.onMute});

  final LowItem item;
  final int quantity;
  final ValueChanged<int> onChanged;
  final VoidCallback onMute;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final palette = context.palette;
    final due = switch (lowDue(item.daysLeft)) {
      LowDue.overdue => l10n.lowOverdue,
      LowDue.today => l10n.lowDueToday,
      LowDue.tomorrow => l10n.lowDueTomorrow,
      LowDue.inDays => l10n.lowDueIn(item.daysLeft),
    };
    final basis = item.basis == LowBasis.learned ? l10n.lowBasisLearned(item.intervalDays) : l10n.lowBasisTypical(item.intervalDays);
    final ticked = quantity > 0;
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.sm),
      child: Card(
        margin: EdgeInsets.zero,
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.sm),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Checkbox(
                value: ticked,
                onChanged: item.canBuy ? (v) => onChanged(v == true ? (item.quantity < 1 ? 1 : item.quantity) : 0) : null,
                semanticLabel: item.product.name,
              ),
              InkWell(
                borderRadius: AppRadius.imageAll,
                onTap: () => unawaited(context.push('/products/${item.product.slug ?? item.product.id}')),
                child: Opacity(
                  opacity: item.canBuy ? 1 : 0.5,
                  child: ClipRRect(
                    borderRadius: AppRadius.imageAll,
                    child: SizedBox(
                      width: 64,
                      height: 64,
                      child: AppNetworkImage(url: item.product.image?.listUrl, memCacheWidth: 192),
                    ),
                  ),
                ),
              ),
              const Gap(AppSpace.sm),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(item.product.name, style: context.text.titleSmall, maxLines: 2, overflow: TextOverflow.ellipsis),
                    const Gap(AppSpace.xxs),
                    Text(
                      due,
                      style: context.text.bodySmall?.copyWith(
                        color: item.daysLeft <= 0 ? palette.brassDeep : null,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    Text(basis, style: context.text.labelSmall?.copyWith(color: palette.muted)),
                    if (item.note != null)
                      Text(item.note!, style: context.text.labelSmall?.copyWith(color: palette.warning)),
                    if (item.product.price != null)
                      Padding(
                        padding: const EdgeInsets.only(top: AppSpace.xxs),
                        child: Text(item.product.price!.finalPrice.formatted, style: context.text.labelLarge),
                      ),
                    // The quantity and "Don't remind me" share a line when there is room, and wrap on a narrow phone.
                    Wrap(
                      alignment: WrapAlignment.spaceBetween,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      spacing: AppSpace.xs,
                      children: [
                        if (ticked) QuantityStepper(value: quantity, compact: true, onChanged: onChanged),
                        TextButton.icon(
                          onPressed: onMute,
                          icon: const Icon(Icons.notifications_off_outlined, size: 16),
                          label: Text(l10n.lowMuteOne, style: context.text.labelSmall),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// "Running low?" reminders on or off, and the products the customer asked not to hear about (here and in the notification settings).
class RunningLowSettingsCard extends ConsumerWidget {
  const RunningLowSettingsCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    if (!(ref.watch(runningLowEnabledProvider).value ?? false)) return const SizedBox.shrink();
    final prefs = ref.watch(lowPreferencesProvider);
    final p = prefs.value ?? const LowPreferences();
    return SurfaceCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SwitchListTile(
            key: const ValueKey('low-switch'),
            contentPadding: EdgeInsets.zero,
            value: !p.allMuted,
            title: Text(l10n.lowSettingsTitle, style: context.text.titleMedium),
            subtitle: Text(l10n.lowSettingsText),
            onChanged: prefs.isLoading
                ? null
                : (on) async {
                    try {
                      await ref.read(lowPreferencesProvider.notifier).muteAll(!on);
                      if (context.mounted) showInfoSnack(context, l10n.savedToast);
                    } catch (e) {
                      if (context.mounted) showErrorSnack(context, e);
                    }
                  },
          ),
          if (p.muted.isNotEmpty) ...[
            const Gap(AppSpace.xs),
            Text(l10n.lowMutedTitle, style: context.text.labelLarge),
            const Gap(AppSpace.xs),
            Wrap(
              spacing: AppSpace.xs,
              runSpacing: AppSpace.xs,
              children: [
                for (final m in p.muted)
                  InputChip(
                    label: Text(m.name),
                    deleteIcon: const Icon(Icons.notifications_active_outlined, size: 18),
                    deleteButtonTooltipMessage: l10n.lowUnmute,
                    onDeleted: () => unawaited(ref.read(lowPreferencesProvider.notifier).unmute(m.productId)),
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

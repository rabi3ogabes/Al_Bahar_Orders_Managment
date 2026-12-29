import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/skeleton.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/repeat_orders/data/repeat_orders_repository.dart';
import 'package:albahar_customer/features/repeat_orders/domain/repeat_models.dart';
import 'package:albahar_customer/features/repeat_orders/presentation/repeat_order_sheet.dart';
import 'package:albahar_customer/features/repeat_orders/presentation/repeat_words.dart';
import 'package:albahar_customer/features/repeat_orders/presentation/state/repeat_providers.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

/// "My repeat orders": every plan with its next date, how often, what is in it, today's estimate and what can be done with it (change,
/// skip the next date, pause, resume, cancel). A message about one plan (`albahar://repeat-orders/{id}`) opens this page with it on top.
class RepeatOrdersScreen extends ConsumerWidget {
  const RepeatOrdersScreen({super.key, this.focusId});

  /// The plan a message was about: shown first, outlined.
  final String? focusId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final cfgAsync = ref.watch(repeatConfigProvider);
    final cfg = cfgAsync.value ?? RepeatConfig.off;
    final plans = ref.watch(repeatPlansProvider);
    Widget body;
    if (cfgAsync.isLoading && !cfgAsync.hasValue) {
      body = const ListSkeleton(count: 2);
    } else if (!cfg.enabled) {
      body = EmptyState(
        icon: Icons.autorenew_rounded,
        title: l10n.repeatTitle,
        message: l10n.repeatOff,
        actionLabel: l10n.myOrders,
        onAction: () => context.go('/orders'),
      );
    } else {
      body = plans.when(
        skipLoadingOnRefresh: true,
        loading: () => const ListSkeleton(count: 2),
        error: (e, _) => ErrorState(error: e, onRetry: () => ref.invalidate(repeatPlansProvider)),
        data: (list) {
          final ordered = [
            ...list.where((p) => p.id == focusId),
            ...list.where((p) => p.id != focusId),
          ];
          return RefreshIndicator(
            onRefresh: () => ref.refresh(repeatPlansProvider.future),
            child: ListView(
              padding: const EdgeInsets.all(AppSpace.gutter),
              children: [
                ContentWidth(child: _Intro(cfg: cfg)),
                const Gap(AppSpace.md),
                if (ordered.isEmpty)
                  ContentWidth(
                    child: EmptyState(
                      compact: true,
                      icon: Icons.autorenew_rounded,
                      title: l10n.repeatNone,
                      message: l10n.repeatNoneText,
                      actionLabel: l10n.myOrders,
                      onAction: () => context.go('/orders'),
                    ),
                  )
                else
                  for (final p in ordered)
                    ContentWidth(
                      child: Padding(
                        padding: const EdgeInsets.only(bottom: AppSpace.md),
                        child: RepeatPlanCard(plan: p, focused: p.id == focusId),
                      ),
                    ),
              ],
            ),
          );
        },
      );
    }
    return Scaffold(
      appBar: AppBar(title: Text(l10n.repeatTitle)),
      body: body,
    );
  }
}

class _Intro extends StatelessWidget {
  const _Intro({required this.cfg});
  final RepeatConfig cfg;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final palette = context.palette;
    return DecoratedBox(
      decoration: BoxDecoration(
        borderRadius: AppRadius.cardAll,
        gradient: LinearGradient(colors: [palette.brassTint, palette.tint]),
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.md),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(Icons.autorenew_rounded, color: palette.brassDeep),
            const Gap(AppSpace.sm),
            Expanded(
              child: Text(
                cfg.discountPercent > 0
                    ? l10n.repeatIntroSaving(l10n.repeatPercent(cfg.discountPercent))
                    : l10n.repeatIntro,
                style: context.text.bodyMedium,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// One repeat order: status, next date, how often, the items, today's estimate with the saving, where it goes, how it is paid, the
/// actions, and its last dates on request.
class RepeatPlanCard extends ConsumerStatefulWidget {
  const RepeatPlanCard({super.key, required this.plan, this.focused = false});
  final RepeatPlan plan;
  final bool focused;

  @override
  ConsumerState<RepeatPlanCard> createState() => _RepeatPlanCardState();
}

class _RepeatPlanCardState extends ConsumerState<RepeatPlanCard> {
  RepeatAction? _busy;
  bool _history = false;

  Future<void> _act(RepeatAction action) async {
    final l10n = context.l10n;
    final p = widget.plan;
    if (action == RepeatAction.edit) {
      await showRepeatOrderSheet(context, plan: p);
      return;
    }
    if (action == RepeatAction.cancel) {
      final ok = await confirmAction(
        context,
        title: l10n.repeatCancelTitle,
        message: l10n.repeatCancelBody,
        confirmLabel: l10n.repeatCancelConfirm,
        cancelLabel: l10n.repeatKeep,
        destructive: true,
      );
      if (!ok || !mounted) return;
    }
    setState(() => _busy = action);
    try {
      final updated = await ref.read(repeatPlansProvider.notifier).act(p, action);
      ref.invalidate(repeatPlanDetailProvider(p.id));
      if (!mounted) return;
      Haptics.success();
      final date = QatarTime.slotDay(updated.nextDate, context.localeCode);
      showInfoSnack(context, switch (action) {
        RepeatAction.skip => l10n.repeatDoneSkip(date),
        RepeatAction.pause => l10n.repeatDonePause,
        RepeatAction.resume => l10n.repeatDoneResume(date),
        RepeatAction.cancel => l10n.repeatDoneCancel,
        RepeatAction.edit => l10n.repeatSaved,
      });
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final palette = context.palette;
    final locale = context.localeCode;
    final p = widget.plan;
    final tone = switch (p.status) {
      RepeatStatus.active => StatusTone.success,
      RepeatStatus.paused => StatusTone.warning,
      RepeatStatus.cancelled => StatusTone.neutral,
    };
    final saving = p.saving != null && p.saving!.displayValue > 0;
    return Card(
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.cardAll,
        side: BorderSide(color: widget.focused ? palette.brass : palette.line, width: widget.focused ? 1.5 : 1),
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                StatusChip(label: p.statusLabel, tone: tone, dense: true),
                const Gap(AppSpace.xs),
                Expanded(child: Text(l10n.repeatFrequency(p.frequencyWeeks), style: context.text.labelLarge)),
                if (p.totalBeforeDelivery != null)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(l10n.repeatAboutEach, style: context.text.labelSmall?.copyWith(color: palette.muted)),
                      Text(p.totalBeforeDelivery!.formatted, style: context.text.titleSmall),
                    ],
                  ),
              ],
            ),
            const Gap(AppSpace.sm),
            if (p.status == RepeatStatus.active)
              Row(
                children: [
                  Icon(Icons.event_rounded, size: 20, color: palette.brassDeep),
                  const Gap(AppSpace.xs),
                  Expanded(
                    child: Text(
                      l10n.repeatNextOn(QatarTime.slotDay(p.nextDate, locale)),
                      style: context.text.titleMedium,
                    ),
                  ),
                ],
              )
            else if (p.status == RepeatStatus.paused)
              Text(l10n.repeatPausedText, style: context.text.bodyMedium?.copyWith(color: palette.muted)),
            if (saving)
              Padding(
                padding: const EdgeInsets.only(top: AppSpace.xxs),
                child: Text(
                  l10n.repeatYouSave(p.saving!.formatted, l10n.repeatPercent(p.discountPercent)),
                  style: context.text.bodySmall?.copyWith(color: palette.success, fontWeight: FontWeight.w600),
                ),
              ),
            if (p.attention != null) ...[
              const Gap(AppSpace.sm),
              DecoratedBox(
                decoration: BoxDecoration(
                  color: palette.warning.withValues(alpha: 0.12),
                  borderRadius: AppRadius.inputAll,
                ),
                child: Padding(
                  padding: const EdgeInsets.all(AppSpace.sm),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Icon(Icons.error_outline_rounded, size: 18, color: palette.warning),
                      const Gap(AppSpace.xs),
                      Expanded(child: Text(p.attention!, style: context.text.bodySmall)),
                    ],
                  ),
                ),
              ),
            ],
            const Gap(AppSpace.sm),
            SizedBox(
              height: 56,
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                itemCount: p.items.length,
                separatorBuilder: (_, _) => const Gap(AppSpace.xs),
                itemBuilder: (_, i) {
                  final it = p.items[i];
                  return Tooltip(
                    message: '${it.name} × ${it.quantity}',
                    child: Stack(
                      clipBehavior: Clip.none,
                      children: [
                        Opacity(
                          opacity: it.available ? 1 : 0.45,
                          child: ClipRRect(
                            borderRadius: AppRadius.imageAll,
                            child: SizedBox(
                              width: 52,
                              height: 52,
                              child: AppNetworkImage(url: it.imageUrl, memCacheWidth: 156, semanticLabel: it.name),
                            ),
                          ),
                        ),
                        PositionedDirectional(
                          top: -4,
                          end: -4,
                          child: CircleAvatar(
                            radius: 10,
                            backgroundColor: palette.ink,
                            child: Text(
                              '${it.quantity}',
                              style: context.text.labelSmall?.copyWith(color: Colors.white, fontSize: 10),
                            ),
                          ),
                        ),
                      ],
                    ),
                  );
                },
              ),
            ),
            const Gap(AppSpace.sm),
            _InfoLine(
              icon: p.isPickup ? Icons.storefront_outlined : Icons.location_on_outlined,
              text: p.isPickup
                  ? l10n.repeatPickupAt(p.branchName ?? '—')
                  : [p.addressLine ?? '—', if (p.slotWindow != 'any') l10n.repeatWindowLabel(p.slotWindow)].join(' · '),
            ),
            _InfoLine(
              icon: Icons.payments_outlined,
              text: p.paymentMethodLabel.isNotEmpty ? p.paymentMethodLabel : l10n.repeatMethod(p.paymentMethod),
            ),
            if (p.actions.isNotEmpty) ...[
              const Gap(AppSpace.sm),
              Wrap(
                spacing: AppSpace.xs,
                runSpacing: AppSpace.xs,
                children: [
                  for (final a in p.actions)
                    _ActionChip(
                      key: ValueKey('repeat-${a.name}-${p.id}'),
                      action: a,
                      busy: _busy == a,
                      enabled: _busy == null,
                      onTap: () => unawaited(_act(a)),
                    ),
                ],
              ),
            ],
            const Divider(height: AppSpace.lg),
            InkWell(
              onTap: () => setState(() => _history = !_history),
              child: SizedBox(
                height: kMinTouchTarget,
                child: Row(
                  children: [
                    Icon(Icons.history_rounded, size: 18, color: palette.brassDeep),
                    const Gap(AppSpace.xs),
                    Expanded(child: Text(l10n.repeatHistory, style: context.text.labelLarge)),
                    Icon(_history ? Icons.expand_less_rounded : Icons.expand_more_rounded),
                  ],
                ),
              ),
            ),
            if (_history) _History(planId: p.id),
          ],
        ),
      ),
    );
  }
}

class _InfoLine extends StatelessWidget {
  const _InfoLine({required this.icon, required this.text});
  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: AppSpace.xxs),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 16, color: context.palette.brassDeep),
        const Gap(AppSpace.xs),
        Expanded(child: Text(text, style: context.text.bodySmall)),
      ],
    ),
  );
}

class _ActionChip extends StatelessWidget {
  const _ActionChip({super.key, required this.action, required this.busy, required this.enabled, required this.onTap});
  final RepeatAction action;
  final bool busy;
  final bool enabled;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final danger = action == RepeatAction.cancel;
    final icon = switch (action) {
      RepeatAction.edit => Icons.edit_outlined,
      RepeatAction.skip => Icons.skip_next_rounded,
      RepeatAction.pause => Icons.pause_rounded,
      RepeatAction.resume => Icons.play_arrow_rounded,
      RepeatAction.cancel => Icons.close_rounded,
    };
    final color = danger ? context.palette.danger : null;
    return ActionChip(
      avatar: busy
          ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2))
          : Icon(icon, size: 18, color: color),
      label: Text(l10n.repeatActionLabel(action), style: color == null ? null : TextStyle(color: color)),
      onPressed: enabled ? onTap : null,
    );
  }
}

/// Why a date went as it did, and what was left out (null: nothing to add).
String? _runNote(AppLocalizations l10n, RepeatRun r) {
  final lines = [
    if (r.reasonLabel != null) r.reasonLabel!,
    if (r.missing.isNotEmpty) l10n.repeatLeftOut(r.missing.join(l10n.listSeparator)),
  ];
  return lines.isEmpty ? null : lines.join('\n');
}

class _History extends ConsumerWidget {
  const _History({required this.planId});
  final String planId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final palette = context.palette;
    final locale = context.localeCode;
    final detail = ref.watch(repeatPlanDetailProvider(planId));
    return detail.when(
      loading: () => const Padding(padding: EdgeInsets.all(AppSpace.sm), child: LinearProgressIndicator()),
      error: (e, _) => ErrorState(error: e, onRetry: () => ref.invalidate(repeatPlanDetailProvider(planId))),
      data: (plan) => plan.history.isEmpty
          ? Padding(
              padding: const EdgeInsets.symmetric(vertical: AppSpace.xs),
              child: Text(l10n.repeatHistoryNone, style: context.text.bodySmall?.copyWith(color: palette.muted)),
            )
          : Column(
              children: [
                for (final r in plan.history)
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    dense: true,
                    title: Text('${QatarTime.slotDay(r.date, locale)} · ${r.statusLabel}'),
                    subtitle: _runNote(l10n, r) == null ? null : Text(_runNote(l10n, r)!),
                    trailing: r.orderId == null
                        ? null
                        : TextButton(
                            onPressed: () => unawaited(context.push('/orders/${r.orderId}')),
                            child: Text(r.orderNumber ?? ''),
                          ),
                  ),
              ],
            ),
    );
  }
}

/// "Repeat this order" (order page) / "Make it a repeat order" (cart, "Running low?"): shown only while the owner has the feature on.
class RepeatOrderButton extends ConsumerStatefulWidget {
  const RepeatOrderButton({super.key, required this.source, this.label});

  /// Built when tapped, so it holds what is on screen then (the ticked items, for one).
  final RepeatSource Function() source;
  final String? label;

  @override
  ConsumerState<RepeatOrderButton> createState() => _RepeatOrderButtonState();
}

class _RepeatOrderButtonState extends ConsumerState<RepeatOrderButton> {
  bool _loading = false;

  Future<void> _start() async {
    setState(() => _loading = true);
    try {
      await startRepeatOrder(context, ref, widget.source());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!ref.watch(repeatEnabledProvider)) return const SizedBox.shrink();
    return AppButton.secondary(
      key: const ValueKey('repeat-start'),
      label: widget.label ?? context.l10n.repeatThis,
      icon: Icons.autorenew_rounded,
      loading: _loading,
      onPressed: _loading ? null : () => unawaited(_start()),
    );
  }
}

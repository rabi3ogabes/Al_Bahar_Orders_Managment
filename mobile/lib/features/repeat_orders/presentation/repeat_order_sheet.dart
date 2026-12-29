import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/router/app_router.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/dirty_form_guard.dart';
import 'package:albahar_customer/core/widgets/side_panel.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/branches/presentation/state/branch_providers.dart';
import 'package:albahar_customer/features/profile/presentation/state/profile_providers.dart';
import 'package:albahar_customer/features/repeat_orders/data/repeat_orders_repository.dart';
import 'package:albahar_customer/features/repeat_orders/domain/repeat_models.dart';
import 'package:albahar_customer/features/repeat_orders/presentation/repeat_words.dart';
import 'package:albahar_customer/features/repeat_orders/presentation/state/repeat_providers.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// "Repeat this order" / "Make it a repeat order": fetches the filled-in sheet from the server and opens it. A guest is sent to sign in
/// first. After saving, the customer lands on their repeat orders with the new one on top.
Future<void> startRepeatOrder(BuildContext context, WidgetRef ref, RepeatSource source) async {
  if (!ref.read(isAuthenticatedProvider)) {
    unawaited(ref.read(routerProvider).push('/login?from=${Uri.encodeComponent('/repeat-orders')}'));
    return;
  }
  final RepeatDraft draft;
  try {
    draft = await ref.read(repeatOrdersRepositoryProvider).draft(source);
  } catch (e) {
    if (context.mounted) showErrorSnack(context, e);
    return;
  }
  if (!context.mounted) return;
  final saved = await showRepeatOrderSheet(context, draft: draft);
  if (saved != null) unawaited(ref.read(routerProvider).push('/repeat-orders/${saved.id}'));
}

/// Opens the sheet to set up ([draft]) or change ([plan]) a repeat order. Returns the saved plan, or null when the customer left it.
Future<RepeatPlan?> showRepeatOrderSheet(BuildContext context, {RepeatDraft? draft, RepeatPlan? plan}) {
  assert(draft != null || plan != null, 'a draft to set up or a plan to change');
  final l10n = context.l10n;
  return showSidePanel<RepeatPlan>(
    context: context,
    title: plan != null ? l10n.repeatEditTitle : l10n.repeatSetupTitle,
    scrollable: false,
    isForm: true,
    builder: (_) => RepeatOrderSheet(draft: draft, plan: plan),
  );
}

/// The set-up / edit form: items and quantities, how often, the date, where it goes (and when in the day), how it is paid, and today's
/// estimate with the repeat saving, refreshed as the customer changes things. Every price and rule is the server's.
class RepeatOrderSheet extends ConsumerStatefulWidget {
  const RepeatOrderSheet({super.key, this.draft, this.plan});

  final RepeatDraft? draft;
  final RepeatPlan? plan;

  @override
  ConsumerState<RepeatOrderSheet> createState() => _RepeatOrderSheetState();
}

class _RepeatOrderSheetState extends ConsumerState<RepeatOrderSheet> {
  late RepeatForm _form;
  late final String _initial;
  RepeatPreview? _preview;
  bool _previewing = false;
  bool _saving = false;
  String? _error;
  Timer? _debounce;
  int _seq = 0;

  bool get _editing => widget.plan != null;
  String? get _originalNext => widget.plan?.nextDate;
  double get _percent => widget.plan?.discountPercent ?? widget.draft?.discountPercent ?? 0;

  @override
  void initState() {
    super.initState();
    _form = widget.plan != null ? RepeatForm.fromPlan(widget.plan!) : widget.draft!.form;
    _initial = _form.signature;
    _preview = widget.draft?.preview;
    if (_preview == null) _schedulePreview(immediate: true);
  }

  @override
  void dispose() {
    _debounce?.cancel();
    super.dispose();
  }

  void _update(RepeatForm next) {
    setState(() {
      _form = next;
      _error = null;
    });
    _schedulePreview();
  }

  /// Today's estimate follows every change, after a short pause; only the latest answer counts.
  void _schedulePreview({bool immediate = false}) {
    _debounce?.cancel();
    if (!_form.items.any((i) => i.quantity > 0)) return;
    _debounce = Timer(immediate ? Duration.zero : const Duration(milliseconds: 450), () async {
      final n = ++_seq;
      if (mounted) setState(() => _previewing = true);
      try {
        final p = await ref.read(repeatOrdersRepositoryProvider).preview(repeatBody(_form));
        if (!mounted || n != _seq) return;
        setState(() {
          _preview = p;
          // A method the customer had that the checkout no longer offers: the first one offered is suggested instead.
          final keep = keepOffered(_form.paymentMethod, p.choices);
          if (keep != _form.paymentMethod) _form = _form.copyWith(paymentMethod: keep);
        });
      } catch (_) {
        // The last estimate stays; saving says what is wrong.
      } finally {
        if (mounted && n == _seq) setState(() => _previewing = false);
      }
    });
  }

  Future<void> _pickDate() async {
    final tomorrow = QatarTime.parseDay(tomorrowInQatar())!;
    final current = QatarTime.parseDay(_form.startDate);
    final picked = await showDatePicker(
      context: context,
      firstDate: tomorrow,
      lastDate: tomorrow.add(const Duration(days: 120)),
      initialDate: current != null && !current.isBefore(tomorrow) ? current : tomorrow,
    );
    if (picked != null) _update(_form.copyWith(startDate: QatarTime.isoDate(picked)));
  }

  Future<void> _save() async {
    final l10n = context.l10n;
    final problems = formProblems(_form, tomorrow: tomorrowInQatar(), originalNext: _originalNext);
    if (problems.isNotEmpty) {
      setState(() => _error = l10n.repeatProblem(problems.first));
      Haptics.warning();
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final saved = await ref
          .read(repeatOrdersRepositoryProvider)
          .save(repeatBody(_form, edit: _editing, originalNext: _originalNext), id: widget.plan?.id);
      ref.read(repeatPlansProvider.notifier).put(saved);
      ref.invalidate(repeatPlanDetailProvider(saved.id));
      if (!mounted) return;
      Haptics.success();
      showInfoSnack(context, _editing ? l10n.repeatSaved : l10n.repeatCreated);
      Navigator.of(context).pop(saved);
    } catch (e) {
      if (mounted) setState(() => _error = describeError(l10n, e));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final palette = context.palette;
    final cfg = ref.watch(repeatConfigProvider).value ?? RepeatConfig.off;
    final locale = context.localeCode;
    final dirty = !_saving && _form.signature != _initial;

    // Where it can go: the draft brings the options; when changing a plan they come from the account and the store's branches.
    final addresses = widget.draft != null
        ? widget.draft!.addresses
        : [
            for (final a in ref.watch(addressesProvider).value ?? const [])
              RepeatPlace(
                a.id,
                [
                  a.label,
                  a.summary(
                    zone: l10n.zoneNumber,
                    street: l10n.streetNumber,
                    building: l10n.buildingNumber,
                    unit: l10n.unitNumber,
                    separator: l10n.listSeparator,
                  ),
                ].whereType<String>().where((s) => s.isNotEmpty).join(' · '),
              ),
          ];
    final branches = widget.draft != null
        ? widget.draft!.pickupBranches
        : [
            for (final b in ref.watch(branchesProvider).value ?? const [])
              if (b.pickupEnabled) RepeatPlace(b.id, b.name),
          ];
    final choices = _preview?.choices ?? const <PayChoice>[];
    final unavailable = _preview?.unavailable ?? const <String>{};
    final dates = upcomingDates(_form.startDate, _form.frequencyWeeks);
    final frequencies = cfg.frequencies.isEmpty ? const [1, 2, 4, 6, 8] : cfg.frequencies;

    Widget heading(String text) => Padding(
      padding: const EdgeInsets.only(top: AppSpace.lg, bottom: AppSpace.xs),
      child: Semantics(header: true, child: Text(text, style: context.text.titleSmall)),
    );

    return PopScope(
      canPop: !dirty,
      onPopInvokedWithResult: (didPop, _) async {
        if (didPop) return;
        if (await confirmDiscard(context) && context.mounted) Navigator.of(context).pop();
      },
      child: SidePanelLayout(
        footer: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpace.xs),
                child: Semantics(
                  liveRegion: true,
                  child: Text(_error!, style: context.text.bodySmall?.copyWith(color: palette.danger)),
                ),
              ),
            AppButton(
              key: const ValueKey('repeat-save'),
              label: _editing ? l10n.repeatSave : l10n.repeatStart,
              icon: Icons.autorenew_rounded,
              loading: _saving,
              onPressed: _saving ? null : () => unawaited(_save()),
            ),
          ],
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              _percent > 0 ? l10n.repeatSetupTextSaving(l10n.repeatPercent(_percent)) : l10n.repeatSetupText,
              style: context.text.bodyMedium?.copyWith(color: palette.muted),
            ),
            if ((widget.draft?.skipped ?? const []).isNotEmpty) ...[
              const Gap(AppSpace.sm),
              _Note(text: l10n.repeatSkippedItems(widget.draft!.skipped.join(l10n.listSeparator))),
            ],
            heading(l10n.repeatItems),
            for (final item in _form.items)
              _ItemRow(
                item: item,
                unavailable: unavailable.contains(item.variantId),
                canRemove: _form.items.length > 1,
                onQuantity: (q) => _update(
                  _form.copyWith(items: [for (final i in _form.items) i.variantId == item.variantId ? i.withQuantity(q) : i]),
                ),
                onRemove: () =>
                    _update(_form.copyWith(items: _form.items.where((i) => i.variantId != item.variantId).toList())),
              ),
            heading(l10n.repeatHowOften),
            Wrap(
              spacing: AppSpace.xs,
              runSpacing: AppSpace.xs,
              children: [
                for (final w in frequencies)
                  ChoiceChip(
                    label: Text(l10n.repeatFrequency(w)),
                    selected: _form.frequencyWeeks == w,
                    onSelected: (_) => _update(_form.copyWith(frequencyWeeks: w)),
                  ),
              ],
            ),
            heading(_editing ? l10n.repeatNextDate : l10n.repeatFirstDate),
            OutlinedButton.icon(
              key: const ValueKey('repeat-date'),
              style: OutlinedButton.styleFrom(
                minimumSize: const Size.fromHeight(kMinTouchTarget + 4),
                alignment: AlignmentDirectional.centerStart,
              ),
              onPressed: () => unawaited(_pickDate()),
              icon: Icon(Icons.event_rounded, color: palette.brassDeep),
              label: Text(QatarTime.slotDay(_form.startDate, locale)),
            ),
            if (dates.length > 1)
              Padding(
                padding: const EdgeInsets.only(top: AppSpace.xxs),
                child: Text(
                  l10n.repeatThenOn(dates.skip(1).map((d) => QatarTime.slotDay(d, locale)).join(l10n.listSeparator)),
                  style: context.text.bodySmall?.copyWith(color: palette.muted),
                ),
              ),
            Padding(
              padding: const EdgeInsets.only(top: AppSpace.xxs),
              child: Text(
                l10n.repeatWhenNote(QatarTime.clock(cfg.reminderTime, locale), QatarTime.clock(cfg.placeTime, locale)),
                style: context.text.bodySmall?.copyWith(color: palette.muted),
              ),
            ),
            heading(l10n.repeatWhere),
            if (branches.isNotEmpty)
              SegmentedButton<String>(
                segments: [
                  ButtonSegment(value: 'delivery', label: Text(l10n.repeatDelivery), icon: const Icon(Icons.local_shipping_outlined)),
                  ButtonSegment(value: 'pickup', label: Text(l10n.repeatPickup), icon: const Icon(Icons.storefront_outlined)),
                ],
                selected: {_form.fulfillmentType},
                onSelectionChanged: (s) => _update(
                  _form.copyWith(
                    fulfillmentType: s.first,
                    branchId: s.first == 'pickup' ? (_form.branchId ?? branches.first.id) : _form.branchId,
                  ),
                ),
              ),
            const Gap(AppSpace.sm),
            if (!_form.isPickup) ...[
              _PlacePicker(
                key: const ValueKey('repeat-address'),
                label: l10n.repeatAddress,
                hint: l10n.repeatChooseAddress,
                icon: Icons.location_on_outlined,
                value: _form.addressId,
                options: addresses,
                onChanged: (id) => _update(_form.copyWith(addressId: id)),
              ),
              const Gap(AppSpace.sm),
              Text(l10n.repeatWindow, style: context.text.labelLarge),
              const Gap(AppSpace.xs),
              Wrap(
                spacing: AppSpace.xs,
                runSpacing: AppSpace.xs,
                children: [
                  for (final w in cfg.windows)
                    ChoiceChip(
                      label: Text(l10n.repeatWindowLabel(w)),
                      selected: _form.slotWindow == w,
                      onSelected: (_) => _update(_form.copyWith(slotWindow: w)),
                    ),
                ],
              ),
            ] else
              _PlacePicker(
                key: const ValueKey('repeat-branch'),
                label: l10n.repeatBranch,
                hint: l10n.repeatChooseBranch,
                icon: Icons.storefront_outlined,
                value: _form.branchId,
                options: branches,
                onChanged: (id) => _update(_form.copyWith(branchId: id)),
              ),
            heading(l10n.repeatPayment),
            if (_preview == null && _previewing)
              const Center(child: Padding(padding: EdgeInsets.all(AppSpace.sm), child: CircularProgressIndicator()))
            else if (choices.isEmpty)
              Text(l10n.repeatNoPayment, style: context.text.bodySmall?.copyWith(color: palette.muted))
            else
              RadioGroup<String>(
                groupValue: _form.paymentMethod,
                onChanged: (v) => v == null ? null : _update(_form.copyWith(paymentMethod: v)),
                child: Column(
                  children: [
                    for (final m in choices)
                      RadioListTile<String>(
                        key: ValueKey('repeat-pay-${m.code}'),
                        contentPadding: EdgeInsets.zero,
                        value: m.code,
                        title: Text(l10n.repeatMethod(m.code)),
                        subtitle: l10n.repeatMethodNote(m.code) == null ? null : Text(l10n.repeatMethodNote(m.code)!),
                      ),
                  ],
                ),
              ),
            const Gap(AppSpace.md),
            _Estimate(preview: _preview, busy: _previewing),
          ],
        ),
      ),
    );
  }
}

class _Note extends StatelessWidget {
  const _Note({required this.text});
  final String text;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: BoxDecoration(color: context.palette.brassTint, borderRadius: AppRadius.inputAll),
    child: Padding(
      padding: const EdgeInsets.all(AppSpace.sm),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(Icons.info_outline_rounded, size: 18, color: context.palette.brassDeep),
          const Gap(AppSpace.xs),
          Expanded(child: Text(text, style: context.text.bodySmall)),
        ],
      ),
    ),
  );
}

class _ItemRow extends StatelessWidget {
  const _ItemRow({
    required this.item,
    required this.unavailable,
    required this.canRemove,
    required this.onQuantity,
    required this.onRemove,
  });

  final RepeatLine item;
  final bool unavailable;
  final bool canRemove;
  final ValueChanged<int> onQuantity;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final palette = context.palette;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.xxs),
      child: Row(
        children: [
          ClipRRect(
            borderRadius: AppRadius.imageAll,
            child: SizedBox(width: 52, height: 52, child: AppNetworkImage(url: item.imageUrl, memCacheWidth: 156)),
          ),
          const Gap(AppSpace.sm),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(item.name, style: context.text.bodyMedium, maxLines: 2, overflow: TextOverflow.ellipsis),
                if (item.variantName != null)
                  Text(item.variantName!, style: context.text.bodySmall?.copyWith(color: palette.muted), maxLines: 1),
                if (unavailable)
                  Text(l10n.repeatItemUnavailable, style: context.text.labelSmall?.copyWith(color: palette.warning)),
              ],
            ),
          ),
          QuantityStepper(value: item.quantity, compact: true, onChanged: onQuantity),
          RoundIconButton(
            icon: Icons.close_rounded,
            background: Colors.transparent,
            color: palette.muted,
            size: kMinTouchTarget,
            tooltip: l10n.repeatRemoveItem,
            onPressed: canRemove ? onRemove : null,
          ),
        ],
      ),
    );
  }
}

/// A choice among a few places (an address, a pickup branch), as a dropdown that reads well in both directions.
class _PlacePicker extends StatelessWidget {
  const _PlacePicker({
    super.key,
    required this.label,
    required this.hint,
    required this.icon,
    required this.value,
    required this.options,
    required this.onChanged,
  });

  final String label;
  final String hint;
  final IconData icon;
  final String? value;
  final List<RepeatPlace> options;
  final ValueChanged<String?> onChanged;

  @override
  Widget build(BuildContext context) => DropdownButtonFormField<String>(
    initialValue: options.any((o) => o.id == value) ? value : null,
    isExpanded: true,
    decoration: InputDecoration(labelText: label, prefixIcon: Icon(icon)),
    hint: Text(hint),
    items: [
      for (final o in options)
        DropdownMenuItem(
          value: o.id,
          child: Text(o.label, maxLines: 1, overflow: TextOverflow.ellipsis),
        ),
    ],
    onChanged: onChanged,
  );
}

/// Today's estimate for each order of the plan, with the repeat saving as its own line.
class _Estimate extends StatelessWidget {
  const _Estimate({required this.preview, required this.busy});
  final RepeatPreview? preview;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final palette = context.palette;
    final p = preview;
    bool positive(Money? m) => m != null && m.displayValue > 0;
    return AnimatedOpacity(
      duration: const Duration(milliseconds: 200),
      opacity: busy ? 0.6 : 1,
      child: DecoratedBox(
        decoration: BoxDecoration(color: palette.tint, borderRadius: AppRadius.cardAll),
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.md),
          child: Semantics(
            liveRegion: true,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(l10n.repeatEstimate, style: context.text.titleSmall),
                const Gap(AppSpace.xs),
                if (p == null || p.total == null)
                  const Center(child: Padding(padding: EdgeInsets.all(AppSpace.sm), child: CircularProgressIndicator()))
                else ...[
                  if (p.subtotal != null) SummaryRow(label: l10n.subtotal, value: p.subtotal!.formatted),
                  if (positive(p.repeatSaving))
                    SummaryRow(
                      label: l10n.repeatSavingLine(l10n.repeatPercent(p.discountPercent)),
                      value: '− ${p.repeatSaving!.formatted}',
                      valueColor: palette.success,
                    ),
                  if (positive(p.otherDiscounts))
                    SummaryRow(
                      label: l10n.repeatOtherSavings,
                      value: '− ${p.otherDiscounts!.formatted}',
                      valueColor: palette.success,
                    ),
                  SummaryRow(
                    label: l10n.repeatDeliveryFee,
                    value: positive(p.deliveryFee) ? p.deliveryFee!.formatted : l10n.repeatFree,
                  ),
                  const Divider(),
                  SummaryRow(label: l10n.repeatEachOrder, value: p.total!.formatted, emphasize: true),
                ],
                const Gap(AppSpace.xs),
                Text(l10n.repeatPricesNote, style: context.text.bodySmall?.copyWith(color: palette.muted)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/router/deep_links.dart';
import 'package:albahar_customer/core/theme/design_tokens.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/core/widgets/app_text_field.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/fresh.dart';
import 'package:albahar_customer/core/widgets/price_tag.dart';
import 'package:albahar_customer/core/widgets/skeleton.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/cart/domain/cart_models.dart';
import 'package:albahar_customer/features/cart/presentation/assembly_choice.dart';
import 'package:albahar_customer/features/cart/presentation/guest_cart_notice_banner.dart';
import 'package:albahar_customer/features/cart/presentation/state/cart_controller.dart';
import 'package:albahar_customer/features/catalog/domain/share_text.dart';
import 'package:albahar_customer/features/catalog/presentation/share_actions.dart';
import 'package:albahar_customer/features/catalog/presentation/widgets/catalog_widgets.dart';
import 'package:albahar_customer/features/catalog/presentation/widgets/upsell_widgets.dart';
import 'package:albahar_customer/features/checkout/presentation/promise_note.dart';
import 'package:albahar_customer/features/checkout/presentation/state/promise_providers.dart';
import 'package:albahar_customer/features/checkout/presentation/total_action_bar.dart';
import 'package:albahar_customer/features/deals/presentation/widgets/deal_line_text.dart';
import 'package:albahar_customer/features/kits/presentation/kit_widgets.dart';
import 'package:albahar_customer/features/repeat_orders/data/repeat_orders_repository.dart';
import 'package:albahar_customer/features/repeat_orders/presentation/repeat_orders_screen.dart';
import 'package:albahar_customer/features/scan/presentation/widgets/scan_entry.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

class CartScreen extends ConsumerWidget {
  const CartScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    // A signed-out customer has a cart too (kept on this phone); sign-in is asked at checkout, where the router brings them straight back.
    final signedIn = ref.watch(isAuthenticatedProvider);
    final cart = ref.watch(cartControllerProvider);
    return FreshScaffold(
      appBar: AppBar(
        title: Text(l10n.cartTitle),
        actions: const [
          Padding(
            padding: EdgeInsetsDirectional.only(end: AppSpace.sm),
            child: Center(child: BranchPill()),
          ),
        ],
      ),
      header: FreshHeader(title: l10n.cartTitle, tagline: l10n.freshTaglineCart, trailing: const [BranchPill()]),
      body: cart.when(
        skipLoadingOnRefresh: true,
        skipLoadingOnReload: true,
        loading: () => const ListSkeleton(count: 3),
        error: (e, _) => ErrorState(error: e, onRetry: () => ref.invalidate(cartControllerProvider)),
        data: (c) => c.isEmpty
            ? Column(
                children: [
                  Expanded(
                    child: EmptyState(
                      icon: Icons.shopping_bag_outlined,
                      title: l10n.cartEmpty,
                      message: l10n.cartEmptyMessage,
                      actionLabel: l10n.startShopping,
                      onAction: () => context.go('/home'),
                    ),
                  ),
                  Padding(
                    padding: EdgeInsets.fromLTRB(context.design.gutter, 0, context.design.gutter, AppSpace.lg),
                    child: const ContentWidth(child: ScanToAddTile()),
                  ),
                ],
              )
            : RefreshIndicator(
                onRefresh: () => ref.read(cartControllerProvider.notifier).revalidate(),
                child: ListView(
                  padding: EdgeInsets.fromLTRB(context.design.gutter, AppSpace.sm, context.design.gutter, AppSpace.xl),
                  children: [
                    ContentWidth(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          CheckoutSteps(current: 0, labels: [l10n.cartTitle, l10n.delivery, l10n.paymentMethod]),
                          const Gap(AppSpace.md),
                          const ScanToAddTile(),
                          const Gap(AppSpace.md),
                          const GuestCartNoticeBanner(),
                          if (c.warnings.isNotEmpty || c.hasIssues) CartWarningsBanner(cart: c),
                          for (final k in c.kits) CartKitLine(line: k),
                          for (final item in c.items) CartLine(item: item),
                          const CartSuggestionsStrip(),
                          const Gap(AppSpace.xs),
                          if (signedIn) ...[_CouponField(code: c.couponCode), const Gap(AppSpace.md)],
                          _CartPromise(cart: c),
                          SurfaceCard(
                            child: Column(
                              children: [
                                SummaryRow(label: l10n.itemsCount(c.itemsCount), value: ''),
                                SummaryRow(label: l10n.subtotal, value: c.subtotal.formatted, emphasize: true),
                                if (c.kitSavings != null)
                                  SummaryRow(
                                    label: l10n.kitSavingsRow,
                                    value: l10n.kitCartSaving(c.kitSavings!.formatted),
                                    valueColor: context.palette.success,
                                  ),
                                if (c.dealSavings != null && !c.dealSavings!.isZero)
                                  SummaryRow(
                                    label: l10n.dealSavingsRow,
                                    value: '− ${c.dealSavings!.formatted}',
                                    valueColor: context.palette.success,
                                  ),
                                if (c.assemblyTotal != null)
                                  SummaryRow(label: l10n.assemblyRow, value: '+ ${c.assemblyTotal!.formatted}'),
                                const Gap(AppSpace.xxs),
                                Align(
                                  alignment: AlignmentDirectional.centerStart,
                                  child: Text(l10n.totalsCalculatedAtCheckout, style: context.text.bodySmall),
                                ),
                                if (!signedIn) ...[
                                  const Gap(AppSpace.xs),
                                  Align(
                                    alignment: AlignmentDirectional.centerStart,
                                    child: Text(l10n.guestCheckoutNote, style: context.text.bodySmall),
                                  ),
                                ],
                              ],
                            ),
                          ),
                          _ShareCart(cart: c),
                          // "Make it a repeat order": only for a signed-in customer, while the owner has repeat orders on.
                          if (signedIn && !c.hasIssues) ...[
                            const Gap(AppSpace.sm),
                            RepeatOrderButton(label: l10n.repeatFromCart, source: () => const FromCart()),
                          ],
                        ],
                      ),
                    ),
                  ],
                ),
              ),
      ),
      bottomNavigationBar: cart.value == null || cart.value!.isEmpty ? null : _CheckoutBar(cart: cart.value!),
    );
  }
}

class CartWarningsBanner extends StatelessWidget {
  const CartWarningsBanner({super.key, required this.cart});
  final Cart cart;

  @override
  Widget build(BuildContext context) {
    final palette = context.palette;
    final messages = [if (cart.hasIssues) context.l10n.cartHasIssues, ...cart.warnings];
    return Container(
      margin: const EdgeInsets.only(bottom: AppSpace.md),
      padding: const EdgeInsets.all(AppSpace.md),
      decoration: BoxDecoration(
        color: palette.warning.withValues(alpha: 0.1),
        borderRadius: AppRadius.cardAll,
        border: Border.all(color: palette.warning.withValues(alpha: 0.35)),
      ),
      child: Semantics(
        liveRegion: true,
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(Icons.info_outline_rounded, color: palette.warning),
            const Gap(AppSpace.sm),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [for (final m in messages) Text(m, style: context.text.bodyMedium)],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class CartLine extends ConsumerWidget {
  const CartLine({super.key, required this.item});
  final CartItem item;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final palette = context.palette;
    final busy = ref.watch(cartBusyItemsProvider).contains(item.id);
    final issue = switch (item.issue) {
      'unavailable_in_branch' => l10n.itemUnavailable,
      'insufficient_stock' => l10n.itemInsufficientStock(item.availableQuantity ?? 0),
      'inactive' => l10n.itemInactive,
      _ => item.available ? null : l10n.itemUnavailable,
    };
    final maxQty = item.issue == 'insufficient_stock'
        ? (item.availableQuantity ?? 99).clamp(item.quantity, 99)
        : (item.availableQuantity ?? 99).clamp(1, 99);

    Future<void> run(Future<void> Function() action) async {
      try {
        await action();
      } catch (e) {
        // Not only server errors: a lost connection or a local failure must also tell the customer, not fail silently.
        if (context.mounted) showErrorSnack(context, e);
      }
    }

    // On a 320 px phone a 80 px picture leaves the quantity buttons (124 px) less room than they need.
    final picture = MediaQuery.sizeOf(context).width < 360 ? 72.0 : 80.0;

    return Dismissible(
      key: ValueKey(item.id),
      direction: DismissDirection.endToStart,
      background: Container(
        alignment: AlignmentDirectional.centerEnd,
        padding: const EdgeInsetsDirectional.only(end: AppSpace.lg),
        color: palette.danger.withValues(alpha: 0.12),
        child: Icon(Icons.delete_outline_rounded, color: palette.danger),
      ),
      confirmDismiss: (_) =>
          confirmAction(context, title: l10n.removeItemConfirm, confirmLabel: l10n.remove, destructive: true),
      onDismissed: (_) => run(() => ref.read(cartControllerProvider.notifier).removeItem(item.id)),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 5),
        child: SurfaceCard(
          padding: const EdgeInsets.all(10),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Semantics(
                button: true,
                label: item.product.name,
                excludeSemantics: true,
                child: GestureDetector(
                  onTap: () => openProduct(context, item.product, heroScope: 'cart'),
                  child: SizedBox(
                    width: picture,
                    height: picture,
                    child: Hero(
                      tag: item.product.heroTag('cart'),
                      child: AppNetworkImage(
                        url: item.product.image?.listUrl,
                        borderRadius: AppRadius.imageAll,
                        fit: BoxFit.contain,
                      ),
                    ),
                  ),
                ),
              ),
              const Gap(AppSpace.sm),
              Expanded(
                child: Opacity(
                  opacity: item.hasIssue && item.issue != 'insufficient_stock' ? 0.6 : 1,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        item.product.name,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: context.text.titleSmall,
                      ),
                      if (item.variantName != null) Text(item.variantName!, style: context.text.bodySmall),
                      const Gap(AppSpace.xxs),
                      if (item.unitPrice != null)
                        PriceTag(price: item.unitPrice!, size: PriceTagSize.small, showBadge: false),
                      DealCartNote(deal: item.deal, units: item.dealUnits),
                      if (item.priceChanged && item.previousPrice != null)
                        Text(
                          l10n.priceChangedFrom(item.previousPrice!.formatted),
                          style: context.text.bodySmall?.copyWith(color: palette.warning),
                        ),
                      if (issue != null)
                        Padding(
                          padding: const EdgeInsets.only(top: 2),
                          child: Text(issue, style: context.text.bodySmall?.copyWith(color: palette.danger)),
                        ),
                      // Assembly and installation at the door, for a product that offers it: one tick per line.
                      if (item.assembly != null && !item.hasIssue)
                        Padding(
                          padding: const EdgeInsets.only(top: AppSpace.xs),
                          child: AssemblyChoice(
                            fee: item.assembly!.feeEach,
                            selected: item.assembly!.selected,
                            total: item.assembly!.amount,
                            onChanged: busy
                                ? null
                                : (on) => run(() => ref.read(cartControllerProvider.notifier).setAssembly(item.id, on)),
                          ),
                        ),
                      const Gap(AppSpace.xs),
                      // Wraps onto two lines on narrow phones / large text.
                      Wrap(
                        alignment: WrapAlignment.spaceBetween,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        spacing: AppSpace.sm,
                        runSpacing: AppSpace.xs,
                        children: [
                          QuantityStepper(
                            value: item.quantity,
                            max: maxQty,
                            busy: busy,
                            compact: true,
                            onChanged: item.hasIssue && item.issue != 'insufficient_stock'
                                ? null
                                : (q) =>
                                      run(() => ref.read(cartControllerProvider.notifier).updateQuantity(item.id, q)),
                          ),
                          if (item.lineTotal != null)
                            Text(
                              item.lineTotal!.formatted,
                              style: context.text.titleSmall?.copyWith(
                                color: context.colors.primary,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
              IconButton(
                tooltip: l10n.remove,
                icon: const Icon(Icons.close_rounded, size: 20),
                onPressed: busy
                    ? null
                    : () async {
                        if (await confirmAction(
                          context,
                          title: l10n.removeItemConfirm,
                          confirmLabel: l10n.remove,
                          destructive: true,
                        )) {
                          await run(() => ref.read(cartControllerProvider.notifier).removeItem(item.id));
                        }
                      },
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The date the cart will arrive (one per parcel, and "all by"): the server's sentence, never blocking checkout.
class _CartPromise extends ConsumerWidget {
  const _CartPromise({required this.cart});
  final Cart cart;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (cart.isEmpty) return const SizedBox.shrink();
    final promise = ref.watch(cartPromiseProvider);
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.md),
      child: PromiseNote(promise: promise.value, loading: promise.isLoading && promise.value == null),
    );
  }
}

/// "Send my cart on WhatsApp": the pieces with their links and the subtotal, to ask someone's opinion before paying.
class _ShareCart extends ConsumerWidget {
  const _ShareCart({required this.cart});
  final Cart cart;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    const origin = 'https://${DeepLinks.webHost}'; // the store's own pages carry the preview a chat shows
    final text = basketShareText(
      [
        for (final i in cart.items)
          ShareLine(name: i.product.name, quantity: i.quantity, variantName: i.variantName, slug: i.product.slug),
      ],
      intro: l10n.shareBasketIntro,
      total: l10n.shareBasketTotal(cart.subtotal.formatted),
      origin: origin,
    );
    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.xs),
      child: WhatsAppShareButton(text: text, label: l10n.shareBasketAction),
    );
  }
}

class _CouponField extends ConsumerStatefulWidget {
  const _CouponField({required this.code});
  final String? code;

  @override
  ConsumerState<_CouponField> createState() => _CouponFieldState();
}

class _CouponFieldState extends ConsumerState<_CouponField> {
  final _controller = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _apply() async {
    if (_busy || _controller.text.trim().isEmpty) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref.read(cartControllerProvider.notifier).applyCoupon(_controller.text);
      Haptics.success();
      _controller.clear();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.fieldError('coupon_code') ?? describeError(context.l10n, e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    if (widget.code != null) {
      return SurfaceCard(
        child: Row(
          children: [
            Icon(Icons.local_offer_outlined, color: context.palette.success),
            const Gap(AppSpace.sm),
            Expanded(child: Text(l10n.couponApplied(widget.code!), style: context.text.titleSmall)),
            TextButton(
              onPressed: _busy
                  ? null
                  : () async {
                      setState(() => _busy = true);
                      try {
                        await ref.read(cartControllerProvider.notifier).removeCoupon();
                      } catch (e) {
                        if (context.mounted) showErrorSnack(context, e);
                      } finally {
                        if (mounted) setState(() => _busy = false);
                      }
                    },
              child: Text(l10n.removeCoupon),
            ),
          ],
        ),
      );
    }
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          child: AppTextField(
            controller: _controller,
            label: l10n.couponCode,
            prefixIcon: Icons.local_offer_outlined,
            forceLtr: true,
            textCapitalization: TextCapitalization.characters,
            textInputAction: TextInputAction.done,
            inputFormatters: [LengthLimitingTextInputFormatter(48)],
            errorText: _error,
            onChanged: (_) {
              if (_error != null) setState(() => _error = null);
            },
            onSubmitted: (_) => _apply(),
          ),
        ),
        const Gap(AppSpace.sm),
        SizedBox(
          height: 56,
          child: AppButton.secondary(label: l10n.applyCoupon, loading: _busy, expand: false, onPressed: _apply),
        ),
      ],
    );
  }
}

class _CheckoutBar extends ConsumerStatefulWidget {
  const _CheckoutBar({required this.cart});
  final Cart cart;

  @override
  ConsumerState<_CheckoutBar> createState() => _CheckoutBarState();
}

class _CheckoutBarState extends ConsumerState<_CheckoutBar> {
  bool _busy = false;

  Future<void> _go() async {
    setState(() => _busy = true);
    try {
      // Re-validate prices & stock before checkout.
      final fresh = await ref.read(cartControllerProvider.notifier).revalidate();
      if (!mounted) return;
      if (fresh.canCheckout) {
        unawaited(context.push('/checkout'));
      } else {
        Haptics.warning();
        showInfoSnack(context, context.l10n.cartHasIssues);
      }
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Container(
      decoration: BoxDecoration(
        color: context.colors.surface,
        border: Border(top: BorderSide(color: context.palette.line)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSpace.gutter, AppSpace.sm, AppSpace.gutter, AppSpace.sm),
          child: ContentWidth(
            child: TotalActionBar(
              label: l10n.subtotal,
              amount: Text(widget.cart.subtotal.formatted, style: context.text.titleLarge),
              action: AppButton(
                label: l10n.proceedToCheckout,
                icon: Icons.arrow_forward_rounded,
                loading: _busy,
                onPressed: widget.cart.canCheckout ? _go : null,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

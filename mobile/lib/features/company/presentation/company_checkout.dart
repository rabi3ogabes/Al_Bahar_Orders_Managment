import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/widgets/app_text_field.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/features/checkout/domain/checkout_models.dart';
import 'package:albahar_customer/features/checkout/presentation/state/checkout_controller.dart';
import 'package:albahar_customer/features/company/domain/company_models.dart';
import 'package:albahar_customer/features/company/domain/company_rules.dart';
import 'package:albahar_customer/features/company/presentation/state/company_providers.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

// The company parts of the checkout, the product page and the order (docs/api/COMPANY_ACCOUNTS.md). Each one shows nothing at all for a
// customer outside an active company, so the screens that use them look exactly as before.

/// "Who is this order for?": personal, or the customer's company (company prices, the company on the invoice), with an optional PO
/// number. The choice goes with the quote, so the prices on screen are the ones the order is placed at.
class CompanyCheckoutSection extends ConsumerStatefulWidget {
  const CompanyCheckoutSection({super.key});

  @override
  ConsumerState<CompanyCheckoutSection> createState() => _CompanyCheckoutSectionState();
}

class _CompanyCheckoutSectionState extends ConsumerState<CompanyCheckoutSection> {
  final _po = TextEditingController();
  Timer? _debounce;

  @override
  void dispose() {
    _debounce?.cancel();
    _po.dispose();
    super.dispose();
  }

  /// The PO number joins the quote (and so the order) once the customer pauses, leaves the field, or taps anywhere else.
  void _commit() {
    _debounce?.cancel();
    final po = CompanyRules.cleanPo(_po.text);
    final current = ref.read(checkoutControllerProvider).options;
    if (!current.forCompany || (current.poNumber ?? '') == po) return;
    unawaited(
      ref.read(checkoutControllerProvider.notifier).update((x) => x.copyWith(poNumber: () => po.isEmpty ? null : po)),
    );
  }

  void _typed(String _) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 700), _commit);
  }

  @override
  Widget build(BuildContext context) {
    final company = ref.watch(companyMemberProvider);
    if (company == null) return const SizedBox.shrink();
    final l10n = context.l10n;
    final o = ref.watch(checkoutControllerProvider.select((s) => s.options));
    final savings = ref.watch(checkoutControllerProvider.select((s) => s.quote?.company?.savings));
    final controller = ref.read(checkoutControllerProvider.notifier);

    void choose(bool forCompany) {
      if (forCompany == o.forCompany) return;
      Haptics.tap();
      _debounce?.cancel();
      final po = CompanyRules.cleanPo(_po.text);
      unawaited(
        controller.update(
          (x) => x.copyWith(forCompany: forCompany, poNumber: () => forCompany && po.isNotEmpty ? po : null),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.lg),
      child: Column(
        key: const ValueKey('company-checkout'),
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpace.sm),
            child: Text(l10n.companyCheckoutTitle, style: context.text.titleMedium),
          ),
          Row(
            children: [
              Expanded(
                child: _ChoiceTile(
                  key: const ValueKey('company-checkout-personal'),
                  icon: Icons.person_outline_rounded,
                  title: l10n.companyCheckoutPersonal,
                  subtitle: l10n.companyCheckoutPersonalSub,
                  selected: !o.forCompany,
                  onTap: () => choose(false),
                ),
              ),
              const Gap(AppSpace.sm),
              Expanded(
                child: _ChoiceTile(
                  key: const ValueKey('company-checkout-company'),
                  icon: Icons.business_outlined,
                  title: company.name,
                  subtitle: l10n.companyCheckoutCompanySub,
                  selected: o.forCompany,
                  onTap: () => choose(true),
                ),
              ),
            ],
          ),
          if (o.forCompany) ...[
            const Gap(AppSpace.sm),
            TapRegion(
              onTapOutside: (_) => _commit(),
              child: AppTextField(
                key: const ValueKey('company-checkout-po'),
                controller: _po,
                label: '${l10n.companyCheckoutPo} (${l10n.optional})',
                helper: l10n.companyCheckoutPoHint,
                maxLength: CompanyRules.poMax,
                textInputAction: TextInputAction.done,
                onChanged: _typed,
                onSubmitted: (_) => _commit(),
              ),
            ),
            if (savings != null && !savings.isZero)
              Row(
                key: const ValueKey('company-checkout-savings'),
                children: [
                  Icon(Icons.savings_outlined, size: 18, color: context.palette.success),
                  const Gap(AppSpace.xs),
                  Expanded(
                    child: Text(
                      l10n.companyCheckoutSavings(savings.formatted),
                      style: context.text.bodySmall?.copyWith(color: context.palette.success),
                    ),
                  ),
                ],
              ),
          ],
        ],
      ),
    );
  }
}

class _ChoiceTile extends StatelessWidget {
  const _ChoiceTile({
    super.key,
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.selected,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    return Semantics(
      selected: selected,
      button: true,
      child: Material(
        color: selected ? p.brassTint : context.colors.surface,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.inputAll,
          side: BorderSide(color: selected ? context.colors.primary : p.line, width: selected ? 1.5 : 1),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: kMinInteractiveDimension),
            child: Padding(
              padding: const EdgeInsets.all(AppSpace.sm),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(icon, color: selected ? context.colors.primary : p.muted),
                  const Gap(AppSpace.xs),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(title, maxLines: 2, overflow: TextOverflow.ellipsis, style: context.text.titleSmall),
                        Text(subtitle, style: context.text.bodySmall),
                      ],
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

/// Under a checkout line priced at the company price: that price, with the usual one struck through next to it.
class CompanyLinePrice extends StatelessWidget {
  const CompanyLinePrice({super.key, required this.line});
  final QuoteLine line;

  @override
  Widget build(BuildContext context) {
    final price = line.unitPrice;
    if (price == null || price.source != 'company' || price.finalPrice.displayValue >= price.regular.displayValue) {
      return const SizedBox.shrink();
    }
    return CompanyPriceText(company: price.finalPrice.formatted, regular: price.regular.formatted, dense: true);
  }
}

/// "Your company price QAR 9.00  ~~QAR 10.00~~".
class CompanyPriceText extends StatelessWidget {
  const CompanyPriceText({
    super.key,
    required this.company,
    required this.regular,
    this.percentOff,
    this.dense = false,
  });
  final String company;
  final String regular;
  final int? percentOff;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final p = context.palette;
    final style = dense ? context.text.bodySmall : context.text.bodyMedium;
    return Semantics(
      label: '${l10n.companyPriceYours} $company. ${l10n.companyPriceUsual(regular)}',
      child: ExcludeSemantics(
        child: Wrap(
          spacing: AppSpace.xs,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Icon(Icons.business_outlined, size: dense ? 14 : 18, color: p.brassDeep),
            Text(l10n.companyPriceYours, style: style?.copyWith(color: p.brassDeep)),
            Text(
              company,
              style: style?.copyWith(color: p.brassDeep, fontWeight: FontWeight.w700),
            ),
            Text(
              regular,
              style: style?.copyWith(color: p.muted, decoration: TextDecoration.lineThrough),
            ),
            if (percentOff != null && percentOff! > 0)
              StatusChip(label: '-$percentOff%', tone: StatusTone.success, dense: true),
          ],
        ),
      ),
    );
  }
}

/// The product page: the company price of the chosen variant at the customer's branch, when it is lower than the usual one.
class CompanyPriceNote extends ConsumerWidget {
  const CompanyPriceNote({super.key, required this.variantId, this.branchId});
  final String? variantId;
  final String? branchId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final id = variantId;
    if (id == null || ref.watch(companyMemberProvider) == null) return const SizedBox.shrink();
    final price = ref.watch(companyPriceProvider((id, branchId))).value;
    if (price == null) return const SizedBox.shrink();
    return Padding(
      key: const ValueKey('company-price-note'),
      padding: const EdgeInsets.only(top: AppSpace.xs),
      child: CompanyPriceText(
        company: price.company.formatted,
        regular: price.regular.formatted,
        percentOff: price.percentOff,
      ),
    );
  }
}

/// The line under "Pay on company account": the terms and the credit left, from the quote.
String onAccountHint(AppLocalizations l10n, PaymentOption? option) {
  final credit = option?.credit;
  if (credit == null) return l10n.payOnAccountHintPlain;
  return l10n.payOnAccountHint('${credit.termsDays}', credit.available.formatted);
}

/// An order placed for a company: "For Gulf Hotels" and its PO number.
class CompanyOrderNote extends StatelessWidget {
  const CompanyOrderNote({super.key, required this.company});
  final OrderCompany? company;

  @override
  Widget build(BuildContext context) {
    final c = company;
    if (c == null) return const SizedBox.shrink();
    final l10n = context.l10n;
    return Wrap(
      key: const ValueKey('order-company'),
      spacing: AppSpace.xs,
      runSpacing: AppSpace.xxs,
      children: [
        StatusChip(label: l10n.companyOrderFor(c.name), icon: Icons.business_outlined, dense: true),
        if (c.poNumber != null) StatusChip(label: l10n.companyOrderPo(c.poNumber!), dense: true),
      ],
    );
  }
}

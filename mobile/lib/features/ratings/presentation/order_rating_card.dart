import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/core/widgets/app_text_field.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_providers.dart';
import 'package:albahar_customer/features/ratings/data/ratings_repository.dart';
import 'package:albahar_customer/features/ratings/domain/rating_models.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

String _word(BuildContext context, int n) {
  final l10n = context.l10n;
  return switch (n) {
    1 => l10n.rateWord1,
    2 => l10n.rateWord2,
    3 => l10n.rateWord3,
    4 => l10n.rateWord4,
    _ => l10n.rateWord5,
  };
}

/// Five big stars (each at least 48 px to tap) and the word for the chosen one.
class RatingStars extends StatelessWidget {
  const RatingStars({super.key, required this.value, required this.onChanged, required this.label, this.size = 40});
  final int value;
  final ValueChanged<int> onChanged;
  final String label;
  final double size;

  @override
  Widget build(BuildContext context) {
    final palette = context.palette;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(
          label: label,
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (var n = 1; n <= 5; n++)
                Semantics(
                  button: true,
                  selected: value == n,
                  label: '${context.l10n.rateStars(n)} · ${_word(context, n)}',
                  excludeSemantics: true,
                  child: InkResponse(
                    key: ValueKey('$label-star-$n'),
                    radius: size * 0.7,
                    onTap: () {
                      unawaited(HapticFeedback.selectionClick());
                      onChanged(n);
                    },
                    child: SizedBox(
                      width: size + 8 < kMinTouchTarget ? kMinTouchTarget : size + 8,
                      height: size + 8 < kMinTouchTarget ? kMinTouchTarget : size + 8,
                      child: Icon(
                        n <= value ? Icons.star_rounded : Icons.star_outline_rounded,
                        size: size,
                        color: n <= value ? palette.brass : palette.muted.withValues(alpha: 0.5),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
        SizedBox(
          height: 20,
          child: value > 0
              ? Text(_word(context, value), style: context.text.labelLarge?.copyWith(color: palette.brassDeep))
              : null,
        ),
      ],
    );
  }
}

class _TagChips extends StatelessWidget {
  const _TagChips({required this.all, required this.stars, required this.chosen, required this.onToggle});
  final List<RatingTag> all;
  final int stars;
  final List<String> chosen;
  final ValueChanged<String> onToggle;

  @override
  Widget build(BuildContext context) {
    final list = tagsFor(all, stars, chosen);
    if (list.isEmpty) return const SizedBox.shrink();
    return Wrap(
      spacing: AppSpace.xs,
      runSpacing: AppSpace.xs,
      children: [
        for (final t in list)
          FilterChip(
            label: Text(t.label),
            selected: chosen.contains(t.key),
            onSelected: (_) => onToggle(t.key),
            materialTapTargetSize: MaterialTapTargetSize.padded,
          ),
      ],
    );
  }
}

/// "How was your order?" on the order page once it arrived (docs/api/RATINGS.md): the order's stars and words, the driver's for a
/// delivery, then a thank-you and the products left to review. Nothing before the order arrived, after the window, or when switched off.
class OrderRatingSection extends ConsumerStatefulWidget {
  const OrderRatingSection({super.key, required this.order});
  final Order order;

  @override
  ConsumerState<OrderRatingSection> createState() => _OrderRatingSectionState();
}

class _OrderRatingSectionState extends ConsumerState<OrderRatingSection> {
  int _stars = 0;
  List<String> _tags = const [];
  int _driverStars = 0;
  List<String> _driverTags = const [];
  final _comment = TextEditingController();
  final _driverComment = TextEditingController();
  bool _busy = false;

  /// The card the server answered after the customer rated, shown until the order is read again.
  OrderRatingCard? _answered;

  @override
  void dispose() {
    _comment.dispose();
    _driverComment.dispose();
    super.dispose();
  }

  Future<void> _send(OrderRatingCard card) async {
    if (_stars < 1 || _busy) return;
    setState(() => _busy = true);
    try {
      final body = ratingPayload(
        card,
        rating: _stars,
        tags: _tags,
        comment: _comment.text,
        driverRating: _driverStars,
        driverTags: _driverTags,
        driverComment: _driverComment.text,
      );
      final answered = await ref.read(ratingsRepositoryProvider).submit(widget.order.id, body);
      if (!mounted) return;
      setState(() => _answered = answered);
      ref.invalidate(orderDetailProvider(widget.order.id));
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
      // Already rated (another device): read the order again so the thank-you shows.
      ref.invalidate(orderDetailProvider(widget.order.id));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final card = _answered ?? widget.order.rating;
    if (card == null) return const SizedBox.shrink();
    return switch (card.mode) {
      RatingCardMode.hidden => const SizedBox.shrink(),
      RatingCardMode.thanks => Padding(
        padding: const EdgeInsets.only(bottom: AppSpace.md),
        child: _Thanks(card: card),
      ),
      RatingCardMode.form => Padding(
        padding: const EdgeInsets.only(bottom: AppSpace.md),
        child: _form(card),
      ),
    };
  }

  Widget _form(OrderRatingCard card) {
    final l10n = context.l10n;
    final palette = context.palette;
    return SurfaceCard(
      key: const ValueKey('order-rating-card'),
      color: palette.brass.withValues(alpha: 0.08),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(l10n.rateTitle, style: context.text.titleLarge),
          Text(l10n.rateSubtitle, style: context.text.bodySmall?.copyWith(color: palette.muted)),
          const Gap(AppSpace.md),
          Text(l10n.rateOrder, style: context.text.titleSmall),
          RatingStars(value: _stars, label: l10n.rateOrder, onChanged: (n) => setState(() => _stars = n)),
          _TagChips(
            all: card.orderTags,
            stars: _stars,
            chosen: _tags,
            onToggle: (k) => setState(() => _tags = toggleTag(_tags, k)),
          ),
          if (_stars > 0) ...[
            const Gap(AppSpace.sm),
            AppTextField(controller: _comment, label: l10n.rateComment, maxLines: 3, maxLength: ratingCommentMax),
          ],
          if (card.asksDriver && _stars > 0) ...[
            const Divider(height: AppSpace.lg * 2),
            Text(l10n.rateDriver(card.driverFirstName!), style: context.text.titleSmall),
            RatingStars(
              value: _driverStars,
              size: 34,
              label: l10n.rateDriver(card.driverFirstName!),
              onChanged: (n) => setState(() => _driverStars = n),
            ),
            _TagChips(
              all: card.driverTags,
              stars: _driverStars,
              chosen: _driverTags,
              onToggle: (k) => setState(() => _driverTags = toggleTag(_driverTags, k)),
            ),
            if (_driverStars > 0) ...[
              const Gap(AppSpace.sm),
              AppTextField(
                controller: _driverComment,
                label: l10n.rateDriverComment,
                maxLines: 2,
                maxLength: driverCommentMax,
              ),
            ],
          ],
          const Gap(AppSpace.md),
          AppButton(
            key: const ValueKey('send-rating'),
            label: l10n.rateSend,
            loading: _busy,
            onPressed: _stars > 0 && !_busy ? () => _send(card) : null,
          ),
          if (_stars == 0)
            Padding(
              padding: const EdgeInsets.only(top: AppSpace.xs),
              child: Text(l10n.ratePick, style: context.text.bodySmall?.copyWith(color: palette.muted)),
            ),
          if (card.expiresAt != null)
            Padding(
              padding: const EdgeInsets.only(top: AppSpace.xs),
              child: Text(
                l10n.rateUntil(QatarTime.date(card.expiresAt, context.localeCode)),
                style: context.text.labelSmall?.copyWith(color: palette.muted),
              ),
            ),
        ],
      ),
    );
  }
}

class _Thanks extends StatelessWidget {
  const _Thanks({required this.card});
  final OrderRatingCard card;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final palette = context.palette;
    final given = card.given!;
    return SurfaceCard(
      key: const ValueKey('order-rating-thanks'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(
                given.followUp ? Icons.volunteer_activism_outlined : Icons.favorite_border_rounded,
                color: palette.brass,
              ),
              const Gap(AppSpace.sm),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(l10n.rateThanks, style: context.text.titleMedium),
                    Text(given.followUp ? l10n.rateThanksLow : l10n.rateThanksText, style: context.text.bodySmall),
                    const Gap(4),
                    Semantics(
                      label: l10n.rateStars(given.rating),
                      excludeSemantics: true,
                      child: Row(
                        children: [
                          for (var n = 1; n <= 5; n++)
                            Icon(
                              n <= given.rating ? Icons.star_rounded : Icons.star_outline_rounded,
                              size: 18,
                              color: n <= given.rating ? palette.brass : palette.muted,
                            ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (card.products.isNotEmpty) ...[
            const Divider(height: AppSpace.lg * 2),
            Text(l10n.rateProducts, style: context.text.titleSmall),
            Text(l10n.rateProductsText, style: context.text.bodySmall?.copyWith(color: palette.muted)),
            const Gap(AppSpace.xs),
            for (final p in [...card.toReview, ...card.products.where((p) => p.reviewed)])
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 4),
                child: Row(
                  children: [
                    SizedBox(
                      width: 44,
                      height: 44,
                      child: AppNetworkImage(url: p.imageUrl, borderRadius: AppRadius.imageAll, fit: BoxFit.contain),
                    ),
                    const Gap(AppSpace.sm),
                    Expanded(
                      child: Text(p.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: context.text.bodyMedium),
                    ),
                    if (p.reviewed)
                      StatusChip(label: l10n.rateReviewed, tone: StatusTone.success, dense: true)
                    else
                      TextButton(
                        onPressed: () => unawaited(
                          context.push('/products/${p.productId}/reviews/new?name=${Uri.encodeComponent(p.name)}'),
                        ),
                        child: Text(l10n.rateReview),
                      ),
                  ],
                ),
              ),
          ],
        ],
      ),
    );
  }
}

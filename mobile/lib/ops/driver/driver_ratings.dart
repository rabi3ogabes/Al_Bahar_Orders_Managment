import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/ops/ops_strings.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// What customers said about the driver's deliveries (`GET /admin/dispatch/driver/ratings`, docs/api/RATINGS.md): the average, the last 30
/// days, how the stars spread, and the latest words with the customer's first name only.
@immutable
class DriverRatings {
  const DriverRatings({
    required this.average,
    required this.count,
    required this.recentAverage,
    required this.recentCount,
    required this.distribution,
    required this.recent,
  });

  factory DriverRatings.fromJson(JsonMap json) {
    final last = asMap(json['last_30_days']);
    final dist = asMap(json['distribution']);
    return DriverRatings(
      average: asDoubleOrNull(json['average']),
      count: asInt(json['count']),
      recentAverage: asDoubleOrNull(last['average']),
      recentCount: asInt(last['count']),
      distribution: {for (var n = 1; n <= 5; n++) n: asInt(dist['$n'])},
      recent: mapList(json['recent'], DriverRatingEntry.fromJson),
    );
  }

  final double? average;
  final int count;
  final double? recentAverage;
  final int recentCount;

  /// Stars (1–5) → how many ratings gave them.
  final Map<int, int> distribution;
  final List<DriverRatingEntry> recent;

  bool get isEmpty => count == 0;

  /// The share of ratings that gave [stars] (0–1), for the bar beside it.
  double share(int stars) => count == 0 ? 0 : (distribution[stars] ?? 0) / count;
}

@immutable
class DriverRatingEntry {
  const DriverRatingEntry({
    required this.id,
    required this.rating,
    this.tags = const [],
    this.comment,
    this.customer,
    this.at,
  });

  factory DriverRatingEntry.fromJson(JsonMap json) => DriverRatingEntry(
    id: asString(json['id']),
    rating: asInt(json['rating']),
    tags: [for (final t in asList(json['tags'])) asString(asMap(t)['label'])].where((l) => l.isNotEmpty).toList(),
    comment: asStringOrNull(json['comment']),
    customer: asStringOrNull(json['customer']),
    at: asDate(json['at']),
  );

  final String id;
  final int rating;
  final List<String> tags;
  final String? comment;

  /// The customer's first name only.
  final String? customer;
  final DateTime? at;
}

final driverRatingsProvider = FutureProvider.autoDispose<DriverRatings>(
  (ref) => ref.watch(apiClientProvider).getObject('/admin/dispatch/driver/ratings', DriverRatings.fromJson),
);

extension DriverRatingStrings on OpsStrings {
  String _r(String en, String arText) => ar ? arText : en;

  String get myRatings => _r('My ratings', 'تقييماتي');
  String get ratingsEmptyTitle => _r('No ratings yet', 'لا توجد تقييمات بعد');
  String get ratingsEmptyHint => _r(
    'After a delivery, customers can rate it. Their words will show here.',
    'بعد كل توصيل يستطيع العميل تقييمه، وستظهر كلماته هنا.',
  );
  String ratingsOf(int n) => _r(n == 1 ? '1 rating' : '$n ratings', n == 1 ? 'تقييم واحد' : '$n تقييم');
  String get ratingsLast30 => _r('Last 30 days', 'آخر 30 يومًا');
  String get ratingsRecent => _r('What customers said', 'ماذا قال العملاء');
  String get ratingsNoWords => _r('No comment', 'بدون تعليق');
  String get ratingsThanks => _r('Thank you for taking good care of our customers.', 'شكرًا لاهتمامك بعملائنا.');
  String ratingStarsLabel(int n) => _r('$n out of 5', '$n من 5');
}

/// "My ratings" for the driver: reached from the home screen's header, like "My day".
class DriverRatingsScreen extends ConsumerWidget {
  const DriverRatingsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final t = OpsStrings.of(context);
    final ratings = ref.watch(driverRatingsProvider);
    return Scaffold(
      appBar: AppBar(title: Text(t.myRatings)),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: () => ref.refresh(driverRatingsProvider.future),
          child: ratings.when(
            skipLoadingOnRefresh: true,
            loading: () => const Center(child: CircularProgressIndicator()),
            error: (e, _) => ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: [
                const Gap(AppSpace.xxl),
                ErrorState(error: e, onRetry: () => ref.invalidate(driverRatingsProvider)),
              ],
            ),
            data: (r) => _RatingsBody(r: r),
          ),
        ),
      ),
    );
  }
}

class _RatingsBody extends StatelessWidget {
  const _RatingsBody({required this.r});
  final DriverRatings r;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final p = context.palette;
    final lang = Localizations.localeOf(context).languageCode;
    if (r.isEmpty) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: [
          const Gap(AppSpace.xxl),
          EmptyState(icon: Icons.star_outline_rounded, title: t.ratingsEmptyTitle, message: t.ratingsEmptyHint),
        ],
      );
    }
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(AppSpace.gutter, AppSpace.sm, AppSpace.gutter, AppSpace.xl),
      children: [
        SurfaceCard(
          child: Row(
            children: [
              Column(
                children: [
                  Text(
                    r.average?.toStringAsFixed(1) ?? '–',
                    key: const ValueKey('driver-rating-average'),
                    style: context.text.displaySmall?.copyWith(fontWeight: FontWeight.w800),
                  ),
                  _StarsRow(value: (r.average ?? 0).round(), size: 18),
                  const Gap(4),
                  Text(t.ratingsOf(r.count), style: context.text.bodySmall?.copyWith(color: p.muted)),
                ],
              ),
              const Gap(AppSpace.lg),
              Expanded(
                child: Column(
                  children: [
                    for (var n = 5; n >= 1; n--)
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 2),
                        child: Row(
                          children: [
                            SizedBox(width: 14, child: Text('$n', style: context.text.labelSmall)),
                            Icon(Icons.star_rounded, size: 12, color: p.brass),
                            const Gap(AppSpace.xs),
                            Expanded(
                              child: ClipRRect(
                                borderRadius: BorderRadius.circular(4),
                                child: LinearProgressIndicator(
                                  value: r.share(n),
                                  minHeight: 6,
                                  backgroundColor: p.muted.withValues(alpha: 0.15),
                                  color: p.brass,
                                  semanticsLabel: t.ratingStarsLabel(n),
                                  semanticsValue: '${r.distribution[n] ?? 0}',
                                ),
                              ),
                            ),
                            const Gap(AppSpace.xs),
                            SizedBox(
                              width: 28,
                              child: Text(
                                '${r.distribution[n] ?? 0}',
                                style: context.text.labelSmall,
                                textAlign: TextAlign.end,
                              ),
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
              ),
            ],
          ),
        ),
        if (r.recentCount > 0) ...[
          const Gap(AppSpace.sm),
          Row(
            children: [
              Icon(Icons.calendar_month_outlined, size: 18, color: p.muted),
              const Gap(AppSpace.xs),
              Expanded(child: Text(t.ratingsLast30, style: context.text.titleSmall)),
              Text(
                '${r.recentAverage?.toStringAsFixed(1) ?? '–'} · ${t.ratingsOf(r.recentCount)}',
                style: context.text.titleSmall,
              ),
            ],
          ),
        ],
        const Gap(AppSpace.sm),
        Text(t.ratingsThanks, style: context.text.bodySmall?.copyWith(color: p.muted)),
        const Gap(AppSpace.lg),
        Semantics(header: true, child: Text(t.ratingsRecent, style: context.text.titleMedium)),
        const Gap(AppSpace.xs),
        for (final e in r.recent) ...[
          SurfaceCard(
            padding: const EdgeInsets.all(AppSpace.sm),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    _StarsRow(value: e.rating, size: 16),
                    const Gap(AppSpace.xs),
                    Expanded(
                      child: Text(
                        [if (e.customer != null) e.customer!, if (e.at != null) QatarTime.date(e.at, lang)].join(' · '),
                        style: context.text.labelSmall?.copyWith(color: p.muted),
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  ],
                ),
                const Gap(4),
                // Customer words are shown as plain text (never markup).
                Text(
                  (e.comment == null || e.comment!.trim().isEmpty) ? t.ratingsNoWords : e.comment!,
                  style: context.text.bodyMedium?.copyWith(
                    color: (e.comment == null || e.comment!.trim().isEmpty) ? p.muted : null,
                  ),
                ),
                if (e.tags.isNotEmpty) ...[
                  const Gap(4),
                  Wrap(
                    spacing: 4,
                    runSpacing: 4,
                    children: [for (final tag in e.tags) StatusChip(label: tag, dense: true)],
                  ),
                ],
              ],
            ),
          ),
          const Gap(AppSpace.xs),
        ],
      ],
    );
  }
}

class _StarsRow extends StatelessWidget {
  const _StarsRow({required this.value, required this.size});
  final int value;
  final double size;

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    return Semantics(
      label: OpsStrings.of(context).ratingStarsLabel(value),
      excludeSemantics: true,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          for (var n = 1; n <= 5; n++)
            Icon(
              n <= value ? Icons.star_rounded : Icons.star_outline_rounded,
              size: size,
              color: n <= value ? p.brass : p.muted,
            ),
        ],
      ),
    );
  }
}

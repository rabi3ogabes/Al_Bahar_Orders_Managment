import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/branches/presentation/state/branch_providers.dart';
import 'package:albahar_customer/features/kits/data/kits_repository.dart';
import 'package:albahar_customer/features/kits/domain/kit_models.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Where a list of kits is shown: the home page, a category, the page of a product, or the kits page (all of them).
@immutable
class KitsWhere {
  const KitsWhere({this.home = false, this.category, this.productId, this.limit = 12});
  static const homePage = KitsWhere(home: true);
  static const all = KitsWhere(limit: 50);

  final bool home;
  final String? category;
  final String? productId;
  final int limit;

  @override
  bool operator ==(Object other) =>
      other is KitsWhere &&
      other.home == home &&
      other.category == category &&
      other.productId == productId &&
      other.limit == limit;

  @override
  int get hashCode => Object.hash(home, category, productId, limit);
}

/// Kits priced and checked at the chosen branch; the customer's own limits once signed in. A failure reads as "no kits" on the home page
/// (a shelf that cannot load is left out, never an error in the middle of the page); the kits page shows its own error.
final kitsProvider = FutureProvider.autoDispose.family<List<Kit>, KitsWhere>((ref, where) {
  ref.watch(localeCodeProvider);
  ref.watch(isAuthenticatedProvider);
  return ref
      .watch(kitsRepositoryProvider)
      .list(
        branchId: ref.watch(preferredBranchIdProvider),
        home: where.home,
        category: where.category,
        productId: where.productId,
        limit: where.limit,
      );
});

final kitProvider = FutureProvider.autoDispose.family<Kit, String>((ref, slug) {
  ref.watch(localeCodeProvider);
  ref.watch(isAuthenticatedProvider);
  return ref.watch(kitsRepositoryProvider).get(slug, branchId: ref.watch(preferredBranchIdProvider));
});

import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/repeat_orders/data/repeat_orders_repository.dart';
import 'package:albahar_customer/features/repeat_orders/domain/repeat_models.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// What the store offers. A failed or slow answer reads as "off": nothing is offered that the owner has not switched on.
final repeatConfigProvider = FutureProvider<RepeatConfig>((ref) async {
  try {
    return await ref.read(repeatOrdersRepositoryProvider).config();
  } catch (_) {
    return RepeatConfig.off;
  }
});

/// True only once the server said the feature is on.
final repeatEnabledProvider = Provider<bool>((ref) => ref.watch(repeatConfigProvider).value?.enabled ?? false);

/// The signed-in customer's repeat orders, newest first. Every action replaces the plan it changed.
class RepeatPlansController extends AsyncNotifier<List<RepeatPlan>> {
  @override
  Future<List<RepeatPlan>> build() async {
    if (!ref.watch(isAuthenticatedProvider) || !ref.watch(repeatEnabledProvider)) return const [];
    ref.watch(localeCodeProvider);
    return ref.read(repeatOrdersRepositoryProvider).list();
  }

  Future<RepeatPlan> act(RepeatPlan plan, RepeatAction action) async {
    final updated = await ref.read(repeatOrdersRepositoryProvider).act(plan.id, action);
    put(updated);
    return updated;
  }

  /// A plan the server answered with (saved, skipped, paused…): replaces the old one, or comes first when it is new.
  void put(RepeatPlan plan) {
    if (!ref.mounted) return;
    final list = state.value ?? const <RepeatPlan>[];
    final known = list.any((p) => p.id == plan.id);
    state = AsyncData(known ? [for (final p in list) p.id == plan.id ? plan : p] : [plan, ...list]);
  }
}

final repeatPlansProvider = AsyncNotifierProvider<RepeatPlansController, List<RepeatPlan>>(RepeatPlansController.new);

/// One plan with its last dates (the history under a card).
final repeatPlanDetailProvider = FutureProvider.autoDispose.family<RepeatPlan, String>(
  (ref, id) => ref.read(repeatOrdersRepositoryProvider).show(id),
);

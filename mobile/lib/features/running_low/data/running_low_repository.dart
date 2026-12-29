import 'package:albahar_customer/core/network/api_client.dart';
import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/branches/presentation/state/branch_providers.dart';
import 'package:albahar_customer/features/cart/domain/cart_models.dart';
import 'package:albahar_customer/features/running_low/domain/running_low_models.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// "Running low?" reminders (docs/api/RUNNING_LOW.md). Every endpoint answers 404 while the owner has the feature off.
class RunningLowRepository {
  RunningLowRepository(this._api);
  final ApiClient _api;

  /// `GET /running-low/config`: public.
  Future<bool> enabled() async => asBool(asMap(await _api.get('/running-low/config'))['enabled']);

  /// `GET /me/running-low`: what is probably running low now, with today's prices and stock (a reminder id marks it opened).
  Future<LowScreen> screen({String? reminderId, String? branchId}) => _api.getObject(
    '/me/running-low',
    LowScreen.fromJson,
    query: {'reminder_id': ?reminderId, 'branch_id': ?branchId},
  );

  /// `POST /me/running-low/reorder`: adds the ticked items to the cart, skipping what cannot be bought now. Returns the result and the cart.
  Future<({LowReorderOutcome result, Cart? cart})> reorder(Map<String, dynamic> body) async {
    final data = asMap(await _api.post('/me/running-low/reorder', data: body));
    return (result: LowReorderOutcome.fromJson(data), cart: data['cart'] is Map ? Cart.fromJson(asMap(data['cart'])) : null);
  }

  Future<LowPreferences> preferences() => _api.getObject('/me/running-low/preferences', LowPreferences.fromJson);

  Future<LowPreferences> muteAll(bool muted) async =>
      LowPreferences.fromJson(asMap(await _api.put('/me/running-low/preferences', data: {'all_muted': muted})));

  Future<LowPreferences> mute(String productId) async =>
      LowPreferences.fromJson(asMap(await _api.post('/me/running-low/mutes', data: {'product_id': productId})));

  Future<LowPreferences> unmute(String productId) async =>
      LowPreferences.fromJson(asMap(await _api.delete('/me/running-low/mutes/$productId')));
}

final runningLowRepositoryProvider = Provider<RunningLowRepository>((ref) => RunningLowRepository(ref.watch(apiClientProvider)));

/// Whether the store sends "Running low?" reminders at all. A failed answer reads as off.
final runningLowEnabledProvider = FutureProvider<bool>((ref) async {
  try {
    return await ref.read(runningLowRepositoryProvider).enabled();
  } catch (_) {
    return false;
  }
});

/// The "Reorder these" screen for a reminder (or none: what is due now). Stock is checked at the chosen branch when there is one.
final runningLowScreenProvider = FutureProvider.autoDispose.family<LowScreen, String?>((ref, reminderId) async {
  if (!ref.watch(isAuthenticatedProvider) || !(ref.watch(runningLowEnabledProvider).value ?? false)) return const LowScreen();
  ref.watch(localeCodeProvider);
  return ref
      .read(runningLowRepositoryProvider)
      .screen(reminderId: reminderId, branchId: ref.watch(preferredBranchIdProvider));
});

/// The customer's "Running low?" settings: all on or off, and the products muted one by one. Every change answers with the new settings.
class LowPreferencesController extends AsyncNotifier<LowPreferences> {
  @override
  Future<LowPreferences> build() async {
    if (!ref.watch(isAuthenticatedProvider) || !(ref.watch(runningLowEnabledProvider).value ?? false)) {
      return const LowPreferences();
    }
    return ref.read(runningLowRepositoryProvider).preferences();
  }

  Future<void> muteAll(bool muted) => _apply((r) => r.muteAll(muted));
  Future<void> mute(String productId) => _apply((r) => r.mute(productId));
  Future<void> unmute(String productId) => _apply((r) => r.unmute(productId));

  Future<void> _apply(Future<LowPreferences> Function(RunningLowRepository r) call) async {
    final next = await call(ref.read(runningLowRepositoryProvider));
    if (ref.mounted) state = AsyncData(next);
    ref.invalidate(runningLowScreenProvider);
  }
}

final lowPreferencesProvider = AsyncNotifierProvider<LowPreferencesController, LowPreferences>(LowPreferencesController.new);

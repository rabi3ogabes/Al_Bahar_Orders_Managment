import 'package:albahar_customer/core/network/api_client.dart';
import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/repeat_orders/domain/repeat_models.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Where a new repeat order starts from.
sealed class RepeatSource {
  const RepeatSource();
}

/// "Repeat this order" on a past order.
class FromOrder extends RepeatSource {
  const FromOrder(this.orderId);
  final String orderId;
}

/// "Make it a repeat order" in the cart.
class FromCart extends RepeatSource {
  const FromCart();
}

/// "Make it a repeat order" on the "Running low?" screen: the ticked items.
class FromItems extends RepeatSource {
  const FromItems(this.items);
  final Map<String, int> items;
}

/// The customer's repeat orders (docs/api/REPEAT_ORDERS.md). Every endpoint answers 404 while the owner has the feature off.
class RepeatOrdersRepository {
  RepeatOrdersRepository(this._api);
  final ApiClient _api;

  /// `GET /repeat-orders/config`: public.
  Future<RepeatConfig> config() => _api.getObject('/repeat-orders/config', RepeatConfig.fromJson);

  /// `GET /me/repeat-orders`: newest first.
  Future<List<RepeatPlan>> list() => _api.getList('/me/repeat-orders', RepeatPlan.fromJson);

  /// `GET /me/repeat-orders/{id}`: with its last dates.
  Future<RepeatPlan> show(String id) => _api.getObject('/me/repeat-orders/$id', RepeatPlan.fromJson);

  /// `GET /me/repeat-orders/draft`: the sheet filled in from [source].
  Future<RepeatDraft> draft(RepeatSource source) {
    final query = <String, dynamic>{};
    switch (source) {
      case FromOrder(:final orderId):
        query['order_id'] = orderId;
      case FromCart():
        query['source'] = 'cart';
      case FromItems(:final items):
        query['source'] = 'items';
        var i = 0;
        for (final e in items.entries) {
          query['items[$i][variant_id]'] = e.key;
          query['items[$i][quantity]'] = e.value;
          i++;
        }
    }
    return _api.getObject('/me/repeat-orders/draft', RepeatDraft.fromJson, query: query);
  }

  /// `POST /me/repeat-orders/preview`: today's estimate and the payment methods the checkout offers for it.
  Future<RepeatPreview> preview(Map<String, dynamic> body) async =>
      RepeatPreview.fromJson(asMap(await _api.post('/me/repeat-orders/preview', data: body)));

  /// `POST /me/repeat-orders` or `PATCH /me/repeat-orders/{id}`.
  Future<RepeatPlan> save(Map<String, dynamic> body, {String? id}) async => RepeatPlan.fromJson(
    asMap(id == null ? await _api.post('/me/repeat-orders', data: body) : await _api.patch('/me/repeat-orders/$id', data: body)),
  );

  /// `POST /me/repeat-orders/{id}/{skip|pause|resume|cancel}`.
  Future<RepeatPlan> act(String id, RepeatAction action) async =>
      RepeatPlan.fromJson(asMap(await _api.post('/me/repeat-orders/$id/${action.name}', data: const <String, dynamic>{})));
}

final repeatOrdersRepositoryProvider = Provider<RepeatOrdersRepository>(
  (ref) => RepeatOrdersRepository(ref.watch(apiClientProvider)),
);

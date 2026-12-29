import 'package:albahar_customer/core/network/api_client.dart';
import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/ratings/domain/rating_models.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class RatingsRepository {
  RatingsRepository(this._api);
  final ApiClient _api;

  /// `POST /orders/{id}/rating`: once per order. Returns the card as it stands after (state `rated`).
  Future<OrderRatingCard?> submit(String orderId, JsonMap body) async =>
      OrderRatingCard.maybe(await _api.post('/orders/$orderId/rating', data: body));
}

final ratingsRepositoryProvider = Provider<RatingsRepository>((ref) => RatingsRepository(ref.watch(apiClientProvider)));

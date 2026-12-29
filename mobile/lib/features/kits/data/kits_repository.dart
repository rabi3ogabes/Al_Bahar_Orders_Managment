import 'package:albahar_customer/core/network/api_client.dart';
import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/cart/domain/cart_models.dart';
import 'package:albahar_customer/features/kits/domain/kit_models.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Ready-made kits (docs/api/KITS.md): the list and the page are public; the cart lines need a signed-in customer.
class KitsRepository {
  KitsRepository(this._api);
  final ApiClient _api;

  /// `GET /kits`: for the home page (`home`), a category, the page of a product (kits that hold it), or all.
  Future<List<Kit>> list({String? branchId, bool home = false, String? category, String? productId, int? limit}) =>
      _api.getList(
        '/kits',
        Kit.fromJson,
        query: {
          'branch_id': ?branchId,
          if (home) 'home': 1,
          'category': ?category,
          'product_id': ?productId,
          'limit': ?limit,
        },
      );

  /// `GET /kits/{idOrSlug}`.
  Future<Kit> get(String idOrSlug, {String? branchId}) =>
      _api.getObject('/kits/${Uri.encodeComponent(idOrSlug)}', Kit.fromJson, query: {'branch_id': ?branchId});

  /// `POST /cart/kits`: adds kits (to a line of that kit already in the cart, if there is one). Returns the cart.
  Future<Cart?> add(String kitId, int quantity) async =>
      _cart(await _api.post('/cart/kits', data: {'kit_id': kitId, 'quantity': quantity}));

  /// `PATCH /cart/kits/{id}`.
  Future<Cart?> update(String lineId, int quantity) async =>
      _cart(await _api.patch('/cart/kits/$lineId', data: {'quantity': quantity}));

  /// `DELETE /cart/kits/{id}`.
  Future<Cart?> remove(String lineId) async => _cart(await _api.delete('/cart/kits/$lineId'));

  static Cart? _cart(Object? data) {
    final map = asMapOrNull(data);
    if (map == null) return null;
    if (map['items'] is List) return Cart.fromJson(map);
    if (map['cart'] is Map) return Cart.fromJson(asMap(map['cart']));
    return null;
  }
}

final kitsRepositoryProvider = Provider<KitsRepository>((ref) => KitsRepository(ref.watch(apiClientProvider)));

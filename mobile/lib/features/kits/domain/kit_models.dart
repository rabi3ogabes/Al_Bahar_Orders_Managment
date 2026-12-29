import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:flutter/foundation.dart';

/// Ready-made kits («باقات جاهزة», docs/api/KITS.md): hand-picked sets of home essentials sold together at one better price.

/// One product of a kit, with how many of it the kit holds.
@immutable
class KitItem {
  const KitItem({
    required this.productId,
    required this.variantId,
    required this.name,
    required this.quantity,
    this.slug,
    this.variantName,
    this.imageUrl,
    this.unitPrice,
    this.ratingAverage,
    this.ratingCount = 0,
  });

  factory KitItem.fromJson(JsonMap json) {
    final rating = asMapOrNull(json['rating']);
    return KitItem(
      productId: asString(json['product_id']),
      slug: asStringOrNull(json['slug']),
      variantId: asString(json['variant_id']),
      name: asString(json['name']),
      variantName: asStringOrNull(json['variant_name']),
      imageUrl: asStringOrNull(json['image_url']),
      quantity: asInt(json['quantity'], 1),
      unitPrice: Money.maybe(json['unit_price']),
      ratingAverage: asDoubleOrNull(rating?['average']),
      ratingCount: asInt(rating?['count']),
    );
  }

  final String productId;
  final String? slug;
  final String variantId;
  final String name;
  final String? variantName;
  final String? imageUrl;
  final int quantity;
  final Money? unitPrice;
  final double? ratingAverage;
  final int ratingCount;
}

/// Where the "Add kit" button stands at the chosen branch.
enum KitState { available, soldOut, limitReached }

/// A kit as `GET /kits` and `GET /kits/{slug}` send it, priced and checked at the chosen branch.
@immutable
class Kit {
  const Kit({
    required this.id,
    required this.slug,
    required this.name,
    required this.items,
    required this.price,
    required this.componentsTotal,
    required this.saving,
    this.description,
    this.imageUrl,
    this.images = const [],
    this.itemsCount = 0,
    this.savingPercent = 0,
    this.available = false,
    this.availableQuantity = 0,
    this.perCustomer,
    this.left,
    this.endsAt,
    this.shareUrl,
  });

  factory Kit.fromJson(JsonMap json) {
    final items = mapList(json['items'], KitItem.fromJson);
    final limit = asMapOrNull(json['limit']);
    return Kit(
      id: asString(json['id']),
      slug: asString(json['slug']),
      name: asString(json['name']),
      description: asStringOrNull(json['description']),
      imageUrl: asStringOrNull(json['image_url']),
      images: asStringList(json['images']),
      items: items,
      itemsCount: asInt(json['items_count'], items.fold<int>(0, (n, i) => n + i.quantity)),
      price: Money.maybe(json['price']) ?? Money.zero,
      componentsTotal: Money.maybe(json['components_total']) ?? Money.zero,
      saving: Money.maybe(json['saving']) ?? Money.zero,
      savingPercent: asDouble(json['saving_percent']),
      available: asBool(json['available']),
      availableQuantity: asInt(json['available_quantity']),
      perCustomer: asIntOrNull(limit?['per_customer']),
      left: asIntOrNull(limit?['left']),
      endsAt: asDate(json['ends_at']),
      shareUrl: asStringOrNull(json['share_url']),
    );
  }

  final String id;
  final String slug;
  final String name;
  final String? description;
  final String? imageUrl;
  final List<String> images;
  final List<KitItem> items;
  final int itemsCount;
  final Money price;
  final Money componentsTotal;
  final Money saving;
  final double savingPercent;
  final bool available;
  final int availableQuantity;

  /// The most kits one customer may buy (null: no limit) and how many they still may.
  final int? perCustomer;
  final int? left;
  final DateTime? endsAt;
  final String? shareUrl;

  bool get saves => saving.displayValue > 0;

  /// The pictures of the kit page: its own, else the cover.
  List<String> get gallery => images.isNotEmpty ? images : [?imageUrl];

  /// Where the add button stands, counting the kits of this kind already in the cart.
  KitState state([int inCart = 0]) {
    if (left != null && left! - inCart <= 0) return KitState.limitReached;
    if (!available || availableQuantity - inCart <= 0) return KitState.soldOut;
    return KitState.available;
  }

  /// The most kits the stepper offers: what the branch can put together, within the customer's own limit, less what is in the cart.
  int maxToAdd([int inCart = 0]) {
    var most = availableQuantity;
    if (left != null && left! < most) most = left!;
    return most - inCart < 0 ? 0 : most - inCart;
  }

  /// The whole percent the badge says ("Save 12%"); null when the saving is better said in money (under one percent) or there is none.
  int? get savingBadgePercent => saves && savingPercent >= 1 ? savingPercent.round() : null;
}

/// One kit line of the cart (`cart.kits[]`).
@immutable
class CartKit {
  const CartKit({
    required this.id,
    required this.kitId,
    required this.quantity,
    required this.lineTotal,
    this.kit,
    this.unitPrice,
    this.saving,
    this.available = true,
    this.issue,
    this.priceChanged = false,
  });

  factory CartKit.fromJson(JsonMap json) => CartKit(
    id: asString(json['id']),
    kitId: asString(json['kit_id']),
    kit: json['kit'] is Map ? Kit.fromJson(asMap(json['kit'])) : null,
    quantity: asInt(json['quantity'], 1),
    unitPrice: Money.maybe(json['unit_price']),
    lineTotal: Money.maybe(json['line_total']) ?? Money.zero,
    saving: Money.maybe(json['saving']),
    available: asBool(json['available'], true),
    issue: asStringOrNull(json['issue']),
    priceChanged: asBool(json['price_changed']),
  );

  final String id;
  final String kitId;
  final Kit? kit;
  final int quantity;
  final Money? unitPrice;
  final Money lineTotal;
  final Money? saving;
  final bool available;

  /// `unavailable` | `limit` | `insufficient_stock` | null.
  final String? issue;
  final bool priceChanged;

  bool get hasIssue => issue != null || !available;

  CartKit withQuantity(int q) => CartKit(
    id: id,
    kitId: kitId,
    kit: kit,
    quantity: q,
    unitPrice: unitPrice,
    lineTotal: lineTotal,
    saving: saving,
    available: available,
    issue: issue,
    priceChanged: priceChanged,
  );
}

/// `items[].kit` of an order: the kit this line was bought in. Lines of one kit share [bundleId].
@immutable
class OrderLineKit {
  const OrderLineKit({required this.bundleId, required this.name, this.kitId, this.kits = 1});

  static OrderLineKit? maybe(Object? json) {
    final j = asMapOrNull(json);
    final bundle = asStringOrNull(j?['bundle_id']);
    if (j == null || bundle == null || bundle.isEmpty) return null;
    return OrderLineKit(
      bundleId: bundle,
      kitId: asStringOrNull(j['kit_id']),
      name: asString(j['name']),
      kits: asInt(j['kits'], 1),
    );
  }

  final String bundleId;
  final String? kitId;
  final String name;

  /// How many of the kit were bought.
  final int kits;
}

/// `kits[]` of an order: one entry per kit bought, with what it saved.
@immutable
class OrderKit {
  const OrderKit({required this.bundleId, required this.name, this.kitId, this.kits = 1, this.saving, this.total});

  factory OrderKit.fromJson(JsonMap json) => OrderKit(
    bundleId: asString(json['bundle_id']),
    kitId: asStringOrNull(json['kit_id']),
    name: asString(json['name']),
    kits: asInt(json['kits'], 1),
    saving: Money.maybe(json['saving']),
    total: Money.maybe(json['total']),
  );

  final String bundleId;
  final String? kitId;
  final String name;
  final int kits;
  final Money? saving;
  final Money? total;
}

/// A row of an order as the customer reads it: a line on its own, or a kit with its lines under it.
sealed class OrderRow<T> {
  const OrderRow();
}

final class OrderLineRow<T> extends OrderRow<T> {
  const OrderLineRow(this.item);
  final T item;
}

final class OrderKitRow<T> extends OrderRow<T> {
  OrderKitRow({required this.bundleId, required this.name, required this.kits, this.saving});
  final String bundleId;
  final String name;
  final int kits;
  final Money? saving;
  final List<T> items = [];
}

/// The lines of an order (or of one parcel) with the products of each kit together under the kit's name, where the first of them stood;
/// everything else as it came. [kitOf] reads a line's kit; [kits] (the order's own list) gives each kit its name and saving.
List<OrderRow<T>> groupByKit<T>(List<T> items, OrderLineKit? Function(T item) kitOf, {List<OrderKit> kits = const []}) {
  final out = <OrderRow<T>>[];
  final open = <String, OrderKitRow<T>>{};
  for (final item in items) {
    final k = kitOf(item);
    if (k == null) {
      out.add(OrderLineRow(item));
      continue;
    }
    var row = open[k.bundleId];
    if (row == null) {
      final info = kits.where((x) => x.bundleId == k.bundleId).firstOrNull;
      final saving = info?.saving;
      row = OrderKitRow<T>(
        bundleId: k.bundleId,
        name: (info?.name.isNotEmpty ?? false) ? info!.name : k.name,
        kits: info?.kits ?? k.kits,
        saving: saving != null && saving.displayValue > 0 ? saving : null,
      );
      open[k.bundleId] = row;
      out.add(row);
    }
    row.items.add(item);
  }
  return out;
}

import 'package:albahar_customer/core/utils/json.dart';
import 'package:flutter/foundation.dart';

/// Rating an order once it arrived (docs/api/RATINGS.md): the order's stars and words, the driver's for a delivery, then the products.

/// A word under the stars ("On time", "Well packed", "Late"): [positive] ones fit 4–5 stars, the others 1–2, all of them 3.
@immutable
class RatingTag {
  const RatingTag({required this.key, required this.label, this.positive = true});

  factory RatingTag.fromJson(JsonMap json) =>
      RatingTag(key: asString(json['key']), label: asString(json['label']), positive: asBool(json['positive'], true));

  final String key;
  final String label;
  final bool positive;
}

/// A product of the order the customer can review (the existing product reviews).
@immutable
class RatingProduct {
  const RatingProduct({
    required this.productId,
    required this.name,
    this.variantName,
    this.imageUrl,
    this.reviewed = false,
  });

  factory RatingProduct.fromJson(JsonMap json) => RatingProduct(
    productId: asString(json['product_id']),
    name: asString(json['name']),
    variantName: asStringOrNull(json['variant_name']),
    imageUrl: asStringOrNull(json['image_url']),
    reviewed: asBool(json['reviewed']),
  );

  final String productId;
  final String name;
  final String? variantName;
  final String? imageUrl;
  final bool reviewed;
}

/// What the customer already gave.
@immutable
class GivenRating {
  const GivenRating({required this.rating, this.followUp = false, this.driverRating});

  factory GivenRating.fromJson(JsonMap json) {
    final stars = asInt(json['rating']);
    return GivenRating(
      rating: stars,
      driverRating: asIntOrNull(json['driver_rating']),
      followUp: asBoolOrNull(json['follow_up']) ?? stars <= 2,
    );
  }

  final int rating;
  final int? driverRating;

  /// A low rating our team follows up: the thank-you says sorry and that we may get in touch.
  final bool followUp;
}

enum RatingCardMode { hidden, form, thanks }

/// `rating` of an order: null when ratings are switched off.
@immutable
class OrderRatingCard {
  const OrderRatingCard({
    required this.state,
    this.type,
    this.expiresAt,
    this.driverFirstName,
    this.orderTags = const [],
    this.driverTags = const [],
    this.given,
    this.products = const [],
  });

  static OrderRatingCard? maybe(Object? json) {
    final j = asMapOrNull(json);
    if (j == null) return null;
    final tags = asMap(j['tags']);
    return OrderRatingCard(
      state: asString(j['state'], 'closed'),
      type: asStringOrNull(j['type']),
      expiresAt: asDate(j['expires_at']),
      driverFirstName: asStringOrNull(asMapOrNull(j['driver'])?['first_name']),
      orderTags: mapList(tags['order'], RatingTag.fromJson),
      driverTags: mapList(tags['driver'], RatingTag.fromJson),
      given: j['given'] is Map ? GivenRating.fromJson(asMap(j['given'])) : null,
      products: mapList(j['products'], RatingProduct.fromJson),
    );
  }

  /// `waiting` (not arrived yet) | `open` | `rated` | `closed` (the window passed).
  final String state;

  /// `delivery` | `pickup`.
  final String? type;
  final DateTime? expiresAt;
  final String? driverFirstName;
  final List<RatingTag> orderTags;
  final List<RatingTag> driverTags;
  final GivenRating? given;
  final List<RatingProduct> products;

  RatingCardMode get mode {
    if (state == 'open') return RatingCardMode.form;
    if (state == 'rated' && given != null) return RatingCardMode.thanks;
    return RatingCardMode.hidden;
  }

  /// The driver part is for deliveries brought by one of our drivers only.
  bool get asksDriver => type == 'delivery' && driverFirstName != null;

  List<RatingProduct> get toReview => products.where((p) => !p.reviewed).toList();

  /// The card after the server took the rating: what it answers replaces it.
  OrderRatingCard rated(OrderRatingCard fromServer) => fromServer;
}

/// The words offered under [stars]: kind ones for 4–5, ones that name a problem for 1–2, all for 3, none before a star is chosen.
/// Chosen words that no longer fit stay (the customer picked them on purpose) and come first.
List<RatingTag> tagsFor(List<RatingTag> all, int stars, [List<String> chosen = const []]) {
  if (stars < 1) return const [];
  bool fits(RatingTag t) => stars == 3 || (stars >= 4 ? t.positive : !t.positive);
  return [...all.where((t) => chosen.contains(t.key) && !fits(t)), ...all.where(fits)];
}

List<String> toggleTag(List<String> list, String key) =>
    list.contains(key) ? list.where((k) => k != key).toList() : [...list, key];

const ratingCommentMax = 1000;
const driverCommentMax = 500;

/// The body of `POST /orders/{id}/rating`: only what was given, trimmed and within the limits; the driver part only when it is asked.
JsonMap ratingPayload(
  OrderRatingCard card, {
  required int rating,
  List<String> tags = const [],
  String comment = '',
  int driverRating = 0,
  List<String> driverTags = const [],
  String driverComment = '',
}) {
  List<String> known(List<RatingTag> list, List<String> keys) =>
      keys.where((k) => list.any((t) => t.key == k)).toList();
  String cut(String s, int max) {
    final t = s.trim();
    return t.length > max ? t.substring(0, max) : t;
  }

  final body = <String, Object?>{'rating': rating};
  final t = known(card.orderTags, tags);
  if (t.isNotEmpty) body['tags'] = t;
  final c = cut(comment, ratingCommentMax);
  if (c.isNotEmpty) body['comment'] = c;
  if (card.asksDriver && driverRating >= 1 && driverRating <= 5) {
    body['driver_rating'] = driverRating;
    final dt = known(card.driverTags, driverTags);
    if (dt.isNotEmpty) body['driver_tags'] = dt;
    final dc = cut(driverComment, driverCommentMax);
    if (dc.isNotEmpty) body['driver_comment'] = dc;
  }
  return body;
}

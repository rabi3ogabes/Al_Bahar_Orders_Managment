import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/catalog/domain/catalog_models.dart';
import 'package:flutter/foundation.dart';

/// "Running low?" («قرب يخلص؟»): docs/api/RUNNING_LOW.md. The server learns how often the customer buys each item and decides what is due;
/// these are the shapes and the small rules of the one-tap "Reorder these" screen.

/// Why the store thinks an item is running low.
enum LowBasis { learned, typical }

@immutable
class LowItem {
  const LowItem({
    required this.product,
    required this.quantity,
    required this.daysLeft,
    required this.intervalDays,
    this.variantId,
    this.basis = LowBasis.typical,
    this.available = true,
    this.note,
  });

  factory LowItem.fromJson(JsonMap j) => LowItem(
    product: ProductSummary.fromJson(asMap(j['product'])),
    variantId: asStringOrNull(j['variant_id']),
    quantity: asInt(j['quantity'], 1),
    daysLeft: asInt(j['days_left']),
    intervalDays: asInt(j['interval_days']),
    basis: j['basis'] == 'learned' ? LowBasis.learned : LowBasis.typical,
    available: asBool(j['available']),
    note: asStringOrNull(j['note']),
  );

  final ProductSummary product;
  final String? variantId;
  final int quantity;
  final int daysLeft;
  final int intervalDays;
  final LowBasis basis;
  final bool available;

  /// The server's own sentence when it cannot be bought right now.
  final String? note;

  bool get canBuy => available && variantId != null;
}

@immutable
class LowScreen {
  const LowScreen({this.items = const [], this.canRepeat = false, this.allMuted = false});

  factory LowScreen.fromJson(JsonMap j) => LowScreen(
    items: mapList(j['items'], LowItem.fromJson),
    canRepeat: asBool(j['can_repeat']),
    allMuted: asBool(j['all_muted']),
  );

  final List<LowItem> items;

  /// Repeat orders are on: the screen offers "Make it a repeat order".
  final bool canRepeat;
  final bool allMuted;
}

@immutable
class MutedProduct {
  const MutedProduct(this.productId, this.name);
  final String productId;
  final String name;
}

@immutable
class LowPreferences {
  const LowPreferences({this.allMuted = false, this.muted = const []});

  factory LowPreferences.fromJson(JsonMap j) => LowPreferences(
    allMuted: asBool(j['all_muted']),
    muted: [
      for (final m in asList(j['muted_products']))
        MutedProduct(asString(asMap(m)['product_id']), asString(asMap(m)['name'])),
    ],
  );

  final bool allMuted;
  final List<MutedProduct> muted;
}

@immutable
class LowReorderOutcome {
  const LowReorderOutcome({required this.added, this.skipped = const []});

  factory LowReorderOutcome.fromJson(JsonMap j) => LowReorderOutcome(
    added: asInt(j['added']),
    skipped: [for (final s in asList(j['skipped'])) asString(asMap(s)['name'])].where((n) => n.isNotEmpty).toList(),
  );

  final int added;

  /// Names of what could not be added (not available right now).
  final List<String> skipped;
}

/// The reminder id a notification or link carried (`?r=`), if it looks like one.
String? reminderIdFrom(String? raw) =>
    raw != null && RegExp(r'^[0-9a-fA-F-]{36}$').hasMatch(raw) ? raw : null;

/// Which rows start ticked: everything that can be bought now, at the quantity last bought.
Map<String, int> initialPicks(List<LowItem> items) => {
  for (final i in items)
    if (i.canBuy) i.variantId!: i.quantity < 1 ? 1 : i.quantity,
};

/// The body for `POST /me/running-low/reorder`: the ticked rows (at most 12) with their quantities (1–99).
Map<String, dynamic> reorderBody(Map<String, int> picks, String? reminderId) => {
  'items': [
    for (final e in picks.entries.where((e) => e.value > 0).take(12)) {'variant_id': e.key, 'quantity': e.value.clamp(1, 99)},
  ],
  'reminder_id': ?reminderId,
};

/// How soon it probably runs out.
enum LowDue { overdue, today, tomorrow, inDays }

LowDue lowDue(int daysLeft) => daysLeft < 0
    ? LowDue.overdue
    : daysLeft == 0
    ? LowDue.today
    : daysLeft == 1
    ? LowDue.tomorrow
    : LowDue.inDays;

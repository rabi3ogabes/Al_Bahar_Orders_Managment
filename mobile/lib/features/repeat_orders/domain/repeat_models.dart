import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:flutter/foundation.dart';

/// Repeat orders («طلب متكرر», subscribe & save): docs/api/REPEAT_ORDERS.md. The server decides every price, the saving, how an order can be
/// paid and the dates; the rules here only shape what the customer sees and sends.

/// What the store offers (`GET /repeat-orders/config`). Off until the server says otherwise.
@immutable
class RepeatConfig {
  const RepeatConfig({
    this.enabled = false,
    this.discountPercent = 0,
    this.frequencies = const [1, 2, 4, 6, 8],
    this.windows = const ['any', 'morning', 'afternoon', 'evening'],
    this.reminderTime = '18:00',
    this.placeTime = '08:00',
    this.maxPerCustomer = 5,
  });

  factory RepeatConfig.fromJson(JsonMap j) => RepeatConfig(
    enabled: asBool(j['enabled']),
    discountPercent: asDouble(j['discount_percent']),
    frequencies: [for (final f in asList(j['frequencies'])) asInt(f)].where((f) => f > 0).toList(),
    windows: asStringList(j['windows']).isEmpty ? const ['any', 'morning', 'afternoon', 'evening'] : asStringList(j['windows']),
    reminderTime: asString(j['reminder_time'], '18:00'),
    placeTime: asString(j['place_time'], '08:00'),
    maxPerCustomer: asInt(j['max_per_customer'], 5),
  );

  static const off = RepeatConfig();

  final bool enabled;
  final double discountPercent;
  final List<int> frequencies;
  final List<String> windows;
  final String reminderTime;
  final String placeTime;
  final int maxPerCustomer;
}

enum RepeatStatus {
  active('active'),
  paused('paused'),
  cancelled('cancelled');

  const RepeatStatus(this.code);
  final String code;

  static RepeatStatus parse(Object? code) => values.where((s) => s.code == code).firstOrNull ?? RepeatStatus.paused;
}

/// What a plan card can do, in the order its buttons show.
enum RepeatAction { edit, skip, pause, resume, cancel }

@immutable
class RepeatLine {
  const RepeatLine({
    required this.variantId,
    required this.name,
    required this.quantity,
    this.productId = '',
    this.variantName,
    this.imageUrl,
    this.unitPrice,
    this.lineTotal,
    this.available = true,
  });

  factory RepeatLine.fromJson(JsonMap j) => RepeatLine(
    variantId: asString(j['variant_id']),
    productId: asString(j['product_id']),
    name: asString(j['name']),
    variantName: asStringOrNull(j['variant_name']),
    imageUrl: asStringOrNull(j['image_url']),
    quantity: asInt(j['quantity'], 1),
    unitPrice: Money.maybe(j['unit_price']),
    lineTotal: Money.maybe(j['line_total']),
    available: asBool(j['available'], true),
  );

  final String variantId;
  final String productId;
  final String name;
  final String? variantName;
  final String? imageUrl;
  final int quantity;
  final Money? unitPrice;
  final Money? lineTotal;
  final bool available;

  RepeatLine withQuantity(int q) => RepeatLine(
    variantId: variantId,
    productId: productId,
    name: name,
    variantName: variantName,
    imageUrl: imageUrl,
    quantity: q,
    unitPrice: unitPrice,
    lineTotal: lineTotal,
    available: available,
  );
}

@immutable
class PayChoice {
  const PayChoice({required this.code, required this.available, this.reason});

  factory PayChoice.fromJson(JsonMap j) =>
      PayChoice(code: asString(j['code']), available: asBool(j['available']), reason: asStringOrNull(j['reason']));

  final String code;
  final bool available;
  final String? reason;
}

/// Today's estimate for one order of the plan (`POST /me/repeat-orders/preview`).
@immutable
class RepeatPreview {
  const RepeatPreview({
    this.subtotal,
    this.repeatSaving,
    this.otherDiscounts,
    this.deliveryFee,
    this.total,
    this.discountPercent = 0,
    this.paymentMethods = const [],
    this.unavailable = const {},
  });

  factory RepeatPreview.fromJson(JsonMap j) {
    final e = asMap(j['estimate']);
    return RepeatPreview(
      subtotal: Money.maybe(e['subtotal']),
      repeatSaving: Money.maybe(e['repeat_saving']),
      otherDiscounts: Money.maybe(e['other_discounts']),
      deliveryFee: Money.maybe(e['delivery_fee']),
      total: Money.maybe(e['total']),
      discountPercent: asDouble(e['discount_percent']),
      paymentMethods: mapList(j['payment_methods'], PayChoice.fromJson),
      unavailable: {for (final u in asList(j['unavailable'])) asString(asMap(u)['variant_id'])},
    );
  }

  final Money? subtotal;
  final Money? repeatSaving;
  final Money? otherDiscounts;
  final Money? deliveryFee;
  final Money? total;
  final double discountPercent;
  final List<PayChoice> paymentMethods;

  /// Variants that cannot be bought right now (the rest is still placed on the day).
  final Set<String> unavailable;

  /// The payment choices worth showing: those the checkout offers for this order (Fawran only when the server lists it).
  List<PayChoice> get choices => paymentMethods.where((m) => m.available).toList();
}

@immutable
class RepeatRun {
  const RepeatRun({
    required this.date,
    required this.status,
    required this.statusLabel,
    this.reasonLabel,
    this.orderId,
    this.orderNumber,
    this.missing = const [],
  });

  factory RepeatRun.fromJson(JsonMap j) {
    final order = asMapOrNull(j['order']);
    return RepeatRun(
      date: asString(j['date']),
      status: asString(j['status']),
      statusLabel: asString(j['status_label']),
      reasonLabel: asStringOrNull(j['reason_label']),
      orderId: order == null ? null : asStringOrNull(order['id']),
      orderNumber: order == null ? null : asStringOrNull(order['number']),
      missing: [for (final m in asList(j['missing'])) asString(asMap(m)['name'])].where((n) => n.isNotEmpty).toList(),
    );
  }

  final String date;
  final String status;
  final String statusLabel;
  final String? reasonLabel;
  final String? orderId;
  final String? orderNumber;
  final List<String> missing;
}

@immutable
class RepeatPlan {
  const RepeatPlan({
    required this.id,
    required this.status,
    required this.statusLabel,
    required this.frequencyWeeks,
    required this.nextDate,
    required this.fulfillmentType,
    required this.paymentMethod,
    this.slotWindow = 'any',
    this.slotWindowLabel = '',
    this.addressId,
    this.addressLine,
    this.branchId,
    this.branchName,
    this.paymentMethodLabel = '',
    this.discountPercent = 0,
    this.items = const [],
    this.totalBeforeDelivery,
    this.saving,
    this.attention,
    this.canEdit = true,
    this.history = const [],
  });

  factory RepeatPlan.fromJson(JsonMap j) {
    final address = asMapOrNull(j['address']);
    final branch = asMapOrNull(j['branch']);
    final est = asMap(j['estimate']);
    return RepeatPlan(
      id: asString(j['id']),
      status: RepeatStatus.parse(j['status']),
      statusLabel: asString(j['status_label']),
      frequencyWeeks: asInt(j['frequency_weeks'], 1),
      nextDate: asString(j['next_date']),
      fulfillmentType: asString(j['fulfillment_type'], 'delivery'),
      slotWindow: asString(j['slot_window'], 'any'),
      slotWindowLabel: asString(j['slot_window_label']),
      addressId: address == null ? null : asStringOrNull(address['id']),
      addressLine: address == null ? null : asStringOrNull(address['line']),
      branchId: branch == null ? null : asStringOrNull(branch['id']),
      branchName: branch == null ? null : asStringOrNull(branch['name']),
      paymentMethod: asString(j['payment_method']),
      paymentMethodLabel: asString(j['payment_method_label']),
      discountPercent: asDouble(j['discount_percent']),
      items: mapList(j['items'], RepeatLine.fromJson),
      totalBeforeDelivery: Money.maybe(est['total_before_delivery']),
      saving: Money.maybe(est['saving']),
      attention: asStringOrNull(j['attention']),
      canEdit: asBool(j['can_edit'], true),
      history: mapList(j['history'], RepeatRun.fromJson),
    );
  }

  final String id;
  final RepeatStatus status;
  final String statusLabel;
  final int frequencyWeeks;
  final String nextDate;
  final String fulfillmentType;
  final String slotWindow;
  final String slotWindowLabel;
  final String? addressId;
  final String? addressLine;
  final String? branchId;
  final String? branchName;
  final String paymentMethod;
  final String paymentMethodLabel;
  final double discountPercent;
  final List<RepeatLine> items;
  final Money? totalBeforeDelivery;
  final Money? saving;

  /// The server's own sentence when something needs the customer (a payment method that is no longer offered, two dates in a row missed).
  final String? attention;
  final bool canEdit;
  final List<RepeatRun> history;

  bool get isPickup => fulfillmentType == 'pickup';

  /// The buttons the plan card shows, in order.
  List<RepeatAction> get actions => repeatActions(status, canEdit: canEdit);
}

/// One option of a draft's delivery addresses or pickup branches.
@immutable
class RepeatPlace {
  const RepeatPlace(this.id, this.label);
  final String id;
  final String label;
}

/// The set-up sheet filled in by the server from a past order, the cart or a few chosen items (`GET /me/repeat-orders/draft`).
@immutable
class RepeatDraft {
  const RepeatDraft({
    required this.form,
    required this.discountPercent,
    this.skipped = const [],
    this.addresses = const [],
    this.pickupBranches = const [],
    this.preview,
  });

  factory RepeatDraft.fromJson(JsonMap j) {
    final items = mapList(j['items'], RepeatLine.fromJson);
    return RepeatDraft(
      form: RepeatForm(
        items: items,
        frequencyWeeks: asInt(j['frequency_weeks'], 2),
        startDate: asString(j['start_date']),
        fulfillmentType: asString(j['fulfillment_type'], 'delivery'),
        addressId: asStringOrNull(j['address_id']),
        branchId: asStringOrNull(j['branch_id']),
        slotWindow: asString(j['slot_window'], 'any'),
        paymentMethod: asStringOrNull(j['payment_method']),
        sourceOrderId: asStringOrNull(j['source_order_id']),
      ),
      discountPercent: asDouble(j['discount_percent']),
      skipped: [for (final s in asList(j['skipped'])) asString(asMap(s)['name'])].where((n) => n.isNotEmpty).toList(),
      addresses: [
        for (final a in asList(j['addresses']))
          RepeatPlace(
            asString(asMap(a)['id']),
            [asStringOrNull(asMap(a)['label']), asStringOrNull(asMap(a)['line'])].whereType<String>().join(' · '),
          ),
      ],
      pickupBranches: [
        for (final b in asList(j['pickup_branches'])) RepeatPlace(asString(asMap(b)['id']), asString(asMap(b)['name'])),
      ],
      preview: j['preview'] is Map ? RepeatPreview.fromJson(asMap(j['preview'])) : null,
    );
  }

  final RepeatForm form;
  final double discountPercent;

  /// What the source had that cannot be bought any more (left out of the plan).
  final List<String> skipped;
  final List<RepeatPlace> addresses;
  final List<RepeatPlace> pickupBranches;
  final RepeatPreview? preview;
}

/// The set-up / edit sheet's state.
@immutable
class RepeatForm {
  const RepeatForm({
    required this.items,
    required this.frequencyWeeks,
    required this.startDate,
    required this.fulfillmentType,
    this.addressId,
    this.branchId,
    this.slotWindow = 'any',
    this.paymentMethod,
    this.sourceOrderId,
  });

  factory RepeatForm.fromPlan(RepeatPlan p) => RepeatForm(
    items: p.items,
    frequencyWeeks: p.frequencyWeeks,
    startDate: p.nextDate,
    fulfillmentType: p.fulfillmentType,
    addressId: p.addressId,
    branchId: p.branchId,
    slotWindow: p.slotWindow,
    paymentMethod: p.paymentMethod,
  );

  final List<RepeatLine> items;
  final int frequencyWeeks;
  final String startDate;
  final String fulfillmentType;
  final String? addressId;
  final String? branchId;
  final String slotWindow;
  final String? paymentMethod;
  final String? sourceOrderId;

  bool get isPickup => fulfillmentType == 'pickup';

  RepeatForm copyWith({
    List<RepeatLine>? items,
    int? frequencyWeeks,
    String? startDate,
    String? fulfillmentType,
    String? addressId,
    String? branchId,
    String? slotWindow,
    String? paymentMethod,
  }) => RepeatForm(
    items: items ?? this.items,
    frequencyWeeks: frequencyWeeks ?? this.frequencyWeeks,
    startDate: startDate ?? this.startDate,
    fulfillmentType: fulfillmentType ?? this.fulfillmentType,
    addressId: addressId ?? this.addressId,
    branchId: branchId ?? this.branchId,
    slotWindow: slotWindow ?? this.slotWindow,
    paymentMethod: paymentMethod ?? this.paymentMethod,
    sourceOrderId: sourceOrderId,
  );

  /// A stable fingerprint of what the server would be asked (to compare with the sheet as it opened).
  String get signature => [
    for (final i in items) '${i.variantId}x${i.quantity}',
    frequencyWeeks,
    startDate,
    fulfillmentType,
    addressId,
    branchId,
    slotWindow,
    paymentMethod,
  ].join('|');
}

/// Problems that stop the sheet from being saved.
enum RepeatProblem { noItems, address, branch, payment, date }

/// Tomorrow in Qatar (the earliest first date), as `YYYY-MM-DD`.
String tomorrowInQatar([DateTime? now]) => QatarTime.isoDate(QatarTime.today(now).add(const Duration(days: 1)));

/// The first date plus the ones after it, as the customer will see them.
List<String> upcomingDates(String start, int weeks, {int count = 3}) {
  final d = QatarTime.parseDay(start);
  if (d == null || weeks <= 0) return const [];
  return [for (var i = 0; i < count; i++) QatarTime.isoDate(d.add(Duration(days: i * weeks * 7)))];
}

/// What still stops the sheet from being saved (empty: ready). An untouched date while editing is fine even when it is close (the server keeps
/// it); a new one must be tomorrow or later.
List<RepeatProblem> formProblems(RepeatForm f, {required String tomorrow, String? originalNext}) => [
  if (!f.items.any((i) => i.quantity > 0)) RepeatProblem.noItems,
  if (!f.isPickup && (f.addressId ?? '').isEmpty) RepeatProblem.address,
  if (f.isPickup && (f.branchId ?? '').isEmpty) RepeatProblem.branch,
  if ((f.paymentMethod ?? '').isEmpty) RepeatProblem.payment,
  if (QatarTime.parseDay(f.startDate) == null || (f.startDate.compareTo(tomorrow) < 0 && f.startDate != originalNext))
    RepeatProblem.date,
];

/// The body `POST /me/repeat-orders` and `PATCH /me/repeat-orders/{id}` take. When editing, the next date is sent only if the customer moved it.
Map<String, dynamic> repeatBody(RepeatForm f, {bool edit = false, String? originalNext}) => {
  'items': [
    for (final i in f.items)
      if (i.quantity > 0) {'variant_id': i.variantId, 'quantity': i.quantity.clamp(1, 999)},
  ],
  'frequency_weeks': f.frequencyWeeks,
  'fulfillment_type': f.fulfillmentType,
  'address_id': f.isPickup ? null : f.addressId,
  'branch_id': f.isPickup ? f.branchId : null,
  'slot_window': f.isPickup ? 'any' : f.slotWindow,
  'payment_method': f.paymentMethod,
  if (edit && f.startDate != originalNext) 'next_date': f.startDate,
  if (!edit) 'start_date': f.startDate,
  if (!edit && f.sourceOrderId != null) 'source_order_id': f.sourceOrderId,
};

/// The buttons a plan card shows, in order.
List<RepeatAction> repeatActions(RepeatStatus status, {bool canEdit = true}) {
  final all = switch (status) {
    RepeatStatus.active => const [RepeatAction.edit, RepeatAction.skip, RepeatAction.pause, RepeatAction.cancel],
    RepeatStatus.paused => const [RepeatAction.edit, RepeatAction.resume, RepeatAction.cancel],
    RepeatStatus.cancelled => const <RepeatAction>[],
  };
  return canEdit ? all : all.where((a) => a != RepeatAction.edit).toList();
}

/// Where a "Repeat this order" button belongs: the feature is on and the order had something in it that was not cancelled.
bool canRepeatOrder(RepeatConfig cfg, {required String status, required int itemsCount}) =>
    cfg.enabled && status != 'cancelled' && itemsCount > 0;

/// The payment method the sheet should hold: the one chosen if the checkout still offers it, else the first one offered.
String? keepOffered(String? chosen, List<PayChoice> offered) {
  if (offered.isEmpty) return chosen;
  return offered.any((m) => m.code == chosen) ? chosen : offered.first.code;
}

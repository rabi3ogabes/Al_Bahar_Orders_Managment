import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/checkout/domain/delivery_promise.dart';
import 'package:albahar_customer/features/company/domain/company_models.dart';
import 'package:albahar_customer/features/company/domain/company_rules.dart';
import 'package:albahar_customer/features/deals/domain/deal_lines.dart';
import 'package:albahar_customer/features/wallet/domain/wallet_models.dart';
import 'package:flutter/foundation.dart';

enum FulfillmentType {
  delivery('delivery'),
  pickup('pickup');

  const FulfillmentType(this.api);
  final String api;

  static FulfillmentType? parse(String? v) => values.where((e) => e.api == v).firstOrNull;
}

enum PaymentMethod {
  sadad('sadad'),
  cod('cod'),
  payAtPickup('pay_at_pickup'),

  /// Fawran instant bank transfer (QCB): the customer sends the money from their bank app and reports it; a person at the branch
  /// confirms it arrived (docs/api/FAWRAN.md). Offered only when the quote lists it.
  fawran('fawran'),

  /// A company order put on the company's account and settled from its monthly statement (docs/api/COMPANY_ACCOUNTS.md). Offered only
  /// when the quote lists it, for a company order.
  onAccount('on_account');

  const PaymentMethod(this.api);
  final String api;

  static PaymentMethod? parse(String? v) => values.where((e) => e.api == v).firstOrNull;
}

/// Request body for `/checkout/quote` and `/checkout/orders`.
@immutable
class CheckoutOptions {
  const CheckoutOptions({
    this.fulfillmentType = FulfillmentType.delivery,
    this.addressId,
    this.branchId,
    this.pickupSlotId,
    this.pickupDate,
    this.deliverySlotId,
    this.deliveryDate,
    this.paymentMethod,
    this.couponCode,
    this.loyaltyPoints = 0,
    this.allowSplit = true,
    this.express = false,
    this.useWallet = false,
    this.forCompany = false,
    this.poNumber,
  });

  final FulfillmentType fulfillmentType;
  final String? addressId;
  final String? branchId;
  final String? pickupSlotId;
  final String? pickupDate;
  final String? deliverySlotId;
  final String? deliveryDate;
  final PaymentMethod? paymentMethod;
  final String? couponCode;
  final int loyaltyPoints;
  final bool allowSplit;
  final bool express;

  /// Pay with the Al Bahar wallet balance first (docs/api/WALLET.md); the chosen method pays what is left.
  final bool useWallet;

  /// The order is for the customer's company (company prices, the company on the invoice); [poNumber] is printed on it.
  final bool forCompany;
  final String? poNumber;

  CheckoutOptions copyWith({
    FulfillmentType? fulfillmentType,
    String? Function()? addressId,
    String? Function()? branchId,
    String? Function()? pickupSlotId,
    String? Function()? pickupDate,
    String? Function()? deliverySlotId,
    String? Function()? deliveryDate,
    PaymentMethod? Function()? paymentMethod,
    String? Function()? couponCode,
    int? loyaltyPoints,
    bool? allowSplit,
    bool? useWallet,
    bool? forCompany,
    String? Function()? poNumber,
  }) => CheckoutOptions(
    fulfillmentType: fulfillmentType ?? this.fulfillmentType,
    addressId: addressId != null ? addressId() : this.addressId,
    branchId: branchId != null ? branchId() : this.branchId,
    pickupSlotId: pickupSlotId != null ? pickupSlotId() : this.pickupSlotId,
    pickupDate: pickupDate != null ? pickupDate() : this.pickupDate,
    deliverySlotId: deliverySlotId != null ? deliverySlotId() : this.deliverySlotId,
    deliveryDate: deliveryDate != null ? deliveryDate() : this.deliveryDate,
    paymentMethod: paymentMethod != null ? paymentMethod() : this.paymentMethod,
    couponCode: couponCode != null ? couponCode() : this.couponCode,
    loyaltyPoints: loyaltyPoints ?? this.loyaltyPoints,
    allowSplit: allowSplit ?? this.allowSplit,
    express: express,
    useWallet: useWallet ?? this.useWallet,
    forCompany: forCompany ?? this.forCompany,
    poNumber: poNumber != null ? poNumber() : this.poNumber,
  );

  JsonMap toJson() => {
    'fulfillment_type': fulfillmentType.api,
    if (fulfillmentType == FulfillmentType.delivery) 'address_id': ?addressId,
    'branch_id': ?branchId,
    // The backend wants a slot id and its date together, or neither.
    if (fulfillmentType == FulfillmentType.pickup && pickupSlotId != null && pickupDate != null) ...{
      'pickup_slot_id': pickupSlotId,
      'pickup_date': pickupDate,
    },
    // The backend wants the slot id and its date together, or neither.
    if (fulfillmentType == FulfillmentType.delivery && deliverySlotId != null && deliveryDate != null) ...{
      'delivery_slot_id': deliverySlotId,
      'delivery_date': deliveryDate,
    },
    'payment_method': ?paymentMethod?.api,
    if (couponCode != null && couponCode!.isNotEmpty) 'coupon_code': couponCode,
    'loyalty_points': loyaltyPoints,
    'allow_split': allowSplit,
    'express': express,
    // Sent only when asked for, so a request without the wallet is exactly what it always was.
    if (useWallet) 'use_wallet': true,
    ...CompanyRules.checkoutFields(forCompany: forCompany, poNumber: poNumber),
  };

  @override
  bool operator ==(Object other) => other is CheckoutOptions && mapEquals(other.toJson(), toJson());

  @override
  int get hashCode => Object.hashAll(toJson().entries.map((e) => Object.hash(e.key, e.value)));
}

@immutable
class QuoteLine {
  const QuoteLine({
    required this.variantId,
    required this.name,
    required this.quantity,
    required this.lineTotal,
    this.variantName,
    this.imageUrl,
    this.unitPrice,
    this.lineSubtotal,
    this.discount,
    this.branchId,
    this.deal,
    this.assemblyAmount,
  });
  factory QuoteLine.fromJson(JsonMap json) => QuoteLine(
    variantId: asString(json['variant_id']),
    name: asString(json['name']),
    variantName: asStringOrNull(json['variant_name']),
    imageUrl: asStringOrNull(json['image_url']),
    quantity: asInt(json['quantity'], 1),
    unitPrice: EffectivePrice.maybe(json['unit_price']),
    lineSubtotal: Money.maybe(json['line_subtotal']),
    discount: Money.maybe(json['discount']),
    lineTotal: Money.maybe(json['line_total']) ?? Money.zero,
    branchId: asStringOrNull(json['branch_id']),
    deal: QuoteLineDeal.maybe(json['deal']),
    assemblyAmount: Money.lenient(asMapOrNull(json['assembly'])?['amount']),
  );

  /// What this line costs for assembly and installation (null: none chosen). Already inside the order total.
  final Money? assemblyAmount;
  final String variantId;
  final String name;
  final String? variantName;
  final String? imageUrl;
  final int quantity;
  final EffectivePrice? unitPrice;
  final Money? lineSubtotal;
  final Money? discount;
  final Money lineTotal;
  final String? branchId;

  /// What a deal did to this line (how many units got the deal price and why not all); null when the line is in no deal.
  final QuoteLineDeal? deal;
}

/// `fulfillments[i].slot` of a quote: `{id, date, starts_at, ends_at}`.
@immutable
class QuoteSlot {
  const QuoteSlot({required this.id, required this.date, required this.startsAt, required this.endsAt});
  static QuoteSlot? maybe(Object? json) {
    if (json is! Map) return null;
    final m = asMap(json);
    return QuoteSlot(
      id: asString(m['id']),
      date: asString(m['date']),
      startsAt: asString(m['starts_at']),
      endsAt: asString(m['ends_at']),
    );
  }

  final String id;
  final String date;
  final String startsAt;
  final String endsAt;
}

@immutable
class QuoteFulfillment {
  const QuoteFulfillment({
    required this.branch,
    required this.type,
    required this.items,
    this.subtotal,
    this.deliveryFee,
    this.etaMinutes,
    this.slot,
    this.slotRequired = false,
    this.extraDeliveryFee,
    this.deliveryExtras = const [],
    this.earliestDate,
  });
  factory QuoteFulfillment.fromJson(JsonMap json) => QuoteFulfillment(
    branch: NamedRef.fromJson(asMap(json['branch'])),
    type: asString(json['type'], 'delivery'),
    items: mapList(json['items'], QuoteLine.fromJson),
    subtotal: Money.maybe(json['subtotal']),
    deliveryFee: Money.maybe(json['delivery_fee']),
    etaMinutes: asIntOrNull(json['eta_minutes']),
    slot: QuoteSlot.maybe(json['slot']),
    slotRequired: asBool(json['slot_required']),
    extraDeliveryFee: Money.lenient(json['extra_delivery_fee']),
    deliveryExtras: DeliveryExtra.listFrom(json['delivery_extras']),
    earliestDate: asStringOrNull(json['earliest_date']),
  );

  /// The first day (`YYYY-MM-DD`, Qatar) these items can be scheduled on: today plus their lead time. The time picker starts there.
  final String? earliestDate;
  final NamedRef branch;
  final String type;
  final List<QuoteLine> items;
  final Money? subtotal;

  /// The whole delivery fee of this plan (zone fee, extra fees of bulky items, express): the gross amount.
  final Money? deliveryFee;

  /// The part of [deliveryFee] that comes from products with an extra delivery fee, when the server details it per plan.
  final Money? extraDeliveryFee;
  final List<DeliveryExtra> deliveryExtras;
  final int? etaMinutes;
  final QuoteSlot? slot;

  /// True for a single-branch delivery whose branch publishes delivery slots.
  final bool slotRequired;
}

/// Totals object shared by Quote and Order.
@immutable
class OrderTotals {
  const OrderTotals({
    required this.subtotal,
    required this.grandTotal,
    this.discount,
    this.deliveryFee,
    this.extraDeliveryFee,
    this.serviceFee,
    this.codFee,
    this.tax,
    this.loyaltyDiscount,
    this.dealSavings,
    this.assemblyFee,
    this.walletPaid,
  });
  factory OrderTotals.fromJson(JsonMap json) => OrderTotals(
    subtotal: Money.maybe(json['subtotal']) ?? Money.zero,
    discount: Money.maybe(json['discount']),
    deliveryFee: Money.maybe(json['delivery_fee']),
    extraDeliveryFee: Money.lenient(json['extra_delivery_fee']),
    serviceFee: Money.maybe(json['service_fee']),
    codFee: Money.maybe(json['cod_fee']),
    tax: Money.maybe(json['tax']),
    loyaltyDiscount: Money.maybe(json['loyalty_discount']),
    dealSavings: Money.lenient(json['deal_savings']),
    assemblyFee: Money.lenient(json['assembly_fee']),
    walletPaid: Money.lenient(json['wallet_paid']),
    grandTotal: Money.maybe(json['grand_total']) ?? Money.zero,
  );

  /// Assembly and installation chosen on delivery lines (null or zero: none, and always null from an older server). Already inside [grandTotal].
  final Money? assemblyFee;
  final Money subtotal;
  final Money? discount;

  /// The whole delivery fee (zone fee, extra fees of bulky items, express): the gross amount, whatever a coupon waives.
  final Money? deliveryFee;

  /// The part of [deliveryFee] that comes from products with an extra delivery fee. Null or zero: none (an older server sends nothing).
  final Money? extraDeliveryFee;
  final Money? serviceFee;

  /// Always zero from the current server (the cash-on-delivery fee is gone). Still read so an older server or a stored order
  /// parses; the checkout never shows it.
  final Money? codFee;
  final Money? tax;
  final Money? loyaltyDiscount;

  /// The part of [discount] that comes from deal prices (null or zero: none, and always null from an older server).
  final Money? dealSavings;

  /// An order's part paid from the Al Bahar wallet (`totals.wallet_paid`; null or zero: none, and always null on a quote).
  final Money? walletPaid;
  final Money grandTotal;
}

/// One product's extra delivery fee in a quote (`delivery_extras[i]`): "bulky" items the admin charges extra to deliver.
@immutable
class DeliveryExtra {
  const DeliveryExtra({
    required this.productId,
    required this.name,
    required this.amount,
    this.perUnit = true,
    this.quantity = 1,
    this.feeEach,
  });
  factory DeliveryExtra.fromJson(JsonMap json) => DeliveryExtra(
    productId: asString(json['product_id']),
    name: asString(json['name']),
    // `per_unit` (every unit) is the default; only `per_line` (once, whatever the quantity) is the other mode.
    perUnit: asString(json['mode'], 'per_unit') != 'per_line',
    quantity: asInt(json['quantity'], 1),
    feeEach: Money.lenient(json['fee_each']),
    amount: Money.lenient(json['amount']) ?? Money.zero,
  );

  /// The rows worth showing: a product that adds nothing is left out.
  static List<DeliveryExtra> listFrom(Object? json) =>
      mapList(json, DeliveryExtra.fromJson).where((e) => !e.amount.isZero).toList();

  final String productId;
  final String name;

  /// True: charged for every unit of the product. False: charged once, whatever the quantity.
  final bool perUnit;
  final int quantity;
  final Money? feeEach;
  final Money amount;
}

/// The extra delivery fee of an order (or of one plan of a split order): what it comes to and which products it comes from.
@immutable
class DeliveryExtras {
  const DeliveryExtras({required this.fee, this.items = const []});
  final Money fee;
  final List<DeliveryExtra> items;
}

@immutable
class QuoteDiscount {
  const QuoteDiscount({required this.label, this.code, required this.amount, this.freeDelivery = false, this.source});
  factory QuoteDiscount.fromJson(JsonMap json) => QuoteDiscount(
    label: asString(json['label']),
    code: asStringOrNull(json['code']),
    amount: Money.maybe(json['amount']) ?? Money.zero,
    freeDelivery: asBool(json['free_delivery']),
    source: asStringOrNull(json['source']),
  );

  /// Where the discount comes from: `deal`, `promotion`, `coupon`... (null from an older server).
  final String? source;

  /// A deal price: it is counted in the "Deal savings" row, not listed on its own.
  bool get isDeal => source == 'deal';

  final String label;
  final String? code;
  final Money amount;

  /// A free-delivery coupon: it waives the delivery fee (the quote keeps the full fee in `totals.delivery_fee` and lists the
  /// waived amount here), so the delivery line shows the fee struck through with "Free" and this [code].
  final bool freeDelivery;
}

@immutable
class PaymentOption {
  const PaymentOption({
    required this.code,
    required this.available,
    this.reason,
    this.limitMin,
    this.limitMax,
    this.credit,
  });
  factory PaymentOption.fromJson(JsonMap json) {
    final limits = asMapOrNull(json['limits']);
    return PaymentOption(
      code: asString(json['code']),
      available: asBool(json['available']),
      reason: asStringOrNull(json['reason']),
      limitMin: Money.lenient(limits?['min']),
      limitMax: Money.lenient(limits?['max']),
      credit: OnAccountCredit.maybe(json['credit']),
    );
  }
  final String code;
  final bool available;

  /// Why the method is not offered (`outside_cod_limits`, `not_offered_in_area`, ...); see `payment_reasons.dart` for every one.
  final String? reason;

  /// Cash on delivery, when [reason] is a limit: the lowest and the highest basket total it takes (null from an older server, or when
  /// there is no such limit).
  final Money? limitMin;
  final Money? limitMax;

  /// Paying on account: the company's credit limit, what is left of it and its payment terms (null for every other method).
  final OnAccountCredit? credit;

  PaymentMethod? get method => PaymentMethod.parse(code);
}

@immutable
class QuoteLoyalty {
  const QuoteLoyalty({required this.balance, required this.maxRedeemablePoints, required this.pointsToEarn});
  factory QuoteLoyalty.fromJson(JsonMap json) => QuoteLoyalty(
    balance: asInt(json['balance']),
    maxRedeemablePoints: asInt(json['max_redeemable_points']),
    pointsToEarn: asInt(json['points_to_earn']),
  );
  final int balance;
  final int maxRedeemablePoints;
  final int pointsToEarn;
}

@immutable
class QuoteIssue {
  const QuoteIssue({required this.code, required this.message, this.variantId});
  factory QuoteIssue.fromJson(JsonMap json) => QuoteIssue(
    code: asString(json['code']),
    message: asString(json['message']),
    variantId: asStringOrNull(json['variant_id']),
  );
  final String code;
  final String message;
  final String? variantId;
}

@immutable
class Quote {
  const Quote({
    required this.quoteHash,
    required this.fulfillments,
    required this.isSplit,
    required this.lines,
    required this.totals,
    required this.discounts,
    required this.paymentMethods,
    required this.warnings,
    required this.errors,
    required this.canPlaceOrder,
    this.loyalty,
    this.expiresAt,
    this.currency = 'QAR',
    this.splitChoice = false,
    this.deliveryExtras = const [],
    this.promise,
    this.wallet,
    this.walletApplied,
    this.amountDue,
    this.company,
  });

  factory Quote.fromJson(JsonMap json) => Quote(
    quoteHash: asString(json['quote_hash']),
    currency: asString(json['currency'], 'QAR'),
    fulfillments: mapList(json['fulfillments'], QuoteFulfillment.fromJson),
    isSplit: asBool(json['is_split']),
    splitChoice: asBool(json['split_choice']),
    lines: mapList(json['lines'], QuoteLine.fromJson),
    totals: OrderTotals.fromJson(asMap(json['totals'])),
    discounts: mapList(json['discounts'], QuoteDiscount.fromJson),
    paymentMethods: mapList(json['payment_methods'], PaymentOption.fromJson),
    loyalty: json['loyalty'] is Map ? QuoteLoyalty.fromJson(asMap(json['loyalty'])) : null,
    warnings: mapList(json['warnings'], QuoteIssue.fromJson),
    errors: mapList(json['errors'], QuoteIssue.fromJson),
    canPlaceOrder: asBool(json['can_place_order']),
    expiresAt: asDate(json['expires_at']),
    deliveryExtras: DeliveryExtra.listFrom(json['delivery_extras']),
    promise: BasketPromise.maybe(json['promise']),
    wallet: QuoteWallet.maybe(json['wallet']),
    walletApplied: Money.maybe(asMap(json['totals'])['wallet_applied']),
    amountDue: Money.maybe(asMap(json['totals'])['amount_due']),
    company: QuoteCompany.maybe(json['company']),
  );

  /// The Al Bahar wallet block (null while the wallet is off, or from an older server).
  final QuoteWallet? wallet;

  /// Paid from the wallet ("0.00" when not used) and what is left for the chosen way to pay.
  final Money? walletApplied;
  final Money? amountDue;

  /// What the checkout shows about the wallet for this quote.
  WalletAtCheckout get walletView =>
      WalletAtCheckout.of(wallet, applied: walletApplied, due: amountDue, grand: totals.grandTotal);

  /// A company order: who it is for, its PO number and what the company prices save (null for a personal order).
  final QuoteCompany? company;

  /// The dates promised for this basket (informational; null when the dashboard switch is off or from an older server).
  final BasketPromise? promise;

  final String quoteHash;
  final String currency;
  final List<QuoteFulfillment> fulfillments;
  final bool isSplit;

  /// The server says the "allow split shipments" switch is worth showing: the admin setting is on AND more than one active
  /// branch holds part of the cart. False (or absent, from an older server) hides the switch.
  final bool splitChoice;
  final List<QuoteLine> lines;
  final OrderTotals totals;
  final List<QuoteDiscount> discounts;
  final List<PaymentOption> paymentMethods;
  final QuoteLoyalty? loyalty;
  final List<QuoteIssue> warnings;
  final List<QuoteIssue> errors;
  final bool canPlaceOrder;
  final DateTime? expiresAt;

  /// Which products add an extra delivery fee, for the whole quote (`delivery_extras`). Empty when none (or an older server).
  final List<DeliveryExtra> deliveryExtras;

  /// The extra delivery fee of the whole order, or null when there is none to show. Only a delivery has one: a pickup never does.
  DeliveryExtras? get extras {
    final fee = totals.extraDeliveryFee;
    if (fee == null || fee.isZero || !fulfillments.any((f) => f.type == 'delivery')) return null;
    return DeliveryExtras(fee: fee, items: deliveryExtras);
  }

  /// The extra delivery fee of one plan of a split order. The server details it per plan (`fulfillments[i].extra_delivery_fee`); a
  /// quote with a single plan falls back to the totals. Null when the plan is a pickup or the server says nothing about it.
  DeliveryExtras? extrasOf(QuoteFulfillment plan) {
    if (plan.type != 'delivery') return null;
    final own = plan.extraDeliveryFee;
    if (own != null) return own.isZero ? null : DeliveryExtras(fee: own, items: plan.deliveryExtras);
    return fulfillments.length == 1 ? extras : null;
  }

  PaymentOption? option(PaymentMethod method) => paymentMethods.where((p) => p.code == method.api).firstOrNull;

  /// The quote is there and no way of paying is open (online payment is off and cash on delivery does not take a basket this size):
  /// the customer needs another way forward, never a blank list.
  bool get nothingToPayWith => paymentMethods.isNotEmpty && !paymentMethods.any((p) => p.available);

  /// The coupon that waived the delivery fee, if one was applied (delivery is free only with such a code).
  QuoteDiscount? get freeDeliveryDiscount => discounts.where((d) => d.freeDelivery).firstOrNull;

  /// The only fulfilment of a non-split quote (slots only apply there).
  QuoteFulfillment? get singleFulfillment => !isSplit && fulfillments.length == 1 ? fulfillments.first : null;

  /// A delivery slot must be chosen before this quote can be placed.
  bool get slotRequired {
    final f = singleFulfillment;
    return f != null && f.type == 'delivery' && f.slotRequired;
  }

  /// Delivery window the server holds for this quote (non-split only).
  QuoteSlot? get deliverySlot {
    final f = singleFulfillment;
    return f != null && f.type == 'delivery' ? f.slot : null;
  }

  /// Pickup time the server holds for this quote (non-split only).
  QuoteSlot? get pickupSlot {
    final f = singleFulfillment;
    return f != null && f.type == 'pickup' ? f.slot : null;
  }

  QuoteIssue? issue(String code) => [...errors, ...warnings].where((w) => w.code == code).firstOrNull;

  /// Coupon problem reported by the quote (`coupon_invalid`, `coupon_expired`, …).
  QuoteIssue? get couponIssue => [...errors, ...warnings].where((w) => w.code.startsWith('coupon_')).firstOrNull;
}

/// Returned with new orders and by `POST /orders/{id}/payments`.
@immutable
class PaymentAction {
  const PaymentAction({
    required this.paymentId,
    required this.method,
    required this.status,
    required this.action,
    this.redirectUrl,
    this.returnUrlScheme,
    this.expiresAt,
  });

  factory PaymentAction.fromJson(JsonMap json) => PaymentAction(
    paymentId: asString(json['payment_id'] ?? json['id']),
    method: asString(json['method']),
    status: asString(json['status'], 'pending'),
    action: asString(json['action'], 'none'),
    redirectUrl: asStringOrNull(json['redirect_url']),
    returnUrlScheme: asStringOrNull(json['return_url_scheme']),
    expiresAt: asDate(json['expires_at']),
  );

  final String paymentId;
  final String method;
  final String status;

  /// `redirect` | `none` | `fawran_transfer`.
  final String action;
  final String? redirectUrl;
  final String? returnUrlScheme;
  final DateTime? expiresAt;

  bool get requiresRedirect => action == 'redirect' && redirectUrl != null;

  /// The customer pays by a Fawran bank transfer from their own bank app: the app shows where to send it (no web page to open).
  bool get isFawranTransfer => action == 'fawran_transfer' || (method == 'fawran' && action != 'redirect');
}

/// `GET /payments/{id}`.
@immutable
class PaymentStatus {
  const PaymentStatus({
    required this.id,
    required this.status,
    this.method,
    this.amount,
    this.paidAt,
    this.failureReason,
    this.orderId,
  });

  factory PaymentStatus.fromJson(JsonMap json) => PaymentStatus(
    id: asString(json['id']),
    status: asString(json['status'], 'pending'),
    method: asStringOrNull(json['method']),
    amount: Money.maybe(json['amount']),
    paidAt: asDate(json['paid_at']),
    failureReason: asStringOrNull(json['failure_reason']),
    orderId: asStringOrNull(json['order_id'] ?? asMapOrNull(json['order'])?['id']),
  );

  static const terminal = {'paid', 'failed', 'expired', 'cancelled', 'refunded', 'partially_refunded'};

  final String id;
  final String status;
  final String? method;
  final Money? amount;
  final DateTime? paidAt;
  final String? failureReason;
  final String? orderId;

  bool get isTerminal => terminal.contains(status);
  bool get isPaid => status == 'paid' || status == 'authorized';
}

/// Outcome of placing an order.
@immutable
class PlacedOrder {
  const PlacedOrder({required this.orderId, required this.orderNumber, this.payment, this.raw = const {}});
  factory PlacedOrder.fromJson(JsonMap json) {
    final order = asMap(json['order']);
    return PlacedOrder(
      orderId: asString(order['id']),
      orderNumber: asString(order['number']),
      payment: json['payment'] is Map ? PaymentAction.fromJson(asMap(json['payment'])) : null,
      raw: order,
    );
  }
  final String orderId;
  final String orderNumber;
  final PaymentAction? payment;
  final JsonMap raw;
}

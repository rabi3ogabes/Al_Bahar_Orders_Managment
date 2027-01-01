import 'dart:collection';

import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/fawran/domain/fawran_models.dart' show FawranPayMethod;
import 'package:albahar_customer/ops/staff/fawran/fawran_transfer_models.dart';
import 'package:flutter/foundation.dart';

// The staff payment actions on an order (docs/api/FAWRAN.md, "Staff payment actions on the order"): the orders that wait for a Fawran
// payment, an order's payment picture with what this person may do, and the answer of a change of method.

/// The cash method of an order type: pay the driver (`cod`) for a delivery, pay at the counter (`pay_at_pickup`) for a pickup.
String cashMethodFor(String fulfillmentType) => fulfillmentType == 'pickup' ? 'pay_at_pickup' : 'cod';

/// The methods staff can move an order between (any other method, such as card or wallet, cannot be changed).
const kStaffPaymentMethods = ['fawran', 'cod', 'pay_at_pickup'];

String? _text(Object? v) {
  final s = asStringOrNull(v)?.trim();
  return s == null || s.isEmpty ? null : s;
}

/// The currency of a money object (`{amount, currency, formatted}`), QAR when it does not say.
String _currency(Object? money) => (money is Map ? _text(money['currency']) : null) ?? 'QAR';

/// The last transfer of the order that was not confirmed, so staff know why the customer has not paid yet.
@immutable
class FawranLastRejection {
  const FawranLastRejection({this.reason, this.reasonLabel, this.at});
  final String? reason;

  /// The reason in the request's language (the server's words; the app has its own as a fallback).
  final String? reasonLabel;
  final DateTime? at;

  static FawranLastRejection? maybe(Object? raw) {
    final m = asMapOrNull(raw);
    if (m == null) return null;
    final reason = _text(m['reason']);
    final label = _text(m['reason_label']);
    if (reason == null && label == null) return null;
    return FawranLastRejection(reason: reason, reasonLabel: label, at: asDate(m['at']));
  }
}

/// One order that waits for a Fawran payment with no transfer report waiting (`GET /admin/fawran-orders`): placed and not paid yet, or
/// switched to Fawran by staff while it is being prepared.
@immutable
class FawranAwaitingOrder {
  const FawranAwaitingOrder({
    required this.id,
    required this.number,
    this.status = '',
    this.paymentStatus = '',
    this.fulfillmentType = 'delivery',
    this.customerName,
    this.customerPhone,
    this.branchId,
    this.branchCode,
    this.branchName,
    this.amountDue,
    this.currency = 'QAR',
    this.placedAt,
    this.paymentDueAt,
    this.waitingMinutes,
    this.lastRejection,
  });

  factory FawranAwaitingOrder.fromJson(JsonMap json) {
    final branch = asMapOrNull(json['branch']) ?? const <String, dynamic>{};
    return FawranAwaitingOrder(
      id: asString(json['id']),
      number: asString(json['number']),
      status: asString(json['status']),
      paymentStatus: asString(json['payment_status']),
      fulfillmentType: _text(json['fulfillment_type']) ?? 'delivery',
      customerName: _text(json['customer_name']),
      customerPhone: _text(json['customer_phone']),
      branchId: _text(branch['id'] ?? json['branch_id']),
      branchCode: _text(branch['code']),
      branchName: _text(branch['name']),
      amountDue: fawranAmount(json['amount_due']),
      currency: _currency(json['amount_due']),
      placedAt: asDate(json['placed_at']),
      paymentDueAt: asDate(json['payment_due_at']),
      waitingMinutes: asIntOrNull(json['waiting_minutes']),
      lastRejection: FawranLastRejection.maybe(json['last_rejection']),
    );
  }

  final String id;
  final String number;

  /// The order's status: `pending_payment` while it waits, or a later one when staff switched it to Fawran while it was being prepared.
  final String status;
  final String paymentStatus;

  /// `delivery` | `pickup`.
  final String fulfillmentType;
  final String? customerName;
  final String? customerPhone;
  final String? branchId;
  final String? branchCode;
  final String? branchName;

  /// What the customer has to send: "39.00".
  final String? amountDue;
  final String currency;
  final DateTime? placedAt;

  /// When the order is cancelled if nothing arrives (null while it is being prepared: it is never cancelled by itself then).
  final DateTime? paymentDueAt;
  final int? waitingMinutes;
  final FawranLastRejection? lastRejection;

  bool get isPickup => fulfillmentType == 'pickup';

  /// The cash method this order can switch to.
  String get cashMethod => cashMethodFor(fulfillmentType);

  /// Switched to Fawran while it was already being prepared: it carries on, but is not handed over before the money is confirmed.
  bool get inPreparation => status.isNotEmpty && status != 'pending_payment';

  /// How long it has waited, in minutes: the server's count when it sends one, else from the time it was placed.
  int waitedMinutes(DateTime now) {
    if (waitingMinutes != null) return waitingMinutes! < 0 ? 0 : waitingMinutes!;
    final at = placedAt;
    if (at == null) return 0;
    final m = now.difference(at).inMinutes;
    return m < 0 ? 0 : m;
  }

  /// The time to pay has passed (the order is about to be cancelled by the server).
  bool payTimePassed(DateTime now) => paymentDueAt != null && !paymentDueAt!.isAfter(now);
}

/// Whether something may be done, and if not why (`reason` code and its words in the request's language).
@immutable
class PaymentAbility {
  const PaymentAbility({required this.allowed, this.reason, this.reasonLabel});

  static const no = PaymentAbility(allowed: false);

  factory PaymentAbility.fromJson(Object? raw) {
    final m = asMapOrNull(raw);
    if (m == null) return no;
    return PaymentAbility(
      allowed: asBool(m['allowed']),
      reason: _text(m['reason']),
      reasonLabel: _text(m['reason_label']),
    );
  }

  final bool allowed;
  final String? reason;
  final String? reasonLabel;
}

/// One method the order could switch to (`change_to`), with whether it is open and, when not, why.
@immutable
class PaymentChangeOption {
  const PaymentChangeOption({required this.method, this.label, this.available = false, this.reason, this.reasonLabel});

  factory PaymentChangeOption.fromJson(JsonMap json) => PaymentChangeOption(
    method: asString(json['method']),
    label: _text(json['label']),
    available: asBool(json['available']),
    reason: _text(json['reason']),
    reasonLabel: _text(json['reason_label']),
  );

  /// `fawran` | `cod` | `pay_at_pickup`.
  final String method;

  /// The method's name in the request's language.
  final String? label;
  final bool available;
  final String? reason;
  final String? reasonLabel;

  bool get isCash => method == 'cod' || method == 'pay_at_pickup';
}

/// Where the customer sends a Fawran transfer, so staff know which account to check.
@immutable
class FawranPayTo {
  const FawranPayTo({
    this.mobile,
    this.iban,
    this.accountName,
    this.bankName,
    this.accountType = 'individual',
    this.methods = const [],
  });

  static FawranPayTo? maybe(Object? raw) {
    final m = asMapOrNull(raw);
    if (m == null) return null;
    final mobile = _text(m['mobile'] ?? m['alias_mobile']);
    final iban = _text(m['iban']);
    final listed = FawranPayMethod.listFromJson(m['methods']);
    final to = FawranPayTo(
      mobile: mobile,
      iban: iban,
      accountName: _text(m['account_name']),
      bankName: _text(m['bank_name']),
      accountType: _text(m['account_type']) == 'corporate' ? 'corporate' : 'individual',
      // An older server sends no list: the mobile number and the IBAN, shown and copied as the server wrote them (as before the list).
      methods: listed != null && listed.isNotEmpty
          ? listed
          : [
              if (mobile != null) FawranPayMethod(type: 'mobile', value: mobile, copy: mobile),
              if (iban != null) FawranPayMethod(type: 'iban', value: iban, copy: iban),
            ],
    );
    return to.isEmpty ? null : to;
  }

  final String? mobile;
  final String? iban;
  final String? accountName;
  final String? bankName;

  /// `individual` | `corporate`.
  final String accountType;

  /// Every way to reach the account (the mobile number, the alias, the IBAN; the CR, ER or CL number of a company), in the bank app's order.
  final List<FawranPayMethod> methods;

  bool get isEmpty => methods.isEmpty && mobile == null && iban == null && accountName == null && bankName == null;
}

/// An order's payment as staff see it (`GET /admin/orders/{id}/payment`, also the answer of both payment actions): what is due and paid,
/// how it pays, whether a Fawran payment can be confirmed, and which methods it can switch to.
@immutable
class OrderPayment {
  const OrderPayment({
    required this.orderId,
    required this.number,
    this.status = '',
    this.paymentStatus = '',
    this.paymentMethod = '',
    this.fulfillmentType = 'delivery',
    this.customerName,
    this.customerPhone,
    this.branchId,
    this.branchCode,
    this.branchName,
    this.amountDue,
    this.paidTotal,
    this.currency = 'QAR',
    this.confirm = PaymentAbility.no,
    this.waitingTransferId,
    this.payTo,
    this.changeTo = const [],
  });

  factory OrderPayment.fromJson(JsonMap json) {
    final order = asMapOrNull(json['order']) ?? const <String, dynamic>{};
    final branch = asMapOrNull(order['branch']) ?? const <String, dynamic>{};
    final fawran = asMapOrNull(json['fawran']) ?? const <String, dynamic>{};
    return OrderPayment(
      orderId: asString(order['id'] ?? json['order_id']),
      number: asString(order['number']),
      status: asString(order['status']),
      paymentStatus: asString(order['payment_status']),
      paymentMethod: asString(order['payment_method']),
      fulfillmentType: _text(order['fulfillment_type']) ?? 'delivery',
      customerName: _text(order['customer_name']),
      customerPhone: _text(order['customer_phone']),
      branchId: _text(branch['id']),
      branchCode: _text(branch['code']),
      branchName: _text(branch['name']),
      amountDue: fawranAmount(json['amount_due']),
      paidTotal: fawranAmount(json['paid_total']),
      currency: _currency(json['amount_due']),
      confirm: PaymentAbility.fromJson(fawran['confirm']),
      waitingTransferId: _text(fawran['waiting_transfer_id']),
      payTo: FawranPayTo.maybe(fawran['pay_to']),
      changeTo: asList(json['change_to'])
          .whereType<Map<dynamic, dynamic>>()
          .map((e) => PaymentChangeOption.fromJson(asMap(e)))
          .where((o) => o.method.isNotEmpty)
          .toList(),
    );
  }

  final String orderId;
  final String number;
  final String status;
  final String paymentStatus;

  /// `fawran` | `cod` | `pay_at_pickup` | another method that cannot be changed (card, wallet, company account).
  final String paymentMethod;

  /// `delivery` | `pickup`.
  final String fulfillmentType;
  final String? customerName;
  final String? customerPhone;
  final String? branchId;
  final String? branchCode;
  final String? branchName;

  /// "39.00".
  final String? amountDue;
  final String? paidTotal;
  final String currency;

  /// Whether a Fawran payment can be confirmed on this order now.
  final PaymentAbility confirm;

  /// A transfer the customer reported that waits for a decision (it is the one to confirm or reject).
  final String? waitingTransferId;
  final FawranPayTo? payTo;
  final List<PaymentChangeOption> changeTo;

  bool get isFawran => paymentMethod == 'fawran';
  bool get isPaid => paymentStatus == 'paid';
  bool get isPickup => fulfillmentType == 'pickup';

  /// The option for [method], when the order can be offered it.
  PaymentChangeOption? optionFor(String method) => changeTo.where((o) => o.method == method).firstOrNull;
}

/// The answer of a change of method: the order's payment now, and whether anything changed (false for a repeat of the same change).
@immutable
class PaymentChange {
  const PaymentChange({required this.payment, required this.changed});
  final OrderPayment payment;
  final bool changed;
}

/// One read of the orders awaiting a Fawran payment: the rows of the pages open so far, whether another page follows, and how many there
/// are in all (the tab's number). It is a plain list, so everything that reads it as a list keeps working.
class FawranOrderRows extends ListBase<FawranAwaitingOrder> {
  FawranOrderRows(List<FawranAwaitingOrder> rows, {this.hasMore = false, int? total})
    : _rows = List.unmodifiable(rows),
      total = total == null || total < rows.length ? rows.length : total;
  final List<FawranAwaitingOrder> _rows;
  final bool hasMore;
  final int total;

  @override
  int get length => _rows.length;

  @override
  set length(int value) => throw UnsupportedError('A read of the list cannot be changed');

  @override
  FawranAwaitingOrder operator [](int index) => _rows[index];

  @override
  void operator []=(int index, FawranAwaitingOrder value) =>
      throw UnsupportedError('A read of the list cannot be changed');
}

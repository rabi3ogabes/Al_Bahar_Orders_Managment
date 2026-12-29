import 'package:albahar_customer/core/utils/json.dart';
import 'package:flutter/foundation.dart';

/// The three lists of Fawran transfer reports (`GET /admin/fawran-transfers?status=`).
enum FawranTransferStatus {
  submitted('submitted'),
  verified('verified'),
  rejected('rejected');

  const FawranTransferStatus(this.code);
  final String code;

  static FawranTransferStatus? parse(String? code) {
    for (final s in values) {
      if (s.code == code) return s;
    }
    return null;
  }
}

/// Why a transfer was not confirmed (`reject_reason`), in the order the reject form offers them.
const kFawranRejectReasons = ['not_received', 'wrong_amount', 'wrong_reference', 'unreadable_receipt', 'other'];

/// An amount from the server as plain text with two decimals ("120.50"), whatever shape it came in: a number, a string, or a money object
/// (`{amount, currency, formatted}`). Null when there is none.
String? fawranAmount(Object? raw) {
  final value = raw is Map ? raw['amount'] : raw;
  final parsed = switch (value) {
    final num n => n.toDouble(),
    final String s => double.tryParse(s.trim()),
    _ => null,
  };
  return parsed?.toStringAsFixed(2);
}

/// Another order that already used the same bank reference (`duplicate_reference`): a hint that the same transfer is reported twice.
@immutable
class FawranDuplicate {
  const FawranDuplicate({required this.orderNumber, this.status});
  final String orderNumber;
  final String? status;

  static FawranDuplicate? maybe(Object? raw) {
    final m = asMapOrNull(raw);
    if (m == null) return null;
    return FawranDuplicate(
      orderNumber: asString(m['order_number'] ?? m['number']),
      status: asStringOrNull(m['status']),
    );
  }
}

/// One Fawran transfer report as the branch staff see it: the order, what the customer says they sent, and (once decided) the decision.
/// Every field the contract does not promise is optional, so a missing one never breaks the list.
@immutable
class FawranTransfer {
  const FawranTransfer({
    required this.id,
    required this.orderId,
    required this.orderNumber,
    required this.status,
    this.customerName,
    this.customerPhone,
    this.branchId,
    this.branchCode,
    this.branchName,
    this.expectedAmount,
    this.reportedAmount,
    this.receivedAmount,
    this.currency = 'QAR',
    this.amountMatches,
    this.senderName = '',
    this.senderAccountHint = '',
    this.senderBank,
    this.bankReference,
    this.sentAt,
    this.submittedAt,
    this.waitingMinutes,
    this.receiptUrl,
    this.duplicate,
    this.attempt = 1,
    this.rejectReason,
    this.reviewNote,
    this.reviewedAt,
    this.reviewedBy,
    this.earlier = const [],
  });

  factory FawranTransfer.fromJson(JsonMap json) {
    final order = asMapOrNull(json['order']) ?? const <String, dynamic>{};
    final customer = asMapOrNull(order['customer']) ?? asMapOrNull(json['customer']) ?? const <String, dynamic>{};
    final branch = asMapOrNull(json['branch']) ?? const <String, dynamic>{};
    final expected = json['expected_amount'];
    final currency =
        asStringOrNull(expected is Map ? expected['currency'] : null) ?? asStringOrNull(json['currency']) ?? 'QAR';
    String? text(Object? v) {
      final s = asStringOrNull(v)?.trim();
      return s == null || s.isEmpty ? null : s;
    }

    final reviewer = json['reviewed_by'];
    final earlierRaw =
        json['earlier_reports'] ?? json['earlier'] ?? json['previous_reports'] ?? json['history'] ?? json['reports'];
    return FawranTransfer(
      id: asString(json['id']),
      orderId: asString(order['id'] ?? json['order_id']),
      orderNumber: asString(order['number'] ?? json['order_number']),
      status: asString(json['status'], 'submitted'),
      customerName: text(
        order['customer_name'] ?? customer['name'] ?? (order['customer'] is String ? order['customer'] : null),
      ),
      customerPhone: text(order['customer_phone'] ?? order['phone'] ?? customer['phone']),
      branchId: text(branch['id'] ?? json['branch_id']),
      branchCode: text(branch['code']),
      branchName: text(branch['name']),
      expectedAmount: fawranAmount(expected),
      reportedAmount: fawranAmount(json['reported_amount']),
      receivedAmount: fawranAmount(json['received_amount']),
      currency: currency,
      amountMatches: asBoolOrNull(json['amount_matches']),
      senderName: asString(json['sender_name']),
      senderAccountHint: asString(json['sender_account_hint']),
      senderBank: text(json['sender_bank']),
      bankReference: text(json['bank_reference']),
      sentAt: asDate(json['sent_at']),
      submittedAt: asDate(json['submitted_at'] ?? json['created_at']),
      waitingMinutes: asIntOrNull(json['waiting_minutes']),
      receiptUrl: text(json['receipt_url']),
      duplicate: FawranDuplicate.maybe(json['duplicate_reference']),
      attempt: asInt(json['attempt'], 1),
      rejectReason: text(json['reject_reason']),
      reviewNote: text(json['review_note']),
      reviewedAt: asDate(json['reviewed_at']),
      reviewedBy: reviewer is Map ? text(reviewer['name']) : text(json['reviewed_by_name'] ?? reviewer),
      earlier: asList(earlierRaw)
          .whereType<Map<dynamic, dynamic>>()
          .map((e) => FawranTransfer.fromJson(asMap(e)))
          .toList(),
    );
  }

  final String id;
  final String orderId;
  final String orderNumber;

  /// `submitted` | `verified` | `rejected`.
  final String status;
  final String? customerName;
  final String? customerPhone;
  final String? branchId;
  final String? branchCode;
  final String? branchName;

  /// What the order asks for, what the customer says they sent, and (once verified) what arrived: "120.50".
  final String? expectedAmount;
  final String? reportedAmount;
  final String? receivedAmount;
  final String currency;
  final bool? amountMatches;
  final String senderName;

  /// The last 4 digits of the sender's mobile number or IBAN.
  final String senderAccountHint;
  final String? senderBank;
  final String? bankReference;
  final DateTime? sentAt;
  final DateTime? submittedAt;
  final int? waitingMinutes;

  /// A short-lived signed link to the receipt picture, for staff who may see it.
  final String? receiptUrl;
  final FawranDuplicate? duplicate;

  /// 1 for the first report of the order, 2 after one was not confirmed, ...
  final int attempt;
  final String? rejectReason;
  final String? reviewNote;
  final DateTime? reviewedAt;
  final String? reviewedBy;

  /// The order's earlier reports (the detail only).
  final List<FawranTransfer> earlier;

  bool get waiting => status == FawranTransferStatus.submitted.code;

  /// Whether the reported amount is the expected one: the server's word, else the two amounts compared.
  bool get matches {
    if (amountMatches != null) return amountMatches!;
    final e = double.tryParse(expectedAmount ?? '');
    final r = double.tryParse(reportedAmount ?? '');
    return e != null && r != null && (e - r).abs() < 0.005;
  }

  /// The customer says they sent less than the order asks.
  bool get reportedShort {
    final e = double.tryParse(expectedAmount ?? '');
    final r = double.tryParse(reportedAmount ?? '');
    return e != null && r != null && r + 0.005 < e;
  }

  /// How long it has waited for a decision, in minutes: from the clock when the report time is known (so it moves on between reads),
  /// else the server's `waiting_minutes`.
  int waitedMinutes(DateTime now) {
    final at = submittedAt;
    if (at != null) {
      final m = now.difference(at).inMinutes;
      return m < 0 ? 0 : m;
    }
    return waitingMinutes ?? 0;
  }
}

/// How urgent a waiting report is, by the time it has waited: calm, amber after [warnAfter], red after [alertAfter] (the server's alert
/// times are not sent to the app; these are the usual ones).
enum FawranWait {
  calm,
  warn,
  alert;

  static const warnAfter = 30;
  static const alertAfter = 120;

  static FawranWait of(int minutes) => minutes >= alertAfter
      ? FawranWait.alert
      : minutes >= warnAfter
      ? FawranWait.warn
      : FawranWait.calm;
}

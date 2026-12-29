import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:flutter/foundation.dart';

/// Where a Fawran payment stands for the customer (`fawran.state`, docs/api/FAWRAN.md).
enum FawranState {
  /// Placed; the customer still has to send the money and report it.
  awaitingTransfer('awaiting_transfer'),

  /// Reported; a person at the branch checks the bank account.
  awaitingVerification('awaiting_verification'),

  /// The money arrived: the order is paid.
  verified('verified'),

  /// The branch could not find the transfer (or the details did not match): the customer may send the details again or pay another way.
  rejected('rejected'),

  /// Nothing was reported in time: the order was cancelled.
  expired('expired'),

  /// A state from a newer server: the screens show the order without guessing.
  unknown('unknown');

  const FawranState(this.code);
  final String code;

  static FawranState parse(Object? code) =>
      values.where((s) => s.code == code && s != unknown).firstOrNull ?? FawranState.unknown;

  /// The customer still has something to do (send the money, or send the details again).
  bool get needsCustomer => this == awaitingTransfer || this == rejected;
}

/// The shop's account to send the money to (`fawran.pay_to`). None of it is secret: the owner types it in the dashboard.
@immutable
class FawranPayTo {
  const FawranPayTo({this.aliasMobile, this.iban, this.accountName = '', this.bankName});

  factory FawranPayTo.fromJson(JsonMap j) => FawranPayTo(
    aliasMobile: asStringOrNull(j['alias_mobile'])?.trim(),
    iban: asStringOrNull(j['iban'])?.trim(),
    accountName: asString(j['account_name']).trim(),
    bankName: asStringOrNull(j['bank_name'])?.trim(),
  );

  /// The mobile number registered for Fawran, as the server writes it (`+974 5xxx xxxx`).
  final String? aliasMobile;

  /// The IBAN as the server sends it (grouped by 4); see [ibanGrouped] / [ibanCompact].
  final String? iban;
  final String accountName;
  final String? bankName;

  bool get hasMobile => aliasMobile != null && aliasMobile!.isNotEmpty;
  bool get hasIban => iban != null && iban!.isNotEmpty;

  /// Shown on screen: `QA58 DOHB 0000 1234 5678 90AB CDEF G`.
  String? get ibanGrouped => hasIban ? groupIban(iban!) : null;

  /// Copied to the clipboard: no spaces, so every bank app takes it as pasted.
  String? get ibanCompact => hasIban ? compactIban(iban!) : null;

  /// Copied to the clipboard: the number without spaces (`+97455123456`).
  String? get mobileCompact => hasMobile ? aliasMobile!.replaceAll(RegExp(r'[\s\-()]'), '') : null;
}

/// An IBAN without spaces, in capitals.
String compactIban(String raw) => raw.replaceAll(RegExp(r'\s+'), '').toUpperCase();

/// An IBAN in groups of four (`QA58 DOHB 0000 …`), however the server spaced it.
String groupIban(String raw) {
  final compact = compactIban(raw);
  final out = StringBuffer();
  for (var i = 0; i < compact.length; i++) {
    if (i > 0 && i % 4 == 0) out.write(' ');
    out.write(compact[i]);
  }
  return out.toString();
}

/// The customer's latest report and what the branch decided (`fawran.last_report`).
@immutable
class FawranReport {
  const FawranReport({
    this.submittedAt,
    this.status = 'submitted',
    this.rejectReason,
    this.rejectReasonLabel,
    this.reviewNote,
    this.reportedAmount,
    this.senderName,
    this.senderAccountHint,
    this.senderBank,
    this.bankReference,
    this.sentAt,
    this.hasReceipt = false,
  });

  factory FawranReport.fromJson(JsonMap j) => FawranReport(
    submittedAt: asDate(j['submitted_at']),
    status: asString(j['status'], 'submitted'),
    rejectReason: asStringOrNull(j['reject_reason']),
    rejectReasonLabel: asStringOrNull(j['reject_reason_label']),
    reviewNote: _text(j['review_note']),
    reportedAmount: Money.lenient(j['reported_amount']),
    senderName: _text(j['sender_name']),
    senderAccountHint: _text(j['sender_account_hint']),
    senderBank: _text(j['sender_bank']),
    bankReference: _text(j['bank_reference']),
    sentAt: asDate(j['sent_at']),
    hasReceipt: asBool(j['has_receipt']),
  );

  static FawranReport? maybe(Object? json) => json is Map ? FawranReport.fromJson(asMap(json)) : null;

  static String? _text(Object? v) {
    final s = asStringOrNull(v)?.trim();
    return s == null || s.isEmpty ? null : s;
  }

  final DateTime? submittedAt;

  /// `submitted` | `verified` | `rejected`.
  final String status;

  /// `not_received` | `wrong_amount` | `wrong_reference` | `unreadable_receipt` | `other`.
  final String? rejectReason;

  /// The reason in the customer's language, as the server words it.
  final String? rejectReasonLabel;

  /// What the branch wrote to the customer, if anything.
  final String? reviewNote;

  /// What the customer said they sent, as they reported it.
  final Money? reportedAmount;
  final String? senderName;

  /// The last 4 digits of the account the money came from.
  final String? senderAccountHint;
  final String? senderBank;
  final String? bankReference;
  final DateTime? sentAt;

  /// A receipt screenshot was attached.
  final bool hasReceipt;

  bool get isRejected => status == 'rejected';
}

/// The Fawran part of an order (`GET orders/{id}` → `fawran`): what to send, where, by when, and where it stands.
@immutable
class FawranInfo {
  const FawranInfo({
    required this.state,
    this.stateCode = '',
    this.amount,
    this.reference = '',
    this.payTo = const FawranPayTo(),
    this.reportDueAt,
    this.requireReceipt = true,
    this.canReport = false,
    this.lastReport,
    this.canSwitchTo = const [],
    this.clockOffset = Duration.zero,
  });

  factory FawranInfo.fromJson(JsonMap j, {DateTime? receivedAt}) {
    final code = asString(j['state']);
    final serverNow = asDate(j['server_now']);
    return FawranInfo(
      state: FawranState.parse(code),
      stateCode: code,
      amount: Money.lenient(j['amount']),
      reference: asString(j['reference']).trim(),
      payTo: FawranPayTo.fromJson(asMap(j['pay_to'])),
      reportDueAt: asDate(j['report_due_at']),
      // The contract's default: a receipt is asked for unless the server says otherwise.
      requireReceipt: asBoolOrNull(j['require_receipt']) ?? true,
      canReport: asBool(j['can_report']),
      lastReport: FawranReport.maybe(j['last_report']),
      canSwitchTo: [
        for (final m in asStringList(j['can_switch_to']))
          if (m == 'cod' || m == 'pay_at_pickup') m,
      ],
      // How far this phone's clock is from the server's when the answer arrived: the countdown runs on the server's time.
      clockOffset: serverNow == null ? Duration.zero : serverNow.difference(receivedAt ?? DateTime.now()),
    );
  }

  /// Null when the order has no Fawran part (another method, or an older server).
  static FawranInfo? maybe(Object? json) => json is Map ? FawranInfo.fromJson(asMap(json)) : null;

  final FawranState state;

  /// The state as the server wrote it (kept for a state this app does not know yet).
  final String stateCode;

  /// The amount to send (the order total).
  final Money? amount;

  /// The order reference to write in the transfer note.
  final String reference;
  final FawranPayTo payTo;

  /// The report must reach the shop by then: the order is cancelled after it (30 minutes after placing; 24 hours after a rejection).
  final DateTime? reportDueAt;

  /// The customer must attach the receipt screenshot.
  final bool requireReceipt;

  /// The server takes a report now (`POST orders/{id}/fawran-transfer`).
  final bool canReport;
  final FawranReport? lastReport;

  /// The other ways the customer may pay instead (`cod`, `pay_at_pickup`), through `POST orders/{id}/payment-method`.
  final List<String> canSwitchTo;

  /// How far ahead of this phone's clock the server's clock was (`server_now`), so a phone set to the wrong time still counts down to
  /// the right moment. Zero when the server did not say.
  final Duration clockOffset;

  /// The server's time now, as near as this phone can tell.
  DateTime serverTime([DateTime? deviceNow]) => (deviceNow ?? DateTime.now()).add(clockOffset);

  /// The report window has passed on the server's clock (the server decides; this only words the screen). [now] is this phone's clock.
  bool windowPassed(DateTime now) => reportDueAt != null && !serverTime(now).isBefore(reportDueAt!);

  /// The same part after a real-time message about the order: a report can no longer be sent once the order stopped waiting for its
  /// payment, and a payment the server marked paid is shown as confirmed at once. The re-read that follows brings the rest.
  FawranInfo withLive({required String orderStatus, String? paymentStatus}) {
    final waiting = orderStatus == 'pending_payment';
    final paid = paymentStatus == 'paid';
    final reported = paymentStatus == 'processing';
    final next = paid
        ? FawranState.verified
        : reported && state.needsCustomer
        ? FawranState.awaitingVerification
        : state;
    return FawranInfo(
      state: next,
      stateCode: next == state ? stateCode : next.code,
      amount: amount,
      reference: reference,
      payTo: payTo,
      reportDueAt: reportDueAt,
      requireReceipt: requireReceipt,
      canReport: canReport && waiting && !paid && !reported,
      lastReport: lastReport,
      canSwitchTo: waiting && !paid && !reported ? canSwitchTo : const [],
      clockOffset: clockOffset,
    );
  }
}

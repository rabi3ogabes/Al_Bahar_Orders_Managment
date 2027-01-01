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

/// One way to reach the shop's account in the bank app's "New Fawran beneficiary" screen (`pay_to.methods[]`): an individual account by
/// its mobile number, alias or IBAN, a corporate one by its CR, ER or CL number or IBAN.
@immutable
class FawranPayMethod {
  const FawranPayMethod({
    required this.type,
    this.label = '',
    required this.value,
    required this.copy,
    this.steps = const [],
  });

  /// Null when the row has nothing to show.
  static FawranPayMethod? maybe(Object? json) {
    final j = asMapOrNull(json);
    if (j == null) return null;
    final type = asString(j['type']).trim().toLowerCase();
    final value = asString(j['value']).trim();
    // Nothing to show, or no way to name it (a row without a type would read "Copied " with no name).
    if (value.isEmpty || type.isEmpty) return null;
    final copy = asString(j['copy']).trim();
    return FawranPayMethod(
      type: type,
      label: asString(j['label']).trim(),
      value: value,
      copy: copy.isNotEmpty ? copy : value,
      steps: [
        for (final s in asList(j['steps']))
          if (asStringOrNull(s)?.trim() case final step? when step.isNotEmpty) step,
      ],
    );
  }

  /// The server's list, in its order (the bank app's), without rows that have nothing to show and once per type. Null when the server sent
  /// no list (a server older than it): the caller builds one from the older fields.
  static List<FawranPayMethod>? listFromJson(Object? json) {
    if (json is! List) return null;
    final seen = <String>{};
    return [
      for (final row in json)
        if (maybe(row) case final m? when seen.add(m.type)) m,
    ];
  }

  /// `mobile` | `alias` | `iban` | `cr` | `er` | `cl` (another word from a newer server is shown all the same).
  final String type;

  /// In the customer's language, as the server words it. Empty when the app built the row itself (an older server): the screen names it.
  final String label;

  /// What the screen shows, always left to right (`+974 5555 1234`, `QA58 DOHB …`).
  final String value;

  /// What the copy button puts on the clipboard (`55551234`, the IBAN without spaces).
  final String copy;

  /// Where to type it in the bank app, in order (`Fawran › New beneficiary › Corporate › CR`). Empty when the server did not say.
  final List<String> steps;
}

/// The shop's account to send the money to (`fawran.pay_to`). None of it is secret: the owner types it in the dashboard.
@immutable
class FawranPayTo {
  const FawranPayTo({
    this.aliasMobile,
    this.iban,
    this.accountName = '',
    this.bankName,
    this.accountType = individual,
    this.methods = const [],
  });

  factory FawranPayTo.fromJson(JsonMap j) {
    final aliasMobile = asStringOrNull(j['alias_mobile'])?.trim();
    final iban = asStringOrNull(j['iban'])?.trim();
    final legacy = FawranPayTo(aliasMobile: aliasMobile, iban: iban);
    final listed = FawranPayMethod.listFromJson(j['methods']);
    return FawranPayTo(
      aliasMobile: aliasMobile,
      iban: iban,
      accountName: asString(j['account_name']).trim(),
      bankName: asStringOrNull(j['bank_name'])?.trim(),
      accountType: asString(j['account_type']).trim() == corporate ? corporate : individual,
      // An older server sends no list (an empty one is read the same way): the rows the app always showed, from the older fields.
      methods: listed == null || listed.isEmpty ? legacy.legacyMethods : listed,
    );
  }

  static const individual = 'individual';
  static const corporate = 'corporate';

  /// The mobile number registered for Fawran, as the server writes it (`+974 5xxx xxxx`). Null for a corporate account.
  final String? aliasMobile;

  /// The IBAN as the server sends it (grouped by 4); see [ibanGrouped] / [ibanCompact].
  final String? iban;
  final String accountName;
  final String? bankName;

  /// [individual] or [corporate]: which tab of the bank app's "New Fawran beneficiary" screen the customer opens.
  final String accountType;

  /// Every way to reach the account, in the bank app's order, each with its copy value and steps.
  final List<FawranPayMethod> methods;

  bool get isCorporate => accountType == corporate;
  bool get hasMethods => methods.isNotEmpty;

  /// Nothing at all to show.
  bool get isBlank => methods.isEmpty && accountName.isEmpty && (bankName == null || bankName!.isEmpty);

  /// The steps in the bank app when every way to reach the account shares them (an individual account: one field takes the number,
  /// the alias or the IBAN), shown once under the list; null when they differ (a corporate account: one tab each) or none were sent.
  List<String>? get sharedSteps {
    if (methods.isEmpty || methods.first.steps.isEmpty) return null;
    final first = methods.first.steps;
    return methods.every((m) => listEquals(m.steps, first)) ? first : null;
  }

  /// The rows an older server's fields give: the mobile number and the IBAN, copied as the app always copied them.
  List<FawranPayMethod> get legacyMethods => [
    if (hasMobile) FawranPayMethod(type: 'mobile', value: aliasMobile!, copy: mobileCompact!),
    if (hasIban) FawranPayMethod(type: 'iban', value: ibanGrouped!, copy: ibanCompact!),
  ];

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

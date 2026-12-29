import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/fawran/domain/fawran_models.dart';
import 'package:flutter/foundation.dart';

// Company accounts (docs/api/COMPANY_ACCOUNTS.md): a business applies, staff approve it, colleagues join by phone, the company gets its
// own prices, orders can be placed for the company (with a PO number) and, when the owner allows it, paid on account and settled from a
// monthly statement. Every amount comes from the server as `{amount, currency, formatted}`: the app never works a price out itself.

/// An application for a company account (`application` of `GET /me/company`).
@immutable
class CompanyApplication {
  const CompanyApplication({
    required this.id,
    required this.status,
    this.statusLabel = '',
    this.nameEn = '',
    this.nameAr,
    this.crNumber = '',
    this.contactName = '',
    this.contactPhone = '',
    this.contactEmail = '',
    this.addressId,
    this.monthlySpend = '',
    this.hasDocument = false,
    this.reason,
    this.canEdit = false,
    this.submittedAt,
  });

  factory CompanyApplication.fromJson(JsonMap j) => CompanyApplication(
    id: asString(j['id']),
    status: asString(j['status']),
    statusLabel: asString(j['status_label']),
    nameEn: asString(j['name_en']),
    nameAr: asStringOrNull(j['name_ar']),
    crNumber: asString(j['cr_number']),
    contactName: asString(j['contact_name']),
    contactPhone: asString(j['contact_phone']),
    contactEmail: asString(j['contact_email']),
    addressId: asStringOrNull(j['address_id']),
    monthlySpend: asString(j['monthly_spend']),
    hasDocument: asBool(j['has_document']),
    reason: asStringOrNull(j['reason'])?.trim(),
    canEdit: asBool(j['can_edit']),
    submittedAt: asDate(j['submitted_at']),
  );

  static CompanyApplication? maybe(Object? json) => json is Map ? CompanyApplication.fromJson(asMap(json)) : null;

  final String id;

  /// `submitted` | `changes_requested` | `approved` | `declined`.
  final String status;
  final String statusLabel;
  final String nameEn;
  final String? nameAr;
  final String crNumber;
  final String contactName;
  final String contactPhone;
  final String contactEmail;
  final String? addressId;
  final String monthlySpend;
  final bool hasDocument;

  /// The team's words when they asked for changes or declined (null otherwise).
  final String? reason;
  final bool canEdit;
  final DateTime? submittedAt;
}

/// The company the customer belongs to (`company` of `GET /me/company`), with what they may do in it.
@immutable
class CompanyInfo {
  const CompanyInfo({
    required this.id,
    required this.name,
    this.crNumber = '',
    this.status = 'active',
    this.discountPercent = '0',
    this.role,
    this.isOwner = false,
    this.canManageMembers = false,
    this.canViewAccount = false,
    this.onAccountEnabled = false,
    this.termsDays = 30,
  });

  factory CompanyInfo.fromJson(JsonMap j) {
    final onAccount = asMap(j['on_account']);
    return CompanyInfo(
      id: asString(j['id']),
      name: asString(j['name']),
      crNumber: asString(j['cr_number']),
      status: asString(j['status'], 'active'),
      discountPercent: asString(j['discount_percent'], '0'),
      role: asStringOrNull(j['role']),
      isOwner: asBool(j['is_owner']),
      canManageMembers: asBool(j['can_manage_members']),
      canViewAccount: asBool(j['can_view_account']),
      onAccountEnabled: asBool(onAccount['enabled']),
      termsDays: asInt(onAccount['terms_days'], 30),
    );
  }

  static CompanyInfo? maybe(Object? json) => json is Map ? CompanyInfo.fromJson(asMap(json)) : null;

  final String id;

  /// The company's name in the customer's language (the server picks it).
  final String name;
  final String crNumber;

  /// `active` or `suspended` (paused: orders go at the usual prices).
  final String status;

  /// The company-wide discount, e.g. `"10.00"` (0 when it only has agreed prices on some items).
  final String discountPercent;

  /// `admin` | `buyer`.
  final String? role;
  final bool isOwner;
  final bool canManageMembers;
  final bool canViewAccount;
  final bool onAccountEnabled;
  final int termsDays;

  bool get isActive => status == 'active';

  /// "10" for "10.00", "7.5" for "7.50", null when there is no company-wide discount.
  String? get discountLabel {
    final v = double.tryParse(discountPercent) ?? 0;
    if (v <= 0) return null;
    return v == v.roundToDouble() ? v.toStringAsFixed(0) : v.toStringAsFixed(2).replaceFirst(RegExp(r'0$'), '');
  }
}

/// An invitation to join a company, as the invited customer or the company's admins see it.
@immutable
class CompanyInvitation {
  const CompanyInvitation({required this.id, this.phone, this.role = 'buyer', this.companyName, this.expiresAt});

  factory CompanyInvitation.fromJson(JsonMap j) => CompanyInvitation(
    id: asString(j['id']),
    phone: asStringOrNull(j['phone']),
    role: asString(j['role'], 'buyer'),
    companyName: asStringOrNull(asMapOrNull(j['company'])?['name']),
    expiresAt: asDate(j['expires_at']),
  );

  final String id;
  final String? phone;
  final String role;
  final String? companyName;
  final DateTime? expiresAt;
}

/// `GET /me/company`: where the customer stands. [enabled] false: the service is switched off and nothing of it is shown.
@immutable
class CompanyHome {
  const CompanyHome({this.enabled = true, this.application, this.company, this.invitations = const []});

  factory CompanyHome.fromJson(JsonMap j) => CompanyHome(
    enabled: asBool(j['enabled'], true),
    application: CompanyApplication.maybe(j['application']),
    company: CompanyInfo.maybe(j['company']),
    invitations: mapList(j['invitations'], CompanyInvitation.fromJson),
  );

  /// The service is off (the dashboard switch, or the server said `feature_disabled`).
  static const off = CompanyHome(enabled: false);

  final bool enabled;
  final CompanyApplication? application;
  final CompanyInfo? company;
  final List<CompanyInvitation> invitations;
}

@immutable
class CompanyMember {
  const CompanyMember({
    required this.id,
    this.name,
    this.phone,
    this.role = 'buyer',
    this.isOwner = false,
    this.isMe = false,
    this.joinedAt,
  });

  factory CompanyMember.fromJson(JsonMap j) => CompanyMember(
    id: asString(j['id']),
    name: asStringOrNull(j['name']),
    phone: asStringOrNull(j['phone']),
    role: asString(j['role'], 'buyer'),
    isOwner: asBool(j['is_owner']),
    isMe: asBool(j['is_me']),
    joinedAt: asDate(j['joined_at']),
  );

  final String id;
  final String? name;
  final String? phone;
  final String role;
  final bool isOwner;
  final bool isMe;
  final DateTime? joinedAt;
}

/// `GET /me/company/members`.
@immutable
class CompanyMembers {
  const CompanyMembers({this.members = const [], this.invitations = const [], this.maxMembers = 20});

  factory CompanyMembers.fromJson(JsonMap j) => CompanyMembers(
    members: mapList(j['members'], CompanyMember.fromJson),
    invitations: mapList(j['invitations'], CompanyInvitation.fromJson),
    maxMembers: asInt(j['max_members'], 20),
  );

  final List<CompanyMember> members;
  final List<CompanyInvitation> invitations;
  final int maxMembers;
}

/// An order on account that is not fully paid yet.
@immutable
class CompanyOpenOrder {
  const CompanyOpenOrder({
    required this.orderId,
    required this.number,
    required this.dueDate,
    required this.left,
    this.overdue = false,
  });

  factory CompanyOpenOrder.fromJson(JsonMap j) => CompanyOpenOrder(
    orderId: asString(j['order_id']),
    number: asString(j['number']),
    dueDate: asString(j['due_date']),
    left: Money.maybe(j['left']) ?? Money.zero,
    overdue: asBool(j['overdue']),
  );

  final String orderId;
  final String number;

  /// `YYYY-MM-DD` (a Qatar calendar day).
  final String dueDate;
  final Money left;
  final bool overdue;
}

/// `GET /me/company/account` (company admins): balance, credit, what is overdue and how to pay.
@immutable
class CompanyAccount {
  const CompanyAccount({
    required this.balance,
    required this.credit,
    required this.overdue,
    required this.creditLimit,
    required this.available,
    this.termsDays = 30,
    this.onAccountEnabled = false,
    this.oldestDue,
    this.openOrders = const [],
    this.payTo,
    this.reference = '',
    this.note = '',
  });

  factory CompanyAccount.fromJson(JsonMap j) {
    final how = asMap(j['how_to_pay']);
    final fawran = asMapOrNull(how['fawran']);
    return CompanyAccount(
      balance: Money.maybe(j['balance']) ?? Money.zero,
      credit: Money.maybe(j['credit']) ?? Money.zero,
      overdue: Money.maybe(j['overdue']) ?? Money.zero,
      creditLimit: Money.maybe(j['credit_limit']) ?? Money.zero,
      available: Money.maybe(j['available']) ?? Money.zero,
      termsDays: asInt(j['terms_days'], 30),
      onAccountEnabled: asBool(j['on_account_enabled']),
      oldestDue: asStringOrNull(j['oldest_due']),
      openOrders: mapList(j['open_orders'], CompanyOpenOrder.fromJson),
      payTo: fawran == null ? null : FawranPayTo.fromJson(fawran),
      reference: asString(how['reference']),
      note: asString(how['note']),
    );
  }

  final Money balance;
  final Money credit;
  final Money overdue;
  final Money creditLimit;
  final Money available;
  final int termsDays;
  final bool onAccountEnabled;
  final String? oldestDue;
  final List<CompanyOpenOrder> openOrders;

  /// Where to send the money: the store's Fawran / bank details from the dashboard (null when none are set up).
  final FawranPayTo? payTo;

  /// What to write as the transfer's reference (the company's CR number).
  final String reference;
  final String note;

  bool get hasOverdue => !overdue.isZero;
  bool get hasPayTo => payTo != null && (payTo!.hasMobile || payTo!.hasIban);
}

@immutable
class StatementLine {
  const StatementLine({
    required this.date,
    required this.label,
    required this.direction,
    required this.amount,
    required this.balance,
    this.reference,
    this.methodLabel,
    this.dueDate,
  });

  factory StatementLine.fromJson(JsonMap j) => StatementLine(
    date: asString(j['date']),
    label: asString(j['label']),
    direction: asString(j['direction'], 'debit'),
    amount: Money.maybe(j['amount']) ?? Money.zero,
    balance: Money.maybe(j['balance']) ?? Money.zero,
    reference: asStringOrNull(j['reference']),
    methodLabel: asStringOrNull(j['method_label']),
    dueDate: asStringOrNull(j['due_date']),
  );

  final String date;

  /// What the line is, in the customer's language ("Order AB-1024", "Payment received").
  final String label;

  /// `debit` (a charge) or `credit` (a payment, a refund).
  final String direction;
  final Money amount;
  final Money balance;
  final String? reference;
  final String? methodLabel;
  final String? dueDate;

  bool get isCredit => direction == 'credit';
}

/// `GET /me/company/statement?month=YYYY-MM`.
@immutable
class CompanyStatement {
  const CompanyStatement({
    required this.month,
    required this.opening,
    required this.closing,
    required this.totalDebits,
    required this.totalCredits,
    this.lines = const [],
  });

  factory CompanyStatement.fromJson(JsonMap j) => CompanyStatement(
    month: asString(j['month']),
    opening: Money.maybe(j['opening_balance']) ?? Money.zero,
    closing: Money.maybe(j['closing_balance']) ?? Money.zero,
    totalDebits: Money.maybe(j['total_debits']) ?? Money.zero,
    totalCredits: Money.maybe(j['total_credits']) ?? Money.zero,
    lines: mapList(j['lines'], StatementLine.fromJson),
  );

  final String month;
  final Money opening;
  final Money closing;
  final Money totalDebits;
  final Money totalCredits;
  final List<StatementLine> lines;
}

/// One price of `POST /me/company/prices`: the usual price and the company's, worked out by the server.
@immutable
class CompanyPrice {
  const CompanyPrice({required this.variantId, required this.regular, required this.company, this.percentOff = 0});

  factory CompanyPrice.fromJson(JsonMap j) => CompanyPrice(
    variantId: asString(j['variant_id']),
    regular: Money.maybe(j['regular']) ?? Money.zero,
    company: Money.maybe(j['company']) ?? Money.zero,
    percentOff: asInt(j['percent_off']),
  );

  final String variantId;
  final Money regular;
  final Money company;
  final int percentOff;

  /// The company price is really lower than the usual one (otherwise nothing is shown).
  bool get isLower => company.displayValue < regular.displayValue;
}

/// The `company` block of a quote: who a company order is for, its PO number and what the company prices save.
@immutable
class QuoteCompany {
  const QuoteCompany({required this.id, required this.name, this.crNumber, this.poNumber, this.savings});

  static QuoteCompany? maybe(Object? json) {
    if (json is! Map) return null;
    final j = asMap(json);
    return QuoteCompany(
      id: asString(j['id']),
      name: asString(j['name']),
      crNumber: asStringOrNull(j['cr_number']),
      poNumber: asStringOrNull(j['po_number']),
      savings: Money.maybe(j['savings']),
    );
  }

  final String id;
  final String name;
  final String? crNumber;
  final String? poNumber;
  final Money? savings;
}

/// `payment_methods[].credit` of the `on_account` option: the company's limit, what is left of it and its payment terms.
@immutable
class OnAccountCredit {
  const OnAccountCredit({required this.limit, required this.available, this.termsDays = 30});

  static OnAccountCredit? maybe(Object? json) {
    if (json is! Map) return null;
    final j = asMap(json);
    return OnAccountCredit(
      limit: Money.maybe(j['limit']) ?? Money.zero,
      available: Money.maybe(j['available']) ?? Money.zero,
      termsDays: asInt(j['terms_days'], 30),
    );
  }

  final Money limit;
  final Money available;
  final int termsDays;
}

/// The `company` of an order (`{id, name}`) and its PO number, as the order screens show them.
@immutable
class OrderCompany {
  const OrderCompany({required this.name, this.poNumber});

  static OrderCompany? maybe(Object? company, Object? poNumber) {
    if (company is! Map) return null;
    final name = asString(asMap(company)['name']).trim();
    if (name.isEmpty) return null;
    final po = asStringOrNull(poNumber)?.trim();
    return OrderCompany(name: name, poNumber: po == null || po.isEmpty ? null : po);
  }

  final String name;
  final String? poNumber;
}

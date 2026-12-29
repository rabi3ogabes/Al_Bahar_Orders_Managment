import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/core/utils/phone.dart';
import 'package:albahar_customer/core/utils/validators.dart';
import 'package:albahar_customer/features/company/domain/company_models.dart';
import 'package:albahar_customer/features/orders/domain/claim_models.dart';
import 'package:flutter/foundation.dart';

/// What the company page shows. [off]: the service is switched off; the page and its menu entry are hidden.
enum CompanyView { off, apply, review, changes, declined, member, suspended }

/// A field of the application form, for the sentence under it.
enum CompanyField { nameEn, crNumber, contactName, contactPhone, contactEmail, addressId, monthlySpend }

/// The application form as typed.
@immutable
class CompanyDraft {
  const CompanyDraft({
    this.nameEn = '',
    this.nameAr = '',
    this.crNumber = '',
    this.contactName = '',
    this.contactPhone = '',
    this.contactEmail = '',
    this.addressId,
    this.monthlySpend,
  });

  /// An application sent back for changes starts from what was sent; a first one from the customer's own details.
  factory CompanyDraft.from(
    CompanyApplication? a, {
    String name = '',
    String phone = '',
    String email = '',
    String? addressId,
  }) {
    if (a == null) {
      return CompanyDraft(
        contactName: name,
        contactPhone: CompanyRules.nationalNumber(phone),
        contactEmail: email,
        addressId: addressId,
      );
    }
    return CompanyDraft(
      nameEn: a.nameEn,
      nameAr: a.nameAr ?? '',
      crNumber: a.crNumber,
      contactName: a.contactName,
      contactPhone: CompanyRules.nationalNumber(a.contactPhone),
      contactEmail: a.contactEmail,
      addressId: a.addressId ?? addressId,
      monthlySpend: CompanyRules.spendBands.contains(a.monthlySpend) ? a.monthlySpend : null,
    );
  }

  final String nameEn;
  final String nameAr;
  final String crNumber;
  final String contactName;
  final String contactPhone;
  final String contactEmail;
  final String? addressId;
  final String? monthlySpend;
}

/// The rules of company accounts the screens apply before anything is sent (docs/api/COMPANY_ACCOUNTS.md). The server checks every one of
/// them again and stays the judge: its own field errors are shown under the same fields.
abstract final class CompanyRules {
  static const spendBands = ['under_5k', '5k_20k', '20k_50k', 'over_50k'];
  static const roles = ['buyer', 'admin'];

  /// Why paying on account is not offered for an order (`payment_methods[].reason` of `on_account`).
  static const onAccountReasons = ['credit_limit_reached', 'account_overdue', 'not_enabled_for_company'];

  /// The PO number is a label printed on the invoice: one line, at most 40 characters (the server trims it the same way).
  static const poMax = 40;

  /// The CR document: a photo of at most 5 MB (the server re-encodes it).
  static const maxDocBytes = 5 * 1024 * 1024;
  static const _docTypes = {'image/jpeg', 'image/png', 'image/webp'};

  static final _cr = RegExp(r'^[A-Za-z0-9\-/]{3,32}$');
  static final _email = RegExp(r'^[^\s@]+@[^\s@]+\.[^\s@]{2,}$');

  static CompanyView viewOf(CompanyHome? home) {
    if (home == null || !home.enabled) return CompanyView.off;
    final company = home.company;
    if (company != null) return company.isActive ? CompanyView.member : CompanyView.suspended;
    return switch (home.application?.status) {
      'submitted' => CompanyView.review,
      'changes_requested' => CompanyView.changes,
      'declined' => CompanyView.declined,
      // None yet, or approved but no longer a member (removed, or left): they may apply again.
      _ => CompanyView.apply,
    };
  }

  /// Only an active company's members order for it.
  static bool canOrderForCompany(CompanyHome? home) => viewOf(home) == CompanyView.member;

  /// The 8 digits of a Qatar mobile number (what the form shows next to its +974), or the text as it was when it is not one.
  static String nationalNumber(String phone) {
    final e164 = QatarPhone.toE164(phone);
    return e164 == null ? phone.trim() : e164.substring(4);
  }

  /// Problems in the form, field by field; empty when it can be sent.
  static Map<CompanyField, String> problems(CompanyDraft d) => {
    if (d.nameEn.trim().length < 2) CompanyField.nameEn: 'name',
    if (!_cr.hasMatch(AsciiDigitsFormatter.convert(d.crNumber.trim()))) CompanyField.crNumber: 'cr',
    if (d.contactName.trim().length < 2) CompanyField.contactName: 'contact',
    if (!QatarPhone.isValid(d.contactPhone)) CompanyField.contactPhone: 'phone',
    if (!_email.hasMatch(d.contactEmail.trim())) CompanyField.contactEmail: 'email',
    if (d.addressId == null || d.addressId!.isEmpty) CompanyField.addressId: 'address',
    if (!spendBands.contains(d.monthlySpend)) CompanyField.monthlySpend: 'spend',
  };

  /// What `POST /me/company/application` receives (form fields: a document may go with them). Trimmed, Latin digits, the CR in capitals,
  /// the phone as +974…, and no empty Arabic name.
  static Map<String, String> fields(CompanyDraft d) => {
    'name_en': d.nameEn.trim(),
    if (d.nameAr.trim().isNotEmpty) 'name_ar': d.nameAr.trim(),
    'cr_number': AsciiDigitsFormatter.convert(d.crNumber.trim()).toUpperCase(),
    'contact_name': d.contactName.trim(),
    'contact_phone': QatarPhone.toE164(d.contactPhone) ?? d.contactPhone.trim(),
    'contact_email': d.contactEmail.trim(),
    'address_id': d.addressId ?? '',
    'monthly_spend': d.monthlySpend ?? '',
  };

  /// Why a chosen CR photo cannot be sent (`type` | `size`), or null when it can.
  static String? documentProblem(PickedPhoto? doc) {
    if (doc == null) return null;
    final type = doc.mimeType;
    if (type != null && !_docTypes.contains(type)) return 'type';
    if (doc.bytes.length > maxDocBytes) return 'size';
    return null;
  }

  /// One line, single spaces, at most 40 characters.
  static String cleanPo(String? s) {
    final t = (s ?? '').replaceAll(RegExp(r'\s+'), ' ').trim();
    return t.length > poMax ? t.substring(0, poMax).trimRight() : t;
  }

  /// The quote and order fields of the checkout's company choice; nothing at all for a personal order (its quote stays as it always was).
  static JsonMap checkoutFields({required bool forCompany, String? poNumber}) {
    if (!forCompany) return const {};
    final po = cleanPo(poNumber);
    return {'for_company': true, if (po.isNotEmpty) 'po_number': po};
  }

  /// The month the statement opens on: this month in Qatar (`YYYY-MM`).
  static String qatarMonth(DateTime now) {
    final q = now.toUtc().add(const Duration(hours: 3));
    return '${q.year.toString().padLeft(4, '0')}-${q.month.toString().padLeft(2, '0')}';
  }

  /// [count] months back from [current] (`YYYY-MM`), newest first; empty when [current] is not a month.
  static List<String> statementMonths(String current, {int count = 12}) {
    final m = RegExp(r'^(\d{4})-(\d{2})$').firstMatch(current);
    if (m == null) return const [];
    var year = int.parse(m[1]!);
    var month = int.parse(m[2]!);
    if (month < 1 || month > 12) return const [];
    return [
      for (var i = 0; i < count; i++)
        () {
          final label = '${year.toString().padLeft(4, '0')}-${month.toString().padLeft(2, '0')}';
          month -= 1;
          if (month == 0) {
            month = 12;
            year -= 1;
          }
          return label;
        }(),
    ];
  }

  /// A company admin removes a colleague; never the owner, and never themselves (they leave instead).
  static bool canRemove(CompanyMember m, CompanyInfo me) => me.canManageMembers && !m.isOwner && !m.isMe;

  /// The owner's role is fixed; an admin changes the others'.
  static bool canChangeRole(CompanyMember m, CompanyInfo me) => me.canManageMembers && !m.isOwner && !m.isMe;

  /// There is room for one more invitation (members and pending invitations count together).
  static bool canInviteMore(CompanyMembers? list) =>
      list != null && list.members.length + list.invitations.length < list.maxMembers;

  /// `AlBahar-Statement-2026-11.pdf`.
  static String statementFileName(String month) => 'AlBahar-Statement-${month.replaceAll(RegExp(r'[^0-9-]'), '')}.pdf';
}

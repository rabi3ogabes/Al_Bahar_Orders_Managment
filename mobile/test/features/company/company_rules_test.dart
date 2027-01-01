// Company accounts (docs/api/COMPANY_ACCOUNTS.md): what the app reads from the server, the rules it applies before sending anything,
// and the words it shows for the new payment reasons, in English and Arabic.
import 'dart:typed_data';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/router/app_router.dart';
import 'package:albahar_customer/core/router/deep_links.dart';
import 'package:albahar_customer/features/checkout/domain/checkout_models.dart';
import 'package:albahar_customer/features/checkout/domain/payment_reasons.dart';
import 'package:albahar_customer/features/checkout/presentation/payment_reason_text.dart';
import 'package:albahar_customer/features/company/domain/company_models.dart';
import 'package:albahar_customer/features/company/domain/company_rules.dart';
import 'package:albahar_customer/features/company/presentation/company_checkout.dart';
import 'package:albahar_customer/features/company/presentation/company_words.dart';
import 'package:albahar_customer/features/fawran/presentation/fawran_words.dart';
import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/features/public_config/domain/public_config.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';

AppLocalizations get _en => lookupAppLocalizations(const Locale('en'));
AppLocalizations get _ar => lookupAppLocalizations(const Locale('ar'));
final _arabic = RegExp('[\u0600-\u06FF]');

Map<String, dynamic> _company({String status = 'active', String role = 'admin', bool owner = true}) => {
  'id': 'co1',
  'name': 'Gulf Hotels',
  'cr_number': '12345',
  'status': status,
  'discount_percent': '7.50',
  'role': role,
  'is_owner': owner,
  'can_manage_members': role == 'admin',
  'can_view_account': role == 'admin',
  'on_account': {'enabled': true, 'terms_days': 15},
};

const _draft = CompanyDraft(
  nameEn: 'Gulf Hotels',
  crNumber: '١٢٣٤٥',
  contactName: 'Noor',
  contactPhone: '5512 3456',
  contactEmail: 'noor@example.qa',
  addressId: 'a1',
  monthlySpend: '5k_20k',
);

void main() {
  group('where the customer stands', () {
    test('switched off, no application, each application status, a member, a paused company', () {
      expect(CompanyRules.viewOf(null), CompanyView.off);
      expect(CompanyRules.viewOf(CompanyHome.off), CompanyView.off);
      expect(CompanyRules.viewOf(CompanyHome.fromJson({'enabled': true})), CompanyView.apply);
      CompanyView of(String status) => CompanyRules.viewOf(
        CompanyHome.fromJson({
          'enabled': true,
          'application': {'id': 'ap1', 'status': status},
        }),
      );
      expect(of('submitted'), CompanyView.review);
      expect(of('changes_requested'), CompanyView.changes);
      expect(of('declined'), CompanyView.declined);
      expect(of('approved'), CompanyView.apply, reason: 'approved, then removed or left: they may apply again');
      final member = CompanyHome.fromJson({'enabled': true, 'company': _company()});
      expect(CompanyRules.viewOf(member), CompanyView.member);
      expect(CompanyRules.canOrderForCompany(member), isTrue);
      final paused = CompanyHome.fromJson({'enabled': true, 'company': _company(status: 'suspended')});
      expect(CompanyRules.viewOf(paused), CompanyView.suspended);
      expect(CompanyRules.canOrderForCompany(paused), isFalse);
    });

    test('the company, its discount label and terms, and an invitation with its company', () {
      final home = CompanyHome.fromJson({
        'enabled': true,
        'company': _company(),
        'invitations': [
          {
            'id': 'i1',
            'role': 'buyer',
            'company': {'id': 'co2', 'name': 'Pearl Catering'},
            'expires_at': '2026-12-31T23:59:00+03:00',
          },
        ],
      });
      final c = home.company!;
      expect(c.name, 'Gulf Hotels');
      expect(c.discountLabel, '7.5');
      expect(const CompanyInfo(id: 'x', name: 'x', discountPercent: '10.00').discountLabel, '10');
      expect(const CompanyInfo(id: 'x', name: 'x').discountLabel, isNull);
      expect(c.onAccountEnabled, isTrue);
      expect(c.termsDays, 15);
      expect(c.canViewAccount, isTrue);
      expect(home.invitations.single.companyName, 'Pearl Catering');
    });
  });

  group('the application form', () {
    test('a complete draft has no problems; each missing or wrong field is named', () {
      expect(CompanyRules.problems(_draft), isEmpty);
      final problems = CompanyRules.problems(
        const CompanyDraft(crNumber: 'x', contactPhone: '1234', contactEmail: 'nope'),
      );
      expect(problems, {
        CompanyField.nameEn: 'name',
        CompanyField.crNumber: 'cr',
        CompanyField.contactName: 'contact',
        CompanyField.contactPhone: 'phone',
        CompanyField.contactEmail: 'email',
        CompanyField.addressId: 'address',
        CompanyField.monthlySpend: 'spend',
      });
      for (final code in problems.values) {
        expect(companyFieldProblem(_en, code), isNot(_en.fieldRequired), reason: code);
        expect(companyFieldProblem(_ar, code), contains(_arabic), reason: code);
      }
    });

    test('what is sent: trimmed, Latin digits, CR in capitals, +974 phone, no empty Arabic name', () {
      final fields = CompanyRules.fields(
        const CompanyDraft(
          nameEn: '  Gulf Hotels ',
          crNumber: 'ab-١٢٣',
          contactName: 'Noor',
          contactPhone: '٥٥١٢٣٤٥٦',
          contactEmail: ' noor@example.qa ',
          addressId: 'a1',
          monthlySpend: 'over_50k',
        ),
      );
      expect(fields, {
        'name_en': 'Gulf Hotels',
        'cr_number': 'AB-123',
        'contact_name': 'Noor',
        'contact_phone': '+97455123456',
        'contact_email': 'noor@example.qa',
        'address_id': 'a1',
        'monthly_spend': 'over_50k',
      });
      expect(CompanyRules.fields(const CompanyDraft(nameAr: 'فنادق الخليج'))['name_ar'], 'فنادق الخليج');
    });

    test('a first application starts from the customer; one sent back starts from what was sent', () {
      final first = CompanyDraft.from(null, name: 'Noor', phone: '+97455123456', email: 'n@x.qa', addressId: 'a1');
      expect(first.contactPhone, '55123456');
      expect(first.contactName, 'Noor');
      expect(first.addressId, 'a1');
      final again = CompanyDraft.from(
        CompanyApplication.fromJson({
          'id': 'ap1',
          'status': 'changes_requested',
          'name_en': 'Gulf Hotels',
          'cr_number': 'CR-1',
          'contact_phone': '+97466112233',
          'monthly_spend': 'something_else',
          'reason': '  Please send a clearer CR photo.  ',
        }),
        addressId: 'a9',
      );
      expect(again.nameEn, 'Gulf Hotels');
      expect(again.contactPhone, '66112233');
      expect(again.addressId, 'a9');
      expect(again.monthlySpend, isNull, reason: 'an unknown band is not pre-selected');
    });

    test('the CR photo: an image up to 5 MB', () {
      expect(CompanyRules.documentProblem(null), isNull);
      expect(
        CompanyRules.documentProblem(PickedPhoto(name: 'cr.jpg', bytes: Uint8List(10), mimeType: 'image/jpeg')),
        isNull,
      );
      expect(
        CompanyRules.documentProblem(PickedPhoto(name: 'cr.gif', bytes: Uint8List(10), mimeType: 'image/gif')),
        'type',
      );
      expect(
        CompanyRules.documentProblem(
          PickedPhoto(name: 'cr.jpg', bytes: Uint8List(CompanyRules.maxDocBytes + 1), mimeType: 'image/jpeg'),
        ),
        'size',
      );
    });

    test('every spend band and role has words in both languages', () {
      for (final band in CompanyRules.spendBands) {
        expect(companySpendLabel(_en, band), isNot(band));
        expect(companySpendLabel(_ar, band), contains(_arabic));
      }
      for (final role in CompanyRules.roles) {
        expect(companyRoleLabel(_ar, role), contains(_arabic));
        expect(companyRoleText(_ar, role), contains(_arabic));
      }
      for (final view in [CompanyView.review, CompanyView.changes, CompanyView.declined]) {
        expect(companyStatusText(_ar, view), contains(_arabic), reason: view.name);
      }
    });
  });

  group('colleagues', () {
    const admin = CompanyInfo(id: 'co1', name: 'Gulf Hotels', canManageMembers: true);
    const buyer = CompanyInfo(id: 'co1', name: 'Gulf Hotels');
    const owner = CompanyMember(id: 'm1', isOwner: true, role: 'admin');
    const me = CompanyMember(id: 'm2', isMe: true, role: 'admin');
    const other = CompanyMember(id: 'm3');

    test('an admin removes or changes others, never the owner or themselves; a buyer changes nobody', () {
      expect(CompanyRules.canRemove(other, admin), isTrue);
      expect(CompanyRules.canRemove(owner, admin), isFalse);
      expect(CompanyRules.canRemove(me, admin), isFalse);
      expect(CompanyRules.canRemove(other, buyer), isFalse);
      expect(CompanyRules.canChangeRole(other, admin), isTrue);
      expect(CompanyRules.canChangeRole(owner, admin), isFalse);
    });

    test('members and pending invitations count together toward the limit', () {
      expect(CompanyRules.canInviteMore(null), isFalse);
      expect(
        CompanyRules.canInviteMore(
          const CompanyMembers(
            members: [owner, other],
            invitations: [CompanyInvitation(id: 'i1')],
            maxMembers: 3,
          ),
        ),
        isFalse,
      );
      expect(CompanyRules.canInviteMore(const CompanyMembers(members: [owner], maxMembers: 3)), isTrue);
    });
  });

  group('checkout', () {
    test('a personal order sends nothing new; a company order sends the wish and a clean PO number', () {
      expect(const CheckoutOptions().toJson().containsKey('for_company'), isFalse);
      expect(const CheckoutOptions().toJson().containsKey('po_number'), isFalse);
      final json = const CheckoutOptions(forCompany: true, poNumber: '  PO   2026\n-17 ').toJson();
      expect(json['for_company'], isTrue);
      expect(json['po_number'], 'PO 2026 -17');
      expect(const CheckoutOptions(forCompany: true).toJson().containsKey('po_number'), isFalse);
      expect(CompanyRules.cleanPo('x' * 60).length, CompanyRules.poMax);
      final changed = const CheckoutOptions().copyWith(forCompany: true, poNumber: () => 'PO-1');
      expect(changed.forCompany, isTrue);
      expect(changed.poNumber, 'PO-1');
      expect(changed.copyWith(poNumber: () => null).poNumber, isNull);
    });

    test('the quote: the company block, and the on-account option with its credit', () {
      final quote = Quote.fromJson({
        'quote_hash': 'q1',
        'fulfillments': [],
        'lines': [],
        'totals': {'subtotal': money('100.00'), 'grand_total': money('100.00')},
        'payment_methods': [
          {
            'code': 'on_account',
            'available': true,
            'credit': {'limit': money('5000.00'), 'available': money('4200.00'), 'terms_days': 15},
          },
        ],
        'company': {
          'id': 'co1',
          'name': 'Gulf Hotels',
          'cr_number': '12345',
          'po_number': 'PO-1',
          'savings': money('7.50'),
        },
        'can_place_order': true,
      });
      expect(quote.company!.name, 'Gulf Hotels');
      expect(quote.company!.poNumber, 'PO-1');
      expect(quote.company!.savings!.formatted, 'QAR 7.50');
      final option = quote.option(PaymentMethod.onAccount)!;
      expect(option.credit!.available.formatted, 'QAR 4200.00');
      expect(option.credit!.termsDays, 15);
      expect(onAccountHint(_en, option), contains('15'));
      expect(onAccountHint(_en, option), contains('QAR 4200.00'));
      expect(onAccountHint(_ar, option), contains(_arabic));
      expect(onAccountHint(_en, null), _en.payOnAccountHintPlain);
      expect(PaymentMethod.parse('on_account'), PaymentMethod.onAccount);
    });

    test('why paying on account is not offered, in English and Arabic', () {
      for (final code in CompanyRules.onAccountReasons) {
        final reason = paymentReasonOf(PaymentOption(code: 'on_account', available: false, reason: code));
        expect(reason.kind, isNot(PaymentReasonKind.unavailable), reason: code);
        expect(paymentReasonText(_en, reason), isNotEmpty);
        expect(paymentReasonText(_ar, reason), contains(_arabic));
      }
    });
  });

  group('orders', () {
    test('an order for a company carries its name and PO number; a personal one carries nothing', () {
      final order = Order.fromJson({
        'id': 'o1',
        'number': 'AB1',
        'status': 'confirmed',
        'payment_method': 'on_account',
        'payment_status': 'pending',
        'company': {'id': 'co1', 'name': 'Gulf Hotels'},
        'po_number': ' PO-17 ',
      });
      expect(order.company!.name, 'Gulf Hotels');
      expect(order.company!.poNumber, 'PO-17');
      expect(order.withLive(status: 'processing', seq: 2).company!.name, 'Gulf Hotels');
      expect(Order.fromJson({'id': 'o2', 'number': 'AB2', 'status': 'confirmed'}).company, isNull);
      expect(OrderCompany.maybe({'name': ' '}, null), isNull);
    });

    test('an unpaid order on account reads "On account", never "Awaiting payment"; once paid it reads paid', () {
      expect(paymentStatusLabel(_en, 'pending', method: 'on_account'), _en.paymentStatusOnAccount);
      expect(paymentStatusLabel(_ar, 'pending', method: 'on_account'), _ar.paymentStatusOnAccount);
      expect(paymentStatusLabel(_en, 'paid', method: 'on_account'), _en.paymentStatusPaid);
      expect(paymentStatusLabel(_en, 'pending', method: 'cod'), _en.paymentStatusPending);
    });
  });

  group('the account and statements', () {
    test('balance, overdue, open orders and how to pay', () {
      final a = CompanyAccount.fromJson({
        'balance': money('1250.00'),
        'credit': money('0.00'),
        'overdue': money('300.00'),
        'credit_limit': money('5000.00'),
        'available': money('3750.00'),
        'terms_days': 30,
        'on_account_enabled': true,
        'oldest_due': '2026-11-15',
        'open_orders': [
          {'order_id': 'o1', 'number': 'AB1', 'due_date': '2026-11-15', 'left': money('300.00'), 'overdue': true},
        ],
        'how_to_pay': {
          'fawran': {
            'alias_mobile': '+97455000000',
            'iban': 'QA58DOHB00001234567890ABCDEFG',
            'account_name': 'Al Bahar Home & Living',
          },
          'reference': '12345',
        },
      });
      expect(a.hasOverdue, isTrue);
      expect(a.openOrders.single.overdue, isTrue);
      expect(a.reference, '12345');
      expect(a.hasPayTo, isTrue);
      expect(a.payTo!.methods.map((m) => m.type), ['mobile', 'iban'], reason: 'an older server: built from its fields');
      expect(CompanyAccount.fromJson({'how_to_pay': <String, dynamic>{}}).hasPayTo, isFalse);
      // A corporate store account reached only by its CR number still has details to pay to.
      final corporate = CompanyAccount.fromJson({
        'how_to_pay': {
          'fawran': {
            'alias_mobile': null,
            'iban': null,
            'account_name': 'Al Bahar Trading W.L.L.',
            'account_type': 'corporate',
            'methods': [
              {
                'type': 'cr',
                'label': 'CR number',
                'value': '12345',
                'copy': '12345',
                'steps': ['Fawran', 'New beneficiary', 'Corporate', 'CR'],
              },
            ],
          },
        },
      });
      expect(corporate.hasPayTo, isTrue);
      expect(corporate.payTo!.isCorporate, isTrue);
      expect(corporate.payTo!.methods.single.copy, '12345');
    });

    test('the statement and its lines', () {
      final s = CompanyStatement.fromJson({
        'month': '2026-11',
        'opening_balance': money('0.00'),
        'closing_balance': money('950.00'),
        'total_debits': money('1250.00'),
        'total_credits': money('300.00'),
        'lines': [
          {
            'date': '2026-11-02',
            'label': 'Order AB1',
            'direction': 'debit',
            'amount': money('1250.00'),
            'balance': money('1250.00'),
          },
          {
            'date': '2026-11-20',
            'label': 'Payment received',
            'direction': 'credit',
            'amount': money('300.00'),
            'balance': money('950.00'),
          },
        ],
      });
      expect(s.lines.last.isCredit, isTrue);
      expect(s.closing.formatted, 'QAR 950.00');
    });

    test('the months to choose from, in Qatar time, and the PDF name', () {
      expect(
        CompanyRules.qatarMonth(DateTime.utc(2026, 11, 30, 22)),
        '2026-12',
        reason: '01:00 in Doha is already December',
      );
      expect(CompanyRules.statementMonths('2026-02', count: 4), ['2026-02', '2026-01', '2025-12', '2025-11']);
      expect(CompanyRules.statementMonths('nope'), isEmpty);
      expect(CompanyRules.statementMonths('2026-13'), isEmpty);
      expect(CompanyRules.statementFileName('2026-11'), 'AlBahar-Statement-2026-11.pdf');
    });

    test('company prices: shown only when really lower', () {
      final lower = CompanyPrice.fromJson({
        'variant_id': 'v1',
        'regular': money('50.00'),
        'company': money('45.00'),
        'percent_off': 10,
      });
      expect(lower.isLower, isTrue);
      final same = CompanyPrice.fromJson({'variant_id': 'v1', 'regular': money('50.00'), 'company': money('50.00')});
      expect(same.isLower, isFalse);
    });
  });

  group('the switch and the link', () {
    test('company accounts are off unless the dashboard says so', () {
      expect(PublicConfig.fromJson(const {}).companyAccountsEnabled, isFalse);
      expect(PublicConfig.fromJson(const {'company_accounts_enabled': 'yes'}).companyAccountsEnabled, isFalse);
      final on = PublicConfig.fromJson(const {'company_accounts_enabled': true});
      expect(on.companyAccountsEnabled, isTrue);
      expect(PublicConfig.fromJson(on.toJson()), on);
      expect(on == PublicConfig.fromJson(const {}), isFalse);
    });

    test('albahar://company and the web link open the company page', () {
      expect(DeepLinks.fromString('albahar://company'), '/company');
      expect(DeepLinks.fromString('https://albahar.qa/app/company'), '/company');
      expect(DeepLinks.fromString('albahar://company/secret'), isNot('/company/secret'));
      expect(isProtectedPath('/company'), isTrue, reason: 'a guest is asked to sign in first');
    });
  });
}

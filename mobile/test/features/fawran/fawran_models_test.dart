// Paying by Fawran bank transfer: reading the order's `fawran` block, the words of each state, and the checks of the report form.
import 'dart:typed_data';

import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/router/deep_links.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/features/checkout/domain/checkout_models.dart';
import 'package:albahar_customer/features/checkout/domain/payment_reasons.dart';
import 'package:albahar_customer/features/checkout/presentation/payment_reason_text.dart';
import 'package:albahar_customer/features/fawran/domain/fawran_models.dart';
import 'package:albahar_customer/features/fawran/domain/fawran_rules.dart';
import 'package:albahar_customer/features/fawran/presentation/fawran_words.dart';
import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/l10n/generated/app_localizations.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../qa/customer_fixtures.dart';

AppLocalizations get _en => lookupAppLocalizations(const Locale('en'));
AppLocalizations get _ar => lookupAppLocalizations(const Locale('ar'));

Map<String, dynamic> fawranBlock({
  String state = 'awaiting_transfer',
  bool canReport = true,
  Object? lastReport,
  Object? switchTo = const ['cod', 'pay_at_pickup'],
}) => {
  'state': state,
  'amount': {'amount': '39.00', 'currency': 'QAR', 'formatted': 'QAR 39.00'},
  'reference': 'AB100024',
  'pay_to': {
    'alias_mobile': '+974 5512 3456',
    'iban': 'QA58 DOHB 0000 1234 5678 90AB CDEF G',
    'account_name': 'Al Bahar Home & Living',
    'bank_name': 'Doha Bank',
  },
  'report_due_at': '2026-11-02T16:20:00+03:00',
  'require_receipt': true,
  'can_report': canReport,
  'last_report': lastReport,
  'can_switch_to': switchTo,
};

List<String> _steps(String tab) => ['Fawran', 'New beneficiary', tab];

/// A corporate account as the server writes it: no mobile number, one bank app tab per way to reach it.
Map<String, dynamic> corporatePayTo() => {
  'alias_mobile': null,
  'iban': 'QA58 DOHB 0000 1234 5678 90AB CDEF G',
  'account_name': 'Al Bahar Trading W.L.L.',
  'bank_name': 'Doha Bank',
  'account_type': 'corporate',
  'methods': [
    {
      'type': 'cr',
      'label': 'CR number',
      'value': '12345',
      'copy': '12345',
      'steps': [..._steps('Corporate'), 'CR'],
    },
    {
      'type': 'iban',
      'label': 'IBAN',
      'value': 'QA58 DOHB 0000 1234 5678 90AB CDEF G',
      'copy': 'QA58DOHB00001234567890ABCDEFG',
      'steps': [..._steps('Corporate'), 'IBAN'],
    },
  ],
};

void main() {
  group('where to send the money (pay_to)', () {
    test('reads every way to reach an individual account, in order, with the steps they share', () {
      final to = FawranPayTo.fromJson({
        'alias_mobile': '+974 5555 1234',
        'iban': 'QA58 DOHB 0000 1234 5678 90AB CDEF G',
        'account_name': 'Al Bahar Home & Living',
        'bank_name': 'Doha Bank',
        'account_type': 'individual',
        'methods': [
          for (final (type, label, value, copy) in [
            ('mobile', 'Fawran mobile number', '+974 5555 1234', '55551234'),
            ('alias', 'Fawran alias', 'albahar', 'albahar'),
            ('iban', 'IBAN', 'QA58 DOHB 0000 1234 5678 90AB CDEF G', 'QA58DOHB00001234567890ABCDEFG'),
          ])
            {
              'type': type,
              'label': label,
              'value': value,
              'copy': copy,
              'steps': [..._steps('Individual'), 'Mobile number/IBAN/Alias'],
            },
        ],
      });
      expect(to.isCorporate, isFalse);
      expect(to.methods.map((m) => m.type), ['mobile', 'alias', 'iban']);
      expect(to.methods.first.label, 'Fawran mobile number');
      expect(to.methods.first.value, '+974 5555 1234');
      expect(
        to.methods.first.copy,
        '55551234',
        reason: 'the copy button copies what the server says, not what is shown',
      );
      expect(to.methods.last.copy, 'QA58DOHB00001234567890ABCDEFG');
      expect(to.sharedSteps, ['Fawran', 'New beneficiary', 'Individual', 'Mobile number/IBAN/Alias']);
      expect(to.hasMethods, isTrue);
      expect(to.hasMobile, isTrue, reason: 'the older fields still read');
    });

    test('a corporate account has no mobile number, and each way has its own tab', () {
      final to = FawranPayTo.fromJson(corporatePayTo());
      expect(to.isCorporate, isTrue);
      expect(to.hasMobile, isFalse);
      expect(to.mobileCompact, isNull);
      expect(to.methods.map((m) => m.type), ['cr', 'iban']);
      expect(to.methods.first.copy, '12345');
      expect(to.methods.first.steps, ['Fawran', 'New beneficiary', 'Corporate', 'CR']);
      expect(to.sharedSteps, isNull, reason: 'shown under each line instead');
      expect(to.accountName, 'Al Bahar Trading W.L.L.');
      expect(to.isBlank, isFalse);
    });

    test(
      'an older server without the list: the mobile number and the IBAN, as the app always showed them, and no steps',
      () {
        for (final j in [
          fawranBlock()['pay_to'] as Map<String, dynamic>,
          {...fawranBlock()['pay_to'] as Map<String, dynamic>, 'methods': <Object?>[]},
          {
            ...fawranBlock()['pay_to'] as Map<String, dynamic>,
            'methods': [
              null,
              'cr',
              {'type': 'cr', 'value': '  '},
            ],
          },
        ]) {
          final to = FawranPayTo.fromJson(j);
          expect(to.methods.map((m) => m.type), ['mobile', 'iban']);
          expect(to.methods.map((m) => m.label), ['', ''], reason: 'the screen names them');
          expect(to.methods.first.value, '+974 5512 3456');
          expect(to.methods.first.copy, '+97455123456');
          expect(to.methods.last.value, 'QA58 DOHB 0000 1234 5678 90AB CDEF G');
          expect(to.methods.last.copy, 'QA58DOHB00001234567890ABCDEFG');
          expect(to.methods.every((m) => m.steps.isEmpty), isTrue);
          expect(to.sharedSteps, isNull);
          expect(to.isCorporate, isFalse);
        }
        expect(
          fawranMethodLabel(_en, FawranPayTo.fromJson(fawranBlock()['pay_to'] as Map<String, dynamic>).methods.first),
          _en.fawranMobileLabel,
        );
        expect(
          fawranMethodLabel(_ar, const FawranPayMethod(type: 'iban', value: 'QA58', copy: 'QA58')),
          _ar.fawranIbanLabel,
        );
        expect(
          fawranMethodLabel(
            _ar,
            const FawranPayMethod(type: 'cr', label: 'رقم السجل التجاري (CR)', value: '1', copy: '1'),
          ),
          'رقم السجل التجاري (CR)',
        );
      },
    );

    test(
      'a row without a value or a type is left out, a missing copy value copies what is shown, and each way shows once',
      () {
        final to = FawranPayTo.fromJson({
          'account_type': 'corporate',
          'methods': [
            {'type': 'CR', 'label': 'CR number', 'value': ' 12345 ', 'steps': null},
            {'type': 'er', 'label': 'ER number', 'value': null},
            {'type': '', 'label': '', 'value': '55551234'},
            {'label': 'Something', 'value': '4444'},
            {'type': 'cr', 'label': 'CR number', 'value': '99999', 'copy': '99999'},
            {
              'type': 'cl',
              'label': 'CL number',
              'value': '777',
              'copy': '',
              'steps': ['Fawran', null, '', 'CL'],
            },
          ],
        });
        expect(to.methods.map((m) => m.type), ['cr', 'cl']);
        expect(to.methods.first.value, '12345');
        expect(to.methods.first.copy, '12345');
        expect(to.methods.first.steps, isEmpty);
        expect(to.methods.last.copy, '777');
        expect(to.methods.last.steps, ['Fawran', 'CL']);
        expect(to.sharedSteps, isNull, reason: 'the first way has no steps');
        expect(const FawranPayTo().isBlank, isTrue);
        expect(const FawranPayTo().hasMethods, isFalse);
        expect(FawranPayTo.fromJson(const {}).methods, isEmpty);
      },
    );
  });

  group('the order\'s fawran block', () {
    test('reads every field of the contract', () {
      final f = FawranInfo.maybe(fawranBlock())!;
      expect(f.state, FawranState.awaitingTransfer);
      expect(f.amount!.formatted, 'QAR 39.00');
      expect(f.reference, 'AB100024');
      expect(f.payTo.hasMobile, isTrue);
      expect(f.payTo.mobileCompact, '+97455123456');
      expect(f.payTo.ibanCompact, 'QA58DOHB00001234567890ABCDEFG');
      expect(f.payTo.ibanGrouped, 'QA58 DOHB 0000 1234 5678 90AB CDEF G');
      expect(f.payTo.accountName, 'Al Bahar Home & Living');
      expect(f.payTo.bankName, 'Doha Bank');
      expect(f.reportDueAt, DateTime.parse('2026-11-02T16:20:00+03:00'));
      expect(f.requireReceipt, isTrue);
      expect(f.canReport, isTrue);
      expect(f.lastReport, isNull);
      expect(f.canSwitchTo, ['cod', 'pay_at_pickup']);
      expect(f.state.needsCustomer, isTrue);
    });

    test('survives nulls, missing keys and a state this app does not know', () {
      final f = FawranInfo.fromJson({
        'state': 'something_new',
        'amount': null,
        'pay_to': null,
        'report_due_at': null,
        'can_switch_to': ['sadad', 'cod', null],
      });
      expect(f.state, FawranState.unknown);
      expect(f.stateCode, 'something_new');
      expect(f.amount, isNull);
      expect(f.payTo.hasMobile, isFalse);
      expect(f.payTo.hasIban, isFalse);
      expect(f.payTo.ibanGrouped, isNull);
      expect(f.reportDueAt, isNull);
      expect(f.requireReceipt, isTrue, reason: 'the contract\'s default');
      expect(f.canReport, isFalse);
      expect(f.canSwitchTo, ['cod'], reason: 'only the offline switches the contract allows');
      expect(FawranInfo.maybe(null), isNull);
      expect(FawranInfo.maybe('fawran'), isNull);
    });

    test('a plain amount is read as Qatari riyals', () {
      final f = FawranInfo.fromJson({'state': 'awaiting_transfer', 'amount': 39});
      expect(f.amount!.amount, '39.00');
      expect(f.amount!.currency, 'QAR');
    });

    test('reads the last report and the branch\'s reason', () {
      final f = FawranInfo.fromJson(
        fawranBlock(
          state: 'rejected',
          lastReport: {
            'submitted_at': '2026-11-02T15:55:00+03:00',
            'status': 'rejected',
            'reject_reason': 'wrong_amount',
            'reject_reason_label': 'Wrong amount',
            'review_note': '  Only 30 QAR arrived.  ',
          },
        ),
      );
      expect(f.state, FawranState.rejected);
      expect(f.lastReport!.isRejected, isTrue);
      expect(f.lastReport!.rejectReason, 'wrong_amount');
      expect(f.lastReport!.rejectReasonLabel, 'Wrong amount');
      expect(f.lastReport!.reviewNote, 'Only 30 QAR arrived.');
    });

    test('is part of the order, and an order without it is not a Fawran order', () {
      final o = Order.fromJson({
        ...orderDetail('o1', status: 'pending_payment'),
        'payment_method': 'fawran',
        'payment_status': 'pending',
        'fawran': fawranBlock(),
      });
      expect(o.isFawran, isTrue);
      expect(o.fawran!.state, FawranState.awaitingTransfer);
      final plain = Order.fromJson(orderDetail('o2'));
      expect(plain.fawran, isNull);
      expect(plain.isFawran, isFalse);
    });

    test('a real-time message moves the state on before the order is read again', () {
      final f = FawranInfo.fromJson(fawranBlock());
      final reported = f.withLive(orderStatus: 'pending_payment', paymentStatus: 'processing');
      expect(reported.state, FawranState.awaitingVerification);
      expect(reported.canReport, isFalse);
      expect(reported.canSwitchTo, isEmpty);
      final paid = f.withLive(orderStatus: 'confirmed', paymentStatus: 'paid');
      expect(paid.state, FawranState.verified);
      expect(paid.canReport, isFalse);
      final cancelled = f.withLive(orderStatus: 'cancelled', paymentStatus: 'pending');
      expect(cancelled.state, FawranState.awaitingTransfer, reason: 'the re-read says it expired');
      expect(cancelled.canReport, isFalse);
      final again = FawranInfo.fromJson(fawranBlock(state: 'rejected'))
          .withLive(orderStatus: 'pending_payment', paymentStatus: 'processing');
      expect(again.state, FawranState.awaitingVerification, reason: 'sent again after a rejection');
    });
  });

  group('the contract decisions', () {
    test('the last report carries what the customer sent', () {
      final f = FawranInfo.maybe(
        fawranBlock(
          state: 'awaiting_verification',
          canReport: false,
          lastReport: {
            'status': 'submitted',
            'submitted_at': '2026-11-02T15:45:00+03:00',
            'reported_amount': {'amount': '39.00', 'currency': 'QAR', 'formatted': 'QAR 39.00'},
            'sender_name': ' Mariam K ',
            'sender_account_hint': '4321',
            'sender_bank': 'QNB',
            'bank_reference': 'FT-2611-0042',
            'sent_at': '2026-11-02T15:40:00+03:00',
            'has_receipt': true,
          },
        ),
      )!;
      final r = f.lastReport!;
      expect(r.reportedAmount!.formatted, 'QAR 39.00');
      expect(r.senderName, 'Mariam K');
      expect(r.senderAccountHint, '4321');
      expect(r.senderBank, 'QNB');
      expect(r.bankReference, 'FT-2611-0042');
      expect(r.sentAt, DateTime.parse('2026-11-02T15:40:00+03:00'));
      expect(r.hasReceipt, isTrue);
      final bare = FawranReport.fromJson(const {'status': 'submitted', 'sender_bank': '', 'reported_amount': null});
      expect(bare.senderBank, isNull);
      expect(bare.reportedAmount, isNull);
      expect(bare.hasReceipt, isFalse);
    });

    test('server_now corrects a phone whose clock is wrong', () {
      final phone = DateTime.parse('2026-11-02T13:00:00Z'); // 16:00 in Doha by the phone
      final f = FawranInfo.fromJson({
        ...fawranBlock(),
        'server_now': '2026-11-02T16:10:00+03:00', // the server says it is ten minutes later
      }, receivedAt: phone);
      expect(f.clockOffset, const Duration(minutes: 10));
      expect(f.serverTime(phone), DateTime.parse('2026-11-02T13:10:00Z'));
      expect(f.windowPassed(phone), isFalse);
      expect(f.windowPassed(phone.add(const Duration(minutes: 10))), isTrue, reason: 'due 16:20, server time 16:20');
      expect(FawranInfo.fromJson(fawranBlock()).clockOffset, Duration.zero, reason: 'no server_now: the phone clock');
      final live = f.withLive(orderStatus: 'pending_payment', paymentStatus: 'pending');
      expect(live.clockOffset, f.clockOffset, reason: 'kept through a live update');
    });

    test('sent_at goes out on Qatar time with its offset', () {
      expect(FawranRules.qatarIso(DateTime.parse('2026-11-02T12:40:05Z')), '2026-11-02T15:40:05+03:00');
      expect(FawranRules.qatarIso(DateTime.parse('2026-12-31T22:30:00Z')), '2027-01-01T01:30:00+03:00');
    });

    test('a Fawran order is never offered a card "Pay now"', () {
      Order read(String method, Object? fawran) => Order.fromJson({
        ...orderDetail('o1', status: 'pending_payment'),
        'payment_method': method,
        'can_pay': true,
        'fawran': fawran,
      });
      expect(read('fawran', fawranBlock()).canPay, isFalse);
      expect(
        read('card', fawranBlock()).canPay,
        isFalse,
        reason: 'a fawran block means the transfer is how it is paid',
      );
      expect(read('card', null).canPay, isTrue);
    });

    test('the place-order answer sends the customer to the transfer page', () {
      final a = PaymentAction.fromJson(const {
        'method': 'fawran',
        'action': 'fawran_transfer',
        'fawran': {'state': 'awaiting_transfer'},
      });
      expect(a.isFawranTransfer, isTrue);
      expect(a.requiresRedirect, isFalse);
    });
  });

  group('the IBAN', () {
    test('is shown in groups of four and copied without spaces', () {
      expect(groupIban('QA58DOHB00001234567890ABCDEFG'), 'QA58 DOHB 0000 1234 5678 90AB CDEF G');
      expect(groupIban('qa58 dohb 0000 1234 5678 90ab cdef g'), 'QA58 DOHB 0000 1234 5678 90AB CDEF G');
      expect(compactIban(' QA58 DOHB\u00a00000 1234 '), 'QA58DOHB00001234');
      expect(groupIban('QA58'), 'QA58');
      expect(groupIban(''), '');
    });
  });

  group('the report form\'s checks', () {
    test('the last 4 digits are exactly four digits, in either digit set', () {
      expect(FawranRules.isValidAccountHint('1234'), isTrue);
      expect(FawranRules.isValidAccountHint(' 0987 '), isTrue);
      expect(FawranRules.isValidAccountHint('١٢٣٤'), isTrue);
      expect(FawranRules.isValidAccountHint('123'), isFalse);
      expect(FawranRules.isValidAccountHint('12345'), isFalse);
      expect(FawranRules.isValidAccountHint('12a4'), isFalse);
      expect(FawranRules.isValidAccountHint(''), isFalse);
      expect(FawranRules.digits('٠٥٥٩'), '0559');
    });

    test('the sender name, the bank reference and the amount', () {
      expect(FawranRules.isValidSenderName('Ahmed Ali'), isTrue);
      expect(FawranRules.isValidSenderName(' A '), isFalse);
      expect(FawranRules.isValidSenderName('x' * 121), isFalse);
      expect(FawranRules.isValidBankReference(''), isTrue);
      expect(FawranRules.isValidBankReference('FT-2611-0042'), isTrue);
      expect(FawranRules.isValidBankReference('FT 2611'), isFalse);
      expect(FawranRules.isValidBankReference('A' * 65), isFalse);
      expect(FawranRules.normalizeAmount('39'), '39.00');
      expect(FawranRules.normalizeAmount('٣٩٫٥'), '39.50', reason: 'Arabic digits and decimal mark');
      expect(FawranRules.normalizeAmount('39.5'), '39.50');
      expect(FawranRules.normalizeAmount('1,039.50'), '1039.50');
      expect(FawranRules.normalizeAmount('39.555'), isNull);
      expect(FawranRules.normalizeAmount('0'), isNull);
      expect(FawranRules.normalizeAmount('abc'), isNull);
      const due = Money(amount: '39.00', currency: 'QAR', formatted: 'QAR 39.00');
      expect(FawranRules.amountDiffers('39', due), isFalse);
      expect(FawranRules.amountDiffers('39.00', due), isFalse);
      expect(FawranRules.amountDiffers('30', due), isTrue);
      expect(FawranRules.amountDiffers('', due), isFalse, reason: 'an empty field is an error, not a different amount');
    });

    test('the receipt: required when asked for, a picture, at most 8 MB', () {
      final png = PickedPhoto(name: 'r.png', bytes: Uint8List(10), mimeType: 'image/png');
      expect(FawranRules.receiptProblem(null, required: true), 'missing');
      expect(FawranRules.receiptProblem(null, required: false), isNull);
      expect(FawranRules.receiptProblem(png, required: true), isNull);
      expect(
        FawranRules.receiptProblem(
          PickedPhoto(name: 'r.pdf', bytes: Uint8List(10), mimeType: 'application/pdf'),
          required: true,
        ),
        'type',
      );
      expect(
        FawranRules.receiptProblem(
          PickedPhoto(name: 'big.jpg', bytes: Uint8List(maxClaimPhotoBytes + 1), mimeType: 'image/jpeg'),
          required: true,
        ),
        'size',
      );
    });

    test('a time of day is today on the Qatar clock, or yesterday when it is still ahead', () {
      final now = DateTime.parse('2026-11-02T13:00:00Z'); // 16:00 in Doha
      expect(FawranRules.sentAtFromClock(15, 40, now: now), DateTime.parse('2026-11-02T12:40:00Z'));
      expect(FawranRules.sentAtFromClock(23, 10, now: now), DateTime.parse('2026-11-01T20:10:00Z'));
      expect(FawranRules.sentAtFromClock(15, 40, now: now).isAfter(now), isFalse);
    });
  });

  group('the words of each state (the contract\'s Words table)', () {
    FawranInfo info(String state) => FawranInfo.fromJson(fawranBlock(state: state));

    test('English', () {
      expect(paymentStatusLabel(_en, 'pending', method: 'fawran'), 'Waiting for your transfer');
      expect(paymentStatusLabel(_en, 'processing', method: 'fawran'), 'Awaiting verification');
      expect(paymentStatusLabel(_en, 'paid', method: 'fawran'), 'Paid');
      expect(paymentStatusLabel(_en, 'failed', method: 'fawran'), 'Transfer not confirmed');
      expect(paymentStatusLabel(_en, 'pending', fawran: info('awaiting_transfer')), 'Waiting for your transfer');
      expect(paymentStatusLabel(_en, 'processing', fawran: info('awaiting_verification')), 'Awaiting verification');
      expect(paymentStatusLabel(_en, 'paid', fawran: info('verified')), 'Paid');
      expect(paymentStatusLabel(_en, 'failed', fawran: info('rejected')), 'Transfer not confirmed');
      expect(paymentStatusLabel(_en, 'pending', fawran: info('expired')), _en.paymentStatusFawranExpired);
      expect(_en.payFawran, 'Fawran bank transfer');
    });

    test('Arabic', () {
      expect(paymentStatusLabel(_ar, 'pending', method: 'fawran'), 'بانتظار تحويلك');
      expect(paymentStatusLabel(_ar, 'processing', method: 'fawran'), 'بانتظار التحقق');
      expect(paymentStatusLabel(_ar, 'paid', method: 'fawran'), 'مدفوع');
      expect(paymentStatusLabel(_ar, 'failed', method: 'fawran'), 'لم يتم تأكيد التحويل');
      expect(_ar.payFawran, 'تحويل فوران');
    });

    test('other ways to pay keep their own words', () {
      expect(paymentStatusLabel(_en, 'pending', method: 'cod'), _en.paymentStatusPending);
      expect(paymentStatusLabel(_en, 'failed', method: 'sadad'), _en.paymentStatusFailed);
      expect(paymentStatusLabel(_en, 'paid'), _en.paymentStatusPaid);
    });

    test('tones: amber while it needs the customer, blue while checked, green when paid, red after a rejection', () {
      expect(paymentStatusTone('pending', method: 'fawran'), StatusTone.warning);
      expect(paymentStatusTone('processing', fawran: info('awaiting_verification')), StatusTone.info);
      expect(paymentStatusTone('paid', fawran: info('verified')), StatusTone.success);
      expect(paymentStatusTone('failed', fawran: info('rejected')), StatusTone.danger);
      expect(paymentStatusTone('pending', fawran: info('expired')), StatusTone.neutral);
    });

    test('every state has a title and an icon, in both languages, with no raw codes', () {
      for (final s in FawranState.values) {
        for (final l10n in [_en, _ar]) {
          final title = fawranStateTitle(l10n, s);
          expect(title, isNotEmpty);
          expect(title, isNot(contains('_')));
        }
        expect(fawranStateIcon(s), isA<IconData>());
      }
      expect(fawranStateTitle(_en, FawranState.awaitingVerification), _en.fawranVerifyingTitle);
      expect(fawranStateTitle(_en, FawranState.verified), _en.fawranVerifiedTitle);
    });

    test('the time left reads as minutes and seconds, then hours', () {
      expect(fawranTimeLeft(_en, const Duration(minutes: 29, seconds: 5)), '29:05');
      expect(fawranTimeLeft(_en, const Duration(seconds: -3)), '00:00');
      expect(fawranTimeLeft(_en, const Duration(hours: 23, minutes: 4)), _en.fawranHoursMinutes('23', '4'));
    });
  });

  group('checkout and links', () {
    test('placing the order answers a Fawran transfer, not a web page', () {
      final a = PaymentAction.fromJson({
        'payment_id': 'p1',
        'method': 'fawran',
        'status': 'pending',
        'action': 'fawran_transfer',
      });
      expect(a.isFawranTransfer, isTrue);
      expect(a.requiresRedirect, isFalse);
      final card = PaymentAction.fromJson({
        'payment_id': 'p2',
        'method': 'sadad',
        'status': 'pending',
        'action': 'redirect',
        'redirect_url': 'https://pay.test/x',
      });
      expect(card.isFawranTransfer, isFalse);
      expect(PaymentMethod.values.map((m) => m.api), contains('fawran'));
    });

    test('a Fawran total outside its limits says why, with the numbers', () {
      const total = Money(amount: '8200.00', currency: 'QAR', formatted: 'QAR 8,200.00');
      final over = paymentReasonOf(
        PaymentOption.fromJson({
          'code': 'fawran',
          'available': false,
          'reason': 'outside_limits',
          'limits': {'min': null, 'max': '5000.00'},
        }),
        total: total,
      );
      expect(over.kind, PaymentReasonKind.fawranMax);
      final text = paymentReasonText(_en, over);
      expect(text, contains('5000.00'));
      expect(text, contains('8,200.00'));
      expect(text, isNot(contains('outside_limits')));
      final arabic = paymentReasonText(_ar, over);
      expect(arabic, isNot(contains('{')));
    });

    test('the Fawran page of an order is a link the app opens', () {
      expect(DeepLinks.fromString('albahar://orders/o1/fawran'), '/orders/o1/fawran');
      expect(DeepLinks.fromString('https://albahar.qa/app/orders/o1/fawran'), '/orders/o1/fawran');
      expect(notificationLocation({'event': 'order.fawran_verified', 'order_id': 'o1'}), '/orders/o1');
      expect(notificationLocation({'event': 'order.fawran_rejected', 'order_id': 'o1'}), '/orders/o1');
    });
  });
}

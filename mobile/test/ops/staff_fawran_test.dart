// The branch staff's Fawran transfer checks: reading the reports, the way in (only for people who check transfers, never in the driver
// app), the lists, and "Confirm payment" / "Reject transfer" with their safety catches.
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/ops/driver/driver_home.dart';
import 'package:albahar_customer/ops/ops_models.dart';
import 'package:albahar_customer/ops/slide_to_confirm.dart';
import 'package:albahar_customer/ops/staff/fawran/fawran_payment_models.dart';
import 'package:albahar_customer/ops/staff/fawran/fawran_transfer_models.dart';
import 'package:albahar_customer/ops/staff/staff_home.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'ops_test_kit.dart';
import 'staff_test_kit.dart';

const _phone = Variant('390x844 en', Size(390, 844), kEn);

Map<String, dynamic> transferJson({
  String id = 't1',
  String number = 'AB100024',
  String status = 'submitted',
  Object? expected = '39.00',
  Object? reported = '39.00',
  bool? matches,
  int? waiting = 12,
  Object? duplicate,
  int attempt = 1,
  String? receipt,
  List<Map<String, dynamic>>? earlier,
  Map<String, dynamic> extra = const {},
}) => {
  'id': id,
  'order': {'id': 'o-$id', 'number': number, 'customer_name': 'Mariam Al-Kuwari', 'customer_phone': '+97455001122'},
  'branch': {'id': 'b1', 'code': 'MKH', 'name': 'Al Markhiya Main Branch'},
  'expected_amount': expected,
  'reported_amount': reported,
  'amount_matches': ?matches,
  'sender_name': 'Mariam K',
  'sender_account_hint': '4321',
  'sender_bank': 'QNB',
  'bank_reference': 'FT-2611-0042',
  'sent_at': '2026-11-02T15:40:00+03:00',
  'waiting_minutes': waiting,
  'receipt_url': receipt,
  'duplicate_reference': duplicate,
  'attempt': attempt,
  'status': status,
  'earlier_reports': ?earlier,
  ...extra,
};

FawranTransfer _t({
  String id = 't1',
  String number = 'AB100024',
  Object? reported = '39.00',
  int? waiting = 12,
  Object? duplicate,
  int attempt = 1,
}) => FawranTransfer.fromJson(
  transferJson(id: id, number: number, reported: reported, waiting: waiting, duplicate: duplicate, attempt: attempt),
);

FakeOps _repo({List<FawranTransfer>? waiting, List<String> perms = const ['*'], Map<String, bool>? can}) => FakeOps()
  ..perms = perms
  ..overviewData = staffOverview(can: can)
  ..fawranLists = {
    FawranTransferStatus.submitted: waiting ?? [_t()],
  };

Future<void> _home(WidgetTester tester, FakeOps repo, {Variant variant = _phone}) async {
  useVariant(tester, variant);
  await tester.pumpWidget(opsHost(const StaffHome(), repo, variant: variant, role: OpsRole.staff));
  await settle(tester);
}

Future<void> _tap(WidgetTester tester, Finder f) async {
  await tester.ensureVisible(f);
  await tester.pump();
  await tester.tap(f);
  await settle(tester);
}

/// From the staff home: the transfers to check, then the first report's page.
Future<void> _openReport(WidgetTester tester, {String id = 't1'}) async {
  await _tap(tester, find.byKey(const ValueKey('staff-fawran')));
  await _tap(tester, find.byKey(ValueKey('fawran-transfer-$id')));
}

FilledButton _button(WidgetTester tester, String key) => tester.widget<FilledButton>(find.byKey(ValueKey(key)));

void main() {
  group('a transfer report', () {
    test('reads every field of the contract', () {
      final t = FawranTransfer.fromJson(
        transferJson(
          matches: true,
          duplicate: {'order_number': 'AB100011', 'status': 'verified'},
          attempt: 2,
          receipt: 'https://files.test/r/t1?signature=x',
          extra: {'submitted_at': '2026-11-02T15:45:00+03:00'},
          earlier: [
            transferJson(id: 't0', status: 'rejected', reported: '30.00', attempt: 1)
              ..['reject_reason'] = 'wrong_amount'
              ..['review_note'] = 'Only 30 arrived',
          ],
        ),
      );
      expect(t.id, 't1');
      expect(t.orderId, 'o-t1');
      expect(t.orderNumber, 'AB100024');
      expect(t.customerName, 'Mariam Al-Kuwari');
      expect(t.customerPhone, '+97455001122');
      expect(t.branchId, 'b1');
      expect(t.branchCode, 'MKH');
      expect(t.branchName, 'Al Markhiya Main Branch');
      expect(t.expectedAmount, '39.00');
      expect(t.reportedAmount, '39.00');
      expect(t.matches, isTrue);
      expect(t.senderName, 'Mariam K');
      expect(t.senderAccountHint, '4321');
      expect(t.senderBank, 'QNB');
      expect(t.bankReference, 'FT-2611-0042');
      expect(t.sentAt, DateTime.parse('2026-11-02T15:40:00+03:00'));
      expect(t.submittedAt, DateTime.parse('2026-11-02T15:45:00+03:00'));
      expect(t.waitingMinutes, 12);
      expect(t.receiptUrl, 'https://files.test/r/t1?signature=x');
      expect(t.duplicate!.orderNumber, 'AB100011');
      expect(t.duplicate!.status, 'verified');
      expect(t.attempt, 2);
      expect(t.waiting, isTrue);
      expect(t.earlier, hasLength(1));
      expect(t.earlier.single.rejectReason, 'wrong_amount');
      expect(t.earlier.single.reviewNote, 'Only 30 arrived');
      expect(t.earlier.single.reportedShort, isTrue);
    });

    test('survives nulls and missing keys', () {
      final t = FawranTransfer.fromJson({
        'id': 't9',
        'order': null,
        'branch': null,
        'expected_amount': null,
        'reported_amount': null,
        'sender_name': null,
        'sender_account_hint': null,
        'sender_bank': '',
        'bank_reference': null,
        'sent_at': null,
        'submitted_at': null,
        'waiting_minutes': null,
        'receipt_url': null,
        'duplicate_reference': null,
        'attempt': null,
        'status': null,
      });
      expect(t.id, 't9');
      expect(t.orderNumber, '');
      expect(t.customerName, isNull);
      expect(t.branchId, isNull);
      expect(t.expectedAmount, isNull);
      expect(t.reportedAmount, isNull);
      expect(t.matches, isFalse);
      expect(t.reportedShort, isFalse);
      expect(t.senderBank, isNull, reason: 'an empty string is nothing');
      expect(t.receiptUrl, isNull);
      expect(t.duplicate, isNull);
      expect(t.attempt, 1);
      expect(t.status, 'submitted');
      expect(t.earlier, isEmpty);
      expect(t.waitedMinutes(DateTime.now()), 0);
    });

    test('amounts come as text, numbers or money objects; the match is worked out when the server does not say', () {
      final money = FawranTransfer.fromJson(
        transferJson(expected: {'amount': '39.00', 'currency': 'QAR', 'formatted': 'QAR 39.00'}, reported: 30),
      );
      expect(money.expectedAmount, '39.00');
      expect(money.reportedAmount, '30.00');
      expect(money.matches, isFalse);
      expect(money.reportedShort, isTrue);
      final over = FawranTransfer.fromJson(transferJson(reported: '45.5'));
      expect(over.matches, isFalse);
      expect(over.reportedShort, isFalse);
      expect(FawranTransfer.fromJson(transferJson(reported: 39)).matches, isTrue);
      expect(
        FawranTransfer.fromJson(transferJson(reported: '30', matches: true)).matches,
        isTrue,
        reason: 'the server wins',
      );
      final nested = FawranTransfer.fromJson({
        'id': 'x',
        'order': {
          'id': 'o',
          'number': 'N1',
          'customer': {'name': 'Hamad', 'phone': '+974 5000 0000'},
        },
      });
      expect(nested.customerName, 'Hamad');
      expect(nested.customerPhone, '+974 5000 0000');
    });

    test('how long it waited: from the report time when known, and when it turns amber and red', () {
      final now = DateTime.parse('2026-11-02T14:00:00Z');
      final t = FawranTransfer.fromJson(transferJson(extra: {'submitted_at': '2026-11-02T13:15:00Z'}));
      expect(t.waitedMinutes(now), 45);
      expect(FawranTransfer.fromJson(transferJson(waiting: 7)).waitedMinutes(now), 7);
      expect(FawranWait.of(0), FawranWait.calm);
      expect(FawranWait.of(29), FawranWait.calm);
      expect(FawranWait.of(30), FawranWait.warn);
      expect(FawranWait.of(119), FawranWait.warn);
      expect(FawranWait.of(120), FawranWait.alert);
      expect(FawranTransferStatus.parse('verified'), FawranTransferStatus.verified);
      expect(FawranTransferStatus.parse('nope'), isNull);
      expect(kFawranRejectReasons, ['not_received', 'wrong_amount', 'wrong_reference', 'unreadable_receipt', 'other']);
    });
  });

  group('the way in', () {
    testWidgets('people who check transfers see how many wait, for their branch', (tester) async {
      final repo = _repo(
        waiting: [
          _t(),
          _t(id: 't2', number: 'AB100025'),
        ],
      );
      await _home(tester, repo);
      expect(find.byKey(const ValueKey('staff-fawran')), findsOneWidget);
      expect(find.descendant(of: find.byKey(const ValueKey('staff-fawran')), matching: find.text('2')), findsOneWidget);
      expect(find.text('Fawran to check'), findsOneWidget);
      expect(repo.fawranBranches, contains('b1'));
      expect(tester.takeException(), isNull);
    });

    testWidgets('is hidden, and nothing is read, without the right to verify transfers', (tester) async {
      final repo = _repo(perms: const ['orders.view'], can: const {'payments.verify_transfer': false});
      await _home(tester, repo);
      expect(find.byKey(const ValueKey('staff-fawran')), findsNothing);
      expect(find.text('Fawran to check'), findsNothing);
      expect(repo.fawranLoads, 0);
    });

    testWidgets('the branch\'s own rights win over the account\'s list', (tester) async {
      final repo = _repo(can: const {'payments.verify_transfer': false});
      await _home(tester, repo);
      expect(find.byKey(const ValueKey('staff-fawran')), findsNothing);
      final allowed = _repo(perms: const ['orders.view'], can: const {'payments.verify_transfer': true});
      await _home(tester, allowed);
      expect(find.byKey(const ValueKey('staff-fawran')), findsOneWidget);
    });

    testWidgets('the driver app has none of it', (tester) async {
      final repo = _repo();
      useVariant(tester, _phone);
      await tester.pumpWidget(opsHost(const DriverHome(), repo, variant: _phone));
      await settle(tester);
      expect(find.byKey(const ValueKey('staff-fawran')), findsNothing);
      expect(find.text('Fawran to check'), findsNothing);
      expect(repo.fawranLoads, 0);
    });

    testWidgets('fits a small phone in Arabic with large text', (tester) async {
      const v = Variant('320 ar 1.3x', Size(320, 640), kAr, scale: 1.3);
      await _home(tester, _repo(), variant: v);
      expect(find.byKey(const ValueKey('staff-fawran')), findsOneWidget);
      expect(find.text('فوران للتحقق'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });

  group('the lists', () {
    testWidgets('each report shows the order, both amounts with whether they match, the sender and the wait', (
      tester,
    ) async {
      final repo = _repo(
        waiting: [
          _t(),
          _t(id: 't2', number: 'AB100031', reported: '30.00', waiting: 45, attempt: 2),
          _t(
            id: 't3',
            number: 'AB100032',
            reported: '50.00',
            waiting: 150,
            duplicate: {'order_number': 'AB100011', 'status': 'verified'},
          ),
        ],
      );
      await _home(tester, repo);
      await _tap(tester, find.byKey(const ValueKey('staff-fawran')));
      expect(find.text('Fawran transfers'), findsOneWidget);
      expect(find.text('To check (3)'), findsOneWidget);
      expect(find.text('AB100024'), findsOneWidget);
      expect(find.text('Amount matches'), findsOneWidget);
      expect(find.text('Less than the total'), findsOneWidget);
      expect(find.text('Amount differs'), findsOneWidget);
      expect(find.text('Report 2'), findsOneWidget);
      expect(find.text('Waiting 12 min'), findsOneWidget);
      expect(find.text('Waiting 45 min'), findsOneWidget);
      expect(find.text('Waiting 2 h 30 min'), findsOneWidget);
      expect(find.textContaining('already used on order AB100011'), findsOneWidget);
      expect(find.textContaining('Mariam K · ••4321 · QNB'), findsWidgets);
      expect(find.textContaining('QAR 39.00'), findsWidgets);
      expect(tester.takeException(), isNull);
    });

    testWidgets('an empty list says what will appear there', (tester) async {
      await _home(tester, _repo(waiting: const []));
      await _tap(tester, find.byKey(const ValueKey('staff-fawran')));
      expect(find.text('No transfers to check'), findsOneWidget);
      await _tap(tester, find.byKey(const ValueKey('fawran-tab-verified')));
      expect(find.text('No confirmed transfers yet'), findsOneWidget);
    });
  });

  group('confirming a payment', () {
    testWidgets('cannot be sent until the bank account was checked; then sends the amount and the confirmation', (
      tester,
    ) async {
      final repo = _repo();
      await _home(tester, repo);
      await _openReport(tester);
      expect(find.text('Mariam Al-Kuwari'), findsOneWidget);
      expect(find.text('FT-2611-0042'), findsOneWidget);
      await tester.scrollUntilVisible(
        find.text('No receipt was attached.'),
        200,
        scrollable: find.descendant(of: find.byType(ListView), matching: find.byType(Scrollable)).last,
      );
      expect(find.text('No receipt was attached.'), findsOneWidget);
      await _tap(tester, find.byKey(const ValueKey('fawran-open-verify')));
      expect(find.text('I checked the bank account and the money arrived'), findsOneWidget);
      expect(_button(tester, 'fawran-verify-submit').onPressed, isNull, reason: 'the box is not ticked yet');
      await tester.tap(find.byKey(const ValueKey('fawran-verify-submit')), warnIfMissed: false);
      await settle(tester);
      expect(repo.fawranVerifications, isEmpty);

      await _tap(tester, find.byKey(const ValueKey('fawran-checked-bank')));
      expect(_button(tester, 'fawran-verify-submit').onPressed, isNotNull);
      await tester.enterText(find.byKey(const ValueKey('fawran-verify-note')), 'Seen in QNB statement');
      await _tap(tester, find.byKey(const ValueKey('fawran-verify-submit')));
      expect(repo.fawranVerifications, hasLength(1));
      expect(repo.fawranVerifications.single.id, 't1');
      expect(repo.fawranVerifications.single.received, '39.00');
      expect(repo.fawranVerifications.single.note, 'Seen in QNB statement');
      expect(find.text('Payment confirmed. The customer was told.'), findsOneWidget);
      expect(find.byKey(const ValueKey('fawran-open-verify')), findsNothing, reason: 'back on the list');
    });

    testWidgets('less than the order total cannot be confirmed, and says what to do instead', (tester) async {
      final repo = _repo();
      await _home(tester, repo);
      await _openReport(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-open-verify')));
      await _tap(tester, find.byKey(const ValueKey('fawran-checked-bank')));
      await tester.enterText(find.byKey(const ValueKey('fawran-received-amount')), '30');
      await settle(tester);
      expect(find.textContaining('Less than the order total (QAR 39.00)'), findsOneWidget);
      expect(_button(tester, 'fawran-verify-submit').onPressed, isNull);
      await tester.enterText(find.byKey(const ValueKey('fawran-received-amount')), '45');
      await settle(tester);
      expect(find.textContaining('a refund of the difference is flagged'), findsOneWidget);
      expect(_button(tester, 'fawran-verify-submit').onPressed, isNotNull);
    });

    testWidgets('the server\'s "amount short" is explained under the amount', (tester) async {
      final repo = _repo()
        ..fawranDecideError = apiError(ApiErrorKind.validation, 422, code: 'fawran_amount_short', message: 'Short');
      await _home(tester, repo);
      await _openReport(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-open-verify')));
      await _tap(tester, find.byKey(const ValueKey('fawran-checked-bank')));
      await _tap(tester, find.byKey(const ValueKey('fawran-verify-submit')));
      expect(repo.fawranVerifications, hasLength(1));
      expect(find.textContaining('Less than the order total'), findsOneWidget);
      expect(find.byKey(const ValueKey('fawran-verify-submit')), findsOneWidget, reason: 'the form stays open');
    });

    testWidgets('a colleague who decided first is named, and the page shows their decision', (tester) async {
      final repo = _repo()
        ..fawranDecideError = const ApiException(
          kind: ApiErrorKind.conflict,
          statusCode: 409,
          code: 'fawran_already_decided',
          context: {
            'reviewed_by': {'name': 'Mona'},
          },
        );
      await _home(tester, repo);
      await _openReport(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-open-verify')));
      await _tap(tester, find.byKey(const ValueKey('fawran-checked-bank')));
      // Meanwhile Mona confirmed it from another phone.
      repo.fawranLists = {
        FawranTransferStatus.verified: [
          FawranTransfer.fromJson(
            transferJson(
              status: 'verified',
              waiting: null,
              extra: {
                'received_amount': '39.00',
                'reviewed_by': {'name': 'Mona'},
                'reviewed_at': '2026-11-02T16:00:00+03:00',
              },
            ),
          ),
        ],
      };
      final reads = repo.fawranDetailLoads;
      await _tap(tester, find.byKey(const ValueKey('fawran-verify-submit')));
      expect(find.text('Mona already decided this transfer. The list was refreshed.'), findsOneWidget);
      expect(find.byKey(const ValueKey('fawran-verify-submit')), findsNothing, reason: 'the form closed');
      expect(repo.fawranDetailLoads, greaterThan(reads), reason: 'the report was read again');
      expect(find.byKey(const ValueKey('fawran-open-verify')), findsNothing, reason: 'nothing left to decide');
      expect(find.text('Confirmed'), findsWidgets);
    });

    testWidgets('with the slide style, the slide stays off until the box is ticked', (tester) async {
      final repo = _repo()..style = OpsStatusStyle.slide;
      await _home(tester, repo);
      await _openReport(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-open-verify')));
      final slide = find.byKey(const ValueKey('fawran-verify-slide'));
      expect(slide, findsOneWidget);
      expect(tester.widget<SlideToConfirm>(slide).enabled, isFalse);
      await _tap(tester, find.byKey(const ValueKey('fawran-checked-bank')));
      expect(tester.widget<SlideToConfirm>(slide).enabled, isTrue);
      await tester.drag(find.descendant(of: slide, matching: find.byKey(slideThumbKey)), const Offset(320, 0));
      await settle(tester);
      expect(repo.fawranVerifications, hasLength(1));
    });
  });

  group('rejecting a transfer', () {
    testWidgets('"Other reason" needs a note; the reason and the note are sent', (tester) async {
      final repo = _repo();
      await _home(tester, repo);
      await _openReport(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-open-reject')));
      expect(find.text('The money did not arrive'), findsOneWidget);
      expect(_button(tester, 'fawran-reject-submit').onPressed, isNull, reason: 'no reason chosen yet');
      await _tap(tester, find.byKey(const ValueKey('fawran-reason-other')));
      await _tap(tester, find.byKey(const ValueKey('fawran-reject-submit')));
      expect(repo.fawranRejections, isEmpty);
      expect(find.text('Write a short note for the customer.'), findsOneWidget);
      await tester.enterText(find.byKey(const ValueKey('fawran-reject-note')), 'Transfer came from another account');
      await _tap(tester, find.byKey(const ValueKey('fawran-reject-submit')));
      expect(repo.fawranRejections, hasLength(1));
      expect(repo.fawranRejections.single.reason, 'other');
      expect(repo.fawranRejections.single.note, 'Transfer came from another account');
      expect(find.text('Transfer rejected. The customer was told.'), findsOneWidget);
    });

    testWidgets('not received: one question switches the order to cash on delivery, with the reason as its note', (
      tester,
    ) async {
      final repo = _repo()
        ..orderPayments['o-t1'] = const OrderPayment(
          orderId: 'o-t1',
          number: 'AB100024',
          paymentMethod: 'fawran',
          changeTo: [
            PaymentChangeOption(method: 'cod', available: true),
            PaymentChangeOption(method: 'pay_at_pickup', reason: 'wrong_kind'),
          ],
        );
      await _home(tester, repo);
      await _openReport(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-open-reject')));
      await _tap(tester, find.byKey(const ValueKey('fawran-reason-not_received')));
      await _tap(tester, find.byKey(const ValueKey('fawran-reject-submit')));
      expect(repo.fawranRejections, hasLength(1));
      expect(find.text('Switch order #AB100024 to cash on delivery?'), findsOneWidget);
      await _tap(tester, find.text('Switch to cash on delivery'));
      expect(repo.methodChanges.single.orderId, 'o-t1');
      expect(repo.methodChanges.single.method, 'cod');
      expect(repo.methodChanges.single.note, 'Fawran transfer not received');
      expect(find.byKey(const ValueKey('fawran-open-reject')), findsNothing, reason: 'the report page closed');
    });

    testWidgets('not received, "Keep Fawran": nothing is switched', (tester) async {
      final repo = _repo()
        ..orderPayments['o-t1'] = const OrderPayment(
          orderId: 'o-t1',
          number: 'AB100024',
          paymentMethod: 'fawran',
          changeTo: [PaymentChangeOption(method: 'cod', available: true)],
        );
      await _home(tester, repo);
      await _openReport(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-open-reject')));
      await _tap(tester, find.byKey(const ValueKey('fawran-reason-not_received')));
      await _tap(tester, find.byKey(const ValueKey('fawran-reject-submit')));
      await _tap(tester, find.text('Keep Fawran'));
      expect(repo.methodChanges, isEmpty);
    });

    testWidgets('not received, and the order offers no cash method: the page just closes, as before', (tester) async {
      final quiet = _repo(
        waiting: [_t(id: 't2', number: 'AB100025')],
      );
      await _home(tester, quiet);
      await _openReport(tester, id: 't2');
      await _tap(tester, find.byKey(const ValueKey('fawran-open-reject')));
      await _tap(tester, find.byKey(const ValueKey('fawran-reason-not_received')));
      await _tap(tester, find.byKey(const ValueKey('fawran-reject-submit')));
      expect(quiet.fawranRejections, hasLength(1));
      expect(find.text('Keep Fawran'), findsNothing);
      expect(quiet.methodChanges, isEmpty);
    });

    testWidgets('a short transfer starts on "Wrong amount"', (tester) async {
      final repo = _repo(waiting: [_t(reported: '30.00')]);
      await _home(tester, repo);
      await _openReport(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-open-reject')));
      await _tap(tester, find.byKey(const ValueKey('fawran-reject-submit')));
      expect(repo.fawranRejections.single.reason, 'wrong_amount');
    });
  });

  group('orders waiting for their payment', () {
    test('the home counts read how many wait, zero from an older server', () {
      expect(staffOverview(awaitingPayment: 3).awaitingPayment, 3);
      expect(staffOverview().awaitingPayment, 0);
    });

    testWidgets('the orders screen says how many wait; a person who may confirm opens the Fawran lists from it', (
      tester,
    ) async {
      final repo = _repo()..overviewData = staffOverview(fresh: 0, ready: 0, awaitingPayment: 2);
      await _home(tester, repo);
      expect(find.text('2 orders are waiting for their Fawran payment'), findsOneWidget);
      expect(
        find.text('Check the bank account, then confirm the payment or switch the order to cash.'),
        findsOneWidget,
      );
      await _tap(tester, find.byKey(const ValueKey('staff-awaiting-payment')));
      expect(find.byKey(const ValueKey('fawran-tab-awaiting')), findsOneWidget, reason: 'the Fawran lists opened');
    });

    testWidgets('a person without the Fawran right reads that the orders come once paid; nothing opens', (
      tester,
    ) async {
      final repo = _repo(perms: const ['orders.view', 'orders.edit'])
        ..overviewData = staffOverview(fresh: 0, ready: 0, awaitingPayment: 1);
      await _home(tester, repo);
      expect(find.text('1 order is waiting for its Fawran payment'), findsOneWidget);
      expect(find.text('They join New as soon as the payment is confirmed.'), findsOneWidget);
      await _tap(tester, find.byKey(const ValueKey('staff-awaiting-payment')));
      expect(find.byKey(const ValueKey('fawran-tab-awaiting')), findsNothing);
    });

    testWidgets('nothing is shown when none wait', (tester) async {
      final repo = _repo()..overviewData = staffOverview(awaitingPayment: 0);
      await _home(tester, repo);
      expect(find.byKey(const ValueKey('staff-awaiting-payment')), findsNothing);
    });

    testWidgets('Arabic', (tester) async {
      final repo = _repo()..overviewData = staffOverview(fresh: 0, ready: 0, awaitingPayment: 2);
      await _home(tester, repo, variant: variants.firstWhere((v) => v.locale == kAr));
      expect(tester.takeException(), isNull);
      expect(find.text('2 طلبات بانتظار تأكيد دفع فوران'), findsOneWidget);
    });
  });

  group('Arabic and every size', () {
    for (final v in variants) {
      testWidgets('the list, a report and the confirm form lay out: ${v.name}', (tester) async {
        final repo = _repo(
          waiting: [
            _t(duplicate: {'order_number': 'AB100011', 'status': 'verified'}, attempt: 2, waiting: 150),
          ],
        );
        await _home(tester, repo, variant: v);
        await _openReport(tester);
        expect(tester.takeException(), isNull);
        await _tap(tester, find.byKey(const ValueKey('fawran-open-verify')));
        await _tap(tester, find.byKey(const ValueKey('fawran-checked-bank')));
        expect(tester.takeException(), isNull);
        if (v.locale == kAr) {
          expect(find.text('تحققت من الحساب البنكي ووصل المبلغ'), findsOneWidget);
          expect(find.textContaining('Fawran'), findsNothing);
        }
      });
    }
  });
}

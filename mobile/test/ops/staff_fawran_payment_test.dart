// The branch staff's payment actions on an order: the orders awaiting a Fawran payment, confirming a payment the customer did not report,
// switching between Fawran and cash, the way in from an order's window, and the wire format of the four endpoints.
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/ops/ops_models.dart';
import 'package:albahar_customer/ops/ops_repository.dart';
import 'package:albahar_customer/ops/ops_strings.dart';
import 'package:albahar_customer/ops/slide_to_confirm.dart';
import 'package:albahar_customer/ops/staff/fawran/fawran_payment_models.dart';
import 'package:albahar_customer/ops/staff/fawran/fawran_staff_strings.dart';
import 'package:albahar_customer/ops/staff/fawran/fawran_transfer_models.dart';
import 'package:albahar_customer/ops/staff/fawran/staff_fawran.dart';
import 'package:albahar_customer/ops/staff/staff_home.dart';
import 'package:albahar_customer/ops/staff/staff_strings.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import '../helpers/fakes.dart' hide error, page;
import '../helpers/fakes.dart' as wire show error, page;
import 'ops_test_kit.dart';
import 'staff_test_kit.dart';

const _phone = Variant('390x844 en', Size(390, 844), kEn);

Map<String, dynamic> _money(String amount) => {'amount': amount, 'currency': 'QAR', 'formatted': 'QAR $amount'};

Map<String, dynamic> awaitingJson({
  String id = 'o1',
  String number = 'AB100040',
  String type = 'delivery',
  String status = 'pending_payment',
  Object? due,
  int? waiting = 12,
  String? payBy,
  Map<String, dynamic>? rejection,
}) => {
  'id': id,
  'number': number,
  'status': status,
  'payment_status': 'unpaid',
  'fulfillment_type': type,
  'customer_name': 'Mariam Al-Kuwari',
  'customer_phone': '+97455001122',
  'branch': {'id': 'b1', 'code': 'MKH', 'name': 'Al Markhiya Main Branch'},
  'amount_due': due ?? _money('39.00'),
  'placed_at': '2026-12-30T09:00:00Z',
  'payment_due_at': payBy,
  'waiting_minutes': waiting,
  'last_rejection': rejection,
};

FawranAwaitingOrder _awaiting({
  String id = 'o1',
  String number = 'AB100040',
  String type = 'delivery',
  String status = 'pending_payment',
  Map<String, dynamic>? rejection,
}) => FawranAwaitingOrder.fromJson(
  awaitingJson(id: id, number: number, type: type, status: status, rejection: rejection),
);

Map<String, dynamic> _option(String method, {bool available = true, String? reason, String? label}) => {
  'method': method,
  'label': null,
  'available': available,
  'reason': reason,
  'reason_label': label,
};

Map<String, dynamic> paymentJson({
  String id = 'o1',
  String number = 'AB100040',
  String method = 'fawran',
  String status = 'unpaid',
  String type = 'delivery',
  bool confirm = true,
  String? confirmReason,
  String? confirmLabel,
  String? waitingTransfer,
  List<Map<String, dynamic>>? changeTo,
  Map<String, dynamic>? payTo,
}) => {
  'order': {
    'id': id,
    'number': number,
    'status': 'pending_payment',
    'payment_status': status,
    'payment_method': method,
    'fulfillment_type': type,
    'customer_name': 'Mariam Al-Kuwari',
    'customer_phone': '+97455001122',
    'branch': {'id': 'b1', 'code': 'MKH', 'name': 'Al Markhiya Main Branch'},
  },
  'amount_due': _money('39.00'),
  'paid_total': _money('0.00'),
  'fawran': {
    'confirm': {'allowed': confirm, 'reason': confirmReason, 'reason_label': confirmLabel},
    'waiting_transfer_id': waitingTransfer,
    'pay_to':
        payTo ??
        {'mobile': '71810392', 'iban': 'QA00QNBA000000000000000000', 'account_name': 'Al Bahar', 'bank_name': 'QNB'},
  },
  'change_to':
      changeTo ??
      [
        _option('fawran', available: false, reason: 'current_method'),
        _option('cod'),
        _option('pay_at_pickup', available: false, reason: 'delivery_order', label: 'Only for pickup orders'),
      ],
};

OrderPayment _payment({
  String id = 'o1',
  String number = 'AB100040',
  String method = 'fawran',
  String status = 'unpaid',
  bool confirm = true,
  String? confirmReason,
  String? waitingTransfer,
  List<Map<String, dynamic>>? changeTo,
  Map<String, dynamic>? payTo,
}) => OrderPayment.fromJson(
  paymentJson(
    id: id,
    number: number,
    method: method,
    status: status,
    confirm: confirm,
    confirmReason: confirmReason,
    waitingTransfer: waitingTransfer,
    changeTo: changeTo,
    payTo: payTo,
  ),
);

/// A corporate account as the server writes it: no mobile number; the CR number and the IBAN, each with its label and copy value.
Map<String, dynamic> _corporatePayTo() => {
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
      'steps': ['Fawran', 'New beneficiary', 'Corporate', 'CR'],
    },
    {
      'type': 'iban',
      'label': 'IBAN',
      'value': 'QA58 DOHB 0000 1234 5678 90AB CDEF G',
      'copy': 'QA58DOHB00001234567890ABCDEFG',
      'steps': ['Fawran', 'New beneficiary', 'Corporate', 'IBAN'],
    },
  ],
};

/// A customer's waiting transfer report for order o1.
FawranTransfer _report() => FawranTransfer.fromJson({
  'id': 't1',
  'order': {'id': 'o1', 'number': 'AB100040', 'customer_name': 'Mariam Al-Kuwari'},
  'branch': {'id': 'b1', 'code': 'MKH'},
  'expected_amount': '39.00',
  'reported_amount': '39.00',
  'sender_name': 'Mariam K',
  'bank_reference': 'FT-2612-0099',
  'waiting_minutes': 4,
  'status': 'submitted',
});

FakeOps _repo({
  List<FawranAwaitingOrder>? awaiting,
  List<String> perms = const ['*'],
  Map<String, bool>? can,
  List<QueueOrder>? preparing,
}) {
  final repo = FakeOps()
    ..perms = perms
    ..overviewData = staffOverview(can: can)
    ..fawranOrderRows = awaiting ?? [_awaiting()]
    ..orderPayments['o1'] = _payment();
  if (preparing != null) repo.queues = {'preparing': preparing};
  return repo;
}

Future<void> _home(WidgetTester tester, FakeOps repo, {Variant variant = _phone}) async {
  useVariant(tester, variant);
  await tester.pumpWidget(opsHost(const StaffHome(), repo, variant: variant, role: OpsRole.staff));
  await settle(tester);
}

Future<void> _tap(WidgetTester tester, Finder f) async {
  await tester.ensureVisible(f.first);
  await tester.pump();
  await tester.tap(f.first);
  await settle(tester);
}

/// From the staff home: the Fawran screen, then its "Awaiting payment" list.
Future<void> _openAwaiting(WidgetTester tester) async {
  await _tap(tester, find.byKey(const ValueKey('staff-fawran')));
  await _tap(tester, find.byKey(const ValueKey('fawran-tab-awaiting')));
}

FilledButton _filled(WidgetTester tester, String key) => tester.widget<FilledButton>(find.byKey(ValueKey(key)));

Finder _inDialog(Finder f) => find.descendant(of: find.byType(AlertDialog), matching: f);

void main() {
  group('the contract', () {
    test('an order awaiting payment reads every field', () {
      final o = FawranAwaitingOrder.fromJson(
        awaitingJson(
          type: 'pickup',
          status: 'preparing',
          payBy: '2026-12-30T21:00:00Z',
          rejection: {'reason': 'wrong_amount', 'reason_label': 'Wrong amount', 'at': '2026-12-30T10:00:00Z'},
        ),
      );
      expect(o.id, 'o1');
      expect(o.number, 'AB100040');
      expect(o.status, 'preparing');
      expect(o.paymentStatus, 'unpaid');
      expect(o.isPickup, isTrue);
      expect(o.cashMethod, 'pay_at_pickup');
      expect(o.inPreparation, isTrue);
      expect(o.customerName, 'Mariam Al-Kuwari');
      expect(o.customerPhone, '+97455001122');
      expect(o.branchId, 'b1');
      expect(o.branchCode, 'MKH');
      expect(o.branchName, 'Al Markhiya Main Branch');
      expect(o.amountDue, '39.00');
      expect(o.currency, 'QAR');
      expect(o.placedAt, DateTime.parse('2026-12-30T09:00:00Z'));
      expect(o.paymentDueAt, DateTime.parse('2026-12-30T21:00:00Z'));
      expect(o.waitingMinutes, 12);
      expect(o.waitedMinutes(DateTime.parse('2026-12-30T12:00:00Z')), 12, reason: "the server's count wins");
      expect(o.lastRejection!.reason, 'wrong_amount');
      expect(o.lastRejection!.reasonLabel, 'Wrong amount');
      expect(o.lastRejection!.at, DateTime.parse('2026-12-30T10:00:00Z'));
      expect(o.payTimePassed(DateTime.parse('2026-12-30T20:59:00Z')), isFalse);
      expect(o.payTimePassed(DateTime.parse('2026-12-30T21:00:00Z')), isTrue);
    });

    test('an order awaiting payment survives nulls and missing keys', () {
      final o = FawranAwaitingOrder.fromJson({
        'id': 'o9',
        'number': null,
        'branch': null,
        'amount_due': null,
        'customer_name': '',
        'fulfillment_type': null,
        'placed_at': null,
        'payment_due_at': null,
        'waiting_minutes': null,
        'last_rejection': null,
      });
      expect(o.id, 'o9');
      expect(o.number, '');
      expect(o.fulfillmentType, 'delivery');
      expect(o.cashMethod, 'cod');
      expect(o.customerName, isNull, reason: 'an empty string is nothing');
      expect(o.branchCode, isNull);
      expect(o.amountDue, isNull);
      expect(o.paymentDueAt, isNull);
      expect(o.lastRejection, isNull);
      expect(o.inPreparation, isFalse);
      expect(o.waitedMinutes(DateTime.now()), 0);
      expect(o.payTimePassed(DateTime.now()), isFalse);
      // Numbers and plain text are amounts too; the wait is worked out from the time it was placed.
      final plain = FawranAwaitingOrder.fromJson({
        'id': 'o8',
        'amount_due': 39.5,
        'placed_at': '2026-12-30T09:00:00Z',
        'last_rejection': {'reason': null, 'reason_label': ''},
      });
      expect(plain.amountDue, '39.50');
      expect(plain.waitedMinutes(DateTime.parse('2026-12-30T09:45:00Z')), 45);
      expect(plain.lastRejection, isNull, reason: 'a rejection with nothing in it is none');
    });

    test("an order's payment reads every field", () {
      final p = OrderPayment.fromJson(
        paymentJson(
          confirm: false,
          confirmReason: 'fawran_report_waiting',
          confirmLabel: 'Check the report',
          waitingTransfer: 't1',
        ),
      );
      expect(p.orderId, 'o1');
      expect(p.number, 'AB100040');
      expect(p.status, 'pending_payment');
      expect(p.paymentStatus, 'unpaid');
      expect(p.paymentMethod, 'fawran');
      expect(p.isFawran, isTrue);
      expect(p.isPaid, isFalse);
      expect(p.isPickup, isFalse);
      expect(p.customerName, 'Mariam Al-Kuwari');
      expect(p.branchCode, 'MKH');
      expect(p.amountDue, '39.00');
      expect(p.paidTotal, '0.00');
      expect(p.confirm.allowed, isFalse);
      expect(p.confirm.reason, 'fawran_report_waiting');
      expect(p.confirm.reasonLabel, 'Check the report');
      expect(p.waitingTransferId, 't1');
      expect(p.payTo!.mobile, '71810392');
      expect(p.payTo!.bankName, 'QNB');
      expect(p.changeTo.map((o) => o.method), ['fawran', 'cod', 'pay_at_pickup']);
      expect(p.optionFor('cod')!.available, isTrue);
      expect(p.optionFor('cod')!.isCash, isTrue);
      expect(p.optionFor('pay_at_pickup')!.available, isFalse);
      expect(p.optionFor('pay_at_pickup')!.reason, 'delivery_order');
      expect(p.optionFor('pay_at_pickup')!.reasonLabel, 'Only for pickup orders');
      expect(p.optionFor('card'), isNull);
    });

    test("an order's payment reads every way to reach the account, or builds them from an older server's fields", () {
      final corporate = OrderPayment.fromJson(paymentJson(payTo: _corporatePayTo())).payTo!;
      expect(corporate.accountType, 'corporate');
      expect(corporate.mobile, isNull);
      expect(corporate.methods.map((m) => m.type), ['cr', 'iban']);
      expect(corporate.methods.first.label, 'CR number');
      expect(corporate.methods.first.copy, '12345');
      expect(corporate.methods.last.value, 'QA58 DOHB 0000 1234 5678 90AB CDEF G');
      expect(corporate.methods.last.copy, 'QA58DOHB00001234567890ABCDEFG');

      final older = _payment().payTo!;
      expect(older.accountType, 'individual');
      expect(older.methods.map((m) => m.type), ['mobile', 'iban']);
      expect(older.methods.map((m) => m.label), ['', ''], reason: 'the screen names them');
      expect(older.methods.first.value, '71810392');
      expect(older.methods.first.copy, '71810392', reason: 'copied as shown, as before the list');
      expect(older.methods.last.copy, 'QA00QNBA000000000000000000');

      final aliasKey = OrderPayment.fromJson(paymentJson(payTo: {'alias_mobile': '+974 5555 1234'})).payTo!;
      expect(aliasKey.methods.single.value, '+974 5555 1234');
      expect(
        OrderPayment.fromJson(paymentJson(payTo: {'methods': <Object?>[]})).payTo,
        isNull,
        reason: 'nothing to show',
      );
    });

    test("an order's payment survives nulls and missing keys", () {
      final p = OrderPayment.fromJson({
        'order': null,
        'amount_due': null,
        'paid_total': null,
        'fawran': {'confirm': null, 'waiting_transfer_id': null, 'pay_to': null},
        'change_to': [
          null,
          {'method': ''},
          {'method': 'cod', 'available': null},
        ],
      });
      expect(p.orderId, '');
      expect(p.paymentMethod, '');
      expect(p.fulfillmentType, 'delivery');
      expect(p.amountDue, isNull);
      expect(p.confirm.allowed, isFalse);
      expect(p.waitingTransferId, isNull);
      expect(p.payTo, isNull);
      expect(p.changeTo.single.method, 'cod', reason: 'rows without a method are left out');
      expect(p.changeTo.single.available, isFalse);
      expect(OrderPayment.fromJson(const {}).changeTo, isEmpty);
    });

    test('the cash method follows the kind of order', () {
      expect(cashMethodFor('delivery'), 'cod');
      expect(cashMethodFor('pickup'), 'pay_at_pickup');
      expect(kStaffPaymentMethods, ['fawran', 'cod', 'pay_at_pickup']);
    });

    test('the refusals are explained in plain words', () {
      const en = OpsStrings('en');
      const ar = OpsStrings('ar');
      const waiting = ApiException(
        kind: ApiErrorKind.conflict,
        statusCode: 409,
        code: 'fawran_report_waiting',
        context: {'transfer_id': 't1'},
      );
      expect(en.errorFor(waiting), contains('already reported a transfer'));
      expect(ar.errorFor(waiting), contains('أبلغ العميل'));
      const refused = ApiException(
        kind: ApiErrorKind.conflict,
        statusCode: 409,
        code: 'payment_change_not_allowed',
        context: {'reason': 'cash_collected', 'reason_label': 'Cash was already collected'},
      );
      expect(en.errorFor(refused), 'Cash was already collected', reason: "the server's words, in the app's language");
      const bare = ApiException(
        kind: ApiErrorKind.conflict,
        statusCode: 409,
        code: 'payment_change_not_allowed',
        context: {'reason': 'cash_collected'},
      );
      expect(en.errorFor(bare), 'The payment method cannot be changed now.');
      expect(
        en.errorFor(const ApiException(kind: ApiErrorKind.conflict, statusCode: 409, code: 'fawran_order_closed')),
        contains('no longer waits for payment'),
      );
      expect(en.fawranPaymentReason('cash_collected'), 'Cash was already collected on this order');
      expect(en.fawranPaymentReason('unknown'), 'Not possible right now');
      expect(ar.fawranPaymentReason('current_method'), isNot(en.fawranPaymentReason('current_method')));
    });
  });

  group('the wire', () {
    test('the list of orders awaiting payment: branch, page and size are sent; money objects are read', () async {
      final h = await TestHarness.create(
        handler: routes({
          'GET /admin/fawran-orders': (_) => wire.page(
            [awaitingJson(), awaitingJson(id: 'o2', number: 'AB100041', due: '12.5')],
            current: 1,
            last: 2,
            meta: {'per_page': 50, 'total': 51},
          ),
        }),
      );
      final read = await h.read(opsRepositoryProvider).fawranOrders(branchId: 'b1', page: 1, perPage: 50);
      final request = h.adapter.where('GET', '/admin/fawran-orders').single;
      expect(request.query['branch_id'], 'b1');
      expect(request.query['per_page'], '50');
      expect(request.query['page'], '1');
      expect(read.items.map((o) => o.number), ['AB100040', 'AB100041']);
      expect(read.items.last.amountDue, '12.50');
      expect(read.hasMore, isTrue);
      expect(read.total, 51);
    });

    test("an order's payment is read from its own address", () async {
      final h = await TestHarness.create(handler: routes({'GET /admin/orders/o1/payment': (_) => ok(paymentJson())}));
      final pay = await h.read(opsRepositoryProvider).orderPayment('o1');
      expect(pay.number, 'AB100040');
      expect(pay.confirm.allowed, isTrue);
    });

    test(
      'confirming a Fawran payment always sends the bank check, and only the optional fields that were filled',
      () async {
        final h = await TestHarness.create(
          handler: routes({
            'POST /admin/orders/o1/fawran-payment': (_) => ok(paymentJson(status: 'paid', confirm: false)),
          }),
        );
        final repo = h.read(opsRepositoryProvider);
        final pay = await repo.confirmFawranPayment('o1', receivedAmount: '39.00', bankReference: ' FT-1 ', note: '  ');
        expect(pay.isPaid, isTrue);
        final body = h.adapter.where('POST', '/admin/orders/o1/fawran-payment').single.body as Map;
        expect(body, {'received_amount': '39.00', 'confirm_checked_bank': true, 'bank_reference': 'FT-1'});
      },
    );

    test('the server\'s "report waiting" carries the report to open', () async {
      final h = await TestHarness.create(
        handler: routes({
          'POST /admin/orders/o1/fawran-payment': (_) =>
              wire.error(409, 'fawran_report_waiting', context: {'transfer_id': 't1'}),
        }),
      );
      await expectLater(
        h.read(opsRepositoryProvider).confirmFawranPayment('o1', receivedAmount: '39.00'),
        throwsA(
          isA<ApiException>()
              .having((e) => e.code, 'code', 'fawran_report_waiting')
              .having((e) => e.context['transfer_id'], 'transfer', 't1'),
        ),
      );
    });

    test('switching the method sends it with the note, and reads "changed" from the answer\'s meta', () async {
      var changed = true;
      final h = await TestHarness.create(
        handler: routes({
          'POST /admin/orders/o1/payment-method': (_) => FakeReply(200, {
            'data': paymentJson(method: 'cod', confirm: false),
            'meta': {'changed': changed},
          }),
        }),
      );
      final repo = h.read(opsRepositoryProvider);
      final first = await repo.changePaymentMethod('o1', method: 'cod', note: 'Customer asked on the phone');
      expect(first.changed, isTrue);
      expect(first.payment.paymentMethod, 'cod');
      expect(h.adapter.where('POST', '/admin/orders/o1/payment-method').single.body, {
        'method': 'cod',
        'note': 'Customer asked on the phone',
      });
      changed = false;
      final again = await repo.changePaymentMethod('o1', method: 'cod');
      expect(again.changed, isFalse, reason: 'a repeat of the same change is fine');
      expect(h.adapter.where('POST', '/admin/orders/o1/payment-method').last.body, {'method': 'cod'});
    });

    test('a refused switch keeps its reason', () async {
      final h = await TestHarness.create(
        handler: routes({
          'POST /admin/orders/o1/payment-method': (_) => wire.error(
            409,
            'payment_change_not_allowed',
            context: {'reason': 'already_paid', 'reason_label': 'The order is already paid'},
          ),
        }),
      );
      await expectLater(
        h.read(opsRepositoryProvider).changePaymentMethod('o1', method: 'cod'),
        throwsA(
          isA<ApiException>()
              .having((e) => e.code, 'code', 'payment_change_not_allowed')
              .having((e) => e.context['reason_label'], 'label', 'The order is already paid'),
        ),
      );
    });
  });

  group('awaiting payment', () {
    testWidgets(
      'each order shows its number, the customer with a call button, the branch, the amount, the wait and the way forward',
      (tester) async {
        final repo = _repo(
          awaiting: [
            FawranAwaitingOrder.fromJson(
              awaitingJson(
                payBy: '2099-12-31T21:00:00Z',
                rejection: {'reason': 'wrong_amount', 'reason_label': null, 'at': null},
              ),
            ),
            _awaiting(id: 'o2', number: 'AB100041', type: 'pickup', status: 'preparing'),
          ],
        );
        await _home(tester, repo);
        await _openAwaiting(tester);
        expect(find.text('Awaiting payment (2)'), findsOneWidget);
        expect(find.text('#AB100040'), findsOneWidget);
        expect(find.text('#AB100041'), findsOneWidget);
        expect(find.text('Mariam Al-Kuwari'), findsNWidgets(2));
        expect(find.text('+97455001122'), findsNWidgets(2));
        expect(find.byKey(const ValueKey('fawran-await-call-o1')), findsOneWidget);
        expect(find.text('MKH'), findsNWidgets(2));
        expect(find.text('Amount due'), findsNWidgets(2));
        expect(find.text('QAR 39.00'), findsNWidgets(2));
        expect(find.text('Waiting 12 min'), findsNWidgets(2));
        expect(find.byKey(const ValueKey('fawran-await-due-o1')), findsOneWidget);
        expect(find.textContaining('Pay by'), findsOneWidget);
        expect(find.text('Last transfer not confirmed: Wrong amount'), findsOneWidget);
        expect(find.text('Being prepared · hand over only after payment'), findsOneWidget);
        expect(find.text('Confirm payment'), findsNWidgets(2));
        expect(find.text('Cash on delivery'), findsOneWidget, reason: 'a delivery order');
        expect(find.text('Pay at pickup'), findsOneWidget, reason: 'a pickup order');
        expect(repo.fawranOrderReads.map((r) => r.branch), everyElement('b1'));
        expect(tester.takeException(), isNull);
      },
    );

    testWidgets('an empty list says what will appear there', (tester) async {
      await _home(tester, _repo(awaiting: const []));
      await _openAwaiting(tester);
      expect(find.text('Awaiting payment'), findsOneWidget);
      expect(find.text('No orders awaiting payment'), findsOneWidget);
    });

    testWidgets('"Load more" opens the next page and keeps the first', (tester) async {
      final repo = _repo(
        awaiting: [
          _awaiting(),
          _awaiting(id: 'o2', number: 'AB100041'),
          _awaiting(id: 'o3', number: 'AB100042'),
        ],
      )..fawranOrdersPerPage = 2;
      await _home(tester, repo);
      await _openAwaiting(tester);
      expect(find.text('Awaiting payment (3)'), findsOneWidget);
      expect(find.text('#AB100042'), findsNothing);
      await _tap(tester, find.byKey(const ValueKey('fawran-awaiting-more')));
      await tester.scrollUntilVisible(find.text('#AB100042'), 200, scrollable: find.byType(Scrollable).last);
      expect(find.byKey(const ValueKey('fawran-awaiting-more')), findsNothing, reason: 'no page left');
      expect(repo.fawranOrderReads.map((r) => r.page), containsAllInOrder([1, 1, 2]));
    });

    testWidgets('a failed read offers to try again', (tester) async {
      final repo = _repo()..fawranOrdersError = apiError(ApiErrorKind.server, 500, message: 'Down');
      await _home(tester, repo);
      await _openAwaiting(tester);
      expect(find.byType(ErrorState), findsOneWidget);
      repo.fawranOrdersError = null;
      await _tap(tester, find.descendant(of: find.byType(ErrorState), matching: find.text('Try again')));
      expect(find.text('#AB100040'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });

  group('confirming a Fawran payment', () {
    testWidgets('cannot be sent until the bank was checked and the amount covers what is due; Arabic digits work', (
      tester,
    ) async {
      final repo = _repo();
      await _home(tester, repo);
      await _openAwaiting(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-await-confirm-o1')));
      expect(find.text('Confirm Fawran payment for order #AB100040?'), findsOneWidget);
      expect(find.text('I checked the bank account and the money arrived'), findsOneWidget);
      final amount = tester.widget<TextField>(find.byKey(const ValueKey('fawran-pay-amount')));
      expect(amount.controller!.text, '39.00', reason: 'the amount due to start with');
      expect(_filled(tester, 'fawran-pay-submit').onPressed, isNull, reason: 'the box is not ticked yet');

      await _tap(tester, find.byKey(const ValueKey('fawran-pay-checked-bank')));
      expect(_filled(tester, 'fawran-pay-submit').onPressed, isNotNull);

      await tester.enterText(find.byKey(const ValueKey('fawran-pay-amount')), '٣٠');
      await settle(tester);
      expect(find.textContaining('Less than the amount due (QAR 39.00)'), findsOneWidget);
      expect(_filled(tester, 'fawran-pay-submit').onPressed, isNull);

      await tester.enterText(find.byKey(const ValueKey('fawran-pay-amount')), '٤٥');
      await settle(tester);
      expect(find.textContaining("the difference goes to the customer's wallet"), findsOneWidget);
      expect(_filled(tester, 'fawran-pay-submit').onPressed, isNotNull);

      await tester.enterText(find.byKey(const ValueKey('fawran-pay-amount')), 'abc');
      await settle(tester);
      expect(_filled(tester, 'fawran-pay-submit').onPressed, isNull, reason: 'no amount');

      await tester.enterText(find.byKey(const ValueKey('fawran-pay-amount')), '٣٩');
      await tester.enterText(find.byKey(const ValueKey('fawran-pay-reference')), 'FT-2612-٠٠٩٩');
      await tester.enterText(find.byKey(const ValueKey('fawran-pay-note')), 'Seen in QNB statement');
      await settle(tester);
      final reads = repo.fawranOrderReads.length;
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-submit')));
      expect(repo.fawranPayments, hasLength(1));
      expect(repo.fawranPayments.single.orderId, 'o1');
      expect(repo.fawranPayments.single.received, '39.00');
      expect(repo.fawranPayments.single.reference, 'FT-2612-0099');
      expect(repo.fawranPayments.single.note, 'Seen in QNB statement');
      expect(find.text('Payment confirmed. The order is paid and the customer was told.'), findsOneWidget);
      expect(find.byKey(const ValueKey('fawran-pay-submit')), findsNothing, reason: 'the form closed');
      expect(repo.fawranOrderReads.length, greaterThan(reads), reason: 'the list was read again');
    });

    testWidgets('one tap sends once', (tester) async {
      final repo = _repo();
      await _home(tester, repo);
      await _openAwaiting(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-await-confirm-o1')));
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-checked-bank')));
      await tester.tap(find.byKey(const ValueKey('fawran-pay-submit')));
      await tester.tap(find.byKey(const ValueKey('fawran-pay-submit')), warnIfMissed: false);
      await settle(tester);
      expect(repo.fawranPayments, hasLength(1));
    });

    testWidgets('the server\'s "amount short" names what is due and keeps the form', (tester) async {
      final repo = _repo()
        ..fawranPaymentError = const ApiException(
          kind: ApiErrorKind.validation,
          statusCode: 422,
          code: 'fawran_amount_short',
          context: {
            'expected': {'amount': '45.00', 'currency': 'QAR', 'formatted': 'QAR 45.00'},
          },
        );
      await _home(tester, repo);
      await _openAwaiting(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-await-confirm-o1')));
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-checked-bank')));
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-submit')));
      expect(find.textContaining('Less than the amount due (QAR 45.00)'), findsWidgets);
      expect(find.byKey(const ValueKey('fawran-pay-submit')), findsOneWidget, reason: 'the form stays open');
      expect(_filled(tester, 'fawran-pay-submit').onPressed, isNull, reason: '39 is short of 45');
    });

    testWidgets('a transfer the customer already reported is offered instead, and opens', (tester) async {
      final repo = _repo()
        ..fawranLists = {
          FawranTransferStatus.submitted: [_report()],
        }
        ..fawranPaymentError = const ApiException(
          kind: ApiErrorKind.conflict,
          statusCode: 409,
          code: 'fawran_report_waiting',
          context: {'transfer_id': 't1'},
        );
      await _home(tester, repo);
      await _openAwaiting(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-await-confirm-o1')));
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-checked-bank')));
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-submit')));
      expect(find.byKey(const ValueKey('fawran-pay-submit')), findsNothing, reason: 'the form closed');
      expect(find.text("Open the customer's transfer report?"), findsOneWidget);
      expect(find.textContaining('already reported a Fawran transfer for order #AB100040'), findsOneWidget);
      expect(
        tester.widget<TextButton>(_inDialog(find.byType(TextButton))).autofocus,
        isTrue,
        reason: 'Cancel is the default',
      );
      await _tap(tester, _inDialog(find.text('Open the report')));
      expect(find.byType(StaffFawranDetailScreen), findsOneWidget);
      expect(find.text('FT-2612-0099'), findsOneWidget);
      expect(repo.fawranDetailLoads, greaterThan(0));
    });

    testWidgets('an order that no longer waits for payment says so and nothing is recorded', (tester) async {
      final repo = _repo()
        ..fawranPaymentError = const ApiException(
          kind: ApiErrorKind.conflict,
          statusCode: 409,
          code: 'fawran_order_closed',
        );
      await _home(tester, repo);
      await _openAwaiting(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-await-confirm-o1')));
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-checked-bank')));
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-submit')));
      expect(find.byKey(const ValueKey('fawran-pay-submit')), findsNothing);
      expect(find.textContaining('no longer waits for payment'), findsOneWidget);
    });

    testWidgets('a field the server refused is shown under it', (tester) async {
      final repo = _repo()
        ..fawranPaymentError = const ApiException(
          kind: ApiErrorKind.validation,
          statusCode: 422,
          code: 'validation_failed',
          errors: {
            'bank_reference': ['The bank reference is too long.'],
          },
        );
      await _home(tester, repo);
      await _openAwaiting(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-await-confirm-o1')));
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-checked-bank')));
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-submit')));
      expect(find.text('The bank reference is too long.'), findsOneWidget);
      expect(find.byKey(const ValueKey('fawran-pay-submit')), findsOneWidget);
    });

    testWidgets('with the slide style, the slide stays off until the box is ticked', (tester) async {
      final repo = _repo()..style = OpsStatusStyle.slide;
      await _home(tester, repo);
      await _openAwaiting(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-await-confirm-o1')));
      final slide = find.byKey(const ValueKey('fawran-pay-slide'));
      expect(tester.widget<SlideToConfirm>(slide).enabled, isFalse);
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-checked-bank')));
      expect(tester.widget<SlideToConfirm>(slide).enabled, isTrue);
    });
  });

  group('switching the method', () {
    testWidgets(
      '"Cash on delivery" opens the options with cash chosen; closed ones are off with the reason; Cancel is the default',
      (tester) async {
        final repo = _repo();
        await _home(tester, repo);
        await _openAwaiting(tester);
        await _tap(tester, find.byKey(const ValueKey('fawran-await-cash-o1')));
        expect(repo.orderPaymentLoads, 1, reason: "the order's payment is read first");
        expect(find.text('Change payment method'), findsWidgets);
        expect(find.text('Payment of order #AB100040'), findsOneWidget);
        expect(find.text('Fawran bank transfer'), findsWidgets);
        final pickup = tester.widget<RadioListTile<String>>(find.byKey(const ValueKey('payment-option-pay_at_pickup')));
        expect(pickup.enabled, isFalse);
        expect(find.text('Only for pickup orders'), findsOneWidget, reason: "the server's reason");
        final fawran = tester.widget<RadioListTile<String>>(find.byKey(const ValueKey('payment-option-fawran')));
        expect(fawran.enabled, isFalse);
        expect(
          find.text('The order already pays this way'),
          findsOneWidget,
          reason: "the app's words when the server sends none",
        );
        expect(tester.widget<RadioListTile<String>>(find.byKey(const ValueKey('payment-option-cod'))).enabled, isTrue);
        expect(_filled(tester, 'payment-change-submit').onPressed, isNotNull, reason: 'cash is chosen');
        expect(
          find.descendant(
            of: find.byKey(const ValueKey('payment-change-submit')),
            matching: find.text('Switch to cash on delivery'),
          ),
          findsOneWidget,
        );

        await tester.enterText(find.byKey(const ValueKey('payment-change-note')), 'Customer will pay the driver');
        await _tap(tester, find.byKey(const ValueKey('payment-change-submit')));
        expect(find.text('Switch order #AB100040 to cash on delivery?'), findsOneWidget);
        expect(
          tester.widget<TextButton>(_inDialog(find.byType(TextButton))).autofocus,
          isTrue,
          reason: 'Cancel is the default',
        );
        await _tap(tester, _inDialog(find.text('Cancel')));
        expect(repo.methodChanges, isEmpty, reason: 'cancelled');

        await _tap(tester, find.byKey(const ValueKey('payment-change-submit')));
        await _tap(tester, _inDialog(find.text('Switch to cash on delivery')));
        expect(repo.methodChanges, hasLength(1));
        expect(repo.methodChanges.single.orderId, 'o1');
        expect(repo.methodChanges.single.method, 'cod');
        expect(repo.methodChanges.single.note, 'Customer will pay the driver');
        expect(
          find.text('Payment for order #AB100040 changed to Cash on delivery. The customer was told.'),
          findsOneWidget,
        );
        expect(find.byKey(const ValueKey('payment-change-submit')), findsNothing, reason: 'the window closed');
      },
    );

    testWidgets('a refused switch shows the reason and the options are read again', (tester) async {
      final repo = _repo()
        ..methodChangeError = const ApiException(
          kind: ApiErrorKind.conflict,
          statusCode: 409,
          code: 'payment_change_not_allowed',
          context: {'reason': 'cash_collected', 'reason_label': null},
        );
      await _home(tester, repo);
      await _openAwaiting(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-await-cash-o1')));
      await _tap(tester, find.byKey(const ValueKey('payment-change-submit')));
      await _tap(tester, _inDialog(find.text('Switch to cash on delivery')));
      expect(repo.methodChanges, hasLength(1));
      expect(find.byKey(const ValueKey('payment-change-refused')), findsOneWidget);
      expect(find.text('Cannot switch: Cash was already collected on this order'), findsOneWidget);
      expect(repo.orderPaymentLoads, 2, reason: 'what is open now is read again');
      expect(find.byKey(const ValueKey('payment-change-submit')), findsOneWidget, reason: 'the window stays');
    });

    testWidgets('a repeat of the same switch is fine and says so', (tester) async {
      final repo = _repo()..methodChanged = false;
      await _home(tester, repo);
      await _openAwaiting(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-await-cash-o1')));
      await _tap(tester, find.byKey(const ValueKey('payment-change-submit')));
      await _tap(tester, _inDialog(find.text('Switch to cash on delivery')));
      expect(find.text('Order #AB100040 is already set to Cash on delivery.'), findsOneWidget);
    });

    testWidgets('when nothing can be switched it says so and offers no button', (tester) async {
      final repo = _repo()
        ..orderPayments['o1'] = _payment(
          changeTo: [
            _option('cod', available: false, reason: 'already_paid'),
            _option('fawran', available: false, reason: 'current_method'),
          ],
        );
      await _home(tester, repo);
      await _openAwaiting(tester);
      await _tap(tester, find.byKey(const ValueKey('fawran-await-cash-o1')));
      expect(find.text('This payment cannot be changed or confirmed here.'), findsOneWidget);
      expect(find.text('The order is already paid'), findsOneWidget);
      expect(find.byKey(const ValueKey('payment-change-submit')), findsNothing);
    });
  });

  group('from an order in the queue', () {
    QueueOrder fawranOrder({String status = 'pending', String paymentStatus = 'pending', String method = 'fawran'}) =>
        staffOrder(
          id: 'f5',
          orderId: 'o1',
          number: 'AB100005',
          status: 'preparing',
          method: method,
          paymentStatus: paymentStatus,
        );

    Future<void> openOrder(WidgetTester tester) => _tap(tester, find.text('#AB100005'));

    testWidgets('an unpaid Fawran order offers "Payment options": confirm the payment, or switch', (tester) async {
      final repo = _repo(preparing: [fawranOrder()])..orderPayments['o1'] = _payment(number: 'AB100005');
      await _home(tester, repo);
      await openOrder(tester);
      expect(find.text('Fawran bank transfer'), findsOneWidget, reason: "the order's payment row");
      expect(repo.orderPaymentLoads, 0, reason: 'nothing is read until it is tapped');
      await _tap(tester, find.byKey(const ValueKey('order-payment-options')));
      expect(repo.orderPaymentLoads, 1);
      expect(find.text('Payment options'), findsWidgets);
      expect(find.text('71810392'), findsOneWidget, reason: 'where the customer sends the money');
      await _tap(tester, find.byKey(const ValueKey('payment-confirm-fawran')));
      expect(find.text('Confirm Fawran payment for order #AB100005?'), findsOneWidget);
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-checked-bank')));
      await _tap(tester, find.byKey(const ValueKey('fawran-pay-submit')));
      expect(repo.fawranPayments.single.orderId, 'o1');
      expect(find.text('Payment confirmed. The order is paid and the customer was told.'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a corporate account: each way to reach it with the server\'s label, copied as the server says', (
      tester,
    ) async {
      final copied = <String>[];
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (call) async {
        if (call.method == 'Clipboard.setData') copied.add((call.arguments as Map)['text'] as String);
        return null;
      });
      addTearDown(() => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
      final repo = _repo(preparing: [fawranOrder()])
        ..orderPayments['o1'] = _payment(number: 'AB100005', payTo: _corporatePayTo());
      await _home(tester, repo);
      await openOrder(tester);
      await _tap(tester, find.byKey(const ValueKey('order-payment-options')));
      expect(find.byKey(const ValueKey('payment-pay-to-cr')), findsOneWidget);
      expect(find.byKey(const ValueKey('payment-pay-to-iban')), findsOneWidget);
      expect(
        find.byKey(const ValueKey('payment-pay-to-mobile')),
        findsNothing,
        reason: 'a corporate account has no mobile number',
      );
      expect(find.text('CR number'), findsOneWidget);
      expect(find.text('12345'), findsOneWidget);
      expect(find.text('Al Bahar Trading W.L.L.'), findsOneWidget);
      expect(find.text('Doha Bank'), findsOneWidget);

      await _tap(tester, find.byKey(const ValueKey('fawran-copy-CR number')));
      expect(copied.last, '12345');
      await _tap(tester, find.byKey(const ValueKey('fawran-copy-IBAN')));
      expect(copied.last, 'QA58DOHB00001234567890ABCDEFG', reason: 'the copy value, not the grouped IBAN shown');
      expect(tester.takeException(), isNull);
    });

    testWidgets('when the customer reported a transfer, says so and opens that report', (tester) async {
      final repo = _repo(preparing: [fawranOrder()])
        ..fawranLists = {
          FawranTransferStatus.submitted: [_report()],
        }
        ..orderPayments['o1'] = _payment(
          number: 'AB100005',
          confirm: false,
          confirmReason: 'fawran_report_waiting',
          waitingTransfer: 't1',
        );
      await _home(tester, repo);
      await openOrder(tester);
      await _tap(tester, find.byKey(const ValueKey('order-payment-options')));
      expect(find.byKey(const ValueKey('payment-confirm-fawran')), findsNothing);
      expect(find.text('The customer reported a transfer: check that report first.'), findsOneWidget);
      await _tap(tester, find.byKey(const ValueKey('payment-open-report')));
      expect(find.byType(StaffFawranDetailScreen), findsOneWidget);
    });

    testWidgets('a cash order can be switched to Fawran', (tester) async {
      final repo = _repo(preparing: [fawranOrder(method: 'cod')])
        ..orderPayments['o1'] = _payment(
          number: 'AB100005',
          method: 'cod',
          confirm: false,
          confirmReason: 'not_fawran',
          changeTo: [
            _option('fawran'),
            _option('cod', available: false, reason: 'current_method'),
          ],
        );
      await _home(tester, repo);
      await openOrder(tester);
      await _tap(tester, find.byKey(const ValueKey('order-payment-options')));
      expect(find.byKey(const ValueKey('payment-confirm-fawran')), findsNothing, reason: 'not a Fawran order');
      expect(_filled(tester, 'payment-change-submit').onPressed, isNotNull, reason: 'the only open method is chosen');
      await _tap(tester, find.byKey(const ValueKey('payment-change-submit')));
      expect(find.text('Switch order #AB100005 to Fawran transfer?'), findsOneWidget);
      await _tap(tester, _inDialog(find.text('Switch to Fawran transfer')));
      expect(repo.methodChanges.single.method, 'fawran');
    });

    testWidgets('is not offered without the right to confirm Fawran payments, or on a paid or card order', (
      tester,
    ) async {
      await _home(tester, _repo(preparing: [fawranOrder()], can: const {'payments.verify_transfer': false}));
      await openOrder(tester);
      expect(find.byKey(const ValueKey('order-payment-options')), findsNothing);

      await _home(tester, _repo(preparing: [fawranOrder(paymentStatus: 'paid')]));
      await openOrder(tester);
      expect(find.byKey(const ValueKey('order-payment-options')), findsNothing);

      await _home(tester, _repo(preparing: [fawranOrder(method: 'card')]));
      await openOrder(tester);
      expect(find.byKey(const ValueKey('order-payment-options')), findsNothing);
    });
  });

  group('Arabic and every size', () {
    testWidgets(
      'a small phone in Arabic with large text: four tabs, the card, the forms and the way in from an order',
      (tester) async {
        const v = Variant('320 ar 1.3x', Size(320, 640), kAr, scale: 1.3);
        final repo = _repo(
          awaiting: [
            FawranAwaitingOrder.fromJson(
              awaitingJson(
                payBy: '2099-12-31T21:00:00Z',
                rejection: {'reason': 'wrong_reference', 'reason_label': null},
              ),
            ),
          ],
          preparing: [staffOrder(id: 'f5', orderId: 'o1', number: 'AB100005', status: 'preparing', method: 'fawran')],
        );
        await _home(tester, repo, variant: v);
        await _openAwaiting(tester);
        expect(find.text('#AB100040'), findsOneWidget);
        expect(tester.takeException(), isNull);
        await _tap(tester, find.byKey(const ValueKey('fawran-tab-rejected')));
        expect(tester.takeException(), isNull, reason: 'the tab bar scrolls to the last list');
        await _tap(tester, find.byKey(const ValueKey('fawran-tab-awaiting')));
        await _tap(tester, find.byKey(const ValueKey('fawran-await-cash-o1')));
        expect(find.byKey(const ValueKey('payment-option-cod')), findsOneWidget);
        expect(tester.takeException(), isNull);
        await _tap(tester, find.byKey(const ValueKey('payment-change-submit')));
        expect(find.text('تغيير الطلب #AB100040 إلى الدفع عند الاستلام؟'), findsOneWidget);
        expect(tester.takeException(), isNull);
        await _tap(tester, _inDialog(find.text('إلغاء')));
        expect(repo.methodChanges, isEmpty);
      },
    );

    for (final v in variants) {
      testWidgets('the list, the confirm form and the options lay out: ${v.name}', (tester) async {
        final repo = _repo(
          awaiting: [
            FawranAwaitingOrder.fromJson(
              awaitingJson(
                payBy: '2099-12-31T21:00:00Z',
                status: 'preparing',
                waiting: 150,
                rejection: {'reason': 'not_received', 'reason_label': null},
              ),
            ),
            _awaiting(id: 'o2', number: 'AB100041', type: 'pickup'),
          ],
        );
        await _home(tester, repo, variant: v);
        await _openAwaiting(tester);
        expect(tester.takeException(), isNull);
        if (v.locale == kAr) {
          expect(find.textContaining('بانتظار الدفع'), findsOneWidget);
          expect(find.text('الدفع عند الاستلام'), findsOneWidget);
          expect(find.textContaining('Fawran'), findsNothing);
        }
        await _tap(tester, find.byKey(const ValueKey('fawran-await-confirm-o1')));
        await _tap(tester, find.byKey(const ValueKey('fawran-pay-checked-bank')));
        expect(tester.takeException(), isNull);
        if (v.locale == kAr) expect(find.text('تأكيد دفع فوران للطلب #AB100040؟'), findsOneWidget);
      });

      testWidgets('the way in from an order lays out: ${v.name}', (tester) async {
        final repo = _repo(
          preparing: [staffOrder(id: 'f5', orderId: 'o1', number: 'AB100005', status: 'preparing', method: 'fawran')],
        )..orderPayments['o1'] = _payment(number: 'AB100005', waitingTransfer: 't1');
        await _home(tester, repo, variant: v);
        await _tap(tester, find.text('#AB100005'));
        expect(find.byKey(const ValueKey('order-payment-options')), findsOneWidget);
        await _tap(tester, find.byKey(const ValueKey('order-payment-options')));
        expect(find.byKey(const ValueKey('payment-confirm-fawran')), findsOneWidget);
        expect(find.byKey(const ValueKey('payment-open-report')), findsOneWidget);
        expect(tester.takeException(), isNull);
        if (v.locale == kAr) expect(find.text('تحويل فوران'), findsWidgets);
      });

      testWidgets('the payment options lay out: ${v.name}', (tester) async {
        final repo = _repo();
        await _home(tester, repo, variant: v);
        await _openAwaiting(tester);
        await _tap(tester, find.byKey(const ValueKey('fawran-await-cash-o1')));
        expect(find.byKey(const ValueKey('payment-option-cod')), findsOneWidget);
        expect(tester.takeException(), isNull);
        if (v.locale == kAr) expect(find.text('تغيير إلى الدفع عند الاستلام'), findsOneWidget);
      });
    }
  });
}

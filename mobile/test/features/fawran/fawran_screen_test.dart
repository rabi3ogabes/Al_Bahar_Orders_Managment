@Timeout(Duration(minutes: 5))
library;

// The customer's Fawran page: what to send and where (with copy), the report of the transfer, and each state after it, in both
// languages; and the order page of a Fawran order (its payment words, no card "Pay now").
import 'package:albahar_customer/app.dart';
import 'package:albahar_customer/core/router/app_router.dart';
import 'package:albahar_customer/features/orders/domain/claim_models.dart';
import 'package:albahar_customer/features/orders/presentation/widgets/claim_photo_source.dart';
import 'package:albahar_customer/l10n/generated/app_localizations.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';
import '../../qa/customer_fixtures.dart';
import '../../qa/test_fonts.dart';

AppLocalizations get en => lookupAppLocalizations(const Locale('en'));
AppLocalizations get ar => lookupAppLocalizations(const Locale('ar'));

final _png = Uint8List.fromList(const [
  0x89,
  0x50,
  0x4E,
  0x47,
  0x0D,
  0x0A,
  0x1A,
  0x0A,
  0x00,
  0x00,
  0x00,
  0x0D,
  0x49,
  0x48,
  0x44,
  0x52,
  0x00,
  0x00,
  0x00,
  0x01, //
  0x00,
  0x00,
  0x00,
  0x01,
  0x08,
  0x06,
  0x00,
  0x00,
  0x00,
  0x1F,
  0x15,
  0xC4,
  0x89,
  0x00,
  0x00,
  0x00,
  0x0D,
  0x49,
  0x44,
  0x41, //
  0x54,
  0x78,
  0x9C,
  0x63,
  0xF8,
  0xFF,
  0xFF,
  0x3F,
  0x00,
  0x05,
  0xFE,
  0x02,
  0xFE,
  0xA7,
  0x35,
  0x81,
  0x84,
  0x00,
  0x00,
  0x00, //
  0x00, 0x49, 0x45, 0x4E, 0x44, 0xAE, 0x42, 0x60, 0x82,
]);

/// The phone's gallery, replaced by a receipt screenshot.
class _Gallery extends ClaimPhotoSource {
  @override
  Future<List<PickedPhoto>> camera() async => [PickedPhoto(name: 'receipt.png', bytes: _png, mimeType: 'image/png')];

  @override
  Future<List<PickedPhoto>> gallery(int limit) async => [
    PickedPhoto(name: 'receipt.png', bytes: _png, mimeType: 'image/png'),
  ];
}

/// A Fawran order on a pretend server that takes the report.
class _Shop {
  String state = 'awaiting_transfer';
  bool canReport = true;
  String status = 'pending_payment';
  String paymentStatus = 'pending';
  Map<String, dynamic>? lastReport;
  FakeReply? reportReply;
  final reports = <RecordedRequest>[];
  final due = DateTime.now().toUtc().add(const Duration(minutes: 25));

  Map<String, dynamic> detail() => {
    ...orderDetail('o1', status: status),
    'payment_method': 'fawran',
    'payment_status': paymentStatus,
    'can_pay': true, // an older answer: never a card "Pay now" on a Fawran order all the same
    'fawran': {
      'state': state,
      'amount': money('2450.00'),
      'reference': 'AB26o1',
      'pay_to': {
        'alias_mobile': '+974 5512 3456',
        'iban': 'QA58DOHB00001234567890ABCDEFG',
        'account_name': 'Al Bahar Home & Living',
        'bank_name': 'Doha Bank',
      },
      'report_due_at': due.toIso8601String(),
      'server_now': DateTime.now().toUtc().toIso8601String(),
      'require_receipt': true,
      'can_report': canReport,
      'last_report': lastReport,
      'can_switch_to': canReport ? ['cod'] : <String>[],
    },
  };

  FakeHandler get handler => (r) async {
    if (r.method == 'GET' && r.path == '/orders/o1') return ok(detail());
    if (r.method == 'GET' && r.path == '/orders/o1/timeline') return ok(const []);
    if (r.method == 'GET' && r.path == '/orders') return page([orderSummary('o1', status)]);
    if (r.method == 'POST' && r.path == '/orders/o1/fawran-transfer') {
      reports.add(r);
      if (reportReply != null) return reportReply!;
      state = 'awaiting_verification';
      canReport = false;
      paymentStatus = 'processing';
      lastReport = {
        'status': 'submitted',
        'submitted_at': DateTime.now().toUtc().toIso8601String(),
        'reported_amount': money('2450.00'),
        'sender_name': 'Mariam K',
        'sender_account_hint': '4321',
        'sender_bank': null,
        'bank_reference': null,
        'sent_at': null,
        'has_receipt': true,
      };
      return ok(detail());
    }
    return customerBackend(ApiMode.data)(r);
  };
}

final _clipboard = <String>[];

Future<TestHarness> _open(
  WidgetTester t,
  _Shop shop, {
  String locale = 'en',
  String route = '/orders/o1/fawran',
  Size size = const Size(390, 1400),
  double scale = 1,
}) async {
  t.view.physicalSize = size;
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  if (scale != 1) {
    t.platformDispatcher.textScaleFactorTestValue = scale;
    addTearDown(t.platformDispatcher.clearAllTestValues);
  }
  _clipboard.clear();
  t.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (call) async {
    if (call.method == 'Clipboard.setData') _clipboard.add((call.arguments as Map)['text'] as String);
    return null;
  });
  addTearDown(() => t.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
  final h = await TestHarness.create(
    tokens: signedInTokens,
    prefs: {'locale': locale, 'onboarding_done': true},
    handler: shop.handler,
    overrides: [claimPhotoSourceProvider.overrideWithValue(_Gallery())],
  );
  await t.pumpWidget(
    UncontrolledProviderScope(container: h.container, child: const AlBaharApp(watchConnectivity: false)),
  );
  await t.pump(const Duration(milliseconds: 1700));
  h.read(routerProvider).go(route);
  await _settle(t);
  return h;
}

Future<void> _settle(WidgetTester t, [int frames = 8]) async {
  for (var i = 0; i < frames; i++) {
    await t.pump(const Duration(milliseconds: 150));
  }
}

Future<void> _teardown(WidgetTester t) async {
  await t.pumpWidget(const SizedBox.shrink());
  await t.pump(const Duration(seconds: 10));
}

Future<void> _tap(WidgetTester t, Finder target) async {
  await t.ensureVisible(target);
  await t.pump();
  await t.tap(target);
  await _settle(t);
}

Finder _key(String k) => find.byKey(ValueKey(k));

/// Fills the report: name, the last 4 digits and the receipt (the amount starts filled in).
Future<void> _fill(WidgetTester t, {String hint = '4321'}) async {
  await t.enterText(_key('fawran-sender-name'), 'Mariam K');
  await t.enterText(_key('fawran-account-hint'), hint);
  await _tap(t, _key('fawran-receipt-gallery'));
}

void main() {
  setUpAll(loadAppFonts);

  testWidgets('shows the amount, where to send it (grouped IBAN, with copy) and the time left', (t) async {
    final shop = _Shop();
    await _open(t, shop);
    expect(_key('fawran-state-awaiting_transfer'), findsOneWidget);
    expect(find.text('QAR 2450.00'), findsWidgets);
    expect(_key('fawran-amount-value'), findsOneWidget);
    expect(find.text('QA58 DOHB 0000 1234 5678 90AB CDEF G'), findsOneWidget);
    expect(find.text('AB26o1'), findsWidgets);
    expect(_key('fawran-countdown'), findsOneWidget);
    expect(find.byKey(const ValueKey('payment-pay')), findsNothing, reason: 'never a card "Pay now"');

    await _tap(t, _key('fawran-copy-iban'));
    expect(_clipboard.last, 'QA58DOHB00001234567890ABCDEFG', reason: 'copied without the spaces, ready to paste');
    expect(find.text(en.fawranCopiedValue(en.fawranIbanLabel)), findsOneWidget);
    await _tap(t, _key('fawran-copy-reference'));
    expect(_clipboard.last, 'AB26o1');
    await _teardown(t);
  });

  testWidgets('the report checks the 4 digits, sends once with the receipt, and the page moves to "checking"', (
    t,
  ) async {
    final shop = _Shop();
    await _open(t, shop);
    await _tap(t, _key('fawran-sent-it'));
    expect(find.text(en.fawranReportTitle), findsOneWidget);
    expect(
      t
          .widget<EditableText>(find.descendant(of: _key('fawran-amount'), matching: find.byType(EditableText)))
          .controller
          .text,
      '2450.00',
      reason: 'the amount starts as the order total',
    );

    await _fill(t, hint: '43');
    await _tap(t, _key('fawran-report-submit'));
    expect(find.text(en.fawranHintError), findsOneWidget);
    expect(shop.reports, isEmpty, reason: 'nothing is sent while a field is wrong');

    await t.enterText(_key('fawran-account-hint'), '4321');
    await _settle(t);
    expect(_key('fawran-receipt-preview'), findsOneWidget);
    await _tap(t, _key('fawran-report-submit'));
    expect(shop.reports, hasLength(1));
    final form = shop.reports.single.body as FormData;
    final fields = {for (final f in form.fields) f.key: f.value};
    expect(fields['sender_name'], 'Mariam K');
    expect(fields['sender_account_hint'], '4321');
    expect(fields['reported_amount'], '2450.00');
    expect(form.files.single.key, 'receipt');
    expect(shop.reports.single.header('Idempotency-Key'), isNotEmpty);

    expect(_key('fawran-state-awaiting_verification'), findsOneWidget);
    expect(find.text(en.fawranVerifyingTitle), findsOneWidget);
    expect(find.text(en.fawranYouSent), findsOneWidget);
    expect(find.text('Mariam K · ••4321'), findsOneWidget);
    expect(find.text(en.fawranReceiptAttached), findsOneWidget);
    expect(_key('fawran-sent-it'), findsNothing, reason: 'nothing more to send');
    await _teardown(t);
  });

  testWidgets('a report the order no longer takes closes the form and says why', (t) async {
    final shop = _Shop()..reportReply = error(409, 'fawran_report_window_passed');
    await _open(t, shop);
    await _tap(t, _key('fawran-sent-it'));
    await _fill(t);
    await _tap(t, _key('fawran-report-submit'));
    expect(find.text(en.fawranReportWindowPassed), findsOneWidget);
    expect(_key('fawran-report-submit'), findsNothing, reason: 'the form closed');
    await _teardown(t);
  });

  testWidgets('too many tries says how long to wait, and keeps what was typed', (t) async {
    final shop = _Shop()..reportReply = error(429, 'too_many_requests', context: {'retry_after': 90});
    await _open(t, shop);
    await _tap(t, _key('fawran-sent-it'));
    await _fill(t);
    await _tap(t, _key('fawran-report-submit'));
    expect(find.text(en.fawranTooManyTriesIn(2)), findsOneWidget);
    expect(find.text('Mariam K'), findsOneWidget, reason: 'still typed in');
    await _tap(t, _key('fawran-report-submit'));
    expect(shop.reports, hasLength(1), reason: 'the button rests until the wait is over');
    await _teardown(t);
  });

  testWidgets('a rejected transfer shows the reason and the note, and asks for the details again', (t) async {
    final shop = _Shop()
      ..state = 'rejected'
      ..lastReport = {
        'status': 'rejected',
        'reject_reason': 'wrong_amount',
        'reject_reason_label': 'The amount was different',
        'review_note': 'Only QAR 2,000 arrived',
        'reported_amount': money('2000.00'),
        'sender_name': 'Mariam K',
        'sender_account_hint': '4321',
        'has_receipt': true,
      };
    await _open(t, shop);
    expect(_key('fawran-rejected'), findsOneWidget);
    expect(find.text(en.fawranReasonLabel('The amount was different')), findsOneWidget);
    expect(find.text(en.fawranReviewNote('Only QAR 2,000 arrived')), findsOneWidget);
    expect(find.text(en.fawranSendAgain), findsOneWidget);
    expect(_key('fawran-switch-cod'), findsOneWidget, reason: 'or pay another way');
    await _teardown(t);
  });

  testWidgets('a confirmed transfer says so', (t) async {
    final shop = _Shop()
      ..state = 'verified'
      ..canReport = false
      ..status = 'confirmed'
      ..paymentStatus = 'paid';
    await _open(t, shop);
    expect(find.text(en.fawranVerifiedTitle), findsOneWidget);
    expect(_key('fawran-sent-it'), findsNothing);
    await _teardown(t);
  });

  testWidgets('the order page names the payment state and opens the transfer page, never a card "Pay now"', (t) async {
    final shop = _Shop();
    await _open(t, shop, route: '/orders/o1');
    expect(find.text(en.paymentStatusFawranWaiting), findsWidgets);
    expect(find.byKey(const ValueKey('payment-pay')), findsNothing);
    expect(_key('fawran-order-card'), findsOneWidget);
    await _tap(t, _key('fawran-open'));
    expect(_key('fawran-state-awaiting_transfer'), findsOneWidget);
    await _teardown(t);
  });

  for (final state in ['awaiting_transfer', 'awaiting_verification', 'rejected']) {
    testWidgets('Arabic, a small phone and large text: $state lays out', (t) async {
      final shop = _Shop()..state = state;
      if (state != 'awaiting_transfer') {
        shop
          ..canReport = state == 'rejected'
          ..lastReport = {
            'status': state == 'rejected' ? 'rejected' : 'submitted',
            'reject_reason_label': 'المبلغ مختلف',
            'reported_amount': money('2450.00'),
            'sender_name': 'مريم',
            'sender_account_hint': '4321',
            'bank_reference': 'FT-2611-0042',
            'has_receipt': true,
          };
      }
      await _open(t, shop, locale: 'ar', size: const Size(320, 640), scale: 1.3);
      expect(_key('fawran-state-$state'), findsOneWidget);
      expect(
        find.text('QA58 DOHB 0000 1234 5678 90AB CDEF G'),
        state == 'awaiting_verification' ? findsNothing : findsOneWidget,
      );
      expect(t.takeException(), isNull);
      if (state != 'awaiting_verification') {
        await _tap(t, _key('fawran-sent-it'));
        expect(find.text(ar.fawranReportTitle), findsOneWidget);
        expect(t.takeException(), isNull);
      }
      await _teardown(t);
    });
  }
}

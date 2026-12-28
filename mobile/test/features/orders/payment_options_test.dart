@Timeout(Duration(minutes: 5))
library;

import 'dart:async';

import 'package:albahar_customer/app.dart';
import 'package:albahar_customer/core/router/app_router.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/features/catalog/presentation/state/catalog_providers.dart';
import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/l10n/generated/app_localizations.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:share_plus/share_plus.dart';

import '../../helpers/fakes.dart';
import '../../qa/customer_fixtures.dart';
import '../../qa/test_fonts.dart';

AppLocalizations get en => lookupAppLocalizations(const Locale('en'));
AppLocalizations get ar => lookupAppLocalizations(const Locale('ar'));

const _due = '2026-11-02T16:20:00+03:00';
const _linkUrl = 'https://albahar.test/pay/o1?expires=1793000000&signature=abc123';

/// An order whose card payment did not go through, on a pretend server that answers the switch and the payment link.
class _Shop {
  _Shop({
    this.status = 'pending_payment',
    this.canPay = true,
    this.method = 'cod',
    this.newServer = true,
    this.paymentStatus = 'failed',
  });

  String status;
  bool canPay;
  String? method;
  bool canShare = true;

  /// False: an older server that sends neither `offline_switch` nor `can_share_payment_link`.
  bool newServer;
  String paymentStatus;

  FutureOr<FakeReply> Function(RecordedRequest r)? switchReply;
  FutureOr<FakeReply> Function(RecordedRequest r)? linkReply;

  Map<String, dynamic> detail() => {
    ...orderDetail('o1', status: status),
    'payment_status': paymentStatus,
    'fulfillment_type': method == 'pay_at_pickup' ? 'pickup' : 'delivery',
    'can_pay': canPay,
    'payment_due_at': status == 'pending_payment' ? _due : null,
    if (newServer) 'offline_switch': {'method': method, 'reason': method == null ? 'outside_cod_limits' : null},
    if (newServer) 'can_share_payment_link': canShare,
  };

  /// What the real server does after a switch: the order is confirmed and nothing is due any more.
  FakeReply switched() {
    final to = method;
    status = 'confirmed';
    canPay = false;
    canShare = false;
    paymentStatus = 'pending';
    return ok({'outcome': 'switched', 'payment_method': to, 'order': detail()});
  }

  FakeHandler get handler => (r) async {
    if (r.method == 'GET' && r.path == '/orders/o1') return ok(detail());
    if (r.method == 'GET' && r.path == '/orders/o1/timeline') return ok(const []);
    if (r.method == 'GET' && r.path == '/orders') return page([orderSummary('o1', status)]);
    if (r.method == 'POST' && r.path == '/orders/o1/payment-method') {
      return switchReply == null ? switched() : await switchReply!(r);
    }
    if (r.method == 'POST' && r.path == '/orders/o1/payment-link') {
      return linkReply == null ? ok({'url': _linkUrl, 'expires_at': _due}) : await linkReply!(r);
    }
    return customerBackend(ApiMode.data)(r);
  };
}

/// Stands in for the system share sheet.
class _ShareSheet {
  final shared = <ShareParams>[];
  bool fail = false;

  Future<void> call(ShareParams params) async {
    shared.add(params);
    if (fail) throw PlatformException(code: 'unavailable');
  }
}

Future<TestHarness> _open(
  WidgetTester t,
  _Shop shop, {
  String locale = 'en',
  _ShareSheet? sheet,
  String route = '/orders/o1',
}) async {
  t.view.physicalSize = const Size(390, 1400);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  final h = await TestHarness.create(
    tokens: signedInTokens,
    prefs: {'locale': locale, 'onboarding_done': true},
    handler: shop.handler,
    overrides: [shareActionProvider.overrideWithValue((sheet ?? _ShareSheet()).call)],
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

final _card = find.byKey(const ValueKey('payment-due-card'));
final _pay = find.byKey(const ValueKey('payment-pay'));
final _switch = find.byKey(const ValueKey('payment-switch'));
final _share = find.byKey(const ValueKey('payment-share-link'));

Future<void> _tap(WidgetTester t, Finder target) async {
  await t.ensureVisible(target);
  await t.pump();
  await t.tap(target);
  await _settle(t);
}

Finder _inDialog(String text) => find.descendant(of: find.byType(AlertDialog), matching: find.text(text));

String _dueText(String locale) => QatarTime.dateTime(DateTime.parse(_due), locale);

String _total(_Shop shop) => Order.fromJson(shop.detail()).totals!.grandTotal.formatted;

void main() {
  setUpAll(loadAppFonts);

  group('the order model', () {
    Order read(Map<String, dynamic> extra, {String status = 'pending_payment'}) =>
        Order.fromJson({...orderDetail('o1', status: status), ...extra});

    test('reads the way to pay instead, the payment link and the payment deadline', () {
      final o = read({
        'can_pay': true,
        'payment_due_at': _due,
        'offline_switch': {'method': 'cod', 'reason': null},
        'can_share_payment_link': true,
      });
      expect(o.offlinePaymentMethod, 'cod');
      expect(o.offlineSwitch!.reason, isNull);
      expect(o.paymentLinkAvailable, isTrue);
      expect(o.paymentDueAt, DateTime.parse(_due));
      expect(o.awaitsPayment, isTrue);

      final pickup = read({
        'offline_switch': {'method': 'pay_at_pickup', 'reason': null},
      });
      expect(pickup.offlinePaymentMethod, 'pay_at_pickup');
      expect(pickup.awaitsPayment, isTrue, reason: 'switching alone is something the customer can do');
    });

    test('an older server sends neither: both stay hidden, and paying is unchanged', () {
      final o = read({'can_pay': true});
      expect(o.offlineSwitch, isNull);
      expect(o.offlinePaymentMethod, isNull);
      expect(o.canSharePaymentLink, isFalse);
      expect(o.paymentLinkAvailable, isFalse);
      expect(o.paymentDueAt, isNull);
      expect(o.awaitsPayment, isTrue);
      expect(read({}).awaitsPayment, isFalse);
    });

    test('a refusal keeps its reason, and a method the app does not know reads as none', () {
      final refused = read({
        'offline_switch': {'method': null, 'reason': 'outside_cod_limits'},
      });
      expect(refused.offlinePaymentMethod, isNull);
      expect(refused.offlineSwitch!.reason, 'outside_cod_limits');

      final unknown = read({
        'offline_switch': {'method': 'crypto', 'reason': null},
        'can_share_payment_link': 'yes',
      });
      expect(unknown.offlinePaymentMethod, isNull);
      expect(unknown.paymentLinkAvailable, isFalse);
      expect(read({'offline_switch': 'cod'}).offlineSwitch, isNull, reason: 'not the server object');
    });

    test('an order that no longer waits for its payment offers neither, whatever the server said', () {
      final extra = {
        'offline_switch': {'method': 'cod', 'reason': null},
        'can_share_payment_link': true,
      };
      for (final s in ['confirmed', 'processing', 'cancelled', 'completed']) {
        final o = read(extra, status: s);
        expect(o.offlinePaymentMethod, isNull, reason: s);
        expect(o.paymentLinkAvailable, isFalse, reason: s);
        expect(o.awaitsPayment, isFalse, reason: s);
      }
    });

    test('a live message that moves the order on switches both off; one that keeps it waiting keeps them', () {
      final o = read({
        'can_pay': true,
        'payment_due_at': _due,
        'offline_switch': {'method': 'cod', 'reason': null},
        'can_share_payment_link': true,
      });
      final waiting = o.withLive(seq: 2, status: 'pending_payment');
      expect(waiting.offlinePaymentMethod, 'cod');
      expect(waiting.paymentLinkAvailable, isTrue);
      expect(waiting.paymentDueAt, o.paymentDueAt);

      final confirmed = o.withLive(seq: 3, status: 'confirmed');
      expect(confirmed.offlineSwitch, isNull);
      expect(confirmed.canSharePaymentLink, isFalse);
      expect(confirmed.awaitsPayment, isFalse);
    });

    test('reads what the switch did', () {
      final order = orderDetail('o1', status: 'confirmed');
      final switched = PaymentSwitchResult.fromJson({'outcome': 'switched', 'payment_method': 'cod', 'order': order});
      expect(switched.outcome, PaymentSwitchOutcome.switched);
      expect(switched.paymentMethod, 'cod');
      expect(switched.order!.status, 'confirmed');
      expect(
        PaymentSwitchResult.fromJson({'outcome': 'already_switched', 'payment_method': 'pay_at_pickup'}).outcome,
        PaymentSwitchOutcome.alreadySwitched,
      );
      final paid = PaymentSwitchResult.fromJson({'outcome': 'paid', 'payment_method': 'sadad'});
      expect(paid.outcome, PaymentSwitchOutcome.paid);
      expect(paid.order, isNull);
    });

    test('reads the payment link and never prints its address', () {
      final link = PaymentLink.fromJson({'url': ' $_linkUrl ', 'expires_at': _due});
      expect(link.url, _linkUrl);
      expect(link.expiresAt, DateTime.parse(_due));
      expect(link.toString(), isNot(contains('albahar.test')));
      expect(link.toString(), isNot(contains('signature')));
    });
  });

  group('the payment card', () {
    testWidgets('a failed card payment offers: pay again, pay on delivery instead, and share a payment link', (
      t,
    ) async {
      await _open(t, _Shop());
      expect(_card, findsOneWidget);
      expect(find.text(en.paymentFailedTitle), findsOneWidget);
      expect(find.text(en.paymentDueBy(_dueText('en'))), findsOneWidget);
      expect(find.descendant(of: _pay, matching: find.text(en.payNow)), findsOneWidget);
      expect(find.descendant(of: _switch, matching: find.text(en.payOnDeliveryInstead)), findsOneWidget);
      expect(find.descendant(of: _share, matching: find.text(en.sharePaymentLink)), findsOneWidget);
      expect(find.text(en.paymentLinkHelp(_dueText('en'))), findsOneWidget);
      expect(
        find.text(en.payNow),
        findsOneWidget,
        reason: '"Pay now" is in the card only, not again among the actions',
      );

      // Pay first, then the other way to pay, then the link: in that order, top to bottom.
      final pay = t.getRect(_pay);
      final other = t.getRect(_switch);
      final share = t.getRect(_share);
      expect(pay.top, lessThan(other.top));
      expect(other.top, lessThan(share.top));
      expect(share.height, greaterThanOrEqualTo(48), reason: 'touch target');
      expect(other.height, greaterThanOrEqualTo(48), reason: 'touch target');
      // Left to right: the icon disc comes before the title.
      expect(
        t.getCenter(find.byIcon(Icons.credit_card_off_outlined)).dx,
        lessThan(t.getCenter(find.text(en.paymentFailedTitle)).dx),
      );
      await _teardown(t);
    });

    testWidgets('a pickup order is offered paying at the showroom', (t) async {
      await _open(t, _Shop(method: 'pay_at_pickup'));
      expect(find.text(en.payAtShowroomInstead), findsOneWidget);
      expect(find.text(en.payOnDeliveryInstead), findsNothing);
      await _teardown(t);
    });

    testWidgets('an older server: only "Pay now", as before', (t) async {
      await _open(t, _Shop(newServer: false));
      expect(_pay, findsOneWidget);
      expect(_switch, findsNothing);
      expect(_share, findsNothing);
      await _teardown(t);
    });

    testWidgets('without the switch on offer, the link is still there', (t) async {
      await _open(t, _Shop(method: null));
      expect(_switch, findsNothing);
      expect(_share, findsOneWidget);
      await _teardown(t);
    });

    testWidgets('an order that does not wait for its payment shows no payment card at all', (t) async {
      await _open(t, _Shop(status: 'processing', canPay: false, paymentStatus: 'paid'));
      expect(_card, findsNothing);
      expect(find.text(en.payOnDeliveryInstead), findsNothing);
      expect(find.text(en.sharePaymentLink), findsNothing);
      await _teardown(t);
    });

    testWidgets('in Arabic, right to left', (t) async {
      await _open(t, _Shop(), locale: 'ar');
      expect(find.text(ar.paymentFailedTitle), findsOneWidget);
      expect(find.text(ar.payOnDeliveryInstead), findsOneWidget);
      expect(find.text(ar.sharePaymentLink), findsOneWidget);
      expect(find.text(ar.paymentLinkHelp(_dueText('ar'))), findsOneWidget);
      expect(Directionality.of(t.element(_card)), TextDirection.rtl);
      // The icon disc sits at the start of the title: on the right in Arabic.
      final disc = t.getCenter(find.byIcon(Icons.credit_card_off_outlined));
      final title = t.getCenter(find.text(ar.paymentFailedTitle));
      expect(disc.dx, greaterThan(title.dx));
      await _teardown(t);
    });

    testWidgets('in the order window "Pay now" stays pinned at the bottom and the card holds the other two', (t) async {
      final h = await _open(t, _Shop(), route: '/orders');
      await _tap(t, find.text('AB26o1').first);
      expect(find.byType(BottomSheet), findsOneWidget);
      expect(_card, findsOneWidget);
      expect(_pay, findsNothing, reason: 'pinned in the footer instead');
      expect(find.text(en.payNow), findsOneWidget);
      expect(_switch, findsOneWidget);
      expect(_share, findsOneWidget);
      expect(h.adapter.where('GET', '/orders/o1'), isNotEmpty);
      await _teardown(t);
    });

    testWidgets('in the order window the pinned "Pay now" is off while paying on delivery instead runs', (t) async {
      final gate = Completer<FakeReply>();
      final shop = _Shop();
      shop.switchReply = (_) => gate.future;
      final h = await _open(t, shop, route: '/orders');
      await _tap(t, find.text('AB26o1').first);
      final pinned = find.byKey(const ValueKey('payment-pay-pinned'));
      expect(pinned, findsOneWidget);
      await _tap(t, _switch);
      await t.tap(_inDialog(en.confirm));
      await t.pump();
      await t.pump(const Duration(milliseconds: 300));

      await t.tap(pinned, warnIfMissed: false);
      await t.pump(const Duration(milliseconds: 300));
      expect(h.adapter.where('POST', '/orders/o1/payment-method'), hasLength(1));
      expect(
        h.adapter.where('POST', '/orders/o1/payments'),
        isEmpty,
        reason: 'no payment starts in the middle of a switch',
      );

      gate.complete(shop.switched());
      await _settle(t);
      await _teardown(t);
    });
  });

  group('paying on delivery instead', () {
    testWidgets('asks first; Cancel changes nothing', (t) async {
      final shop = _Shop();
      final h = await _open(t, shop);
      await _tap(t, _switch);
      expect(find.byType(AlertDialog), findsOneWidget);
      expect(_inDialog(en.payOnDeliveryConfirmTitle), findsOneWidget);
      expect(_inDialog(en.payOnDeliveryConfirmBody(_total(shop))), findsOneWidget);
      expect(_inDialog(en.cancel), findsOneWidget);
      expect(_inDialog(en.confirm), findsOneWidget);

      await t.tap(_inDialog(en.cancel));
      await _settle(t);
      expect(find.byType(AlertDialog), findsNothing);
      expect(h.adapter.where('POST', '/orders/o1/payment-method'), isEmpty);
      expect(_switch, findsOneWidget);
      await _teardown(t);
    });

    testWidgets('Confirm switches once, with a key, says so, and the page follows the order', (t) async {
      final shop = _Shop();
      final h = await _open(t, shop);
      final readsBefore = h.adapter.where('GET', '/orders/o1').length;
      await _tap(t, _switch);
      await t.tap(_inDialog(en.confirm));
      await _settle(t);

      final sent = h.adapter.where('POST', '/orders/o1/payment-method');
      expect(sent, hasLength(1));
      expect(sent.single.body, {'payment_method': 'cod'});
      final key = sent.single.header('Idempotency-Key');
      expect(key, isNotNull);
      expect(RegExp(r'^[A-Za-z0-9\-_]{16,128}$').hasMatch(key!), isTrue);
      expect(find.text(en.payOnDeliverySwitched), findsOneWidget);
      expect(h.adapter.where('GET', '/orders/o1').length, greaterThan(readsBefore), reason: 'the order is read again');
      expect(_card, findsNothing, reason: 'the confirmed order waits for no payment');
      await _teardown(t);
    });

    testWidgets('at the showroom: its own question and its own confirmation', (t) async {
      final shop = _Shop(method: 'pay_at_pickup');
      final h = await _open(t, shop);
      await _tap(t, _switch);
      expect(_inDialog(en.payAtShowroomConfirmTitle), findsOneWidget);
      expect(_inDialog(en.payAtShowroomConfirmBody(_total(shop))), findsOneWidget);
      await t.tap(_inDialog(en.confirm));
      await _settle(t);
      expect(h.adapter.where('POST', '/orders/o1/payment-method').single.body, {'payment_method': 'pay_at_pickup'});
      expect(find.text(en.payAtShowroomSwitched), findsOneWidget);
      await _teardown(t);
    });

    testWidgets('when SADAD had taken the card payment after all, the customer is told it went through', (t) async {
      final shop = _Shop();
      shop.switchReply = (_) {
        shop
          ..status = 'confirmed'
          ..canPay = false
          ..canShare = false
          ..paymentStatus = 'paid';
        return ok({'outcome': 'paid', 'payment_method': 'sadad', 'order': shop.detail()});
      };
      await _open(t, shop);
      await _tap(t, _switch);
      await t.tap(_inDialog(en.confirm));
      await _settle(t);
      expect(find.text(en.paymentSwitchPaid), findsOneWidget);
      expect(find.text(en.payOnDeliverySwitched), findsNothing);
      expect(_card, findsNothing);
      await _teardown(t);
    });

    testWidgets('a refusal shows the server’s own words and reads the order again', (t) async {
      const words = 'Paying on delivery isn’t available for this order amount.';
      final shop = _Shop();
      shop.switchReply = (_) {
        shop.method = null; // the server no longer offers it
        return error(409, 'payment_switch_not_allowed', message: words, context: {'reason': 'outside_cod_limits'});
      };
      final h = await _open(t, shop);
      final readsBefore = h.adapter.where('GET', '/orders/o1').length;
      await _tap(t, _switch);
      await t.tap(_inDialog(en.confirm));
      await _settle(t);
      expect(find.text(words), findsOneWidget);
      expect(h.adapter.where('GET', '/orders/o1').length, greaterThan(readsBefore));
      expect(_switch, findsNothing, reason: 'the button follows the order');
      expect(_pay, findsOneWidget);
      await _teardown(t);
    });

    testWidgets('a lost answer: trying again sends the same key (one decision), and a double tap asks once', (t) async {
      final shop = _Shop();
      final h = await _open(t, shop);
      h.adapter.failConnection = (r) => r.path == '/orders/o1/payment-method';

      // Two quick taps: one question.
      await t.ensureVisible(_switch);
      await t.pump();
      await t.tap(_switch);
      await t.tap(_switch, warnIfMissed: false);
      await _settle(t);
      expect(find.byType(AlertDialog), findsOneWidget);
      await t.tap(_inDialog(en.confirm));
      await _settle(t);
      expect(find.text(en.errorOffline), findsOneWidget);
      final first = h.adapter.where('POST', '/orders/o1/payment-method');
      expect(first, isNotEmpty);

      h.adapter.failConnection = null;
      await _tap(t, _switch);
      await t.tap(_inDialog(en.confirm));
      await _settle(t);
      final all = h.adapter.where('POST', '/orders/o1/payment-method');
      expect(all.length, greaterThan(first.length));
      expect(all.map((r) => r.header('Idempotency-Key')).toSet(), hasLength(1), reason: 'the same decision');
      expect(find.text(en.payOnDeliverySwitched), findsOneWidget);
      await _teardown(t);
    });

    testWidgets('while it runs the buttons are off and a tap starts nothing', (t) async {
      final gate = Completer<FakeReply>();
      final shop = _Shop();
      shop.switchReply = (_) => gate.future;
      final h = await _open(t, shop);
      await _tap(t, _switch);
      await t.tap(_inDialog(en.confirm));
      await t.pump();
      await t.pump(const Duration(milliseconds: 300));

      expect(find.descendant(of: _switch, matching: find.byType(CircularProgressIndicator)), findsOneWidget);
      await t.tap(_switch, warnIfMissed: false);
      await t.tap(_share, warnIfMissed: false);
      await t.tap(_pay, warnIfMissed: false);
      await t.pump(const Duration(milliseconds: 300));
      expect(find.byType(AlertDialog), findsNothing);
      expect(h.adapter.where('POST', '/orders/o1/payment-method'), hasLength(1));
      expect(h.adapter.where('POST', '/orders/o1/payment-link'), isEmpty);
      expect(h.adapter.where('POST', '/orders/o1/payments'), isEmpty);

      gate.complete(shop.switched());
      await _settle(t);
      expect(find.text(en.payOnDeliverySwitched), findsOneWidget);
      await _teardown(t);
    });
  });

  group('sharing a payment link', () {
    testWidgets('opens the share sheet with the link, the order number and the amount', (t) async {
      final shop = _Shop();
      final sheet = _ShareSheet();
      final copied = <String>[];
      t.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (call) async {
        if (call.method == 'Clipboard.setData') copied.add((call.arguments as Map)['text'] as String);
        return null;
      });
      addTearDown(() => t.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
      final h = await _open(t, shop, sheet: sheet);
      await _tap(t, _share);

      expect(h.adapter.where('POST', '/orders/o1/payment-link'), hasLength(1));
      expect(sheet.shared, hasLength(1));
      final params = sheet.shared.single;
      expect(params.text, en.paymentLinkShareText('AB26o1', _total(shop), _linkUrl));
      expect(params.subject, en.paymentLinkShareSubject('AB26o1'));
      expect(copied, isEmpty, reason: 'the share sheet worked: nothing is copied');
      expect(find.text(en.paymentLinkCopied), findsNothing);
      await _teardown(t);
    });

    testWidgets('with no share sheet, the link is copied and the customer is told', (t) async {
      final sheet = _ShareSheet()..fail = true;
      final copied = <String>[];
      t.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (call) async {
        if (call.method == 'Clipboard.setData') copied.add((call.arguments as Map)['text'] as String);
        return null;
      });
      addTearDown(() => t.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
      await _open(t, _Shop(), sheet: sheet);
      await _tap(t, _share);
      expect(copied, [_linkUrl]);
      expect(find.text(en.paymentLinkCopied), findsOneWidget);
      await _teardown(t);
    });

    testWidgets('a link that is no longer available: the server’s words, and the button goes away', (t) async {
      const words = 'A payment link is only available while the order is waiting for its card payment.';
      final shop = _Shop();
      final sheet = _ShareSheet();
      shop.linkReply = (_) {
        shop
          ..status = 'cancelled'
          ..canPay = false
          ..canShare = false;
        return error(409, 'payment_link_not_available', message: words);
      };
      await _open(t, shop, sheet: sheet);
      await _tap(t, _share);
      expect(find.text(words), findsOneWidget);
      expect(sheet.shared, isEmpty);
      expect(_share, findsNothing);
      await _teardown(t);
    });
  });
}

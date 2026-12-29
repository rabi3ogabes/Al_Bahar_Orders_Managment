@Timeout(Duration(minutes: 5))
library;

import 'package:albahar_customer/core/network/api_client.dart';
import 'package:albahar_customer/core/router/deep_links.dart';
import 'package:albahar_customer/features/repeat_orders/data/repeat_orders_repository.dart';
import 'package:albahar_customer/features/repeat_orders/domain/repeat_models.dart';
import 'package:albahar_customer/features/repeat_orders/presentation/repeat_words.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';
import '../../qa/customer_fixtures.dart';
import '../../qa/side_windows_test.dart' show ar, back, boot, en, go, settle, teardown, tapText, backend;
import '../../qa/test_fonts.dart';

Map<String, dynamic> configJson({bool enabled = true, double percent = 5}) => {
  'enabled': enabled,
  'discount_percent': percent,
  'frequencies': [1, 2, 4, 6, 8],
  'windows': ['any', 'morning', 'afternoon', 'evening'],
  'reminder_time': '18:00',
  'place_time': '08:00',
  'max_per_customer': 5,
};

Map<String, dynamic> line(String id, {int qty = 1, bool available = true}) => {
  'variant_id': 'v$id',
  'product_id': 'p$id',
  'name': 'Dish soap $id',
  'variant_name': null,
  'image_url': null,
  'quantity': qty,
  'unit_price': money('12.00'),
  'line_total': money('${12 * qty}.00'),
  'available': available,
};

Map<String, dynamic> planJson({String id = 'rp1', String status = 'active', bool canEdit = true}) => {
  'id': id,
  'status': status,
  'status_label': status == 'active' ? 'Active' : (status == 'paused' ? 'Paused' : 'Cancelled'),
  'frequency_weeks': 2,
  'frequency_label': 'Every 2 weeks',
  'next_date': '2027-01-14',
  'next_date_label': 'Thursday 14 January',
  'next_dates': ['2027-01-14', '2027-01-28', '2027-02-11'],
  'fulfillment_type': 'delivery',
  'slot_window': 'morning',
  'slot_window_label': 'Morning',
  'address': {'id': 'a1', 'label': 'Home', 'line': 'Zone 66, Street 850'},
  'branch': {'id': 'br1', 'name': 'West Bay'},
  'payment_method': 'cod',
  'payment_method_label': 'Cash on delivery',
  'discount_percent': 5,
  'items': [line('1', qty: 2), line('2')],
  'estimate': {'items_total': money('36.00'), 'saving': money('1.80'), 'total_before_delivery': money('34.20')},
  'paused_reason': null,
  'attention': null,
  'consecutive_failures': 0,
  'can_edit': canEdit,
  'created_at': '2026-12-20T10:00:00+03:00',
};

Map<String, dynamic> previewJson({List<String> methods = const ['cod', 'sadad']}) => {
  'estimate': {
    'subtotal': money('36.00'),
    'repeat_saving': money('1.80'),
    'other_discounts': money('0.00'),
    'delivery_fee': money('0.00'),
    'total': money('34.20'),
    'discount_percent': 5,
  },
  'payment_methods': [
    for (final m in const ['cod', 'sadad', 'fawran']) {'code': m, 'available': methods.contains(m), 'reason': null},
  ],
  'unavailable': <Object?>[],
  'warnings': <Object?>[],
  'next_dates': ['2027-01-14', '2027-01-28', '2027-02-11'],
};

Map<String, dynamic> draftJson() => {
  'items': [line('1', qty: 2), line('2')],
  'skipped': [
    {'name': 'Old sponge'},
  ],
  'frequency_weeks': 2,
  'start_date': '2027-01-14',
  'fulfillment_type': 'delivery',
  'address_id': 'a1',
  'branch_id': null,
  'slot_window': 'any',
  'payment_method': 'cod',
  'source_order_id': 'o1',
  'discount_percent': 5,
  'addresses': [
    {'id': 'a1', 'label': 'Home', 'line': 'Zone 66, Street 850', 'is_default': true},
  ],
  'pickup_branches': [
    {'id': 'br1', 'name': 'West Bay'},
  ],
  'preview': previewJson(),
  ...configJson(),
};

RepeatForm form({
  String fulfillment = 'delivery',
  String? address = 'a1',
  String? branch,
  String? payment = 'cod',
  String start = '2027-01-14',
  List<RepeatLine>? items,
}) => RepeatForm(
  items: items ?? [RepeatLine.fromJson(line('1', qty: 2))],
  frequencyWeeks: 2,
  startDate: start,
  fulfillmentType: fulfillment,
  addressId: address,
  branchId: branch,
  slotWindow: 'morning',
  paymentMethod: payment,
);

void main() {
  setUpAll(loadAppFonts);

  group('rules', () {
    test('the config falls back to safe defaults and is off unless the server says on', () {
      final off = RepeatConfig.fromJson(const {});
      expect(off.enabled, isFalse);
      expect(off.windows, ['any', 'morning', 'afternoon', 'evening']);
      expect(RepeatConfig.fromJson(configJson()).discountPercent, 5);
    });

    test('a plan reads from the server, with the actions its status allows', () {
      final p = RepeatPlan.fromJson(planJson());
      expect(p.status, RepeatStatus.active);
      expect(p.items, hasLength(2));
      expect(p.saving!.formatted, 'QAR 1.80');
      expect(p.addressLine, 'Zone 66, Street 850');
      expect(p.actions, [RepeatAction.edit, RepeatAction.skip, RepeatAction.pause, RepeatAction.cancel]);
      expect(RepeatPlan.fromJson(planJson(status: 'paused')).actions, [
        RepeatAction.edit,
        RepeatAction.resume,
        RepeatAction.cancel,
      ]);
      expect(RepeatPlan.fromJson(planJson(status: 'cancelled')).actions, isEmpty);
      expect(repeatActions(RepeatStatus.active, canEdit: false), isNot(contains(RepeatAction.edit)));
    });

    test('"Repeat this order" only while the feature is on, and never for a cancelled or empty order', () {
      final on = RepeatConfig.fromJson(configJson());
      expect(canRepeatOrder(on, status: 'completed', itemsCount: 2), isTrue);
      expect(canRepeatOrder(on, status: 'cancelled', itemsCount: 2), isFalse);
      expect(canRepeatOrder(on, status: 'completed', itemsCount: 0), isFalse);
      expect(canRepeatOrder(RepeatConfig.off, status: 'completed', itemsCount: 2), isFalse);
    });

    test('the payment method follows what the checkout offers: Fawran only when the server lists it', () {
      final withoutFawran = RepeatPreview.fromJson(previewJson()).choices;
      expect(withoutFawran.map((c) => c.code), ['cod', 'sadad']);
      expect(keepOffered('fawran', withoutFawran), 'cod');
      expect(keepOffered('sadad', withoutFawran), 'sadad');
      final withFawran = RepeatPreview.fromJson(previewJson(methods: ['cod', 'fawran'])).choices;
      expect(keepOffered('fawran', withFawran), 'fawran');
      expect(keepOffered(null, const []), isNull);
    });

    test('the sheet says what is missing before it saves', () {
      const tomorrow = '2027-01-10';
      expect(formProblems(form(), tomorrow: tomorrow), isEmpty);
      expect(formProblems(form(address: null), tomorrow: tomorrow), [RepeatProblem.address]);
      expect(formProblems(form(fulfillment: 'pickup', address: null), tomorrow: tomorrow), [RepeatProblem.branch]);
      expect(formProblems(form(payment: null), tomorrow: tomorrow), [RepeatProblem.payment]);
      expect(formProblems(form(start: '2027-01-09'), tomorrow: tomorrow), [RepeatProblem.date]);
      // An untouched, close next date is fine while editing (the server keeps it).
      expect(formProblems(form(start: '2027-01-09'), tomorrow: tomorrow, originalNext: '2027-01-09'), isEmpty);
      expect(formProblems(form(items: [RepeatLine.fromJson(line('1', qty: 0))]), tomorrow: tomorrow), [
        RepeatProblem.noItems,
      ]);
    });

    test('the body sends a start date when setting up and a next date only when the customer moved it', () {
      final create = repeatBody(form());
      expect(create['start_date'], '2027-01-14');
      expect(create.containsKey('next_date'), isFalse);
      expect(create['items'], [
        {'variant_id': 'v1', 'quantity': 2},
      ]);
      expect(repeatBody(form(), edit: true, originalNext: '2027-01-14').containsKey('next_date'), isFalse);
      expect(repeatBody(form(start: '2027-01-21'), edit: true, originalNext: '2027-01-14')['next_date'], '2027-01-21');
      final pickup = repeatBody(form(fulfillment: 'pickup', branch: 'br1'));
      expect(pickup['address_id'], isNull);
      expect(pickup['branch_id'], 'br1');
      expect(pickup['slot_window'], 'any');
    });

    test('the next dates follow the rhythm', () {
      expect(upcomingDates('2027-01-14', 2), ['2027-01-14', '2027-01-28', '2027-02-11']);
      expect(upcomingDates('not a date', 2), isEmpty);
      expect(tomorrowInQatar(DateTime.utc(2027, 1, 9, 22)), '2027-01-11'); // 01:00 on the 10th in Qatar
    });

    test('the words read well in both languages', () {
      expect(en.repeatPercent(5), '5');
      expect(en.repeatPercent(7.5), '7.5');
      expect(en.repeatFrequency(1), 'Every week');
      expect(en.repeatFrequency(4), 'Every 4 weeks');
      expect(ar.repeatMethod('fawran'), 'تحويل فوران');
      expect(ar.repeatTitle, 'الطلبات المتكررة');
      for (final code in const ['sadad', 'cod', 'pay_at_pickup', 'fawran']) {
        expect(en.repeatMethodNote(code), isNotNull, reason: code);
        expect(ar.repeatMethodNote(code), isNotNull, reason: code);
      }
    });
  });

  group('repository', () {
    late FakeAdapter adapter;
    late RepeatOrdersRepository repo;

    setUp(() {
      final dio = Dio(BaseOptions(baseUrl: 'https://api.test/api/v1'));
      adapter = FakeAdapter((r) {
        if (r.path == '/me/repeat-orders/draft') return ok(draftJson());
        if (r.path == '/me/repeat-orders/rp1/skip') return ok(planJson());
        return const FakeReply(404, {'code': 'not_found'});
      });
      dio.httpClientAdapter = adapter;
      repo = RepeatOrdersRepository(ApiClient(dio));
    });

    test('a draft from a few items sends them one by one in the query', () async {
      final draft = await repo.draft(const FromItems({'v1': 2, 'v2': 1}));
      final q = adapter.requests.single.query;
      expect(q['source'], 'items');
      expect(q['items[0][variant_id]'], 'v1');
      expect(q['items[0][quantity]'], '2');
      expect(q['items[1][variant_id]'], 'v2');
      expect(draft.form.items, hasLength(2));
      expect(draft.skipped, ['Old sponge']);
      expect(draft.preview!.choices.map((c) => c.code), ['cod', 'sadad']);
    });

    test('a draft from an order or the cart says which', () async {
      await repo.draft(const FromOrder('o1'));
      await repo.draft(const FromCart());
      expect(adapter.requests[0].query['order_id'], 'o1');
      expect(adapter.requests[1].query['source'], 'cart');
    });

    test('actions post to the plan', () async {
      await repo.act('rp1', RepeatAction.skip);
      expect(adapter.requests.single.method, 'POST');
      expect(adapter.requests.single.path, '/me/repeat-orders/rp1/skip');
    });
  });

  group('links', () {
    test('a repeat order message opens the plan', () {
      expect(DeepLinks.fromString('albahar://repeat-orders/rp1'), '/repeat-orders/rp1');
      expect(DeepLinks.fromString('albahar://repeat-orders'), '/repeat-orders');
      expect(notificationLocation({'event': 'repeat_order.reminder', 'reference': 'rp1'}), '/repeat-orders/rp1');
      expect(notificationLocation({'event': 'repeat_order.paused'}), '/repeat-orders');
      expect(notificationLocation({'event': 'repeat_order.placed', 'reference': 'o7'}), '/orders/o7');
      expect(notificationLocation({'event': 'repeat_order.placed', 'deep_link': 'albahar://orders/o9'}), '/orders/o9');
      expect(notificationCategory('repeat_order.reminder'), isNot('marketing'));
    });
  });

  group('screens', () {
    FakeHandler withRepeat({
      List<Map<String, dynamic>>? plans,
      bool enabled = true,
      Map<String, dynamic>? order,
    }) => backend(
      extra: (r) {
        if (r.path == '/repeat-orders/config') return ok(configJson(enabled: enabled));
        if (r.method == 'GET' && r.path == '/me/repeat-orders') return ok(plans ?? [planJson()]);
        if (r.method == 'GET' && r.path == '/me/repeat-orders/rp1') return ok({...planJson(), 'history': <Object?>[]});
        if (r.method == 'POST' && r.path == '/me/repeat-orders/rp1/skip') {
          return ok({...planJson(), 'next_date': '2027-01-28'});
        }
        if (r.method == 'POST' && r.path == '/me/repeat-orders/rp1/cancel') return ok(planJson(status: 'cancelled'));
        if (r.method == 'GET' && r.path == '/me/repeat-orders/draft') return ok(draftJson());
        if (r.method == 'POST' && r.path == '/me/repeat-orders/preview') return ok(previewJson());
        if (r.method == 'POST' && r.path == '/me/repeat-orders') return ok(planJson(id: 'rp2'), status: 201);
        if (r.method == 'GET' && r.path == '/orders/o1' && order != null) return ok(order);
        return null;
      },
    );

    testWidgets('my repeat orders: the plan, its next date, the saving; skip and cancel', (t) async {
      final h = await boot(t, withRepeat());
      await go(t, h, '/repeat-orders');
      expect(find.text(en.repeatTitle), findsWidgets);
      expect(find.text(en.repeatFrequency(2)), findsOneWidget);
      expect(find.textContaining('QAR 34.20'), findsOneWidget);
      expect(find.text(en.repeatYouSave('QAR 1.80', '5')), findsOneWidget);

      await tapText(t, en.repeatActionSkip);
      expect(h.adapter.where('POST', '/me/repeat-orders/rp1/skip'), hasLength(1));

      await tapText(t, en.repeatActionCancel);
      expect(find.text(en.repeatCancelTitle), findsOneWidget);
      await tapText(t, en.repeatCancelConfirm);
      expect(h.adapter.where('POST', '/me/repeat-orders/rp1/cancel'), hasLength(1));
      await teardown(t);
    });

    testWidgets('a message about one plan shows it first; nothing is shown while the feature is off', (t) async {
      final h = await boot(t, withRepeat(plans: [planJson(id: 'rp0'), planJson()]), height: 2400);
      await go(t, h, '/repeat-orders/rp1');
      final first = t.getTopLeft(find.byKey(const ValueKey('repeat-skip-rp1')));
      final second = t.getTopLeft(find.byKey(const ValueKey('repeat-skip-rp0')));
      expect(first.dy, lessThan(second.dy));
      await teardown(t);

      final off = await boot(t, withRepeat(enabled: false));
      await go(t, off, '/repeat-orders');
      expect(find.text(en.repeatOff), findsOneWidget);
      expect(off.adapter.where('GET', '/me/repeat-orders'), isEmpty);
      await teardown(t);
    });

    testWidgets('"Repeat this order" opens the sheet filled from the order and saves the plan', (t) async {
      final h = await boot(
        t,
        withRepeat(order: {...orderDetail('o1', status: 'completed'), 'repeat_order_id': 'rp1'}),
        height: 1400,
      );
      await go(t, h, '/orders/o1');
      // The order placed by a repeat order carries the badge.
      expect(find.byKey(const ValueKey('order-repeat-chip')), findsOneWidget);
      await tapText(t, en.repeatThis);
      expect(h.adapter.where('GET', '/me/repeat-orders/draft').single.query['order_id'], 'o1');
      expect(find.text(en.repeatSetupTitle), findsOneWidget);
      expect(find.text(en.repeatSkippedItems('Old sponge')), findsOneWidget);
      // Fawran is not offered by this quote, so it is not a choice.
      expect(find.byKey(const ValueKey('repeat-pay-cod')), findsOneWidget);
      expect(find.byKey(const ValueKey('repeat-pay-fawran')), findsNothing);
      expect(find.text(en.repeatSavingLine('5')), findsOneWidget);

      await t.tap(find.byKey(const ValueKey('repeat-save')));
      await settle(t);
      final body = h.adapter.where('POST', '/me/repeat-orders').single.body as Map;
      expect(body['source_order_id'], 'o1');
      expect(body['payment_method'], 'cod');
      expect(body['items'], hasLength(2));
      await teardown(t);
    });

    testWidgets('Arabic: the page reads right to left with the Arabic words', (t) async {
      final h = await boot(t, withRepeat(), locale: 'ar');
      await go(t, h, '/repeat-orders');
      expect(find.text(ar.repeatTitle), findsWidgets);
      expect(find.text(ar.repeatFrequency(2)), findsOneWidget);
      expect(Directionality.of(t.element(find.text(ar.repeatFrequency(2)))), TextDirection.rtl);
      await back(t);
      await teardown(t);
    });
  });
}

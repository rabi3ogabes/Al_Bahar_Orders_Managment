@Timeout(Duration(minutes: 5))
library;

import 'package:albahar_customer/core/router/deep_links.dart';
import 'package:albahar_customer/features/running_low/domain/running_low_models.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';
import '../../qa/customer_fixtures.dart';
import '../../qa/side_windows_test.dart' show ar, backend, boot, en, go, settle, teardown, tapText;
import '../../qa/test_fonts.dart';

const reminderId = '0d9a4f7e-5b2a-4c1e-9a77-1f2e3d4c5b6a';

Map<String, dynamic> lowItem(String id, {bool available = true, int daysLeft = 1, String basis = 'learned', int qty = 2}) => {
  'product': productCard(id, amount: '18.50'),
  'variant_id': 'v$id',
  'quantity': qty,
  'last_ordered_on': '2026-12-01',
  'due_on': '2026-12-31',
  'days_left': daysLeft,
  'due_label': 'In $daysLeft days',
  'basis': basis,
  'interval_days': 30,
  'available': available,
  'note': available ? null : 'Not available right now',
};

Map<String, dynamic> screenJson({bool canRepeat = true, bool allMuted = false}) => {
  'items': [lowItem('1'), lowItem('2', available: false, daysLeft: -2, basis: 'product')],
  'can_repeat': canRepeat,
  'all_muted': allMuted,
};

void main() {
  setUpAll(loadAppFonts);

  group('rules', () {
    test('only a real reminder id is passed on', () {
      expect(reminderIdFrom(reminderId), reminderId);
      expect(reminderIdFrom('1 OR 1=1'), isNull);
      expect(reminderIdFrom(null), isNull);
    });

    test('what can be bought starts ticked at the last quantity; what cannot is left out', () {
      final s = LowScreen.fromJson(screenJson());
      expect(s.items, hasLength(2));
      expect(s.items[1].canBuy, isFalse);
      expect(s.items[1].note, 'Not available right now');
      expect(initialPicks(s.items), {'v1': 2});
    });

    test('the reorder body keeps to 12 items and sane quantities, with the reminder it came from', () {
      final picks = {for (var i = 0; i < 15; i++) 'v$i': i == 0 ? 400 : 1};
      final body = reorderBody(picks, reminderId);
      expect(body['items'], hasLength(12));
      expect((body['items'] as List).first, {'variant_id': 'v0', 'quantity': 99});
      expect(body['reminder_id'], reminderId);
      expect(reorderBody({'v1': 0, 'v2': 1}, null), {
        'items': [
          {'variant_id': 'v2', 'quantity': 1},
        ],
      });
    });

    test('how soon it runs out', () {
      expect(lowDue(-1), LowDue.overdue);
      expect(lowDue(0), LowDue.today);
      expect(lowDue(1), LowDue.tomorrow);
      expect(lowDue(5), LowDue.inDays);
    });

    test('the reminder opens the one-tap screen and counts as marketing', () {
      expect(DeepLinks.fromString('albahar://running-low?r=$reminderId'), '/running-low?r=$reminderId');
      expect(notificationLocation({'event': 'running_low.reminder'}), '/running-low');
      expect(notificationCategory('running_low.reminder'), 'marketing');
    });

    test('the words are there in both languages', () {
      expect(en.lowTitle, 'Running low?');
      expect(ar.lowTitle, 'قرب يخلص؟');
      expect(en.lowReorder(2), 'Add 2 to bag');
      expect(ar.lowAddedSome(1, 'صابون'), contains('صابون'));
    });
  });

  group('screen', () {
    FakeHandler withLow({bool enabled = true, bool repeat = true, bool allMuted = false}) => backend(
      extra: (r) {
        if (r.path == '/running-low/config') return ok({'enabled': enabled});
        if (r.path == '/repeat-orders/config') return ok({'enabled': repeat, 'discount_percent': 5});
        if (r.method == 'GET' && r.path == '/me/running-low') return ok(screenJson(canRepeat: repeat, allMuted: allMuted));
        if (r.method == 'GET' && r.path == '/me/running-low/preferences') {
          return ok({
            'all_muted': allMuted,
            'muted_products': [
              {'product_id': 'p9', 'name': 'Glass cleaner'},
            ],
          });
        }
        if (r.method == 'POST' && r.path == '/me/running-low/mutes') {
          return ok({
            'all_muted': false,
            'muted_products': [
              {'product_id': '1', 'name': 'Product 1'},
            ],
          });
        }
        if (r.method == 'POST' && r.path == '/me/running-low/reorder') {
          return ok({
            'added': 1,
            'skipped': <Object?>[],
            'cart': cartJson(),
          });
        }
        if (r.method == 'GET' && r.path == '/me/repeat-orders/draft') return ok(<String, dynamic>{'items': <Object?>[]});
        return null;
      },
    );

    testWidgets('the reminder opens the list ticked and ready; one tap puts it in the bag', (t) async {
      final h = await boot(t, withLow(), height: 1400);
      await go(t, h, '/running-low?r=$reminderId');
      final read = h.adapter.where('GET', '/me/running-low').last;
      expect(read.query['reminder_id'], reminderId);
      expect(find.text(en.lowDueTomorrow), findsOneWidget);
      expect(find.text(en.lowBasisLearned(30)), findsOneWidget);
      expect(find.text('Not available right now'), findsOneWidget);
      expect(find.text(en.lowReorder(1)), findsOneWidget);
      expect(find.text(en.lowMakeRepeat), findsOneWidget);

      await t.tap(find.byKey(const ValueKey('low-reorder')));
      await settle(t);
      final body = h.adapter.where('POST', '/me/running-low/reorder').single.body as Map;
      expect(body['reminder_id'], reminderId);
      expect(body['items'], [
        {'variant_id': 'v1', 'quantity': 2},
      ]);
      await teardown(t);
    });

    testWidgets('"Make it a repeat order" sends the ticked items; a product can be muted', (t) async {
      final h = await boot(t, withLow(), height: 1400);
      await go(t, h, '/running-low');
      await tapText(t, en.lowMakeRepeat);
      final q = h.adapter.where('GET', '/me/repeat-orders/draft').single.query;
      expect(q['source'], 'items');
      expect(q['items[0][variant_id]'], 'v1');
      expect(q['items[0][quantity]'], '2');
      await teardown(t);

      final m = await boot(t, withLow(), height: 1400);
      await go(t, m, '/running-low');
      await tapText(t, en.lowMuteOne);
      expect((m.adapter.where('POST', '/me/running-low/mutes').single.body as Map)['product_id'], '1');
      await teardown(t);
    });

    testWidgets('without repeat orders there is no "Make it a repeat order"; while off, nothing is asked', (t) async {
      final h = await boot(t, withLow(repeat: false), height: 1400);
      await go(t, h, '/running-low');
      expect(find.text(en.lowMakeRepeat), findsNothing);
      expect(find.text(en.lowReorder(1)), findsOneWidget);
      await teardown(t);

      final off = await boot(t, withLow(enabled: false));
      await go(t, off, '/running-low');
      expect(find.text(en.lowOff), findsOneWidget);
      expect(off.adapter.where('GET', '/me/running-low'), isEmpty);
      await teardown(t);
    });

    testWidgets('the account and the notification settings offer the reminders and the muted products', (t) async {
      final h = await boot(t, withLow(), height: 1600);
      await go(t, h, '/account');
      expect(find.text(en.lowTitle), findsWidgets);
      expect(find.text(en.repeatTitle), findsWidgets);
      await go(t, h, '/preferences/notifications');
      expect(find.byKey(const ValueKey('low-switch')), findsOneWidget);
      expect(find.text('Glass cleaner'), findsOneWidget);
      await teardown(t);
    });

    testWidgets('Arabic: the list reads right to left', (t) async {
      final h = await boot(t, withLow(), locale: 'ar', height: 1400);
      await go(t, h, '/running-low');
      expect(find.text(ar.lowTitle), findsWidgets);
      expect(find.text(ar.lowDueTomorrow), findsOneWidget);
      expect(Directionality.of(t.element(find.text(ar.lowDueTomorrow))), TextDirection.rtl);
      await teardown(t);
    });
  });
}

@Timeout(Duration(minutes: 5))
library;

// "My alerts", the calm way: a wishlist price watch is marked as such, the list says how often messages come, and one control stops every
// alert after a confirmation (it comes back if the server refuses). `/alerts` opens the same list as a page of its own.
import 'package:albahar_customer/features/alerts/domain/alert_models.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';
import '../../qa/side_windows_test.dart' show backend, boot, en, go, settle, teardown;
import '../../qa/test_fonts.dart';

Map<String, dynamic> _alert(String id, {String source = 'customer', String name = 'Glass storage jars'}) => {
  'id': id,
  'type': source == 'wishlist' ? 'price_drop' : 'back_in_stock',
  'source': source,
  'product': {'id': 'p-$id', 'slug': 'p-$id', 'name': name, 'image_url': null, 'thumb_url': null},
  'variant': {'id': 'v-$id', 'name': null},
  'branch_id': null,
  'reference_price': money('40.00'),
  'current_price': money('40.00'),
  'in_stock': source == 'wishlist',
  'since': '2026-12-01T12:00:00+03:00',
  'expires_at': '2027-03-01T12:00:00+03:00',
};

void main() {
  setUpAll(loadAppFonts);

  test('an alert knows whether it watches a wishlist product; the store says what it offers', () {
    expect(StockAlert.fromJson(_alert('a1', source: 'wishlist')).fromWishlist, isTrue);
    expect(StockAlert.fromJson(_alert('a2')).fromWishlist, isFalse);
    expect(StockAlert.fromJson({..._alert('a3')}..remove('source')).fromWishlist, isFalse, reason: 'an older server');
    final cfg = AlertsConfig.fromJson({
      'back_in_stock': true,
      'price_drop': true,
      'wishlist_watch': true,
      'daily_digest': false,
    });
    expect(cfg.wishlistWatch, isTrue);
    expect(cfg.dailyDigest, isFalse);
    expect(
      AlertsConfig.fromJson(const {}).wishlistWatch,
      isFalse,
      reason: 'nothing is promised before the server answers',
    );
  });

  group('My alerts', () {
    Future<void> open(WidgetTester t, dynamic h) async {
      await go(t, h, '/alerts');
      await settle(t);
    }

    testWidgets('marks wishlist watches, says how often messages come, and stops every alert after a confirmation', (
      t,
    ) async {
      var stopped = 0;
      final h = await boot(
        t,
        backend(
          extra: (r) {
            if (r.method == 'GET' && r.path == '/stock-alerts/config') {
              return ok({'back_in_stock': true, 'price_drop': true, 'wishlist_watch': true, 'daily_digest': true});
            }
            if (r.method == 'GET' && r.path == '/me/stock-alerts') {
              return ok(
                stopped > 0 ? <Object>[] : [_alert('a1', source: 'wishlist', name: 'Linen tea towels'), _alert('a2')],
              );
            }
            if (r.method == 'POST' && r.path == '/me/stock-alerts/stop-all') {
              stopped++;
              return ok({'subscribed': false, 'stopped': true, 'removed': 2});
            }
            return null;
          },
        ),
      );
      await open(t, h);
      expect(find.text(en.alertsTitle), findsOneWidget, reason: 'a page of its own');
      expect(find.text('Linen tea towels'), findsOneWidget);
      expect(find.byKey(const ValueKey('alert-from-wishlist')), findsOneWidget);
      expect(find.text(en.alertsCalmNote), findsOneWidget);

      final stop = find.byKey(const ValueKey('alerts-stop-all'));
      await t.scrollUntilVisible(stop, 200, scrollable: find.byType(Scrollable).last);
      await t.tap(stop);
      await settle(t);
      expect(find.text(en.alertsStopAllConfirm), findsOneWidget);
      await t.tap(find.text(en.alertsStopAllYes));
      await settle(t);
      expect(stopped, 1);
      expect(find.text('Linen tea towels'), findsNothing);
      expect(find.text(en.alertsEmptyTitle), findsOneWidget);
      await teardown(t);
    });

    testWidgets('a stop the server refuses puts the alerts back', (t) async {
      final h = await boot(
        t,
        backend(
          extra: (r) {
            if (r.method == 'GET' && r.path == '/me/stock-alerts') return ok([_alert('a1')]);
            if (r.method == 'POST' && r.path == '/me/stock-alerts/stop-all') {
              return const FakeReply(500, {'message': 'Boom', 'code': 'server_error'});
            }
            return null;
          },
        ),
      );
      await open(t, h);
      expect(
        find.text(en.alertsCalmNote),
        findsNothing,
        reason: 'not promised unless the store sends one message a day',
      );
      final stop = find.byKey(const ValueKey('alerts-stop-all'));
      await t.scrollUntilVisible(stop, 200, scrollable: find.byType(Scrollable).last);
      await t.tap(stop);
      await settle(t);
      await t.tap(find.text(en.alertsStopAllYes));
      await settle(t);
      expect(find.text('Glass storage jars'), findsOneWidget, reason: 'it came back');
      await teardown(t);
    });
  });
}

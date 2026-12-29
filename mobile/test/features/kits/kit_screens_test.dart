@Timeout(Duration(minutes: 5))
library;

// Ready-made kits in the customer app: the home shelf, the kit page (and a kit that is gone), adding a kit to the cart, the cart's kit line
// with what it saves, and Arabic at text size 1.3.
import 'package:albahar_customer/core/router/deep_links.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';
import '../../qa/customer_fixtures.dart';
import '../../qa/side_windows_test.dart' show ar, backend, boot, en, go, settle, teardown;
import '../../qa/test_fonts.dart';
import 'kit_models_test.dart' show kitJson;

void main() {
  setUpAll(loadAppFonts);

  Map<String, dynamic> cartWithKit() => {
    ...cartJson(),
    'kits': [
      {
        'id': 'ck1',
        'kit_id': 'k1',
        'kit': kitJson(),
        'quantity': 1,
        'unit_price': money('105.00'),
        'line_total': money('105.00'),
        'saving': money('15.00'),
        'available': true,
        'issue': null,
        'price_changed': false,
      },
    ],
    'items_count': 3,
    'kit_savings': money('15.00'),
  };

  testWidgets('the home page shows the kits shelf, and Add kit puts one in the cart', (t) async {
    final asked = <Map<String, dynamic>>[];
    final homeQueries = <Map<String, dynamic>>[];
    final h = await boot(
      t,
      backend(
        extra: (r) {
          if (r.method == 'GET' && r.path == '/kits') {
            homeQueries.add(r.query);
            return ok([kitJson()]);
          }
          if (r.method == 'POST' && r.path == '/cart/kits') {
            asked.add(Map<String, dynamic>.from(r.body as Map));
            return ok(cartWithKit(), status: 201);
          }
          return null;
        },
      ),
    );
    await go(t, h, '/home');
    await settle(t, 10);
    final card = find.text('Kitchen starter kit');
    await t.scrollUntilVisible(card.first, 300, scrollable: find.byType(Scrollable).first);
    await settle(t);
    expect(card, findsWidgets);
    expect(find.text(en.kitsHomeTitle), findsOneWidget);
    expect(homeQueries.any((q) => q['home'] == '1'), isTrue, reason: 'the home shelf asks for home kits');

    final add = find.bySemanticsLabel('${en.kitAdd} · Kitchen starter kit');
    await t.ensureVisible(add.first);
    await t.tap(add.first);
    await settle(t, 8);
    expect(asked.single, {'kit_id': 'k1', 'quantity': 1});
    expect(find.text(en.kitAdded), findsOneWidget);
    await teardown(t);
  });

  testWidgets('the kit page lists what is inside and the saving; a kit that is gone says so', (t) async {
    final h = await boot(
      t,
      backend(
        extra: (r) {
          if (r.method == 'GET' && r.path == '/kits/kitchen-starter') return ok(kitJson(perCustomer: 2, left: 2));
          if (r.method == 'GET' && r.path == '/kits/gone') {
            return const FakeReply(404, {'message': 'Not found', 'code': 'not_found'});
          }
          return null;
        },
      ),
    );
    await go(t, h, '/kits/kitchen-starter');
    await settle(t);
    expect(find.text(en.kitInside), findsOneWidget);
    expect(find.text('Non-stick pan'), findsOneWidget);
    expect(find.text('Dish rack'), findsOneWidget);
    expect(find.text(en.kitLimitPerCustomer(2)), findsOneWidget);
    expect(find.textContaining(en.kitSaveMoney('QAR 15.00')), findsOneWidget);
    expect(find.text(en.kitAdd), findsOneWidget);

    await go(t, h, '/kits/gone');
    await settle(t);
    expect(find.text(en.kitNotFound), findsOneWidget);
    await teardown(t);
  });

  testWidgets('the cart shows the kit as one line with what it saves, and removes it', (t) async {
    var removed = false;
    final h = await boot(
      t,
      backend(
        extra: (r) {
          if (r.method == 'GET' && r.path == '/cart') return ok(removed ? cartJson() : cartWithKit());
          if (r.method == 'DELETE' && r.path == '/cart/kits/ck1') {
            removed = true;
            return ok(cartJson());
          }
          return null;
        },
      ),
    );
    await go(t, h, '/cart');
    await settle(t, 8);
    expect(find.text(en.kitCartLabel), findsWidgets);
    expect(find.text('Kitchen starter kit'), findsOneWidget);
    expect(find.text(en.kitCartSaving('QAR 15.00')), findsWidgets);
    expect(find.text(en.kitSavingsRow), findsOneWidget);

    await t.ensureVisible(find.text(en.kitRemove));
    await t.tap(find.text(en.kitRemove));
    await settle(t, 8);
    expect(removed, isTrue);
    expect(find.text('Kitchen starter kit'), findsNothing);
    await teardown(t);
  });

  testWidgets('the kits page reads right to left in Arabic at text size 1.3 without a layout error', (t) async {
    t.platformDispatcher.textScaleFactorTestValue = 1.3;
    addTearDown(t.platformDispatcher.clearTextScaleFactorTestValue);
    final h = await boot(
      t,
      locale: 'ar',
      backend(
        arabic: true,
        extra: (r) {
          if (r.method == 'GET' && r.path == '/kits') {
            return ok([kitJson(), kitJson(id: 'k2', available: false, availableQuantity: 0)]);
          }
          return null;
        },
      ),
    );
    await go(t, h, '/kits');
    await settle(t);
    expect(find.text(ar.kitsTitle), findsOneWidget);
    expect(find.text(ar.kitSoldOut), findsOneWidget);
    expect(t.takeException(), isNull);
    await teardown(t);
  });

  test('kit and alert links open inside the app', () {
    expect(DeepLinks.fromString('albahar://kits'), '/kits');
    expect(DeepLinks.fromString('albahar://kits/kitchen-starter'), '/kits/kitchen-starter');
    expect(DeepLinks.fromString('albahar://alerts'), '/alerts');
    expect(DeepLinks.fromString('/kits/a/b'), isNull);
  });
}

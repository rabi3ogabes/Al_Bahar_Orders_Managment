// The branch and driver apps: the lines of a ready-made kit are listed together under the kit's name (so they are packed and handed over
// as one), and "My ratings" shows the driver his average, the last 30 days, how the stars spread and the latest words (first name only).
import 'package:albahar_customer/ops/driver/driver_home.dart';
import 'package:albahar_customer/ops/driver/driver_ratings.dart';
import 'package:albahar_customer/ops/ops_models.dart';
import 'package:albahar_customer/ops/ops_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'ops_test_kit.dart';

const _phone = Variant('390 en', Size(390, 844), kEn);
const _phoneAr = Variant('360 ar 1.3', Size(360, 640), kAr, scale: 1.3);

Map<String, dynamic> _line(String id, String name, {String? bundle, int quantity = 1}) => {
  'id': id,
  'name': name,
  'variant_name': null,
  'sku': null,
  'quantity': quantity,
  if (bundle != null) 'kit': {'bundle_id': bundle, 'kit_id': 'k1', 'name': 'Laundry day kit', 'kits': 2},
};

final _items = [
  _line('i1', 'Detergent 3 L', bundle: 'B1', quantity: 2),
  _line('i2', 'Dish soap'),
  _line('i3', 'Laundry basket', bundle: 'B1', quantity: 2),
];

Map<String, dynamic> _ratings({int count = 3}) => {
  'average': count == 0 ? null : 4.67,
  'count': count,
  'last_30_days': {'average': count == 0 ? null : 4.5, 'count': count == 0 ? 0 : 2},
  'distribution': {'5': count == 0 ? 0 : 2, '4': count == 0 ? 0 : 1, '3': 0, '2': 0, '1': 0},
  'recent': [
    if (count > 0) ...[
      {
        'id': 'r1',
        'rating': 5,
        'tags': [
          {'key': 'polite', 'label': 'Polite'},
        ],
        'comment': '<b>Very kind</b>, thank you',
        'customer': 'Mariam',
        'at': '2026-12-20T18:00:00+03:00',
      },
      {
        'id': 'r2',
        'rating': 4,
        'tags': <Object>[],
        'comment': null,
        'customer': 'Khalid',
        'at': '2026-12-18T12:00:00+03:00',
      },
    ],
  ],
};

void main() {
  group('kit lines in the ops apps', () {
    test('a line reads its kit; lines of one kit come together at the place of the first', () {
      final items = OpsItem.listFrom(_items);
      expect(items.first.kit?.name, 'Laundry day kit');
      expect(items[1].kit, isNull);
      final groups = groupOpsItems(items);
      expect(groups, hasLength(2));
      expect(groups.first.kit?.bundleId, 'B1');
      expect(groups.first.items.map((i) => i.id), ['i1', 'i3']);
      expect(groups.last.kit, isNull);
      expect(OpsKitTag.maybe({'bundle_id': ''}), isNull);
      expect(OpsKitTag.maybe('nope'), isNull);
    });

    testWidgets('the parcel list shows the kit name, its count and its lines together', (tester) async {
      useVariant(tester, _phone);
      await tester.pumpWidget(
        opsHost(
          Scaffold(
            body: SingleChildScrollView(child: PanelItems(items: OpsItem.listFrom(_items))),
          ),
          FakeOps(),
          variant: _phone,
        ),
      );
      await settle(tester);
      expect(find.text('Kit: Laundry day kit'), findsOneWidget);
      expect(find.byKey(const ValueKey('ops-kit-B1')), findsOneWidget);
      expect(
        find.descendant(of: find.byKey(const ValueKey('ops-kit-B1')), matching: find.text('Detergent 3 L')),
        findsOneWidget,
      );
      expect(
        find.descendant(of: find.byKey(const ValueKey('ops-kit-B1')), matching: find.text('Dish soap')),
        findsNothing,
      );
      expect(find.text('Pack these together as one kit.'), findsOneWidget);
      expect(find.text('Items · 5'), findsOneWidget);
    });

    testWidgets('Arabic with large text: no overflow', (tester) async {
      useVariant(tester, _phoneAr);
      await tester.pumpWidget(
        opsHost(
          Scaffold(
            body: SingleChildScrollView(child: PanelItems(items: OpsItem.listFrom(_items))),
          ),
          FakeOps(),
          variant: _phoneAr,
        ),
      );
      await settle(tester);
      expect(find.text('باقة: Laundry day kit'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });

  group('My ratings (driver)', () {
    test('reads the average, the last 30 days, the spread and the latest words', () {
      final r = DriverRatings.fromJson(_ratings());
      expect(r.average, closeTo(4.67, 0.001));
      expect(r.recentCount, 2);
      expect(r.distribution[5], 2);
      expect(r.share(5), closeTo(2 / 3, 0.001));
      expect(r.recent.first.customer, 'Mariam');
      expect(r.recent.first.tags, ['Polite']);
      expect(DriverRatings.fromJson(_ratings(count: 0)).isEmpty, isTrue);
      expect(DriverRatings.fromJson(_ratings(count: 0)).share(5), 0);
    });

    testWidgets('opens from the home header and shows the words as plain text', (tester) async {
      useVariant(tester, _phone);
      await tester.pumpWidget(
        opsHost(
          const DriverHome(),
          FakeOps(),
          variant: _phone,
          overrides: [driverRatingsProvider.overrideWith((ref) async => DriverRatings.fromJson(_ratings()))],
        ),
      );
      await settle(tester);
      await tester.tap(find.byKey(const ValueKey('open-my-ratings')));
      await settle(tester);
      expect(find.text('My ratings'), findsOneWidget);
      expect(find.byKey(const ValueKey('driver-rating-average')), findsOneWidget);
      expect(find.text('4.7'), findsOneWidget);
      expect(
        find.text('<b>Very kind</b>, thank you'),
        findsOneWidget,
        reason: 'customer words are never read as markup',
      );
      expect(find.textContaining('Mariam'), findsOneWidget);
      expect(find.text('No comment'), findsOneWidget);
      expect(find.text('Polite'), findsOneWidget);
    });

    testWidgets('no ratings yet: a friendly empty state, in Arabic with large text', (tester) async {
      useVariant(tester, _phoneAr);
      await tester.pumpWidget(
        opsHost(
          const DriverRatingsScreen(),
          FakeOps(),
          variant: _phoneAr,
          overrides: [driverRatingsProvider.overrideWith((ref) async => DriverRatings.fromJson(_ratings(count: 0)))],
        ),
      );
      await settle(tester);
      expect(find.text('لا توجد تقييمات بعد'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });
}

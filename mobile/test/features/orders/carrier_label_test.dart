import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/features/orders/presentation/carrier_label.dart';
import 'package:albahar_customer/features/orders/presentation/order_sections.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_providers.dart';
import 'package:albahar_customer/l10n/generated/app_localizations.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';

final _en = lookupAppLocalizations(const Locale('en'));
final _ar = lookupAppLocalizations(const Locale('ar'));

DeliveryInfo _delivery({String? provider, String? label}) =>
    DeliveryInfo.maybe({'status': 'out_for_delivery', 'provider': ?provider, 'provider_label': ?label})!;

Order _order(Map<String, dynamic> delivery) => Order.fromJson({
  'id': 'o1',
  'number': 'AB1',
  'status': 'out_for_delivery',
  'status_label': 'Out for delivery',
  'items': <Object>[],
  'fulfillments': [
    {
      'id': 'f1',
      'number': 'AB1-1',
      'type': 'delivery',
      'status': 'out_for_delivery',
      'branch': {'id': 'b1', 'name': 'West Bay'},
      'delivery': delivery,
    },
  ],
});

Future<void> _pumpCard(WidgetTester t, Map<String, dynamic> delivery, Locale locale) async {
  t.view.physicalSize = const Size(430, 2400);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  await t.pumpWidget(
    ProviderScope(
      overrides: [orderTimelineProvider('o1').overrideWith((ref) async => const <TimelineEntry>[])],
      child: wrapApp(
        SingleChildScrollView(
          child: OrderSections(order: _order(delivery), actions: const SizedBox()),
        ),
        locale: locale,
      ),
    ),
  );
  await t.pump();
}

void main() {
  group('who brings the parcel', () {
    test('the server\'s words when it sends them', () {
      expect(carrierLabel(_en, _delivery(provider: 'internal', label: 'Al Bahar delivery')), 'Al Bahar delivery');
      expect(carrierLabel(_ar, _delivery(provider: 'internal', label: 'توصيل البحار')), 'توصيل البحار');
      expect(carrierLabel(_en, _delivery(provider: 'provider', label: 'Swift Couriers')), 'Swift Couriers');
    });

    test('the app\'s own words for an older server, never the code "internal"', () {
      expect(carrierLabel(_en, _delivery(provider: 'internal')), 'Al Bahar delivery');
      expect(carrierLabel(_ar, _delivery(provider: 'internal')), 'توصيل البحار');
      expect(carrierLabel(_en, _delivery(provider: 'provider')), 'Delivery company');
      expect(carrierLabel(_ar, _delivery(provider: 'provider')), 'شركة توصيل');
      expect(carrierLabel(_en, _delivery(provider: 'internal', label: '  ')), 'Al Bahar delivery');
      // Nothing to say: no row.
      expect(carrierLabel(_en, _delivery()), isNull);
      expect(carrierLabel(_en, _delivery(provider: 'some_code')), isNull);
    });

    testWidgets('the delivery card says "توصيل البحار" in Arabic, right to left', (t) async {
      await _pumpCard(t, {'status': 'out_for_delivery', 'provider': 'internal'}, const Locale('ar'));
      expect(find.text('توصيل البحار'), findsOneWidget);
      expect(find.text('internal'), findsNothing);
      expect(find.textContaining('شركة التوصيل'), findsOneWidget);
      expect(Directionality.of(t.element(find.text('توصيل البحار'))), TextDirection.rtl);
    });

    testWidgets('the delivery card names the courier company the server sends', (t) async {
      await _pumpCard(t, {
        'status': 'out_for_delivery',
        'provider': 'provider',
        'provider_label': 'Swift Couriers',
      }, const Locale('en'));
      expect(find.text('Swift Couriers'), findsOneWidget);
      expect(find.text('provider'), findsNothing);
    });
  });
}

import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/features/orders/presentation/order_sections.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_providers.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';

Future<void> _pump(WidgetTester t, Map<String, dynamic> address) async {
  t.view.physicalSize = const Size(430, 2400);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  final order = Order.fromJson({
    'id': 'o1',
    'number': 'AB1',
    'status': 'confirmed',
    'status_label': 'Confirmed',
    'items': <Object>[],
    'address': address,
  });
  await t.pumpWidget(
    ProviderScope(
      overrides: [orderTimelineProvider('o1').overrideWith((ref) async => const <TimelineEntry>[])],
      child: wrapApp(
        SingleChildScrollView(
          child: OrderSections(order: order, actions: const SizedBox()),
        ),
      ),
    ),
  );
  await t.pump();
}

void main() {
  testWidgets('an order to collect names its branch, and does not say it is being delivered', (t) async {
    await _pump(t, {'pickup_branch': 'West Bay Flagship', 'pickup_branch_id': 'b1'});
    expect(find.text('Pickup branch'), findsOneWidget);
    expect(find.text('West Bay Flagship'), findsOneWidget);
    expect(find.text('Delivering to'), findsNothing);
  });

  testWidgets('a delivery still says who it goes to', (t) async {
    await _pump(t, {'recipient_name': 'Noor', 'area': 'Al Sadd'});
    expect(find.text('Delivering to'), findsOneWidget);
    expect(find.text('Noor'), findsOneWidget);
    expect(find.text('Pickup branch'), findsNothing);
  });
}

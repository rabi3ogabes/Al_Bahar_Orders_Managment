import 'package:albahar_customer/ops/driver/driver_home.dart';
import 'package:albahar_customer/ops/ops_models.dart';
import 'package:albahar_customer/ops/staff/staff_home.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'ops_test_kit.dart';

/// "Drivers run delivery orders": the branch only follows those orders up (who has it, where it stands, a call button), and the
/// driver is told to collect the goods from the branch.

const _phone = Variant('390 en', Size(390, 844), kEn);
const _arabic = Variant('390 ar', Size(390, 844), kAr);

QueueOrder _led(String id, String status, String number) => QueueOrder.fromJson({
  'fulfillment_id': id,
  'status': status,
  'number': number,
  'customer_name': 'Hamad',
  'items_count': 1,
  'payment_method': 'cod',
  'grand_total': '120.00',
  'address': {'zone_number': '24'},
  'driver_led': true,
  'confirmed_at': DateTime.now().subtract(const Duration(minutes: 7)).toIso8601String(),
  'delivery': {
    'id': 'dl-$id',
    'status': 'accepted',
    'driver': {'id': 'u1', 'name': 'Omar', 'phone': '+97455500000'},
  },
});

FakeOps _branch() => FakeOps()
  ..overviewData = StaffOverview.fromJson({
    'branch': {'id': 'b1', 'name': 'Main'},
    'preparing': 1,
    'driver_led': true,
    'driver_led_counts': {'preparing': 1},
  })
  ..queues = {
    'preparing': [_led('p1', 'accepted', 'AB300100')],
  };

Future<void> _pump(
  WidgetTester tester,
  Widget home,
  FakeOps repo,
  Variant variant, {
  OpsRole role = OpsRole.staff,
}) async {
  useVariant(tester, variant);
  await tester.pumpWidget(opsHost(home, repo, variant: variant, role: role));
  await settle(tester);
}

void main() {
  for (final variant in [_phone, _arabic]) {
    testWidgets('a driver-led order is in Follow-up only, read only (${variant.name})', (tester) async {
      await _pump(tester, const StaffHome(), _branch(), variant);

      // To do, On the way, Follow-up, Drivers.
      expect(find.byType(Tab), findsNWidgets(4));
      expect(find.text('#AB300100'), findsNothing);

      await tester.tap(find.byType(Tab).at(2));
      await settle(tester);

      expect(find.text('#AB300100'), findsOneWidget);
      expect(find.byKey(const ValueKey('call-driver-p1')), findsOneWidget);
      expect(find.text(variant == _arabic ? 'بدء التحضير' : 'Start preparing'), findsNothing);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('without the mode the branch has its usual tabs', (tester) async {
    await _pump(tester, const StaffHome(), FakeOps(), _phone);
    expect(find.byType(Tab), findsNWidgets(3));
  });

  testWidgets('the driver is told to collect a driver-led order from the branch', (tester) async {
    final repo = FakeOps()
      ..jobList = [
        FakeOps.job(
          status: 'accepted',
          extra: {
            'driver_led': true,
            'branch': {'name': 'Main'},
          },
        ),
      ];
    await _pump(tester, const DriverHome(), repo, _phone, role: OpsRole.driver);
    expect(find.text('Collect from branch Main'), findsOneWidget);
  });
}

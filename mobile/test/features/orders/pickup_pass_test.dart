import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/features/orders/presentation/pickup_pass_screen.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_providers.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../../helpers/fakes.dart';

// The customer's pickup pass: the QR, and under it the short code the counter can type when the QR cannot be scanned
// (`manual_code` of GET /orders/{id}/fulfillments/{fid}/pickup-pass).

const _args = (orderId: 'o1', fulfillmentId: 'f1');

Future<void> _open(WidgetTester tester, PickupPass pass, {Locale locale = const Locale('en')}) async {
  tester.view.physicalSize = const Size(390, 1000);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    ProviderScope(
      overrides: [pickupPassProvider(_args).overrideWith((ref) async => pass)],
      child: wrapApp(const PickupPassScreen(orderId: 'o1', fulfillmentId: 'f1'), locale: locale),
    ),
  );
  await tester.pumpAndSettle();
}

const _pass = PickupPass(qrPayload: 'ABPK1.token', manualCode: 'K7M-4QX', branchName: 'Al Sadd');

void main() {
  test('the pass reads the short code from the server, and never prints it', () {
    final pass = PickupPass.fromJson({
      'qr_payload': 'ABPK1.token',
      'manual_code': 'K7M-4QX',
      'expires_at': '2026-12-31T10:00:00+03:00',
      'status': 'ready',
      'branch': {'id': 'b1', 'name': 'Al Sadd'},
    });
    expect(pass.manualCode, 'K7M-4QX');
    expect(pass.toString(), isNot(contains('K7M')));
    expect(PickupPass.fromJson({'qr_payload': 'ABPK1.token'}).manualCode, isNull, reason: 'an older server');
  });

  testWidgets('the code is under the QR, large and left to right, with the line that says what it is for', (tester) async {
    final semantics = tester.ensureSemantics();
    await _open(tester, _pass);

    final code = find.byKey(const ValueKey('pickup-manual-code'));
    expect(code, findsOneWidget);
    expect(find.text('K7M-4QX'), findsOneWidget);
    expect(find.text("If it can't be scanned, give the staff member this code."), findsOneWidget);
    expect(tester.getTopLeft(code).dy, greaterThan(tester.getBottomLeft(find.byType(QrImageView)).dy), reason: 'under the QR');
    final text = tester.widget<Text>(code);
    expect(text.textDirection, TextDirection.ltr);
    expect(text.style?.fontFamily, 'monospace');
    expect(text.style!.fontSize!, greaterThanOrEqualTo(24));
    // A screen reader spells it one character at a time.
    expect(find.bySemanticsLabel('Pickup code: K 7 M 4 Q X'), findsOneWidget);
    semantics.dispose();
  });

  testWidgets('Arabic: the line is Arabic and the code itself stays left to right', (tester) async {
    await _open(tester, _pass, locale: const Locale('ar'));

    expect(find.text('إن تعذّر المسح، أعطِ الموظف هذا الرمز.'), findsOneWidget);
    expect(find.text('K7M-4QX'), findsOneWidget);
    expect(tester.widget<Text>(find.byKey(const ValueKey('pickup-manual-code'))).textDirection, TextDirection.ltr);
    expect(tester.takeException(), isNull);
  });

  testWidgets('an older server without the code: the QR alone, no empty line', (tester) async {
    await _open(tester, const PickupPass(qrPayload: 'ABPK1.token', branchName: 'Al Sadd'));

    expect(find.byType(QrImageView), findsOneWidget);
    expect(find.byKey(const ValueKey('pickup-manual-code')), findsNothing);
    expect(find.text("If it can't be scanned, give the staff member this code."), findsNothing);
  });
}

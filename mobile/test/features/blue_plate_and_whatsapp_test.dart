import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/utils/blue_plate.dart';
import 'package:albahar_customer/core/widgets/blue_plate_fields.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/profile/domain/profile_models.dart';
import 'package:albahar_customer/features/profile/domain/whatsapp_updates.dart';
import 'package:albahar_customer/features/profile/presentation/state/whatsapp_updates_providers.dart';
import 'package:albahar_customer/features/profile/presentation/whatsapp_updates_widgets.dart';
import 'package:albahar_customer/features/public_config/domain/public_config.dart';
import 'package:albahar_customer/ops/ops_models.dart';
import 'package:albahar_customer/ops/ops_strings.dart';
import 'package:albahar_customer/ops/ops_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../helpers/fakes.dart';

Map<String, dynamic> _status({
  bool available = true,
  bool optedIn = false,
  String? source,
  String? phone = '+974 •••• 3456',
  bool needsPhone = false,
}) => {
  'available': available,
  'opted_in': optedIn,
  'opted_in_at': optedIn ? '2026-12-29T10:00:00+03:00' : null,
  'source': source,
  'phone': phone,
  'needs_phone': needsPhone,
};

/// `GET/PUT /me/whatsapp-updates` as the backend answers (WhatsAppUpdatesTest).
class _WaServer {
  _WaServer(this.status);
  Map<String, dynamic> status;
  FakeReply? putReply;

  FakeHandler get handler => (r) {
    switch ('${r.method} ${r.path}') {
      case 'GET /me/whatsapp-updates':
        return ok(status);
      case 'PUT /me/whatsapp-updates':
        if (putReply != null) return putReply!;
        final body = r.body as Map;
        status = _status(optedIn: body['opted_in'] == true, source: '${body['source']}');
        return ok(status);
      case 'GET /me/notification-preferences':
        return ok([]);
    }
    return error(404, 'not_found');
  };
}

Future<TestHarness> _pump(
  WidgetTester tester,
  Widget child,
  _WaServer server, {
  bool enabled = true,
  bool signedIn = true,
  Locale locale = const Locale('en'),
}) async {
  final h = await TestHarness.create(
    handler: server.handler,
    overrides: [
      whatsAppUpdatesEnabledProvider.overrideWithValue(enabled),
      isAuthenticatedProvider.overrideWithValue(signedIn),
    ],
  );
  await tester.pumpWidget(
    UncontrolledProviderScope(
      container: h.container,
      child: wrapApp(child, locale: locale),
    ),
  );
  await tester.pumpAndSettle();
  return h;
}

void main() {
  group('blue plate rules (the same as the server and the web store)', () {
    test('Arabic digits, spaces and leading zeros are cleaned; the ranges are 99 / 999 / 9999', () {
      expect(BluePlateRules.clean('٠٤٥'), '45');
      expect(BluePlateRules.clean(' 8 2 0 '), '820');
      expect(BluePlateRules.clean('۱۲'), '12');
      expect(BluePlateRules.clean(''), '');
      expect(BluePlateRules.outOfRange('', 99), isFalse);
      expect(BluePlateRules.outOfRange('99', BluePlateRules.zoneMax), isFalse);
      expect(BluePlateRules.outOfRange('100', BluePlateRules.zoneMax), isTrue);
      expect(BluePlateRules.outOfRange('0', BluePlateRules.zoneMax), isTrue);
      expect(BluePlateRules.outOfRange('1000', BluePlateRules.streetMax), isTrue);
      expect(BluePlateRules.outOfRange('9999', BluePlateRules.buildingMax), isFalse);
      expect(BluePlateRules.outOfRange('12a', BluePlateRules.buildingMax), isTrue);
    });

    test('the plate is read from blue_plate, or from the loose fields of an older answer; none is null', () {
      final fromServer = BluePlate.fromAddress({
        'blue_plate': {'zone': '45', 'street': '820', 'building': '12', 'unit': '3', 'text': 'Zone 45 · Street 820'},
        'zone_number': '99',
      });
      expect([fromServer?.zone, fromServer?.street, fromServer?.building, fromServer?.unit], ['45', '820', '12', '3']);
      final loose = BluePlate.fromAddress({'zone_number': '045', 'street_number': '820', 'building_number': '12'});
      expect([loose?.zone, loose?.unit], ['45', null]);
      expect(BluePlate.fromAddress({'label': 'Home', 'latitude': 25.2}), isNull);
      expect(BluePlate.fromAddress({'blue_plate': null}), isNull);
      expect(
        fromServer?.line(zone: 'Zone', street: 'Street', building: 'Building', unit: 'Unit'),
        'Zone 45 · Street 820 · Building 12 · Unit 3',
      );
    });

    test('a saved address carries its plate (and an address without one still reads)', () {
      final withPlate = Address.fromJson({
        'id': 'a1',
        'label': 'Home',
        'blue_plate': {'zone': '45', 'street': '820', 'building': '12'},
      });
      expect(withPlate.bluePlate?.building, '12');
      final pinOnly = Address.fromJson({'id': 'a2', 'label': 'Office', 'latitude': 25.28, 'longitude': 51.52});
      expect(pinOnly.bluePlate, isNull);
    });

    test('the form check: out of range first, then a plate that is only partly typed; empty is fine', () {
      final l10n = lookupAppLocalizations(const Locale('en'));
      expect(BluePlateFields.problem(l10n, zone: '', street: '', building: ''), isNull);
      expect(BluePlateFields.problem(l10n, zone: '45', street: '820', building: '12'), isNull);
      expect(BluePlateFields.problem(l10n, zone: '٤٥', street: '٨٢٠', building: '١٢'), isNull);
      expect(BluePlateFields.problem(l10n, zone: '120', street: '820', building: '12'), contains('99'));
      expect(BluePlateFields.problem(l10n, zone: '45', street: '', building: ''), l10n.bluePlateIncomplete);
    });

    testWidgets('the fields: three number boxes on a left-to-right plate, also in Arabic; a bad zone is named', (
      tester,
    ) async {
      final zone = TextEditingController();
      final street = TextEditingController();
      final building = TextEditingController();
      final form = GlobalKey<FormState>();
      addTearDown(() {
        zone.dispose();
        street.dispose();
        building.dispose();
      });
      await tester.pumpWidget(
        wrapApp(
          SingleChildScrollView(
            child: Form(
              key: form,
              child: BluePlateFields(zone: zone, street: street, building: building),
            ),
          ),
          locale: const Locale('ar'),
        ),
      );
      await tester.pumpAndSettle();
      final zoneBox = find.byKey(const ValueKey('blue-plate-zone'));
      expect(zoneBox, findsOneWidget);
      expect(find.byKey(const ValueKey('blue-plate-street')), findsOneWidget);
      expect(find.byKey(const ValueKey('blue-plate-building')), findsOneWidget);
      expect(Directionality.of(tester.element(zoneBox)), TextDirection.ltr);

      await tester.enterText(zoneBox, '٣٠٠');
      await tester.enterText(find.byKey(const ValueKey('blue-plate-street')), '820');
      await tester.enterText(find.byKey(const ValueKey('blue-plate-building')), '12');
      expect(form.currentState!.validate(), isFalse);
      await tester.pump();
      final ar = lookupAppLocalizations(const Locale('ar'));
      expect(find.text(ar.bluePlateRange(ar.zoneNumber, 99)), findsOneWidget);
      await tester.enterText(zoneBox, '٤٥');
      expect(form.currentState!.validate(), isTrue);
      expect(tester.takeException(), isNull);
    });

    testWidgets('the order page line shows the plate in the reader words', (tester) async {
      await tester.pumpWidget(
        wrapApp(
          const BluePlateLine(
            plate: BluePlate(zone: '45', street: '820', building: '12'),
          ),
        ),
      );
      expect(find.byKey(const ValueKey('blue-plate-line')), findsOneWidget);
      expect(find.textContaining('45'), findsWidgets);
      await tester.pumpWidget(wrapApp(const BluePlateLine(plate: null)));
      expect(find.byKey(const ValueKey('blue-plate-line')), findsNothing);
    });
  });

  group('blue plate in the driver and branch apps', () {
    test('blue_plate wins over the loose fields; the line reads Zone · Street · Building', () {
      final a = OpsAddress.fromJson({
        'blue_plate': {'zone': '45', 'street': '820', 'building': '12', 'unit': null},
        'zone_number': '045',
        'area': 'Al Sadd',
      });
      expect([a.zone, a.street, a.building, a.hasPlate], ['45', '820', '12', true]);
      expect(const OpsStrings('en').plateLine(a), 'Zone 45 · Street 820 · Building 12');
      expect(const OpsStrings('ar').plateLine(a), 'المنطقة 45 · الشارع 820 · المبنى 12');
      expect(const OpsStrings('en').addressBesidesPlate(a), 'Al Sadd');
    });

    test('a pin-only address has no plate line and keeps its full address', () {
      final a = OpsAddress.fromJson({'label': 'Villa', 'latitude': 25.3, 'longitude': 51.5});
      expect(a.hasPlate, isFalse);
      expect(const OpsStrings('en').plateLine(a), isNull);
      expect(const OpsStrings('en').addressBesidesPlate(a), const OpsStrings('en').address(a));
    });

    testWidgets('the banner is prominent and says nothing without a plate', (tester) async {
      final plate = OpsAddress.fromJson({
        'blue_plate': {'zone': '45', 'street': '820', 'building': '12'},
      });
      await tester.pumpWidget(wrapApp(BluePlateBanner(address: plate)));
      expect(find.text('Zone 45 · Street 820 · Building 12'), findsOneWidget);
      expect(find.byKey(const ValueKey('ops-blue-plate')), findsOneWidget);
      await tester.pumpWidget(wrapApp(BluePlateBanner(address: OpsAddress.fromJson({'label': 'x'}))));
      expect(find.byKey(const ValueKey('ops-blue-plate')), findsNothing);
    });
  });

  group('WhatsApp order updates', () {
    test('the app-config flag is off unless the server says true', () {
      expect(PublicConfig.fromJson(const {}).whatsappUpdatesEnabled, isFalse);
      expect(PublicConfig.fromJson(const {'whatsapp_updates_enabled': 'yes'}).whatsappUpdatesEnabled, isFalse);
      final on = PublicConfig.fromJson(const {'whatsapp_updates_enabled': true});
      expect(on.whatsappUpdatesEnabled, isTrue);
      expect(PublicConfig.fromJson(on.toJson()).whatsappUpdatesEnabled, isTrue);
    });

    test('when the switch and the checkout offer show', () {
      WhatsAppUpdatesStatus s(Map<String, dynamic> j) => WhatsAppUpdatesStatus.fromJson(j);
      expect(s(_status()).showSwitch, isTrue);
      expect(s(_status()).showCheckoutOffer, isTrue);
      expect(s(_status(optedIn: true)).showCheckoutOffer, isFalse);
      expect(s(_status(needsPhone: true)).showCheckoutOffer, isFalse);
      // Switched off on the dashboard: a customer who said yes can still say no.
      expect(s(_status(available: false, optedIn: true)).showSwitch, isTrue);
      expect(s(_status(available: false)).showSwitch, isFalse);
    });

    testWidgets('off on the dashboard: nothing shows and nothing is asked', (tester) async {
      final server = _WaServer(_status());
      final h = await _pump(
        tester,
        const Column(children: [WhatsAppUpdatesCard(), WhatsAppCheckoutOffer()]),
        server,
        enabled: false,
      );
      expect(find.byKey(const ValueKey('whatsapp-updates-card')), findsNothing);
      expect(find.byKey(const ValueKey('whatsapp-offer')), findsNothing);
      expect(h.adapter.requests.where((r) => r.path == '/me/whatsapp-updates'), isEmpty);
    });

    testWidgets('signed out: nothing shows and nothing is asked', (tester) async {
      final server = _WaServer(_status());
      final h = await _pump(tester, const WhatsAppUpdatesCard(), server, signedIn: false);
      expect(find.byKey(const ValueKey('whatsapp-updates-card')), findsNothing);
      expect(h.adapter.requests.where((r) => r.path == '/me/whatsapp-updates'), isEmpty);
    });

    testWidgets('the account switch turns updates on and off, saying where the answer was given', (tester) async {
      final server = _WaServer(_status());
      final h = await _pump(tester, const WhatsAppUpdatesCard(), server);
      expect(find.text('Order updates on WhatsApp'), findsOneWidget);
      expect(find.textContaining('You can turn this off any time.'), findsOneWidget);

      await tester.tap(find.byKey(const ValueKey('whatsapp-updates-switch')));
      await tester.pumpAndSettle();
      expect(h.adapter.where('PUT', '/me/whatsapp-updates').single.body, {'opted_in': true, 'source': 'app_account'});
      expect(find.text('You will get order updates on WhatsApp.'), findsOneWidget);
      expect(tester.widget<SwitchListTile>(find.byKey(const ValueKey('whatsapp-updates-switch'))).value, isTrue);

      await tester.tap(find.byKey(const ValueKey('whatsapp-updates-switch')));
      await tester.pumpAndSettle();
      expect(h.adapter.where('PUT', '/me/whatsapp-updates').last.body, {'opted_in': false, 'source': 'app_account'});
      expect(tester.widget<SwitchListTile>(find.byKey(const ValueKey('whatsapp-updates-switch'))).value, isFalse);
    });

    testWidgets('no mobile number: the switch says why and cannot be turned on', (tester) async {
      final server = _WaServer(_status(needsPhone: true, phone: null));
      await _pump(tester, const WhatsAppUpdatesCard(), server);
      expect(find.text('Add a mobile number to your profile to get updates on WhatsApp.'), findsOneWidget);
      expect(tester.widget<SwitchListTile>(find.byKey(const ValueKey('whatsapp-updates-switch'))).onChanged, isNull);
    });

    testWidgets('checkout: one tap says yes from the checkout, then thanks the customer', (tester) async {
      final server = _WaServer(_status());
      final h = await _pump(tester, const WhatsAppCheckoutOffer(), server);
      expect(find.text('Get order updates on WhatsApp?'), findsOneWidget);
      await tester.tap(find.text('Yes, on WhatsApp'));
      await tester.pumpAndSettle();
      expect(h.adapter.where('PUT', '/me/whatsapp-updates').single.body, {'opted_in': true, 'source': 'app_checkout'});
      expect(find.byKey(const ValueKey('whatsapp-offer-done')), findsOneWidget);
    });

    testWidgets('checkout: a refusal is said kindly and the offer stays', (tester) async {
      final server = _WaServer(_status())
        ..putReply = error(422, 'whatsapp_updates_unavailable', message: 'unavailable');
      await _pump(tester, const WhatsAppCheckoutOffer(), server, locale: const Locale('ar'));
      final ar = lookupAppLocalizations(const Locale('ar'));
      await tester.tap(find.text(ar.whatsAppOfferYes));
      await tester.pumpAndSettle();
      expect(find.text(ar.whatsAppUpdatesUnavailable), findsOneWidget);
      expect(find.byKey(const ValueKey('whatsapp-offer')), findsOneWidget);
    });

    testWidgets('a customer who already said yes is not asked again at checkout', (tester) async {
      final server = _WaServer(_status(optedIn: true, source: 'store_account'));
      await _pump(tester, const WhatsAppCheckoutOffer(), server);
      expect(find.byKey(const ValueKey('whatsapp-offer')), findsNothing);
    });
  });
}

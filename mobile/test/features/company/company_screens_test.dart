@Timeout(Duration(minutes: 5))
library;

// Company accounts in the real app: the account menu entry follows the dashboard switch, a customer applies (and sees what is
// wrong before anything is sent), follows the application, joins by invitation, and a company admin sees colleagues, the account
// and the monthly statement, in English and Arabic. At the checkout a member chooses a personal or a company order.
import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/providers.dart' show supportedLocales;
import 'package:albahar_customer/core/theme/app_theme.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/checkout/presentation/checkout_screen.dart';
import 'package:albahar_customer/features/checkout/presentation/state/checkout_controller.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/checkout_backend.dart';
import '../../helpers/fakes.dart';
import '../../qa/customer_fixtures.dart';
import '../../qa/side_windows_test.dart' show ar, backend, boot, en, go, settle, teardown;
import '../../qa/test_fonts.dart';

Map<String, dynamic> _company({String role = 'admin', bool owner = true, String status = 'active'}) => {
  'id': 'co1',
  'name': 'Gulf Hotels',
  'cr_number': '12345',
  'status': status,
  'discount_percent': '10.00',
  'role': role,
  'is_owner': owner,
  'can_manage_members': role == 'admin',
  'can_view_account': role == 'admin',
  'on_account': {'enabled': true, 'terms_days': 30},
};

/// The company endpoints on a pretend server: [home] is what `GET /me/company` answers, and changes as the customer acts.
class _CompanyServer {
  _CompanyServer({this.enabled = true, Map<String, dynamic>? home}) : home = home ?? {'enabled': true};

  bool enabled;
  Map<String, dynamic> home;
  final sent = <RecordedRequest>[];

  FutureOr<FakeReply?> handle(RecordedRequest r) {
    if (r.method == 'GET' && r.path == '/app-config') return ok({'company_accounts_enabled': enabled});
    if (!r.path.startsWith('/me/company')) return null;
    sent.add(r);
    if (!enabled) return error(404, 'feature_disabled');
    return switch ('${r.method} ${r.path}') {
      'GET /me/company' => ok(home),
      'POST /me/company/application' => () {
        home = {
          'enabled': true,
          'application': {'id': 'ap1', 'status': 'submitted', 'status_label': 'Under review', 'name_en': 'Gulf Hotels'},
        };
        return ok(home['application'], status: 201);
      }(),
      'POST /me/company/invitations/i1/accept' => () {
        home = {'enabled': true, 'company': _company(role: 'buyer', owner: false)};
        return ok(home);
      }(),
      'GET /me/company/members' => ok({
        'members': [
          {
            'id': 'm1',
            'name': 'Noor Al Thani',
            'phone': '+97455123456',
            'role': 'admin',
            'is_owner': true,
            'is_me': true,
          },
          {'id': 'm2', 'name': 'Khalid', 'phone': '+97466112233', 'role': 'buyer'},
        ],
        'invitations': [
          {'id': 'i9', 'phone': '+97433445566', 'role': 'buyer', 'expires_at': '2026-12-31T23:59:00+03:00'},
        ],
        'max_members': 20,
      }),
      'POST /me/company/members' => ok({'id': 'i10', 'phone': '+97477889900', 'role': 'buyer'}, status: 201),
      'GET /me/company/account' => ok({
        'balance': money('1250.00'),
        'credit': money('0.00'),
        'overdue': money('300.00'),
        'credit_limit': money('5000.00'),
        'available': money('3750.00'),
        'terms_days': 30,
        'on_account_enabled': true,
        'oldest_due': '2026-11-15',
        'open_orders': [
          {'order_id': 'o1', 'number': 'AB26o1', 'due_date': '2026-11-15', 'left': money('300.00'), 'overdue': true},
        ],
        'how_to_pay': {
          'fawran': {'alias_mobile': '+974 5500 0000', 'account_name': 'Al Bahar Home & Living'},
          'reference': '12345',
        },
      }),
      'GET /me/company/statement' => ok({
        'month': r.query['month'],
        'opening_balance': money('0.00'),
        'closing_balance': money('950.00'),
        'total_debits': money('1250.00'),
        'total_credits': money('300.00'),
        'lines': [
          {
            'date': '2026-11-02',
            'label': 'Order AB26o1',
            'direction': 'debit',
            'amount': money('1250.00'),
            'balance': money('1250.00'),
          },
          {
            'date': '2026-11-20',
            'label': 'Payment received',
            'direction': 'credit',
            'amount': money('300.00'),
            'balance': money('950.00'),
          },
        ],
      }),
      _ => const FakeReply(404, {'message': 'not mocked', 'code': 'not_found'}),
    };
  }
}

Finder _field(String key) => find.descendant(of: find.byKey(ValueKey(key)), matching: find.byType(TextField));

Future<void> _tapKey(WidgetTester t, String key) async {
  final target = find.byKey(ValueKey(key));
  await t.ensureVisible(target);
  await t.pump();
  await t.tap(target);
  await settle(t);
}

void main() {
  setUpAll(loadAppFonts);

  testWidgets('the account menu shows "Company account" only while the dashboard switch is on', (t) async {
    final server = _CompanyServer(enabled: false);
    final h = await boot(t, backend(extra: server.handle));
    await go(t, h, '/account');
    expect(find.text(en.accountCompany), findsNothing);
    await teardown(t);

    final on = _CompanyServer();
    final h2 = await boot(t, backend(extra: on.handle));
    await go(t, h2, '/account');
    await t.scrollUntilVisible(find.text(en.accountCompany), 300, scrollable: find.byType(Scrollable).first);
    expect(find.text(en.accountCompany), findsOneWidget);
    await teardown(t);
  });

  testWidgets('switched off: the page says so and asks the server nothing more', (t) async {
    final server = _CompanyServer(enabled: false);
    final h = await boot(t, backend(extra: server.handle));
    await go(t, h, '/company');
    expect(find.byKey(const ValueKey('company-off')), findsOneWidget);
    expect(server.sent, isEmpty);
    await teardown(t);
  });

  testWidgets('apply: problems are named before anything is sent, then the application goes and its status shows', (
    t,
  ) async {
    final server = _CompanyServer();
    final h = await boot(t, backend(extra: server.handle), height: 1600);
    await go(t, h, '/company');
    expect(find.text(en.companyIntroTitle), findsOneWidget);
    expect(find.byKey(const ValueKey('company-apply-form')), findsOneWidget);
    // The contact starts from the customer's own details.
    expect(find.text('Noor Al Thani'), findsWidgets);

    await _tapKey(t, 'company-apply-send');
    expect(server.sent.where((r) => r.method == 'POST'), isEmpty);
    expect(find.text(en.companyErrName), findsOneWidget);
    expect(find.text(en.companyErrCr), findsOneWidget);
    expect(find.text(en.companyErrSpend), findsOneWidget);

    await t.enterText(_field('company-name-en'), 'Gulf Hotels');
    await t.enterText(_field('company-cr'), 'cr-١٢٣٤٥');
    await settle(t);
    await _tapKey(t, 'company-spend-5k_20k');
    await _tapKey(t, 'company-apply-send');

    final post = server.sent.where((r) => r.method == 'POST' && r.path == '/me/company/application').single;
    final form = post.body as FormData;
    final fields = {for (final f in form.fields) f.key: f.value};
    expect(fields['name_en'], 'Gulf Hotels');
    expect(fields['cr_number'], 'CR-12345');
    expect(fields['contact_phone'], '+97455123456');
    expect(fields['monthly_spend'], '5k_20k');
    expect(fields['address_id'], 'a1');
    expect(form.files, isEmpty);

    await settle(t, 10);
    expect(find.byKey(const ValueKey('company-application-status')), findsOneWidget);
    expect(find.text(en.companyStatusReviewText), findsOneWidget);
    await teardown(t);
  });

  testWidgets('sent back for changes: the reason shows and the form starts from what was sent', (t) async {
    final server = _CompanyServer(
      home: {
        'enabled': true,
        'application': {
          'id': 'ap1',
          'status': 'changes_requested',
          'status_label': 'Needs changes',
          'name_en': 'Gulf Hotels',
          'cr_number': 'CR-1',
          'contact_name': 'Noor',
          'contact_phone': '+97455123456',
          'contact_email': 'noor@example.com',
          'address_id': 'a1',
          'monthly_spend': '20k_50k',
          'reason': 'Please send a clearer photo of the CR.',
        },
      },
    );
    final h = await boot(t, backend(extra: server.handle), height: 1800);
    await go(t, h, '/company');
    expect(find.text('Please send a clearer photo of the CR.'), findsOneWidget);
    expect(find.text(en.companyApplyResend), findsOneWidget);
    expect(t.widget<TextField>(_field('company-cr')).controller!.text, 'CR-1');
    await teardown(t);
  });

  testWidgets('an invitation: joining opens the company page as a buyer, without the account tabs', (t) async {
    final server = _CompanyServer(
      home: {
        'enabled': true,
        'invitations': [
          {
            'id': 'i1',
            'role': 'buyer',
            'company': {'id': 'co1', 'name': 'Gulf Hotels'},
          },
        ],
      },
    );
    final h = await boot(t, backend(extra: server.handle), height: 1600);
    await go(t, h, '/company');
    expect(find.text(en.companyInviteTitle('Gulf Hotels')), findsOneWidget);
    await _tapKey(t, 'company-invitation-accept-i1');
    await settle(t, 10);
    expect(find.byKey(const ValueKey('company-dashboard')), findsOneWidget);
    expect(find.byKey(const ValueKey('company-tabs')), findsNothing, reason: 'a buyer does not see the account');
    expect(find.byKey(const ValueKey('company-leave')), findsOneWidget);
    await teardown(t);
  });

  for (final locale in ['en', 'ar']) {
    testWidgets('a company admin: colleagues, the account with what is overdue, and the statement ($locale)', (
      t,
    ) async {
      final l10n = locale == 'ar' ? ar : en;
      final server = _CompanyServer(home: {'enabled': true, 'company': _company()});
      final h = await boot(t, backend(extra: server.handle), height: 2000, locale: locale);
      await go(t, h, '/company');
      expect(find.byKey(const ValueKey('company-dashboard')), findsOneWidget);
      expect(find.text('Gulf Hotels'), findsWidgets);
      expect(find.text(l10n.companyFactPricesValue('10')), findsOneWidget);
      expect(find.byKey(const ValueKey('company-member-m2')), findsOneWidget);
      expect(find.byKey(const ValueKey('company-pending-i9')), findsOneWidget);

      // Invite a colleague: a wrong number is caught here, a right one is sent as +974.
      await t.enterText(_field('company-invite-phone'), '1234');
      await _tapKey(t, 'company-invite-send');
      expect(find.text(l10n.companyErrPhone), findsOneWidget);
      await t.enterText(_field('company-invite-phone'), '77889900');
      await _tapKey(t, 'company-invite-send');
      final invite = server.sent.where((r) => r.method == 'POST' && r.path == '/me/company/members').single;
      expect(invite.body, {'phone': '+97477889900', 'role': 'buyer'});

      await t.tap(
        find.descendant(of: find.byKey(const ValueKey('company-tabs')), matching: find.text(l10n.companyTabAccount)),
      );
      await settle(t);
      expect(find.byKey(const ValueKey('company-account-overdue')), findsOneWidget);
      expect(find.text(l10n.companyAccountOverdueTitle('QAR 300.00')), findsOneWidget);
      expect(find.byKey(const ValueKey('company-open-order-o1')), findsOneWidget);
      expect(find.text('12345'), findsWidgets, reason: 'the transfer reference');
      expect(find.byKey(const ValueKey('fawran-copy-mobile')), findsOneWidget, reason: "the store's Fawran number");
      expect(find.byKey(const ValueKey('fawran-copy-name')), findsOneWidget);

      await t.tap(
        find.descendant(of: find.byKey(const ValueKey('company-tabs')), matching: find.text(l10n.companyTabStatement)),
      );
      await settle(t);
      expect(find.text('Payment received'), findsOneWidget);
      expect(find.text('QAR 950.00'), findsWidgets);
      final asked = server.sent.where((r) => r.path == '/me/company/statement').single;
      expect(asked.query['month'], matches(RegExp(r'^\d{4}-\d{2}$')));
      expect(t.takeException(), isNull);
      await teardown(t);
    });
  }

  group('checkout', () {
    Future<(TestHarness, List<Map<dynamic, dynamic>>)> pump(WidgetTester t) async {
      t.view.physicalSize = const Size(900, 3200);
      t.view.devicePixelRatio = 1;
      addTearDown(t.view.reset);
      final d = qDay(1);
      final base = CheckoutBackend(
        deliveryPublishesSlots: false,
        delivery: {
          'br1': {
            d: [slotRow('s-16', d, '16:00', '18:00')],
          },
        },
      )..alternatePhoneEnabled = false;
      final quotes = <Map<dynamic, dynamic>>[];
      final h = await TestHarness.create(
        tokens: signedInTokens,
        prefs: {'locale': 'en', 'onboarding_done': true},
        handler: (r) {
          final key = '${r.method} ${r.path}';
          if (key == 'GET /app-config') return ok({'alternate_phone_enabled': false, 'company_accounts_enabled': true});
          if (key == 'GET /me/company') return ok({'enabled': true, 'company': _company()});
          if (key == 'POST /checkout/quote') {
            final body = r.body as Map;
            quotes.add(body);
            final q = base.quoteFor(r);
            if (body['for_company'] == true) {
              q['company'] = {
                'id': 'co1',
                'name': 'Gulf Hotels',
                'cr_number': '12345',
                'po_number': body['po_number'],
                'savings': money('10.00'),
              };
              (q['payment_methods'] as List).add({
                'code': 'on_account',
                'available': true,
                'credit': {'limit': money('5000.00'), 'available': money('3750.00'), 'terms_days': 30},
              });
            }
            return ok(q);
          }
          return base.handler(r);
        },
      );
      h.container.listen(checkoutControllerProvider, (_, _) {});
      h.container.listen(sessionControllerProvider, (_, _) {});
      await t.pumpWidget(
        UncontrolledProviderScope(
          container: h.container,
          child: MaterialApp(
            locale: const Locale('en'),
            supportedLocales: supportedLocales,
            localizationsDelegates: const [
              AppLocalizations.delegate,
              GlobalMaterialLocalizations.delegate,
              GlobalWidgetsLocalizations.delegate,
              GlobalCupertinoLocalizations.delegate,
            ],
            theme: AppTheme.light(const Locale('en')),
            home: const CheckoutScreen(),
          ),
        ),
      );
      for (var i = 0; i < 30; i++) {
        await t.pump(const Duration(milliseconds: 50));
      }
      return (h, quotes);
    }

    Future<void> pumpFor(WidgetTester t, Duration d) async {
      for (var i = 0; i < d.inMilliseconds ~/ 50; i++) {
        await t.pump(const Duration(milliseconds: 50));
      }
    }

    testWidgets('a member orders for the company with a PO number, and may pay on account', (t) async {
      final (h, quotes) = await pump(t);
      expect(find.byKey(const ValueKey('company-checkout')), findsOneWidget);
      expect(quotes.last.containsKey('for_company'), isFalse, reason: 'a personal order by default');

      await t.tap(find.byKey(const ValueKey('company-checkout-company')));
      await pumpFor(t, const Duration(milliseconds: 600));
      expect(quotes.last['for_company'], isTrue);
      expect(find.byKey(const ValueKey('company-checkout-savings')), findsOneWidget);
      expect(find.text(en.payOnAccount), findsOneWidget);

      await t.enterText(_field('company-checkout-po'), '  PO 2026-17 ');
      await t.testTextInput.receiveAction(TextInputAction.done);
      await pumpFor(t, const Duration(milliseconds: 1200));
      expect(quotes.last['po_number'], 'PO 2026-17');
      expect(h.read(checkoutControllerProvider).options.poNumber, 'PO 2026-17');

      await t.tap(find.byKey(const ValueKey('company-checkout-personal')));
      await pumpFor(t, const Duration(milliseconds: 600));
      expect(quotes.last.containsKey('for_company'), isFalse);
      expect(quotes.last.containsKey('po_number'), isFalse);
      expect(find.text(en.payOnAccount), findsNothing);
      await t.pumpWidget(const SizedBox.shrink());
      await t.pump(const Duration(seconds: 10));
    });
  });
}

import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/network/api_client.dart';
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/push/push_service.dart';
import 'package:albahar_customer/ops/driver/driver_home.dart';
import 'package:albahar_customer/ops/ops_account.dart';
import 'package:albahar_customer/ops/ops_app.dart';
import 'package:albahar_customer/ops/ops_models.dart';
import 'package:albahar_customer/ops/ops_password_reset.dart';
import 'package:albahar_customer/ops/ops_repository.dart';
import 'package:albahar_customer/ops/ops_reset_strings.dart';
import 'package:albahar_customer/ops/ops_session.dart';
import 'package:albahar_customer/ops/ops_strings.dart';
import 'package:albahar_customer/ops/staff/staff_home.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart';
import 'package:flutter_test/flutter_test.dart';

import '../helpers/fakes.dart';
import 'ops_test_kit.dart';

const _number = '+97455123456';
const _goodCode = '482913';
const _newPassword = 'Fresh-Passw0rd-22';

/// `POST /admin/auth/password/forgot|verify|reset` as the backend answers (`StaffPasswordResetTest`): the same answer whether or not
/// an account uses the identifier, `422 reset_code_invalid` for a wrong code, `422 reset_ticket_invalid` for an old ticket.
class _ResetServer {
  /// The answer to the next `forgot`, `verify` or `reset` (null: the server's normal answer).
  FakeReply? forgotReply;
  FakeReply? verifyReply;
  FakeReply? resetReply;

  /// Holds `reset` open until completed, to see the screen while it works.
  Completer<void>? resetGate;

  FakeHandler get handler => (r) async {
    final body = r.body is Map ? r.body as Map : const {};
    switch ('${r.method} ${r.path}') {
      case 'POST /admin/auth/password/forgot':
        if (forgotReply != null) return forgotReply!;
        final id = '${body['identifier']}';
        return id.contains('@')
            ? ok({'sent': true, 'method': 'email', 'expires_in': 3600})
            : ok({'sent': true, 'method': 'phone', 'phone': _number, 'expires_in': 300, 'resend_in': 60});
      case 'POST /admin/auth/password/verify':
        if (verifyReply != null) return verifyReply!;
        if (body['code'] != _goodCode) {
          return error(422, 'reset_code_invalid', message: 'This code is wrong or has expired.');
        }
        return ok({'reset_token': 'ticket-1', 'expires_in': 600});
      case 'POST /admin/auth/password/reset':
        await resetGate?.future;
        if (resetReply != null) return resetReply!;
        return ok({'reset': true});
    }
    return error(404, 'not_found');
  };
}

List<Override> _overrides(OpsRole role) => [
  opsRoleProvider.overrideWithValue(role),
  pushDevicesPathProvider.overrideWithValue('/admin/devices'),
  driverEventsProvider.overrideWith((ref) => const Stream.empty()),
  staffEventsProvider.overrideWith((ref) => const Stream.empty()),
  staffMovesProvider.overrideWith((ref) => const Stream<Map<String, dynamic>>.empty()),
  driverTrackerProvider.overrideWithValue(FakeTracker(OpsRepository(ApiClient(Dio())))),
];

Future<TestHarness> _app(
  WidgetTester tester,
  _ResetServer server, {
  OpsRole role = OpsRole.staff,
  String locale = 'en',
  Size size = const Size(390, 844),
}) async {
  final h = await TestHarness.create(
    handler: server.handler,
    prefs: {'locale': locale, 'onboarding_done': true},
    overrides: _overrides(role),
  );
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(UncontrolledProviderScope(container: h.container, child: const OpsApp()));
  await settle(tester);
  return h;
}

Finder _field(String label) => find.widgetWithText(TextField, label);

Future<void> _tapText(WidgetTester tester, String text) async {
  final target = find.text(text).last;
  await tester.ensureVisible(target);
  await tester.tap(target);
  await settle(tester);
}

Future<void> _openReset(WidgetTester tester, {String typed = ''}) async {
  if (typed.isNotEmpty) await tester.enterText(_field('Email or mobile number'), typed);
  await tester.tap(find.byKey(const ValueKey('ops-forgot-password')));
  await settle(tester);
}

Future<void> _enterCode(WidgetTester tester, String code) async {
  await tester.enterText(find.byKey(const ValueKey('reset-code')), code);
  await settle(tester);
}

bool _enabled(WidgetTester tester, Finder button) => tester.widget<ButtonStyleButton>(button).onPressed != null;

List<String> _calls(TestHarness h) => [
  for (final r in h.adapter.requests)
    if (r.path.startsWith('/admin/auth/password')) '${r.method} ${r.path}',
];

void main() {
  const en = OpsStrings('en');
  const ar = OpsStrings('ar');

  group('the identifier check before a request is spent', () {
    test('an e-mail address or 8 to 15 digits (Arabic digits and a plus sign allowed) pass', () {
      expect(resetIdentifierLooksValid('omar@albahar.qa'), isTrue);
      expect(resetIdentifierLooksValid(' +974 5512 3456 '), isTrue);
      expect(resetIdentifierLooksValid('٥٥١٢٣٤٥٦'), isTrue);
      expect(resetIdentifierLooksValid('55-12-34-56'), isTrue);
      expect(resetIdentifierLooksValid('omar@'), isFalse);
      expect(resetIdentifierLooksValid('1234'), isFalse);
      expect(resetIdentifierLooksValid(''), isFalse);
    });

    test('the forgot answer is read (an e-mail has no number and no resend wait)', () {
      final phone = OpsResetRequest.fromJson({'method': 'phone', 'phone': _number, 'expires_in': 300, 'resend_in': 45});
      expect([phone.byEmail, phone.phone, phone.expiresIn, phone.resendIn], [false, _number, 300, 45]);
      final email = OpsResetRequest.fromJson({'method': 'email', 'expires_in': 3600});
      expect([email.byEmail, email.phone, email.expiresIn], [true, null, 3600]);
    });
  });

  group('every server answer becomes a kind message, in English and Arabic', () {
    final l10n = lookupAppLocalizations(const Locale('en'));
    final l10nAr = lookupAppLocalizations(const Locale('ar'));

    ApiException err(
      ApiErrorKind kind,
      int status, {
      String? code,
      Map<String, List<String>> errors = const {},
      Duration? retry,
    }) => apiError(kind, status, code: code, message: 'raw', errors: errors, retryAfter: retry);

    test('codes', () {
      expect(en.resetError(l10n, err(ApiErrorKind.validation, 422, code: 'reset_code_invalid')), en.resetCodeInvalid);
      expect(
        en.resetError(l10n, err(ApiErrorKind.validation, 422, code: 'reset_ticket_invalid')),
        en.resetTicketExpired,
      );
      expect(
        en.resetError(
          l10n,
          err(ApiErrorKind.rateLimited, 429, code: 'too_many_requests', retry: const Duration(seconds: 125)),
        ),
        'Too many tries. Try again in 3 minutes.',
      );
      expect(
        en.resetError(l10n, err(ApiErrorKind.rateLimited, 429, retry: const Duration(seconds: 30))),
        'Too many tries. Try again in 1 minute.',
      );
      expect(
        ar.resetError(l10nAr, err(ApiErrorKind.rateLimited, 429, retry: const Duration(seconds: 120))),
        contains('دقيقتين'),
      );
      expect(ar.resetError(l10nAr, err(ApiErrorKind.validation, 422, code: 'reset_code_invalid')), ar.resetCodeInvalid);
    });

    test('field errors, no network and the server being down', () {
      expect(
        en.resetError(
          l10n,
          err(
            ApiErrorKind.validation,
            422,
            errors: {
              'identifier': ['x'],
            },
          ),
        ),
        en.resetIdentifierInvalid,
      );
      expect(
        en.resetError(
          l10n,
          err(
            ApiErrorKind.validation,
            422,
            errors: {
              'code': ['x'],
            },
          ),
        ),
        en.resetCodeInvalid,
      );
      expect(
        en.resetError(
          l10n,
          err(
            ApiErrorKind.validation,
            422,
            errors: {
              'password': ['Use at least 12 characters.'],
            },
          ),
        ),
        'Use at least 12 characters.',
      );
      expect(
        en.resetError(
          l10n,
          err(
            ApiErrorKind.validation,
            422,
            errors: {
              'password_confirmation': ['x'],
            },
          ),
        ),
        en.resetPasswordsDiffer,
      );
      expect(en.resetError(l10n, err(ApiErrorKind.offline, 0)), en.resetOffline);
      expect(en.resetError(l10n, err(ApiErrorKind.timeout, 0)), en.resetOffline);
      expect(en.resetError(l10n, err(ApiErrorKind.server, 503)), en.resetServerDown);
      expect(en.resetError(l10n, StateError('boom')), en.resetServerDown);
    });

    test('the code text never says whether an account exists', () {
      for (final t in [en, ar]) {
        expect(t.resetCodeSent(_number), contains(t.ar ? 'إذا كان' : 'If a staff account uses'));
        expect(t.resetEmailSent('a@b.qa', 60), contains(t.ar ? 'إذا كان' : 'If a staff account uses'));
      }
    });
  });

  group('the screens', () {
    testWidgets('a number: code, new password, then back to sign-in with the number filled in', (tester) async {
      final server = _ResetServer();
      final h = await _app(tester, server);

      // The sign-in screen offers it, and passes on what was already typed.
      expect(find.text('Forgot password?'), findsOneWidget);
      await _openReset(tester, typed: '+974 5512 3456');
      expect(find.text('Step 1 of 3'), findsOneWidget);
      expect(
        find.descendant(of: find.byKey(const ValueKey('reset-identifier')), matching: find.text('+97455123456')),
        findsOneWidget,
      );

      await _tapText(tester, 'Continue');
      expect(h.adapter.where('POST', '/admin/auth/password/forgot').single.body, {'identifier': '+97455123456'});
      // Signed out: no token is sent.
      expect(h.adapter.where('POST', '/admin/auth/password/forgot').single.header('authorization'), isNull);
      expect(find.text('Step 2 of 3'), findsOneWidget);
      expect(find.textContaining('If a staff account uses'), findsOneWidget);

      // The countdown: no new code for a minute.
      final resend = find.byKey(const ValueKey('reset-resend'));
      expect(find.text('New code in 1:00'), findsOneWidget);
      expect(_enabled(tester, resend), isFalse);
      await tester.pump(const Duration(seconds: 30));
      expect(find.text('New code in 0:30'), findsOneWidget);
      await tester.pump(const Duration(seconds: 31));
      expect(find.text('Send a new code'), findsOneWidget);
      expect(_enabled(tester, resend), isTrue);
      await tester.tap(resend);
      await settle(tester);
      expect(h.adapter.where('POST', '/admin/auth/password/forgot'), hasLength(2));
      expect(find.text('A new code is on its way.'), findsOneWidget);
      expect(find.text('New code in 1:00'), findsOneWidget);

      // A wrong code (six digits are checked at once).
      await _enterCode(tester, '111111');
      expect(find.text(en.resetCodeInvalid), findsOneWidget);
      expect(find.text('Step 2 of 3'), findsOneWidget);

      // Arabic digits are read as digits.
      await _enterCode(tester, '٤٨٢٩١٣');
      expect(h.adapter.where('POST', '/admin/auth/password/verify').last.body, {'phone': _number, 'code': _goodCode});
      expect(find.text('Step 3 of 3'), findsOneWidget);

      // The staff rules, ticked as they are met (no "different from the current one": there is none here).
      final save = find.widgetWithText(FilledButton, 'Save new password');
      expect(find.text(lookupAppLocalizations(const Locale('en')).staffPwRuleDifferent), findsNothing);
      expect(_enabled(tester, save), isFalse);
      await tester.enterText(_field('New password'), 'short1A');
      await tester.pump();
      expect(find.byIcon(Icons.check_circle_rounded), findsNWidgets(2)); // mixed case, a number
      await tester.enterText(_field('New password'), _newPassword);
      await tester.enterText(_field('Repeat new password'), 'Fresh-X');
      await tester.pump();
      expect(find.text('The two passwords are not the same.'), findsOneWidget);
      expect(_enabled(tester, save), isFalse);
      await tester.enterText(_field('Repeat new password'), _newPassword);
      await tester.pump();
      expect(find.byIcon(Icons.check_circle_rounded), findsNWidgets(3));
      expect(_enabled(tester, save), isTrue);

      await tester.ensureVisible(save);
      await tester.tap(save);
      await settle(tester);
      expect(h.adapter.where('POST', '/admin/auth/password/reset').single.body, {
        'reset_token': 'ticket-1',
        'password': _newPassword,
        'password_confirmation': _newPassword,
      });
      expect(find.text('Password changed'), findsOneWidget);

      await _tapText(tester, 'Back to sign in');
      expect(find.byType(OpsPasswordResetScreen), findsNothing);
      expect(
        find.descendant(of: _field('Email or mobile number'), matching: find.text('+97455123456')),
        findsOneWidget,
      );
      expect(find.text(en.resetDoneText), findsOneWidget);
      expect(_calls(h), [
        'POST /admin/auth/password/forgot',
        'POST /admin/auth/password/forgot',
        'POST /admin/auth/password/verify',
        'POST /admin/auth/password/verify',
        'POST /admin/auth/password/reset',
      ]);
    });

    testWidgets('an e-mail address: a link is sent, no code is asked for', (tester) async {
      final server = _ResetServer();
      final h = await _app(tester, server);
      await _openReset(tester);
      await tester.enterText(find.byKey(const ValueKey('reset-identifier')), 'Omar@AlBahar.qa');
      await _tapText(tester, 'Continue');
      expect(h.adapter.where('POST', '/admin/auth/password/forgot').single.body, {'identifier': 'Omar@AlBahar.qa'});
      expect(find.text('Check your e-mail'), findsOneWidget);
      expect(find.textContaining('The link works for 60 minutes.'), findsOneWidget);
      expect(find.byKey(const ValueKey('reset-code')), findsNothing);
      await _tapText(tester, 'Back to sign in');
      expect(
        find.descendant(of: _field('Email or mobile number'), matching: find.text('Omar@AlBahar.qa')),
        findsOneWidget,
      );
    });

    testWidgets('a slip is caught before any request; the server refusing is said kindly', (tester) async {
      final server = _ResetServer()
        ..forgotReply = error(429, 'too_many_requests', message: 'Too many attempts.', context: {'seconds': 240});
      final h = await _app(tester, server);
      await _openReset(tester);
      await tester.enterText(find.byKey(const ValueKey('reset-identifier')), '12');
      await _tapText(tester, 'Continue');
      expect(find.text(en.resetIdentifierInvalid), findsOneWidget);
      expect(_calls(h), isEmpty);

      await tester.enterText(find.byKey(const ValueKey('reset-identifier')), '55123456');
      await _tapText(tester, 'Continue');
      expect(find.text('Too many tries. Try again in 4 minutes.'), findsOneWidget);
      expect(find.text('Step 1 of 3'), findsOneWidget);
    });

    testWidgets('a ticket that took too long sends the person back to the start', (tester) async {
      final server = _ResetServer()
        ..resetReply = error(422, 'reset_ticket_invalid', message: 'This step took too long.');
      await _app(tester, server);
      await _openReset(tester, typed: '55123456');
      await _tapText(tester, 'Continue');
      await _enterCode(tester, _goodCode);
      await tester.enterText(_field('New password'), _newPassword);
      await tester.enterText(_field('Repeat new password'), _newPassword);
      await tester.pump();
      await _tapText(tester, 'Save new password');
      expect(find.text(en.resetTicketExpired), findsOneWidget);
      await _tapText(tester, 'Start again');
      expect(find.text('Step 1 of 3'), findsOneWidget);
      expect(
        find.descendant(of: find.byKey(const ValueKey('reset-identifier')), matching: find.text('55123456')),
        findsOneWidget,
      );
    });

    testWidgets('no connection keeps the step and says so', (tester) async {
      final server = _ResetServer();
      final h = await _app(tester, server);
      h.adapter.failConnection = (r) => r.path == '/admin/auth/password/forgot';
      await _openReset(tester, typed: '55123456');
      await _tapText(tester, 'Continue');
      expect(find.text(en.resetOffline), findsOneWidget);
      expect(find.text('Step 1 of 3'), findsOneWidget);
    });

    testWidgets('the back button inside the flow returns to its start, and from there to sign-in', (tester) async {
      final server = _ResetServer();
      await _app(tester, server, role: OpsRole.driver);
      await _openReset(tester, typed: '55123456');
      await _tapText(tester, 'Continue');
      expect(find.text('Step 2 of 3'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await settle(tester);
      expect(find.text('Step 1 of 3'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await settle(tester);
      expect(find.byType(OpsPasswordResetScreen), findsNothing);
      expect(find.text('Forgot password?'), findsOneWidget);
      // Coming back without finishing changes nothing on the sign-in screen.
      expect(find.text(en.resetDoneText), findsNothing);
    });

    testWidgets('Arabic: right to left, Arabic words, the code box stays left to right', (tester) async {
      final server = _ResetServer();
      await _app(tester, server, locale: 'ar', size: const Size(360, 640));
      expect(find.text('نسيت كلمة المرور؟'), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey('ops-forgot-password')));
      await settle(tester);
      expect(Directionality.of(tester.element(find.byKey(const ValueKey('reset-identifier')))), TextDirection.rtl);
      expect(find.text('الخطوة 1 من 3'), findsOneWidget);
      await tester.enterText(find.byKey(const ValueKey('reset-identifier')), '55123456');
      await _tapText(tester, 'متابعة');
      expect(find.text('أدخل الرمز'), findsOneWidget);
      expect(find.text('رمز جديد بعد 1:00'), findsOneWidget);
      // The digits run left to right in Arabic too: the boxes and the real field under them.
      final codeField = find.descendant(
        of: find.byKey(const ValueKey('reset-code')),
        matching: find.byType(EditableText),
      );
      expect(tester.widget<EditableText>(codeField).textDirection, TextDirection.ltr);
      await _enterCode(tester, _goodCode);
      expect(find.text('اختر كلمة مرور جديدة'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });
}

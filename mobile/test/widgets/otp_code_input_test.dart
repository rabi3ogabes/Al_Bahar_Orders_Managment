import 'package:albahar_customer/core/widgets/otp_code_input.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

/// The six code boxes of the sign-in and reset screens (customer, branch and driver apps).
void main() {
  final field = find.byKey(const ValueKey('otp-input-field'));

  Future<({TextEditingController controller, List<String> completed})> pump(
    WidgetTester tester, {
    TextDirection direction = TextDirection.ltr,
    String? error,
    bool fillOnReturn = false,
  }) async {
    final controller = TextEditingController();
    final completed = <String>[];
    await tester.pumpWidget(
      MaterialApp(
        home: Directionality(
          textDirection: direction,
          child: Scaffold(
            body: Padding(
              padding: const EdgeInsets.all(20),
              child: OtpCodeInput(
                controller: controller,
                label: 'Verification code',
                pasteLabel: 'Paste code',
                pasteEmptyText: 'No code copied',
                errorText: error,
                fillFromClipboardOnReturn: fillOnReturn,
                onCompleted: completed.add,
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pump();
    return (controller: controller, completed: completed);
  }

  var reads = 0;

  void clipboard(WidgetTester tester, String? text) {
    reads = 0;
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (call) async {
      if (call.method == 'Clipboard.getData') {
        reads++;
        return text == null ? null : {'text': text};
      }
      if (call.method == 'Clipboard.hasStrings') return {'value': text != null};
      return null;
    });
    addTearDown(() => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
  }

  group('OtpCodeInput.codeIn', () {
    test('finds the code standing on its own in a message', () {
      expect(OtpCodeInput.codeIn('Your Al Bahar code is 482913. It expires in 10 minutes.'), '482913');
      expect(OtpCodeInput.codeIn('رمز البحار: ٤٨٢٩١٣'), '482913');
      expect(OtpCodeInput.codeIn('order 1234567 and nothing else'), isNull);
      expect(OtpCodeInput.codeIn('no digits'), isNull);
    });

    test('a code written in groups counts, a phone number or a date never does', () {
      expect(OtpCodeInput.codeIn('123 456'), '123456');
      expect(OtpCodeInput.codeIn('Your code: 482-913.'), '482913');
      expect(OtpCodeInput.codeIn('رمزك ٤٨٢ ٩١٣'), '482913');
      expect(OtpCodeInput.codeIn('Call +974 5512 3456'), isNull);
      expect(OtpCodeInput.codeIn('2027-01-01'), isNull);
      expect(OtpCodeInput.codeIn('123 456 789'), isNull);
      expect(OtpCodeInput.codeIn('code 482913, call 5512 3456'), '482913');
    });
  });

  testWidgets('typed digits fill the boxes and the code is sent once, when complete', (tester) async {
    final w = await pump(tester);
    await tester.enterText(field, '123');
    await tester.pump();
    expect(w.controller.text, '123');
    expect(w.completed, isEmpty);
    await tester.enterText(field, '123456');
    await tester.pump();
    expect(w.controller.text, '123456');
    expect(w.completed, ['123456']);
    for (final d in ['1', '2', '3', '4', '5', '6']) {
      expect(find.text(d), findsOneWidget);
    }
  });

  testWidgets('a whole message pasted in gives its code', (tester) async {
    final w = await pump(tester);
    await tester.enterText(field, 'Your Al Bahar code is 482913. It expires in 10 minutes.');
    await tester.pump();
    expect(w.controller.text, '482913');
    expect(w.completed, ['482913']);
  });

  testWidgets('Arabic-Indic digits become 0-9', (tester) async {
    final w = await pump(tester);
    await tester.enterText(field, '٤٨٢٩١٣');
    await tester.pump();
    expect(w.controller.text, '482913');
  });

  testWidgets('a code put over a half-typed one replaces it, and the doubled iOS autofill gives one code', (
    tester,
  ) async {
    final w = await pump(tester);
    await tester.enterText(field, '12');
    await tester.pump();
    tester.testTextInput.updateEditingValue(const TextEditingValue(text: '12482913'));
    await tester.pump();
    expect(w.controller.text, '482913');

    w.controller.clear();
    await tester.pump();
    tester.testTextInput.updateEditingValue(const TextEditingValue(text: '123456123456'));
    await tester.pump();
    expect(w.controller.text, '123456');
  });

  testWidgets('"Paste code" takes the copied code, and says so when nothing is copied', (tester) async {
    final w = await pump(tester);
    clipboard(tester, 'Hello');
    await tester.tap(find.text('Paste code'));
    await tester.pump();
    expect(find.text('No code copied'), findsOneWidget);
    expect(w.controller.text, isEmpty);

    clipboard(tester, '*482913* is your verification code.');
    await tester.tap(find.text('Paste code'));
    await tester.pump();
    expect(w.controller.text, '482913');
    expect(w.completed, ['482913']);
    expect(find.text('No code copied'), findsNothing);
    expect(find.text('Paste code'), findsNothing, reason: 'a full code needs no paste button');
  });

  testWidgets('Arabic: the boxes and the field still run left to right', (tester) async {
    await pump(tester, direction: TextDirection.rtl);
    await tester.enterText(field, '123456');
    await tester.pump();
    expect(
      tester.widget<EditableText>(find.descendant(of: field, matching: find.byType(EditableText))).textDirection,
      TextDirection.ltr,
    );
    expect(tester.getCenter(find.text('1')).dx, lessThan(tester.getCenter(find.text('6')).dx));
  });

  testWidgets('the error is shown under the boxes and read out', (tester) async {
    await pump(tester, error: 'This code is wrong.');
    expect(find.text('This code is wrong.'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  group('back from WhatsApp (Android)', () {
    setUp(OtpCodeInput.forgetCompletedCodes);

    Future<void> leaveAndComeBack(WidgetTester tester) async {
      for (final state in [
        AppLifecycleState.inactive,
        AppLifecycleState.hidden,
        AppLifecycleState.paused,
        AppLifecycleState.hidden,
        AppLifecycleState.inactive,
        AppLifecycleState.resumed,
      ]) {
        tester.binding.handleAppLifecycleStateChanged(state);
      }
      await tester.pump(OtpCodeInput.returnReadDelay + const Duration(milliseconds: 50));
      await tester.pump();
    }

    testWidgets('the clipboard is not read when the screen opens (Android would say the app pasted from it)', (
      tester,
    ) async {
      clipboard(tester, 'Your code is 482913');
      await pump(tester, fillOnReturn: true);
      await tester.pump(const Duration(seconds: 1));
      expect(reads, 0);
    }, variant: TargetPlatformVariant.only(TargetPlatform.android));

    testWidgets('a code copied in another app is filled in on return, once', (tester) async {
      final w = await pump(tester, fillOnReturn: true);
      clipboard(tester, '*482913* is your verification code.');
      await leaveAndComeBack(tester);
      expect(w.controller.text, '482913');
      expect(w.completed, ['482913']);

      // Wrong code, boxes cleared: the same copied code is not put back by itself.
      w.controller.clear();
      await tester.pump();
      await leaveAndComeBack(tester);
      expect(w.controller.text, isEmpty);
    }, variant: TargetPlatformVariant.only(TargetPlatform.android));

    testWidgets('a code already used on another code screen is not filled in again (sign-in, then "Forgot password")', (
      tester,
    ) async {
      final first = await pump(tester, fillOnReturn: true);
      await tester.enterText(field, '482913');
      await tester.pump();
      expect(first.completed, ['482913']);

      await tester.pumpWidget(const SizedBox());
      final second = await pump(tester, fillOnReturn: true);
      clipboard(tester, 'Your code is 482913');
      await leaveAndComeBack(tester);
      expect(second.controller.text, isEmpty);

      clipboard(tester, 'Your code is 731055');
      await leaveAndComeBack(tester);
      expect(second.controller.text, '731055');
    }, variant: TargetPlatformVariant.only(TargetPlatform.android));
  });
}

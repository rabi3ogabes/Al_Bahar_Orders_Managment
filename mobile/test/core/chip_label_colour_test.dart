import 'package:albahar_customer/core/theme/app_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

// Option chips (Size, Pack, ...) must show their words in both states: dark on the white chip when not chosen, light on the
// navy chip when chosen. A state-dependent text style left the unchosen label white on white.
void main() {
  Color labelColour(WidgetTester tester, String label) {
    final style = DefaultTextStyle.of(tester.element(find.text(label))).style;
    final own = tester.widget<Text>(find.text(label)).style?.color;
    return own ?? style.color!;
  }

  for (final brightness in Brightness.values) {
    testWidgets('chosen and unchosen chip labels are readable ($brightness)', (tester) async {
      final theme = brightness == Brightness.light
          ? AppTheme.light(const Locale('en'))
          : AppTheme.dark(const Locale('en'));
      await tester.pumpWidget(
        MaterialApp(
          theme: theme,
          home: Scaffold(
            body: Wrap(
              children: [
                ChoiceChip(label: const Text('Single'), selected: false, onSelected: (_) {}),
                ChoiceChip(label: const Text('Box'), selected: true, onSelected: (_) {}),
              ],
            ),
          ),
        ),
      );
      final chip = theme.chipTheme;
      final unchosen = labelColour(tester, 'Single');
      final chosen = labelColour(tester, 'Box');
      expect(unchosen, isNot(chosen));
      // The unchosen label stands out from the chip's own fill.
      final fill = chip.backgroundColor ?? theme.colorScheme.surface;
      expect((unchosen.computeLuminance() - fill.computeLuminance()).abs(), greaterThan(0.3));
      final selectedFill = chip.selectedColor ?? theme.colorScheme.primary;
      expect((chosen.computeLuminance() - selectedFill.computeLuminance()).abs(), greaterThan(0.3));
    });
  }
}

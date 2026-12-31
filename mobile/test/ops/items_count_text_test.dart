import 'package:albahar_customer/ops/ops_strings.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('one item is written as one', () {
    expect(const OpsStrings('en').items(1), '1 item');
    expect(const OpsStrings('en').items(3), '3 items');
    expect(const OpsStrings('ar').items(1), 'قطعة واحدة');
  });
}

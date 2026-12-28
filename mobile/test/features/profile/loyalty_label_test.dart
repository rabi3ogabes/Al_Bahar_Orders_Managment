import 'package:albahar_customer/features/profile/domain/profile_models.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('a points line reads the translated label the server sends', () {
    final t = LoyaltyTransaction.fromJson({
      'type': 'earn',
      'points': 100,
      'reason': 'Order completed',
      'reason_label': 'نقاط مكتسبة من طلب مكتمل',
    });
    expect(t.reasonLabel, 'نقاط مكتسبة من طلب مكتمل');
    expect(t.reason, 'Order completed', reason: 'the raw reason is kept');
  });

  test('an older server without the label still parses', () {
    final t = LoyaltyTransaction.fromJson({'type': 'earn', 'points': 100, 'reason': 'Order completed'});
    expect(t.reasonLabel, isNull);
  });
}

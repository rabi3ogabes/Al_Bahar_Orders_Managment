import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/ops/driver/driver_outbox.dart';
import 'package:albahar_customer/ops/driver/driver_outbox_strings.dart';
import 'package:albahar_customer/ops/driver/driver_strings.dart';
import 'package:albahar_customer/ops/ops_strings.dart';
import 'package:flutter_test/flutter_test.dart';

/// A driver account without the delivery permissions (the branch tick-box alone): the server refuses some job steps with a 403
/// (`forbidden` from the route, `branch_forbidden` from the step, for example cash on delivery). The driver reads who can fix it.
void main() {
  const en = OpsStrings('en');
  const ar = OpsStrings('ar');
  const enText =
      'Your account is not allowed to update deliveries. Ask your manager to turn on "Delivery Employee" for you.';
  const arText = 'حسابك لا يملك صلاحية تحديث التوصيلات. اطلب من المدير تفعيل «موظف التوصيل» لك.';

  ApiException refused(String code) => ApiException(
    kind: ApiErrorKind.forbidden,
    statusCode: 403,
    code: code,
    message: 'ليست لديك صلاحية لتنفيذ هذا الإجراء.',
  );

  OutboxItem item(String code) => OutboxItem(
    key: 'k1',
    ownerId: 'u1',
    deliveryId: 'd1',
    orderNumber: 'AB1',
    action: 'pickup',
    actedAt: DateTime(2026, 12, 29, 10),
    state: OutboxState.refused,
    errorCode: code,
    errorMessage: 'server text',
  );

  group('a job step refused for want of the delivery right', () {
    test('says who to ask, in both languages, for the route refusal and the step refusal', () {
      for (final code in ['forbidden', 'branch_forbidden']) {
        expect(en.plainError(refused(code)), enText, reason: code);
        expect(ar.plainError(refused(code)), arText, reason: code);
      }
    });

    test('an update refused later in the outbox says the same, not "given to another driver"', () {
      for (final code in ['forbidden', 'branch_forbidden']) {
        expect(en.refusalText(item(code)), enText, reason: code);
        expect(ar.refusalText(item(code)), arText, reason: code);
      }
    });

    test('another driver\'s job and a non-driver keep their own sentences', () {
      const notYours = ApiException(kind: ApiErrorKind.forbidden, statusCode: 403, code: 'delivery_not_yours');
      expect(en.plainError(notYours), 'This delivery belongs to another driver.');
      expect(ar.refusalText(item('delivery_not_yours')), 'أُعطي هذا الطلب لسائق آخر.');
      const notDriver = ApiException(kind: ApiErrorKind.forbidden, statusCode: 403, code: 'driver_not_eligible');
      expect(en.plainError(notDriver), 'You cannot do this for this branch.');
    });
  });
}

import 'package:albahar_customer/ops/ops_strings.dart';

/// English / Arabic text for ready-made kits in the branch and driver apps.
extension KitOpsStrings on OpsStrings {
  String _k(String en, String arText) => ar ? arText : en;

  String kitLine(String name) => _k('Kit: $name', 'باقة: $name');
  String get kitPackTogether => _k('Pack these together as one kit.', 'جهّز هذه القطع معًا كباقة واحدة.');
}

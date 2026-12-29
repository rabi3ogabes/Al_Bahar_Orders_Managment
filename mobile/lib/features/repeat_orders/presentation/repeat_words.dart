import 'package:albahar_customer/features/repeat_orders/domain/repeat_models.dart';
import 'package:albahar_customer/l10n/generated/app_localizations.dart';

/// The words the repeat-order screens share, so the sheet, the cards and the order page say the same thing.
extension RepeatWords on AppLocalizations {
  /// "5" for 5.0, "7.5" for 7.5.
  String repeatPercent(double p) => p == p.roundToDouble() ? p.round().toString() : p.toStringAsFixed(1);

  String repeatFrequency(int weeks) => weeks == 1 ? repeatEveryWeek : repeatEveryNWeeks(weeks);

  String repeatWindowLabel(String code) => switch (code) {
    'morning' => repeatWindowMorning,
    'afternoon' => repeatWindowAfternoon,
    'evening' => repeatWindowEvening,
    _ => repeatWindowAny,
  };

  String repeatMethod(String code) => switch (code) {
    'sadad' => repeatMethodSadad,
    'cod' => repeatMethodCod,
    'pay_at_pickup' => repeatMethodPayAtPickup,
    'fawran' => repeatMethodFawran,
    _ => code,
  };

  String? repeatMethodNote(String code) => switch (code) {
    'sadad' => repeatMethodNoteSadad,
    'cod' => repeatMethodNoteCod,
    'pay_at_pickup' => repeatMethodNotePayAtPickup,
    'fawran' => repeatMethodNoteFawran,
    _ => null,
  };

  String repeatProblem(RepeatProblem p) => switch (p) {
    RepeatProblem.noItems => repeatErrNoItems,
    RepeatProblem.address => repeatErrAddress,
    RepeatProblem.branch => repeatErrBranch,
    RepeatProblem.payment => repeatErrPayment,
    RepeatProblem.date => repeatErrDate,
  };

  String repeatActionLabel(RepeatAction a) => switch (a) {
    RepeatAction.edit => repeatActionEdit,
    RepeatAction.skip => repeatActionSkip,
    RepeatAction.pause => repeatActionPause,
    RepeatAction.resume => repeatActionResume,
    RepeatAction.cancel => repeatActionCancel,
  };
}

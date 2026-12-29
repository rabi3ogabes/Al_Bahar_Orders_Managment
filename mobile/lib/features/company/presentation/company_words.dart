import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/features/company/domain/company_rules.dart';
import 'package:albahar_customer/l10n/generated/app_localizations.dart';

/// The words of company accounts, in the customer's language: never a code on screen.

String companySpendLabel(AppLocalizations l10n, String band) => switch (band) {
  'under_5k' => l10n.companySpendUnder5k,
  '5k_20k' => l10n.companySpend5k20k,
  '20k_50k' => l10n.companySpend20k50k,
  'over_50k' => l10n.companySpendOver50k,
  _ => band,
};

String companyRoleLabel(AppLocalizations l10n, String? role) =>
    role == 'admin' ? l10n.companyRoleAdmin : l10n.companyRoleBuyer;

String companyRoleText(AppLocalizations l10n, String? role) =>
    role == 'admin' ? l10n.companyRoleAdminText : l10n.companyRoleBuyerText;

/// The sentence under a field of the application form, from [CompanyRules.problems].
String companyFieldProblem(AppLocalizations l10n, String problem) => switch (problem) {
  'name' => l10n.companyErrName,
  'cr' => l10n.companyErrCr,
  'contact' => l10n.companyErrContact,
  'phone' => l10n.companyErrPhone,
  'email' => l10n.companyErrEmail,
  'address' => l10n.companyErrAddress,
  'spend' => l10n.companyErrSpend,
  _ => l10n.fieldRequired,
};

/// What the customer reads about their application.
String companyStatusText(AppLocalizations l10n, CompanyView view) => switch (view) {
  CompanyView.review => l10n.companyStatusReviewText,
  CompanyView.changes => l10n.companyStatusChangesText,
  CompanyView.declined => l10n.companyStatusDeclinedText,
  _ => '',
};

StatusTone companyStatusTone(CompanyView view) => switch (view) {
  CompanyView.review => StatusTone.accent,
  CompanyView.changes => StatusTone.warning,
  CompanyView.declined => StatusTone.danger,
  CompanyView.member => StatusTone.success,
  CompanyView.suspended => StatusTone.warning,
  _ => StatusTone.neutral,
};

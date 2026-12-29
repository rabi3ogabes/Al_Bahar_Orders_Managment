import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/company/data/company_repository.dart';
import 'package:albahar_customer/features/company/domain/company_models.dart';
import 'package:albahar_customer/features/company/domain/company_rules.dart';
import 'package:albahar_customer/features/public_config/presentation/state/public_config_state.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// The dashboard switch "Company accounts" (`company_accounts_enabled` of `/app-config`). Off: nothing of the service is shown.
final companyAccountsEnabledProvider = Provider<bool>((ref) => ref.watch(publicConfigProvider).companyAccountsEnabled);

/// Where the signed-in customer stands (`GET /me/company`); [CompanyHome.off] for a guest or when the service is off.
final companyHomeProvider = FutureProvider.autoDispose<CompanyHome>((ref) async {
  if (!ref.watch(isAuthenticatedProvider) || !ref.watch(companyAccountsEnabledProvider)) return CompanyHome.off;
  ref.watch(localeCodeProvider);
  return ref.read(companyRepositoryProvider).home();
});

/// The customer may order for an active company (the checkout's company choice is shown).
final companyMemberProvider = Provider.autoDispose<CompanyInfo?>((ref) {
  final home = ref.watch(companyHomeProvider).value;
  return CompanyRules.canOrderForCompany(home) ? home!.company : null;
});

final companyMembersProvider = FutureProvider.autoDispose<CompanyMembers>((ref) {
  ref.watch(localeCodeProvider);
  return ref.read(companyRepositoryProvider).members();
});

final companyAccountProvider = FutureProvider.autoDispose<CompanyAccount>((ref) {
  ref.watch(localeCodeProvider);
  return ref.read(companyRepositoryProvider).account();
});

/// The statement of one month (`YYYY-MM`).
final companyStatementProvider = FutureProvider.autoDispose.family<CompanyStatement, String>((ref, month) {
  ref.watch(localeCodeProvider);
  return ref.read(companyRepositoryProvider).statement(month);
});

/// The company price of one variant at one branch, or null (not in an active company, or no lower price for it).
final companyPriceProvider = FutureProvider.autoDispose.family<CompanyPrice?, (String, String?)>((ref, key) async {
  final member = ref.watch(companyMemberProvider);
  if (member == null) return null;
  ref.watch(localeCodeProvider);
  final prices = await ref.read(companyRepositoryProvider).prices([key.$1], branchId: key.$2);
  final price = prices[key.$1];
  return price != null && price.isLower ? price : null;
});

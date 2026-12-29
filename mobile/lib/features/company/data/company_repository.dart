import 'dart:typed_data';

import 'package:albahar_customer/core/network/api_client.dart';
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/company/domain/company_models.dart';
import 'package:albahar_customer/features/orders/domain/claim_models.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// The customer's side of company accounts: `/me/company…` (docs/api/COMPANY_ACCOUNTS.md).
class CompanyRepository {
  CompanyRepository(this._api);
  final ApiClient _api;

  static const _base = '/me/company';

  /// Where the customer stands. [CompanyHome.off] when the service is switched off (`feature_disabled`).
  Future<CompanyHome> home() async {
    try {
      return CompanyHome.fromJson(asMap(await _api.get(_base)));
    } on ApiException catch (e) {
      if (e.code == 'feature_disabled') return CompanyHome.off;
      rethrow;
    }
  }

  /// Sends (or re-sends, after a request for changes) the application, with the CR photo when one was chosen.
  Future<CompanyApplication> apply(Map<String, String> fields, {PickedPhoto? document}) async {
    final form = FormData.fromMap(fields);
    if (document != null) {
      form.files.add(
        MapEntry(
          'document',
          MultipartFile.fromBytes(
            document.bytes,
            filename: document.name,
            contentType: DioMediaType.parse(document.mimeType ?? 'image/jpeg'),
          ),
        ),
      );
    }
    return CompanyApplication.fromJson(asMap(await _api.post('$_base/application', data: form)));
  }

  Future<void> acceptInvitation(String id) => _api.post('$_base/invitations/$id/accept');
  Future<void> declineInvitation(String id) => _api.post('$_base/invitations/$id/decline');

  Future<CompanyMembers> members() async => CompanyMembers.fromJson(asMap(await _api.get('$_base/members')));

  Future<void> invite(String phone, String role) => _api.post('$_base/members', data: {'phone': phone, 'role': role});
  Future<void> changeRole(String memberId, String role) => _api.patch('$_base/members/$memberId', data: {'role': role});
  Future<void> removeMember(String memberId) => _api.delete('$_base/members/$memberId');
  Future<void> revokeInvitation(String id) => _api.delete('$_base/invitations/$id');
  Future<void> leave() => _api.post('$_base/leave');

  Future<CompanyAccount> account() async => CompanyAccount.fromJson(asMap(await _api.get('$_base/account')));

  Future<CompanyStatement> statement(String month) async =>
      CompanyStatement.fromJson(asMap(await _api.get('$_base/statement', query: {'month': month})));

  /// The month's statement as a PDF, in English or Arabic.
  Future<Uint8List> statementPdf(String month, String lang) =>
      _api.getBytes('$_base/statement/pdf?month=${Uri.encodeQueryComponent(month)}&lang=${lang == 'ar' ? 'ar' : 'en'}');

  /// The company prices of [variantIds] at [branchId], by variant id; empty when the customer is in no company (or it is paused).
  Future<Map<String, CompanyPrice>> prices(List<String> variantIds, {String? branchId}) async {
    if (variantIds.isEmpty) return const {};
    try {
      final data = asMap(await _api.post('$_base/prices', data: {'variant_ids': variantIds, 'branch_id': ?branchId}));
      return {for (final p in mapList(data['prices'], CompanyPrice.fromJson)) p.variantId: p};
    } on ApiException catch (e) {
      // Not in a company, the service is off, or the company is paused: no company price to show, never an error on a product page.
      final quiet = e.code == 'feature_disabled' || e.kind == ApiErrorKind.forbidden || e.kind == ApiErrorKind.notFound;
      if (quiet) return const {};
      rethrow;
    }
  }
}

final companyRepositoryProvider = Provider<CompanyRepository>((ref) => CompanyRepository(ref.watch(apiClientProvider)));

import 'package:albahar_customer/core/network/api_client.dart';
import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/public_config/presentation/state/public_config_state.dart';
import 'package:albahar_customer/features/wallet/domain/wallet_models.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class WalletRepository {
  WalletRepository(this._api);
  final ApiClient _api;

  /// The balance, the next expiry and the latest movements (`{enabled: false}` while the wallet is switched off).
  Future<WalletSummary> summary() => _api.getObject('/me/wallet', WalletSummary.fromJson);
}

final walletRepositoryProvider = Provider<WalletRepository>((ref) => WalletRepository(ref.watch(apiClientProvider)));

/// The dashboard's "Customer wallet" switch (Settings → Wallet), from `/app-config`: off until the dashboard says it is on.
final walletEnabledProvider = Provider<bool>((ref) => ref.watch(publicConfigProvider.select((c) => c.walletEnabled)));

/// The signed-in customer's wallet. Refreshed after an order is placed and whenever the screen is pulled down.
final walletProvider = FutureProvider.autoDispose<WalletSummary>((ref) async {
  if (!ref.watch(isAuthenticatedProvider) || !ref.watch(walletEnabledProvider)) return const WalletSummary();
  ref.watch(localeCodeProvider);
  return ref.watch(walletRepositoryProvider).summary();
});

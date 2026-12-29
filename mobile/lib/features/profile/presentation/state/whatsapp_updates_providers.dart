import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/profile/data/profile_repository.dart';
import 'package:albahar_customer/features/profile/domain/whatsapp_updates.dart';
import 'package:albahar_customer/features/profile/presentation/state/profile_providers.dart';
import 'package:albahar_customer/features/public_config/presentation/state/public_config_state.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Is "Order updates on WhatsApp" offered (`whatsapp_updates_enabled` in /app-config)? Off by default.
final whatsAppUpdatesEnabledProvider = Provider<bool>(
  (ref) => ref.watch(publicConfigProvider.select((c) => c.whatsappUpdatesEnabled)),
);

/// The signed-in customer's answer. Null (and no request at all) while the feature is off or nobody is signed in.
class WhatsAppUpdatesController extends AsyncNotifier<WhatsAppUpdatesStatus?> {
  @override
  Future<WhatsAppUpdatesStatus?> build() async {
    if (!ref.watch(isAuthenticatedProvider) || !ref.watch(whatsAppUpdatesEnabledProvider)) return null;
    return ref.read(profileRepositoryProvider).whatsAppUpdates();
  }

  /// Saves the answer and where it was given. Throws on failure (the caller says so); the shown value stays as it was.
  Future<WhatsAppUpdatesStatus> set({required bool optedIn, required String source}) async {
    final saved = await ref.read(profileRepositoryProvider).setWhatsAppUpdates(optedIn: optedIn, source: source);
    if (ref.mounted) state = AsyncData(saved);
    // The server keeps the older channel matrix (WhatsApp × transactional) in step with this answer.
    ref.invalidate(notificationPrefsProvider);
    return saved;
  }
}

final whatsAppUpdatesProvider = AsyncNotifierProvider<WhatsAppUpdatesController, WhatsAppUpdatesStatus?>(
  WhatsAppUpdatesController.new,
);

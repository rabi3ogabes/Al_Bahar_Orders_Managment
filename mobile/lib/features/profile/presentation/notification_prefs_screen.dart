import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/live_order/notification_status_card.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/side_panel.dart';
import 'package:albahar_customer/core/widgets/skeleton.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/profile/domain/profile_models.dart';
import 'package:albahar_customer/features/profile/presentation/state/profile_providers.dart';
import 'package:albahar_customer/features/profile/presentation/whatsapp_updates_widgets.dart';
import 'package:albahar_customer/features/running_low/presentation/running_low_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Opens the notification preferences in a side window. Every switch saves at once and says "Saved".
Future<void> showNotificationPrefsPanel(BuildContext context) => showSidePanel<void>(
  context: context,
  title: context.l10n.notificationPreferences,
  scrollable: false,
  builder: (_) => const NotificationPrefsScreen(embedded: true),
);

/// Channel × category matrix from `GET /me/notification-preferences`.
class NotificationPrefsScreen extends ConsumerWidget {
  const NotificationPrefsScreen({super.key, this.embedded = false});

  /// True inside a side window ([showNotificationPrefsPanel]): no app bar.
  final bool embedded;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final async = ref.watch(notificationPrefsProvider);
    String channel(String c) => switch (c) {
      'push' => l10n.channelPush,
      'sms' => l10n.channelSms,
      'whatsapp' => l10n.channelWhatsapp,
      'email' => l10n.channelEmail,
      _ => c,
    };
    (String, String) category(String c) => switch (c) {
      'transactional' => (l10n.categoryTransactional, l10n.categoryTransactionalDesc),
      'marketing' => (l10n.categoryMarketing, l10n.categoryMarketingDesc),
      'auction' => (l10n.categoryAuction, l10n.categoryAuctionDesc),
      _ => (c, ''),
    };

    final body = async.when(
      loading: () => const ListSkeleton(leading: false),
      error: (e, _) => ErrorState(error: e, onRetry: () => ref.invalidate(notificationPrefsProvider)),
      data: (prefs) {
        final categories = <String>{for (final p in prefs) p.category}.toList();
        return ListView(
          padding: const EdgeInsets.all(AppSpace.gutter),
          children: [
            // Shown only while this phone will not show alerts (notifications off or never asked); the button fixes it.
            const ContentWidth(child: NotificationStatusCard()),
            // Order updates on WhatsApp (docs/api/WHATSAPP_UPDATES.md): nothing while the feature is off.
            const ContentWidth(child: WhatsAppUpdatesCard()),
            for (final cat in categories)
              ContentWidth(
                child: Padding(
                  padding: const EdgeInsets.only(bottom: AppSpace.md),
                  child: SurfaceCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(category(cat).$1, style: context.text.titleMedium),
                        if (category(cat).$2.isNotEmpty) Text(category(cat).$2, style: context.text.bodySmall),
                        const Gap(AppSpace.xs),
                        for (final NotificationPreference p in prefs.where((p) => p.category == cat))
                          SwitchListTile(
                            contentPadding: EdgeInsets.zero,
                            value: p.isEnabled,
                            title: Text(channel(p.channel)),
                            onChanged: (v) async {
                              try {
                                await ref.read(notificationPrefsProvider.notifier).toggle(p, v);
                                if (context.mounted) showInfoSnack(context, l10n.savedToast);
                              } catch (e) {
                                if (context.mounted) showErrorSnack(context, e);
                              }
                            },
                          ),
                      ],
                    ),
                  ),
                ),
              ),
            // "Running low?" reminders: all on or off, and the products muted one by one (shown only while the owner has them on).
            const ContentWidth(
              child: Padding(
                padding: EdgeInsets.only(bottom: AppSpace.md),
                child: RunningLowSettingsCard(),
              ),
            ),
            Text(l10n.transactionalNote, style: context.text.bodySmall, textAlign: TextAlign.center),
          ],
        );
      },
    );
    if (embedded) return body;
    return Scaffold(
      appBar: AppBar(title: Text(l10n.notificationPreferences)),
      body: body,
    );
  }
}

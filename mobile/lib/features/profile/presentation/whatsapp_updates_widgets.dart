import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/profile/domain/whatsapp_updates.dart';
import 'package:albahar_customer/features/profile/presentation/state/whatsapp_updates_providers.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

const _waGreen = Color(0xFF128C4A);
const _waTint = Color(0xFFE7F6EC);

/// The customer's words for a refused answer: the two codes the server sends, then the usual description.
String whatsAppUpdatesError(AppLocalizations l10n, Object error) {
  if (error is ApiException) {
    if (error.code == 'whatsapp_updates_unavailable') return l10n.whatsAppUpdatesUnavailable;
    if (error.code == 'whatsapp_updates_no_phone') return l10n.whatsAppUpdatesNeedsPhone;
    if (error.kind == ApiErrorKind.validation) return l10n.whatsAppUpdatesSaveFailed;
  }
  return describeError(l10n, error);
}

void _say(BuildContext context, String message) => showInfoSnack(context, message);

/// Notification preferences: "Order updates on WhatsApp" with one switch, the number it goes to, and "off any time".
/// Shows nothing while the feature is off (docs/api/WHATSAPP_UPDATES.md).
class WhatsAppUpdatesCard extends ConsumerStatefulWidget {
  const WhatsAppUpdatesCard({super.key});

  @override
  ConsumerState<WhatsAppUpdatesCard> createState() => _WhatsAppUpdatesCardState();
}

class _WhatsAppUpdatesCardState extends ConsumerState<WhatsAppUpdatesCard> {
  bool _busy = false;

  Future<void> _toggle(WhatsAppUpdatesStatus s, bool on) async {
    if (_busy) return;
    final l10n = context.l10n;
    setState(() => _busy = true);
    try {
      final saved = await ref
          .read(whatsAppUpdatesProvider.notifier)
          .set(optedIn: on, source: WhatsAppSource.appAccount);
      Haptics.success();
      if (mounted) _say(context, saved.optedIn ? l10n.whatsAppUpdatesOnToast : l10n.whatsAppUpdatesOffToast);
    } catch (e) {
      Haptics.warning();
      if (mounted) _say(context, whatsAppUpdatesError(l10n, e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final s = ref.watch(whatsAppUpdatesProvider).value;
    if (s == null || !s.showSwitch) return const SizedBox.shrink();
    final note = s.needsPhone
        ? l10n.whatsAppUpdatesNeedsPhone
        : l10n.whatsAppUpdatesSentTo(s.phone == null ? '' : '\u2066${s.phone}\u2069');
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.md),
      child: SurfaceCard(
        key: const ValueKey('whatsapp-updates-card'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const CircleAvatar(
                  radius: 20,
                  backgroundColor: _waTint,
                  child: Icon(Icons.chat_rounded, color: _waGreen, size: 20),
                ),
                const Gap(AppSpace.sm),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(l10n.whatsAppUpdatesTitle, style: context.text.titleMedium),
                      const Gap(AppSpace.xxs),
                      Text(l10n.whatsAppUpdatesText, style: context.text.bodySmall),
                    ],
                  ),
                ),
              ],
            ),
            SwitchListTile(
              key: const ValueKey('whatsapp-updates-switch'),
              contentPadding: EdgeInsets.zero,
              value: s.optedIn,
              title: Text(l10n.whatsAppUpdatesSwitch),
              subtitle: Text(note, style: context.text.bodySmall),
              onChanged: _busy || (s.needsPhone && !s.optedIn) ? null : (v) => unawaited(_toggle(s, v)),
            ),
          ],
        ),
      ),
    );
  }
}

/// Checkout: a one-tap "yes" for a customer who has not said yes yet. It never holds the order back.
class WhatsAppCheckoutOffer extends ConsumerStatefulWidget {
  const WhatsAppCheckoutOffer({super.key});

  @override
  ConsumerState<WhatsAppCheckoutOffer> createState() => _WhatsAppCheckoutOfferState();
}

class _WhatsAppCheckoutOfferState extends ConsumerState<WhatsAppCheckoutOffer> {
  bool _busy = false;
  bool _said = false;

  Future<void> _yes() async {
    if (_busy) return;
    final l10n = context.l10n;
    setState(() => _busy = true);
    try {
      await ref.read(whatsAppUpdatesProvider.notifier).set(optedIn: true, source: WhatsAppSource.appCheckout);
      Haptics.success();
      if (mounted) setState(() => _said = true);
    } catch (e) {
      if (mounted) _say(context, whatsAppUpdatesError(l10n, e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final s = ref.watch(whatsAppUpdatesProvider).value;
    if (_said && (s?.optedIn ?? false)) {
      return Padding(
        key: const ValueKey('whatsapp-offer-done'),
        padding: const EdgeInsets.only(top: AppSpace.sm),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(Icons.check_circle_rounded, color: context.palette.success, size: 18),
            const Gap(AppSpace.xs),
            Expanded(child: Text(l10n.whatsAppOfferDone, style: context.text.bodySmall)),
          ],
        ),
      );
    }
    if (s == null || !s.showCheckoutOffer) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.sm),
      child: SurfaceCard(
        key: const ValueKey('whatsapp-offer'),
        padding: const EdgeInsets.all(AppSpace.sm),
        child: Row(
          children: [
            const CircleAvatar(
              radius: 18,
              backgroundColor: _waTint,
              child: Icon(Icons.chat_rounded, color: _waGreen, size: 18),
            ),
            const Gap(AppSpace.sm),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(l10n.whatsAppOfferTitle, style: context.text.titleSmall),
                  Text(l10n.whatsAppOfferText, style: context.text.bodySmall),
                ],
              ),
            ),
            const Gap(AppSpace.xs),
            OutlinedButton(
              onPressed: _busy ? null : () => unawaited(_yes()),
              child: _busy
                  ? const SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2))
                  : Text(l10n.whatsAppOfferYes),
            ),
          ],
        ),
      ),
    );
  }
}

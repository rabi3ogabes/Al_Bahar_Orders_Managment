import 'dart:async';

import 'package:albahar_customer/core/map/map_geo.dart';
import 'package:albahar_customer/core/map/map_nav.dart';
import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/ops/driver/driver_outbox_provider.dart';
import 'package:albahar_customer/ops/driver/driver_outbox_strings.dart';
import 'package:albahar_customer/ops/driver/driver_providers.dart';
import 'package:albahar_customer/ops/driver/driver_strings.dart';
import 'package:albahar_customer/ops/ops_kit_strings.dart';
import 'package:albahar_customer/ops/ops_models.dart';
import 'package:albahar_customer/ops/ops_repository.dart';
import 'package:albahar_customer/ops/ops_session.dart';
import 'package:albahar_customer/ops/ops_strings.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:url_launcher/url_launcher.dart';

/// The camera / gallery picker (replaced in tests).
final opsImagePickerProvider = Provider<ImagePicker>((ref) => ImagePicker());

/// Re-runs [onTick] every [every] while the screen is open and the app is in the foreground, and once when the app
/// comes back to the foreground (the apps poll as a safety net; real-time pings do the rest).
mixin OpsPolling<T extends StatefulWidget> on State<T> {
  Timer? _timer;
  AppLifecycleListener? _lifecycle;
  bool _foreground = true;

  void startPolling(VoidCallback onTick, {Duration every = const Duration(seconds: 20)}) {
    _timer?.cancel();
    _lifecycle?.dispose();
    _lifecycle = AppLifecycleListener(
      onStateChange: (state) {
        final was = _foreground;
        _foreground = state == AppLifecycleState.resumed;
        if (_foreground && !was && mounted) onTick();
      },
    );
    _timer = Timer.periodic(every, (_) {
      if (mounted && _foreground) onTick();
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _lifecycle?.dispose();
    super.dispose();
  }
}

/// Opens the phone dialler; tells the user when this phone cannot.
Future<void> dial(BuildContext context, String? phone) async {
  if (phone == null || phone.isEmpty) return;
  await _launch(context, Uri(scheme: 'tel', path: phone), LaunchMode.platformDefault);
}

/// "Alternative number +974 5598 7654" and a full-width "Call alternative number" button under the customer's main Call button: the
/// customer's second number, for when the main one is not answered. The number is always laid out left to right, also in Arabic.
class AlternatePhoneCall extends StatelessWidget {
  const AlternatePhoneCall({super.key, required this.phone});
  final String phone;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Gap(AppSpace.md),
        Text(t.alternativeNumber, style: context.text.labelMedium?.copyWith(color: context.palette.muted)),
        // The digits read left to right; the number sits under its label, on the reading side (right in Arabic).
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Directionality(
            textDirection: TextDirection.ltr,
            child: Text(phone, key: const ValueKey('alternative-number'), style: context.text.bodyMedium),
          ),
        ),
        const Gap(AppSpace.sm),
        SizedBox(
          width: double.infinity,
          child: OutlinedButton.icon(
            onPressed: () => dial(context, phone),
            icon: const Icon(Icons.phone_forwarded_rounded, size: 18),
            label: Text(t.callAlternative, maxLines: 1, overflow: TextOverflow.ellipsis),
            style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(kMinTouchTarget)),
          ),
        ),
      ],
    );
  }
}

/// Starts navigation to the coordinates in the phone's navigation app (Google Maps, Apple Maps or Waze: a chooser when
/// more than one is installed), or opens a maps search for the address text when there is no pin.
Future<void> openMaps(
  BuildContext context, {
  double? lat,
  double? lng,
  required String query,
  NavigationLauncher launcher = const NavigationLauncher(),
}) async {
  if (MapGeo.isFinitePair(lat, lng)) {
    final ok = await startNavigation(context, lat: lat!, lng: lng!, launcher: launcher);
    if (!ok && context.mounted) showInfoSnack(context, OpsStrings.of(context).couldNotOpen);
    return;
  }
  var ok = false;
  try {
    ok = await launcher.open(Uri.https('www.google.com', '/maps/search/', {'api': '1', 'query': query}));
  } catch (_) {}
  if (!ok && context.mounted) showInfoSnack(context, OpsStrings.of(context).couldNotOpen);
}

Future<void> _launch(BuildContext context, Uri uri, LaunchMode mode) async {
  var ok = false;
  try {
    ok = await launchUrl(uri, mode: mode);
  } catch (_) {}
  if (!ok && context.mounted) showInfoSnack(context, OpsStrings.of(context).couldNotOpen);
}

/// Runs an action and shows the localised error when it fails; returns true on success.
Future<bool> guarded(BuildContext context, Future<void> Function() action) async {
  try {
    await action();
    return true;
  } catch (e) {
    if (context.mounted) showErrorSnack(context, e);
    return false;
  }
}

StatusTone toneForOpsStatus(String s) => switch (s) {
  'delivered' => StatusTone.success,
  'failed' || 'cancelled' || 'returned' => StatusTone.danger,
  'out_for_delivery' || 'picked_up' => StatusTone.info,
  'pending' || 'rescheduled' => StatusTone.warning,
  _ => StatusTone.accent,
};

/// A decision, in a centred dialog: a question as the title, what happens as the body, a focused Cancel (Enter never
/// does the risky thing) and one button named after the action. A [destructive] decision is red and cannot be closed by
/// tapping outside it. Resolves to true only when the person chose the action.
Future<bool> opsConfirm(
  BuildContext context, {
  required String title,
  required String verb,
  String? body,
  String? cancel,
  bool destructive = false,
}) async {
  final t = OpsStrings.of(context);
  final ok = await showDialog<bool>(
    context: context,
    barrierDismissible: !destructive,
    builder: (c) {
      final scheme = Theme.of(c).colorScheme;
      return AlertDialog(
        title: Text(title),
        content: body == null ? null : Text(body),
        actions: [
          TextButton(autofocus: true, onPressed: () => Navigator.pop(c, false), child: Text(cancel ?? t.cancel)),
          FilledButton(
            style: destructive
                ? FilledButton.styleFrom(backgroundColor: scheme.error, foregroundColor: scheme.onError)
                : null,
            onPressed: () {
              if (destructive) Haptics.heavy();
              Navigator.pop(c, true);
            },
            child: Text(verb),
          ),
        ],
      );
    },
  );
  return ok ?? false;
}

/// Asks, then (for a driver) goes off duty and signs out. Going off duty is best effort: offline must not trap the user. A driver with updates still
/// waiting in the outbox is asked first whether to send them (signing out drops them: they belong to his session).
Future<void> confirmSignOut(BuildContext context, WidgetRef ref) async {
  final t = OpsStrings.of(context);
  final driver = ref.read(opsRoleProvider) == OpsRole.driver;
  if (driver && ref.read(driverOutboxProvider).isNotEmpty) {
    final send = await _askToSendFirst(context, ref.read(driverOutboxProvider).length);
    if (send == null || !context.mounted) return;
    final outbox = ref.read(driverOutboxProvider.notifier);
    if (send) {
      await outbox.flush(force: true);
      if (!context.mounted) return;
      if (ref.read(driverOutboxProvider).isNotEmpty) {
        showInfoSnack(context, t.stillNotSent);
        return;
      }
    } else {
      await outbox.clear();
      try {
        await ref.read(opsRepositoryProvider).setDuty(false);
      } catch (_) {}
      await ref.read(opsSessionProvider.notifier).signOut();
      return;
    }
  }
  // A driver who still carries jobs stays on duty on the server (it refuses to switch him off): the sentence says so, so he is not surprised.
  final carrying = !driver
      ? 0
      : (ref.read(driverJobsViewProvider(false)).value ?? const <DriverJob>[])
            .where((j) => const {'accepted', 'picked_up', 'out_for_delivery', 'failed'}.contains(j.status))
            .length;
  final ok = await opsConfirm(
    context,
    title: driver ? t.signOutDriverQ : t.signOutQ,
    body: driver ? (carrying > 0 ? t.signOutJobsBody(carrying) : t.signOutDriverBody) : null,
    verb: t.signOut,
  );
  if (!ok) return;
  if (driver) {
    try {
      await ref.read(opsRepositoryProvider).setDuty(false);
    } catch (_) {}
  }
  await ref.read(opsSessionProvider.notifier).signOut();
}

/// "3 updates have not been sent. Send them first?": true to send first, false to sign out anyway (they are lost), null to stay.
Future<bool?> _askToSendFirst(BuildContext context, int n) {
  final t = OpsStrings.of(context);
  return showDialog<bool>(
    context: context,
    builder: (c) => AlertDialog(
      title: Text(t.outboxSignOutQ(n)),
      content: Text(t.outboxSignOutBody),
      actionsOverflowButtonSpacing: AppSpace.xs,
      actions: [
        TextButton(onPressed: () => Navigator.pop(c), child: Text(t.cancel)),
        TextButton(
          key: const ValueKey('signout-anyway'),
          style: TextButton.styleFrom(foregroundColor: Theme.of(c).colorScheme.error),
          onPressed: () {
            Haptics.heavy();
            Navigator.pop(c, false);
          },
          child: Text(t.signOutAnyway),
        ),
        FilledButton(
          key: const ValueKey('signout-send-first'),
          onPressed: () => Navigator.pop(c, true),
          child: Text(t.sendFirst),
        ),
      ],
    ),
  );
}

/// Language and sign-out, in one menu at the end of the app bar.
class OpsAccountMenu extends ConsumerWidget {
  const OpsAccountMenu({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final t = OpsStrings.of(context);
    return PopupMenuButton<String>(
      tooltip: t.menu,
      icon: const Icon(Icons.more_vert_rounded),
      onSelected: (v) {
        if (v == 'language') {
          unawaited(ref.read(localeControllerProvider.notifier).setLocale(Locale(t.ar ? 'en' : 'ar')));
        } else {
          unawaited(confirmSignOut(context, ref));
        }
      },
      itemBuilder: (_) => [
        PopupMenuItem(
          value: 'language',
          child: ListTile(leading: const Icon(Icons.translate_rounded), title: Text(t.language)),
        ),
        PopupMenuItem(
          value: 'signout',
          child: ListTile(leading: const Icon(Icons.logout_rounded), title: Text(t.signOut)),
        ),
      ],
    );
  }
}

/// "Could not refresh" strip shown above a list that keeps its last good data while the network is down.
class StaleBanner extends StatelessWidget {
  const StaleBanner({super.key, required this.onRetry});
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final scheme = Theme.of(context).colorScheme;
    return Material(
      color: scheme.secondaryContainer,
      child: Padding(
        padding: const EdgeInsetsDirectional.only(start: AppSpace.md, end: AppSpace.xs),
        child: Row(
          children: [
            Icon(Icons.cloud_off_rounded, size: 18, color: scheme.onSecondaryContainer),
            const Gap(AppSpace.xs),
            Expanded(
              child: Text(
                t.couldNotRefresh,
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.onSecondaryContainer),
              ),
            ),
            TextButton(onPressed: onRetry, child: Text(t.retry)),
          ],
        ),
      ),
    );
  }
}

/// A pull-to-refresh list of an async list value: it keeps the last good rows (with a [StaleBanner]) when a refresh
/// fails, shows a retry state when there is nothing to show, and stays pullable when empty.
class OpsAsyncList<T> extends StatelessWidget {
  const OpsAsyncList({
    super.key,
    required this.value,
    required this.onRefresh,
    required this.onRetry,
    required this.itemBuilder,
    required this.emptyIcon,
    required this.emptyTitle,
    this.emptyMessage = '',
    this.footer,
  });

  final AsyncValue<List<T>> value;
  final Future<void> Function() onRefresh;
  final VoidCallback onRetry;
  final Widget Function(BuildContext context, T item) itemBuilder;
  final IconData emptyIcon;
  final String emptyTitle;
  final String emptyMessage;

  /// Drawn after the last row of a list that is not empty ("Load more").
  final Widget? footer;

  @override
  Widget build(BuildContext context) {
    final stale = value.hasError && value.hasValue;
    return Column(
      children: [
        if (stale) StaleBanner(onRetry: onRetry),
        Expanded(
          child: RefreshIndicator(
            onRefresh: onRefresh,
            child: value.when(
              skipLoadingOnRefresh: true,
              skipError: true,
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (e, _) => ErrorState(error: e, onRetry: onRetry),
              data: (list) => list.isEmpty
                  ? ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      children: [
                        const Gap(AppSpace.xxl),
                        EmptyState(icon: emptyIcon, title: emptyTitle, message: emptyMessage, compact: true),
                      ],
                    )
                  : ListView.separated(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsets.all(AppSpace.gutter),
                      itemCount: list.length + (footer == null ? 0 : 1),
                      separatorBuilder: (_, _) => const Gap(AppSpace.sm),
                      itemBuilder: (c, i) => i < list.length ? itemBuilder(c, list[i]) : footer!,
                    ),
            ),
          ),
        ),
      ],
    );
  }
}

/// A titled group inside a side window: a small heading and a soft box holding the details.
class PanelSection extends StatelessWidget {
  const PanelSection({super.key, required this.title, required this.children});
  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.md),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsetsDirectional.only(start: 2, bottom: AppSpace.xs),
            child: Semantics(
              header: true,
              child: Text(title, style: context.text.labelLarge?.copyWith(color: p.muted)),
            ),
          ),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(AppSpace.md),
            decoration: BoxDecoration(color: p.surfaceMuted, borderRadius: BorderRadius.circular(AppRadius.input)),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: children),
          ),
        ],
      ),
    );
  }
}

/// Copies [text] to the clipboard and says so on the button itself ("Copied"): the feedback sits where the finger is.
class CopyTextButton extends StatefulWidget {
  const CopyTextButton({super.key, required this.text, required this.label});
  final String text;
  final String label;

  @override
  State<CopyTextButton> createState() => _CopyTextButtonState();
}

class _CopyTextButtonState extends State<CopyTextButton> {
  Timer? _reset;
  bool _copied = false;

  @override
  void dispose() {
    _reset?.cancel();
    super.dispose();
  }

  Future<void> _copy() async {
    await Clipboard.setData(ClipboardData(text: widget.text));
    Haptics.tap();
    if (!mounted) return;
    setState(() => _copied = true);
    _reset?.cancel();
    _reset = Timer(const Duration(seconds: 2), () {
      if (mounted) setState(() => _copied = false);
    });
  }

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    return Semantics(
      liveRegion: true,
      child: OutlinedButton.icon(
        onPressed: _copy,
        icon: Icon(_copied ? Icons.check_rounded : Icons.copy_rounded, size: 18),
        label: Text(_copied ? t.copied : widget.label, maxLines: 1, overflow: TextOverflow.ellipsis),
      ),
    );
  }
}

/// A label and its value on one line inside a [PanelSection]. The value takes the rest of the line and wraps when it is
/// long (large text, Arabic), so a row never overflows.
class PanelRow extends StatelessWidget {
  const PanelRow({super.key, required this.label, required this.value, this.emphasize = false});
  final String label;
  final String value;
  final bool emphasize;

  @override
  Widget build(BuildContext context) {
    final style = emphasize ? context.text.titleMedium : context.text.bodyMedium;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: style?.copyWith(color: emphasize ? null : context.palette.muted)),
          const Gap(AppSpace.sm),
          Expanded(
            child: Text(
              value,
              textAlign: TextAlign.end,
              style: style?.copyWith(fontWeight: emphasize ? FontWeight.w700 : FontWeight.w500),
            ),
          ),
        ],
      ),
    );
  }
}

/// What is in a parcel, as a [PanelSection]: one line per product (name, its variant under it in a muted style, and
/// "× quantity" at the end), long names wrap. With no list (an older server) it falls back to "N items" when the count
/// is known, and shows nothing when it is not. The window scrolls; its pinned buttons stay where they are.
class PanelItems extends StatelessWidget {
  const PanelItems({super.key, required this.items, this.count});
  final List<OpsItem> items;

  /// The number of items when the server only sent a count.
  final int? count;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    if (items.isEmpty) {
      final n = count ?? 0;
      return n == 0
          ? const SizedBox.shrink()
          : PanelSection(
              title: t.itemsLabel,
              children: [Text(t.items(n), style: context.text.bodyLarge)],
            );
    }
    final units = items.fold<int>(0, (sum, i) => sum + i.quantity);
    final groups = groupOpsItems(items);
    return PanelSection(
      title: t.itemsTitle(units),
      children: [
        for (var g = 0; g < groups.length; g++) ...[
          if (g > 0) const Divider(height: AppSpace.md * 2),
          if (groups[g].kit == null)
            _PanelLine(item: groups[g].items.first)
          else
            _PanelKit(kit: groups[g].kit!, items: groups[g].items),
        ],
      ],
    );
  }
}

/// One line: the product, its option, assembly when ordered, and the number to pick.
class _PanelLine extends StatelessWidget {
  const _PanelLine({required this.item});
  final OpsItem item;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final muted = context.palette.muted;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(item.name, style: context.text.bodyLarge),
              if (item.variantName != null)
                Text(item.variantName!, style: context.text.bodySmall?.copyWith(color: muted)),
              if (item.assemblyOrdered)
                Padding(
                  padding: const EdgeInsets.only(top: AppSpace.xxs),
                  child: StatusChip(label: t.lineAssembly, tone: StatusTone.info, dense: true),
                ),
            ],
          ),
        ),
        const Gap(AppSpace.sm),
        // The multiplication sign and the digits read left to right in both languages.
        Directionality(
          textDirection: TextDirection.ltr,
          child: Text('× ${item.quantity}', style: context.text.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
        ),
      ],
    );
  }
}

/// A ready-made kit: its name and count, then its lines, set in under a line so they are packed and handed over together.
class _PanelKit extends StatelessWidget {
  const _PanelKit({required this.kit, required this.items});
  final OpsKitTag kit;
  final List<OpsItem> items;

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final p = context.palette;
    return Column(
      key: ValueKey('ops-kit-${kit.bundleId}'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Icon(Icons.redeem_rounded, size: 18, color: p.brass),
            const Gap(AppSpace.xs),
            Expanded(child: Text(t.kitLine(kit.name), style: context.text.titleSmall)),
            Directionality(
              textDirection: TextDirection.ltr,
              child: Text('× ${kit.kits}', style: context.text.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
            ),
          ],
        ),
        Container(
          margin: const EdgeInsetsDirectional.only(start: AppSpace.xs, top: AppSpace.xxs),
          padding: const EdgeInsetsDirectional.only(start: AppSpace.sm),
          decoration: BoxDecoration(
            border: BorderDirectional(start: BorderSide(color: p.brass.withValues(alpha: 0.4), width: 2)),
          ),
          child: Column(
            children: [
              for (var i = 0; i < items.length; i++) ...[if (i > 0) const Gap(AppSpace.xs), _PanelLine(item: items[i])],
            ],
          ),
        ),
        Padding(
          padding: const EdgeInsets.only(top: AppSpace.xxs),
          child: Text(t.kitPackTogether, style: context.text.labelSmall?.copyWith(color: p.muted)),
        ),
      ],
    );
  }
}

/// Qatar's blue building plate as one big line: "Zone 45 · Street 820 · Building 12" on the plate's own blue, so the driver
/// matches it with the plate on the wall at a glance (docs/api/BLUE_PLATE.md). Nothing when the address has no plate.
class BluePlateBanner extends StatelessWidget {
  const BluePlateBanner({super.key, required this.address});
  final OpsAddress address;

  static const color = Color(0xFF1F4E9C);

  @override
  Widget build(BuildContext context) {
    final t = OpsStrings.of(context);
    final line = t.plateLine(address);
    if (line == null) return const SizedBox.shrink();
    final style = context.text.titleMedium?.copyWith(
      color: Colors.white,
      fontWeight: FontWeight.w700,
      fontFeatures: const [FontFeature.tabularFigures()],
    );
    return Semantics(
      label: '${t.bluePlate}: $line',
      excludeSemantics: true,
      child: Container(
        key: const ValueKey('ops-blue-plate'),
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
        decoration: BoxDecoration(
          color: color,
          borderRadius: BorderRadius.circular(AppRadius.input),
          border: Border.all(color: Colors.white.withValues(alpha: 0.9), width: 2),
        ),
        child: Text(line, style: style),
      ),
    );
  }
}

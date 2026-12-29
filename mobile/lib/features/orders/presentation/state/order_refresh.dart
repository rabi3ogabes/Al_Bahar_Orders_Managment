import 'dart:async';

import 'package:albahar_customer/features/orders/presentation/state/order_providers.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Re-reads the order screens (the orders list in every tab, the open order and its steps, the tracking map and the order card on the
/// home screen) whenever something says an order changed, without a flood of requests.
///
///  - [changed]: an order moved (a real-time message, a final state such as delivered, collected, completed or cancelled, a re-read of
///    the live order that found a new stage, a reconnect): one re-read after a short quiet moment however many say so, and never more
///    than one every [spacing]. A caller that already gathered its burst (`settled`) is read at once, within the same [spacing].
///  - [shown]: an orders screen is in view again (its tab or the page above it was left), or the app is back in front: a re-read at
///    once, unless one ran moments ago and nothing changed since (the screens are fresh then). A waiting re-read runs now instead.
///
/// A screen that is hidden when the re-read runs is only marked stale: it reads again the moment it is shown, not before.
class OrderScreensRefresh {
  OrderScreensRefresh(
    this._reread, {
    this.quiet = const Duration(milliseconds: 700),
    this.spacing = const Duration(milliseconds: 1500),
  });

  final void Function() _reread;

  /// How long [changed] waits, so a burst (the message, then the re-read of the live order) is read once.
  final Duration quiet;

  /// The shortest time between two re-reads.
  final Duration spacing;

  Timer? _pending;
  Timer? _cooling;
  bool _changedSince = false;
  bool _disposed = false;

  @visibleForTesting
  bool get waiting => _pending?.isActive ?? false;

  /// [settled]: the caller has already waited for its burst to end (the orders orchestrator folds its messages into one resync), so
  /// waiting again would only show the change later: read now, or when the pause after the last re-read is over.
  void changed({bool settled = false}) {
    if (_disposed) return;
    if (_cooling?.isActive ?? false) {
      // Read again when the pause between two re-reads is over.
      _changedSince = true;
      return;
    }
    if (settled) {
      _pending?.cancel();
      _pending = Timer(Duration.zero, _run);
      return;
    }
    _pending ??= Timer(quiet, _run);
  }

  void shown() {
    if (_disposed) return;
    final cooling = _cooling?.isActive ?? false;
    if (cooling && !_changedSince && !waiting) return;
    _pending?.cancel();
    // Not in the middle of a build (the screen calls this while it is being shown): on the next turn of the event loop.
    _pending = Timer(Duration.zero, _run);
  }

  void _run() {
    if (_disposed) return;
    _pending = null;
    _changedSince = false;
    _cooling?.cancel();
    _cooling = Timer(spacing, () {
      if (_changedSince) _pending ??= Timer(Duration.zero, _run);
    });
    _reread();
  }

  void dispose() {
    _disposed = true;
    _pending?.cancel();
    _cooling?.cancel();
  }
}

/// Marks every order screen stale: the ones in view read again now, the hidden ones when they are next shown.
void invalidateOrderScreens(Ref ref) {
  ref
    ..invalidate(activeOrdersProvider)
    ..invalidate(orderDetailProvider)
    ..invalidate(orderTimelineProvider)
    ..invalidate(orderTrackingProvider);
  for (final f in OrderFilter.values) {
    ref.invalidate(ordersProvider(f));
  }
}

/// The app's one [OrderScreensRefresh]. Fed by the live order (every `order.updated` message and every re-read that finds a new
/// stage, see `liveOrderBootProvider`), by the orders orchestrator (`OrderLive`: reconnect, network, polling) and by the orders screen
/// when it is shown again or the app comes back.
final orderScreensRefreshProvider = Provider<OrderScreensRefresh>((ref) {
  final refresh = OrderScreensRefresh(() => invalidateOrderScreens(ref));
  ref.onDispose(refresh.dispose);
  return refresh;
});

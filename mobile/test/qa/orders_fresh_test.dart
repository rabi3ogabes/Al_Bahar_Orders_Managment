@Timeout(Duration(minutes: 3))
library;

import 'dart:async';

import 'package:albahar_customer/core/router/app_router.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';

import 'side_windows_test.dart' show back, backend, boot, go, settle, teardown;

/// The orders list never keeps an old state: an order completed (or cancelled) while the list was out of sight shows its new state
/// as soon as the list is in view again, after a page above it is closed or when the app comes back to the foreground.
void main() {
  void backToTheApp(WidgetTester t) {
    for (final s in [
      AppLifecycleState.inactive,
      AppLifecycleState.hidden,
      AppLifecycleState.paused,
      AppLifecycleState.hidden,
      AppLifecycleState.inactive,
      AppLifecycleState.resumed,
    ]) {
      t.binding.handleAppLifecycleStateChanged(s);
    }
  }

  testWidgets('the list shows the new state when it is shown again, with one read each time', (t) async {
    var status = 'out_for_delivery';
    var listReads = 0;
    final h = await boot(
      t,
      backend(
        orderStatus: () => status,
        extra: (r) {
          if (r.method == 'GET' && r.path == '/orders') listReads++;
          return null;
        },
      ),
    );
    await go(t, h, '/orders');
    // The "All" tab: order o1 (moving) and o2 (completed long ago).
    expect(find.text('out for delivery'), findsOneWidget);
    expect(find.text('completed'), findsOneWidget);

    // Another page opens over the list; meanwhile the driver delivers and the order completes.
    unawaited(h.read(routerProvider).push('/notifications'));
    await settle(t);
    status = 'completed';
    final before = listReads;
    await back(t);
    await settle(t, 10);
    expect(find.text('out for delivery'), findsNothing);
    expect(find.text('completed'), findsNWidgets(2));
    expect(listReads - before, 1, reason: 'one read of the list, not a burst');

    // The app goes to the background; the order is cancelled meanwhile; back in front, the list says so.
    status = 'cancelled';
    backToTheApp(t);
    await settle(t, 10);
    expect(find.text('cancelled'), findsOneWidget);
    expect(find.text('completed'), findsOneWidget);

    await teardown(t);
  });
}

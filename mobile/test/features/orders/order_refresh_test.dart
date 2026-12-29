import 'package:albahar_customer/core/widgets/shown_again.dart';
import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_live.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_providers.dart';
import 'package:albahar_customer/features/orders/presentation/state/order_refresh.dart';
import 'package:fake_async/fake_async.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

OrderSummary _row(String status, int seq) =>
    OrderSummary.fromJson({'id': 'o1', 'number': 'AB1', 'status': status, 'status_label': status, 'seq': seq});

OrderPatch _patch(String status, int seq) => OrderPatch(orderId: 'o1', seq: seq, status: status, statusLabel: status);

void main() {
  group('the order screens read again once per burst, never in a flood', () {
    test('a burst of changes is read once, after a quiet moment', () {
      fakeAsync((async) {
        var reads = 0;
        final r = OrderScreensRefresh(() => reads++);
        r
          ..changed()
          ..changed();
        async.elapse(const Duration(milliseconds: 300));
        r.changed();
        expect(reads, 0);
        async.elapse(const Duration(milliseconds: 500));
        expect(reads, 1, reason: 'the realtime message and the live order said the same thing: one read');
        async.elapse(const Duration(seconds: 10));
        expect(reads, 1);
      });
    });

    test('never more than one read per pause; a change during the pause is read when it ends', () {
      fakeAsync((async) {
        var reads = 0;
        final r = OrderScreensRefresh(() => reads++)..changed();
        async.elapse(const Duration(milliseconds: 700));
        expect(reads, 1);
        // A steady stream of messages (every 100 ms for 5 s): about one read every 1.5 s, not 50.
        for (var i = 0; i < 50; i++) {
          r.changed();
          async.elapse(const Duration(milliseconds: 100));
        }
        async.elapse(const Duration(seconds: 3));
        expect(reads, inInclusiveRange(3, 5));
      });
    });

    test('a screen shown again reads at once, unless it was just read and nothing changed', () {
      fakeAsync((async) {
        var reads = 0;
        final r = OrderScreensRefresh(() => reads++)..shown();
        async.elapse(Duration.zero);
        expect(reads, 1, reason: 'shown again: read now (on the next turn, never in the middle of a build)');

        // Shown again moments later (quick tab switching): the screens are fresh.
        r.shown();
        async.elapse(const Duration(milliseconds: 200));
        r.shown();
        async.elapse(Duration.zero);
        expect(reads, 1);

        // Something changed in the meantime: shown again reads at once.
        r
          ..changed()
          ..shown();
        async.elapse(Duration.zero);
        expect(reads, 2);

        // A read waiting for its quiet moment runs at once when the screen is shown.
        async.elapse(const Duration(seconds: 2));
        r.changed();
        expect(r.waiting, isTrue);
        r.shown();
        async.elapse(Duration.zero);
        expect(reads, 3);
        expect(r.waiting, isFalse);
      });
    });

    test('a change already gathered by the orders orchestrator is read at once, still once per pause', () {
      fakeAsync((async) {
        var reads = 0;
        // The live order heard the message first and is waiting for its quiet moment...
        final r = OrderScreensRefresh(() => reads++)..changed();
        expect(r.waiting, isTrue);
        // ...then the orchestrator, which already folded the burst, reports it: read now, once for both.
        r.changed(settled: true);
        async.elapse(Duration.zero);
        expect(reads, 1);
        async.elapse(const Duration(seconds: 1));
        expect(reads, 1);
        // Moments after a read: when the pause is over, not at once.
        r.changed(settled: true);
        async.elapse(Duration.zero);
        expect(reads, 1);
        async.elapse(const Duration(milliseconds: 600));
        expect(reads, 2);
      });
    });

    test('nothing runs after dispose', () {
      fakeAsync((async) {
        var reads = 0;
        OrderScreensRefresh(() => reads++)
          ..changed()
          ..dispose()
          ..changed()
          ..shown();
        async.elapse(const Duration(seconds: 5));
        expect(reads, 0);
      });
    });
  });

  group('a fresh read is never painted over by an older real-time message', () {
    test('the same version: the read wins (it was made after the message)', () {
      expect(liveSummary(_row('completed', 7), _patch('out_for_delivery', 7)).status, 'completed');
      expect(liveSummary(_row('completed', 7), _patch('ready_for_pickup', 6)).status, 'completed');
      // A newer message still shows at once.
      expect(liveSummary(_row('out_for_delivery', 7), _patch('completed', 8)).status, 'completed');
      // The active tab drops the finished order even though an old message called it on the way.
      expect(
        liveSummaries(
          [_row('completed', 7)],
          {'o1': _patch('out_for_delivery', 7)},
          statuses: OrderFilter.active.statuses,
        ),
        isEmpty,
      );
    });

    test('the open order follows the same rule', () {
      Order order(String status, int seq) =>
          Order.fromJson({'id': 'o1', 'number': 'AB1', 'status': status, 'seq': seq, 'items': <Object>[]});
      expect(liveOrder(order('completed', 9), _patch('out_for_delivery', 9)).status, 'completed');
      expect(liveOrder(order('out_for_delivery', 9), _patch('completed', 10)).status, 'completed');
    });
  });

  group('a screen shown again', () {
    testWidgets('is told when its page is in view again and when the app comes back, not when first built', (t) async {
      var shown = 0;
      final inView = ValueNotifier(true);
      addTearDown(inView.dispose);
      await t.pumpWidget(
        ValueListenableBuilder<bool>(
          valueListenable: inView,
          builder: (_, v, _) => TickerMode(
            enabled: v,
            child: ShownAgain(onShown: () => shown++, child: const SizedBox()),
          ),
        ),
      );
      expect(shown, 0);

      // Covered by another page (or its tab left), then in view again.
      inView.value = false;
      await t.pump();
      expect(shown, 0);
      inView.value = true;
      await t.pump();
      expect(shown, 1);

      // The app went to the background and came back.
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.hidden);
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.hidden);
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      expect(shown, 2);

      // A system sheet over the app (inactive only) is not a return.
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      expect(shown, 2);

      // Back to the foreground while the page is covered: told when it is shown, not before.
      inView.value = false;
      await t.pump();
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.hidden);
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      expect(shown, 2);
      inView.value = true;
      await t.pump();
      expect(shown, 3);
    });
  });
}

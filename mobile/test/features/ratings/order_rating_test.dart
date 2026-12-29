@Timeout(Duration(minutes: 5))
library;

// "How was your order?" on the order page once it arrived: stars, words that fit the stars, the driver part for a delivery, the thank-you
// (with an apology after a low rating), and the products left to review. The payload only carries what was given.
import 'package:albahar_customer/features/ratings/domain/rating_models.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';
import '../../qa/customer_fixtures.dart';
import '../../qa/side_windows_test.dart' show ar, backend, boot, en, go, settle, teardown;
import '../../qa/test_fonts.dart';

Map<String, dynamic> _tags() => {
  'order': [
    {'key': 'on_time', 'label': 'On time', 'positive': true},
    {'key': 'well_packed', 'label': 'Well packed', 'positive': true},
    {'key': 'late', 'label': 'Late', 'positive': false},
    {'key': 'damaged', 'label': 'Something was damaged', 'positive': false},
  ],
  'driver': [
    {'key': 'polite', 'label': 'Polite', 'positive': true},
    {'key': 'rude', 'label': 'Not polite', 'positive': false},
  ],
};

Map<String, dynamic> _card({
  String state = 'open',
  String type = 'delivery',
  Map<String, dynamic>? given,
  bool reviewed = false,
}) => {
  'state': state,
  'type': type,
  'expires_at': '2027-01-12T12:00:00+03:00',
  'driver': type == 'delivery' ? {'first_name': 'Ahmed'} : null,
  'tags': _tags(),
  'given': given,
  'products': [
    {
      'product_id': 'p1',
      'name': 'Non-stick pan',
      'variant_name': null,
      'image_url': null,
      'reviewed': reviewed,
      'review': null,
    },
  ],
};

void main() {
  setUpAll(loadAppFonts);

  group('the rating card', () {
    final open = OrderRatingCard.maybe(_card())!;

    test('shows the form while open, a thank-you once rated, and nothing before arrival or after the window', () {
      expect(open.mode, RatingCardMode.form);
      expect(open.asksDriver, isTrue);
      expect(OrderRatingCard.maybe(_card(state: 'waiting'))!.mode, RatingCardMode.hidden);
      expect(OrderRatingCard.maybe(_card(state: 'closed'))!.mode, RatingCardMode.hidden);
      expect(OrderRatingCard.maybe(_card(state: 'rated', given: {'rating': 5}))!.mode, RatingCardMode.thanks);
      expect(OrderRatingCard.maybe(null), isNull, reason: 'switched off');
      expect(OrderRatingCard.maybe(_card(type: 'pickup'))!.asksDriver, isFalse, reason: 'no driver for a pickup');
    });

    test(
      'offers kind words for 4–5 stars, problem words for 1–2, all for 3, none before a star; a chosen word stays',
      () {
        List<String> keys(int stars, [List<String> chosen = const []]) =>
            tagsFor(open.orderTags, stars, chosen).map((t) => t.key).toList();
        expect(keys(0), isEmpty);
        expect(keys(5), ['on_time', 'well_packed']);
        expect(keys(1), ['late', 'damaged']);
        expect(keys(3), hasLength(4));
        expect(keys(5, ['late']), ['late', 'on_time', 'well_packed']);
        expect(toggleTag(['a'], 'a'), isEmpty);
        expect(toggleTag(['a'], 'b'), ['a', 'b']);
      },
    );

    test('the payload carries only what was given: known words, trimmed text within limits, the driver part only when asked', () {
      final body = ratingPayload(
        open,
        rating: 4,
        tags: ['on_time', 'made_up'],
        comment: '  ${'x' * 1200}  ',
        driverRating: 5,
        driverTags: ['polite'],
        driverComment: '   ',
      );
      expect(body['rating'], 4);
      expect(body['tags'], ['on_time']);
      expect((body['comment']! as String).length, ratingCommentMax);
      expect(body['driver_rating'], 5);
      expect(body['driver_tags'], ['polite']);
      expect(body.containsKey('driver_comment'), isFalse);
      final pickup = ratingPayload(OrderRatingCard.maybe(_card(type: 'pickup'))!, rating: 2, driverRating: 5);
      expect(pickup.containsKey('driver_rating'), isFalse);
    });

    test('a low rating is followed up when the server says so, and by default at two stars or fewer', () {
      expect(GivenRating.fromJson({'rating': 2}).followUp, isTrue);
      expect(GivenRating.fromJson({'rating': 4}).followUp, isFalse);
      expect(GivenRating.fromJson({'rating': 3, 'follow_up': true}).followUp, isTrue);
    });
  });

  group('on the order page', () {
    Map<String, dynamic> order(Map<String, dynamic> card) => {
      ...orderDetail('o1', status: 'delivered'),
      'rating': card,
    };

    testWidgets('rates the order and the driver, sends once, then thanks and offers the products to review', (t) async {
      Map<String, dynamic>? sent;
      var card = _card();
      final h = await boot(
        t,
        backend(
          extra: (r) {
            if (r.method == 'GET' && r.path == '/orders/o1') return ok(order(card));
            if (r.method == 'POST' && r.path == '/orders/o1/rating') {
              sent = Map<String, dynamic>.from(r.body as Map);
              card = _card(state: 'rated', given: {'rating': 5, 'follow_up': false});
              return ok(card, status: 201);
            }
            return null;
          },
        ),
      );
      await go(t, h, '/orders/o1');
      expect(find.text(en.rateTitle), findsOneWidget);
      expect(find.text(en.ratePick), findsOneWidget);

      await t.ensureVisible(find.byKey(const ValueKey('${'Your order'}-star-5')));
      await t.tap(find.byKey(const ValueKey('${'Your order'}-star-5')));
      await settle(t);
      expect(find.text(en.rateWord5), findsOneWidget);
      expect(find.text('On time'), findsOneWidget);
      expect(find.text('Late'), findsNothing, reason: 'problem words are for low stars');
      await t.tap(find.text('On time'));
      await settle(t);
      expect(find.text(en.rateDriver('Ahmed')), findsOneWidget);
      final driverStar = find.byKey(ValueKey('${en.rateDriver('Ahmed')}-star-4'));
      await t.ensureVisible(driverStar);
      await t.tap(driverStar);
      await settle(t);

      await t.ensureVisible(find.byKey(const ValueKey('send-rating')));
      await t.tap(find.byKey(const ValueKey('send-rating')));
      await settle(t, 10);
      expect(sent, isNotNull);
      expect(sent!['rating'], 5);
      expect(sent!['tags'], ['on_time']);
      expect(sent!['driver_rating'], 4);
      expect(find.text(en.rateThanks), findsOneWidget);
      expect(find.text(en.rateThanksText), findsOneWidget);
      expect(
        find.descendant(of: find.byKey(const ValueKey('order-rating-thanks')), matching: find.text(en.rateReview)),
        findsOneWidget,
      );
      await teardown(t);
    });

    testWidgets('after a low rating the thank-you says sorry and that the team may get in touch', (t) async {
      final h = await boot(
        t,
        backend(
          extra: (r) {
            if (r.method == 'GET' && r.path == '/orders/o1') {
              return ok(order(_card(state: 'rated', given: {'rating': 1, 'follow_up': true}, reviewed: true)));
            }
            return null;
          },
        ),
      );
      await go(t, h, '/orders/o1');
      expect(find.text(en.rateThanksLow), findsOneWidget);
      expect(find.text(en.rateReviewed), findsOneWidget);
      expect(find.text(en.rateSend), findsNothing);
      await teardown(t);
    });

    testWidgets('nothing is shown before the order arrives or when ratings are off', (t) async {
      final h = await boot(
        t,
        backend(
          extra: (r) {
            if (r.method == 'GET' && r.path == '/orders/o1') return ok(order(_card(state: 'waiting')));
            return null;
          },
        ),
      );
      await go(t, h, '/orders/o1');
      expect(find.text(en.rateTitle), findsNothing);
      await teardown(t);
    });

    testWidgets('reads right to left in Arabic at text size 1.3 without a layout error', (t) async {
      t.platformDispatcher.textScaleFactorTestValue = 1.3;
      addTearDown(t.platformDispatcher.clearTextScaleFactorTestValue);
      final h = await boot(
        t,
        locale: 'ar',
        backend(
          arabic: true,
          extra: (r) {
            if (r.method == 'GET' && r.path == '/orders/o1') return ok(order(_card()));
            return null;
          },
        ),
      );
      await go(t, h, '/orders/o1');
      expect(find.text(ar.rateTitle), findsOneWidget);
      expect(t.takeException(), isNull);
      await teardown(t);
    });
  });
}

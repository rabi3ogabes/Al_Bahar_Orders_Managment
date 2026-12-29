// The Al Bahar wallet (docs/api/WALLET.md), refer-a-friend progress (docs/api/REFERRALS.md) and the COD trust reasons
// (docs/api/COD_TRUST.md): what the app reads from the server and the words it shows, in English and Arabic.
import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/router/deep_links.dart';
import 'package:albahar_customer/features/checkout/domain/checkout_models.dart';
import 'package:albahar_customer/features/checkout/domain/payment_reasons.dart';
import 'package:albahar_customer/features/checkout/presentation/payment_reason_text.dart';
import 'package:albahar_customer/features/profile/domain/profile_models.dart';
import 'package:albahar_customer/features/profile/presentation/invite_friends_screen.dart';
import 'package:albahar_customer/features/public_config/domain/public_config.dart';
import 'package:albahar_customer/features/wallet/domain/wallet_models.dart';
import 'package:albahar_customer/features/wallet/presentation/wallet_checkout.dart';
import 'package:albahar_customer/features/wallet/presentation/wallet_screen.dart';
import 'package:albahar_customer/l10n/generated/app_localizations.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';

AppLocalizations get _en => lookupAppLocalizations(const Locale('en'));
AppLocalizations get _ar => lookupAppLocalizations(const Locale('ar'));

Map<String, dynamic> _m(num v) => {
  'amount': v.toStringAsFixed(2),
  'currency': 'QAR',
  'formatted': 'QAR ${v.toStringAsFixed(2)}',
};
Money _qar(num v) => Money.fromJson(_m(v));

Map<String, dynamic> _quote({Map<String, dynamic>? wallet, num applied = 0, num grand = 100}) => {
  'quote_hash': 'h' * 64,
  'is_split': false,
  'lines': const [],
  'fulfillments': const [],
  'discounts': const [],
  'payment_methods': const [],
  'warnings': const [],
  'errors': const [],
  'can_place_order': true,
  'totals': {'grand_total': _m(grand), 'wallet_applied': _m(applied), 'amount_due': _m(grand - applied)},
  'wallet': wallet,
};

Map<String, dynamic> _wallet({
  num balance = 40,
  bool use = false,
  num applied = 0,
  bool covers = false,
  num due = 100,
}) => {
  'enabled': true,
  'balance': _m(balance),
  'use': use,
  'applied': _m(applied),
  'covers_total': covers,
  'amount_due': _m(due),
};

void main() {
  group('the wallet at checkout', () {
    test('is offered only while it is on and holds money', () {
      expect(Quote.fromJson(_quote()).walletView.offer, isFalse); // an older server, or the wallet off
      expect(Quote.fromJson(_quote(wallet: {'enabled': false})).walletView.offer, isFalse);
      expect(Quote.fromJson(_quote(wallet: _wallet(balance: 0))).walletView.offer, isFalse);
      final v = Quote.fromJson(_quote(wallet: _wallet())).walletView;
      expect(v.offer, isTrue);
      expect(v.applied, isNull); // not used until the customer turns it on
      expect(v.coversAll, isFalse);
    });

    test('a balance that covers part leaves the rest to pay', () {
      final v = Quote.fromJson(_quote(wallet: _wallet(use: true, applied: 40, due: 60), applied: 40)).walletView;
      expect(v.applied!.amount, '40.00');
      expect(v.due!.amount, '60.00');
      expect(v.coversAll, isFalse);
      expect(
        _en.walletCheckoutPartial(v.applied!.formatted, v.due!.formatted),
        'QAR 40.00 from your wallet. QAR 60.00 left to pay with the option below.',
      );
    });

    test('a balance that covers everything says nothing more is to pay', () {
      final v = Quote.fromJson(
        _quote(wallet: _wallet(balance: 500, use: true, applied: 100, covers: true, due: 0), applied: 100),
      ).walletView;
      expect(v.coversAll, isTrue);
      expect(v.due!.isZero, isTrue);
    });

    test('a placed order reads the part paid from the wallet', () {
      final t = OrderTotals.fromJson({'subtotal': _m(100), 'grand_total': _m(100), 'wallet_paid': _m(40)});
      expect(t.walletPaid!.amount, '40.00');
      expect(OrderTotals.fromJson({'subtotal': _m(100), 'grand_total': _m(100)}).walletPaid, isNull); // an older server
    });

    test('use_wallet is sent only when asked for', () {
      const o = CheckoutOptions();
      expect(o.toJson().containsKey('use_wallet'), isFalse);
      expect(o.copyWith(useWallet: true).toJson()['use_wallet'], isTrue);
      expect(o.copyWith(useWallet: true).copyWith(couponCode: () => 'X').useWallet, isTrue);
    });

    testWidgets('the switch and the summary rows', (tester) async {
      var on = false;
      final off = Quote.fromJson(_quote(wallet: _wallet())).walletView;
      await tester.pumpWidget(
        wrapApp(
          Scaffold(
            body: StatefulBuilder(
              builder: (context, set) => Column(
                children: [
                  WalletCheckoutToggle(view: off, on: on, onChanged: (v) => set(() => on = v)),
                  WalletSummaryRows(view: off),
                ],
              ),
            ),
          ),
        ),
      );
      expect(find.text('Use my wallet balance (QAR 40.00)'), findsOneWidget);
      expect(find.text('You have QAR 40.00 in your Al Bahar wallet.'), findsOneWidget);
      expect(find.byKey(const ValueKey('wallet-rows')), findsNothing);
      await tester.tap(find.byType(Switch));
      await tester.pump();
      expect(on, isTrue);

      final partial = Quote.fromJson(_quote(wallet: _wallet(use: true, applied: 40, due: 60), applied: 40)).walletView;
      await tester.pumpWidget(
        wrapApp(
          Scaffold(body: WalletSummaryRows(view: partial)),
          locale: const Locale('ar'),
        ),
      );
      expect(find.text('من محفظتك'), findsOneWidget);
      expect(find.text('− QAR 40.00'), findsOneWidget);
      expect(find.text('المتبقي للدفع'), findsOneWidget);
    });

    testWidgets('nothing is shown while the wallet is off', (tester) async {
      await tester.pumpWidget(
        wrapApp(
          Scaffold(
            body: WalletCheckoutToggle(view: WalletAtCheckout.none, on: false, onChanged: (_) {}),
          ),
        ),
      );
      expect(find.byType(Switch), findsNothing);
    });
  });

  group('the wallet page', () {
    final json = {
      'enabled': true,
      'balance': _m(55),
      'lifetime_credited': _m(80),
      'expiry_days': 365,
      'next_expiry_at': '2027-12-01T10:00:00+03:00',
      'entries': [
        {
          'id': 3,
          'direction': 'debit',
          'source': 'order_payment',
          'title': 'x',
          'amount': _m(25),
          'balance_after': _m(55),
          'order_id': 'o1',
          'order_number': 'AB100001',
          'created_at': '2026-12-20T10:00:00+03:00',
        },
        {
          'id': 2,
          'direction': 'credit',
          'source': 'refund',
          'amount': _m(80),
          'balance_after': _m(80),
          'created_at': '2026-12-19T10:00:00+03:00',
          'expires_at': '2027-12-19T10:00:00+03:00',
        },
        {
          'id': 1,
          'direction': 'credit',
          'source': 'something_new',
          'title': 'Server words',
          'amount': _m(0.5),
          'balance_after': _m(0.5),
          'created_at': '2026-12-18T10:00:00+03:00',
        },
      ],
    };

    test('reads the summary, and a switched-off wallet as off', () {
      final w = WalletSummary.fromJson(json);
      expect(w.enabled, isTrue);
      expect(w.balance.formatted, 'QAR 55.00');
      expect(w.expiryDays, 365);
      expect(w.entries, hasLength(3));
      expect(w.entries.first.credit, isFalse);
      expect(w.entries.first.orderNumber, 'AB100001');
      expect(WalletSummary.fromJson(const {'enabled': false}).enabled, isFalse);
    });

    test('every known line has its own words; a newer one keeps the server text', () {
      final w = WalletSummary.fromJson(json);
      expect(walletSourceText(_en, w.entries[0]), 'Paid towards an order');
      expect(walletSourceText(_ar, w.entries[1]), 'مبلغ مسترد');
      expect(walletSourceText(_en, w.entries[2]), 'Server words');
      for (final source in [
        'refund',
        'order_payment',
        'order_payment_reversal',
        'referral_reward',
        'goodwill',
        'correction',
        'expiry',
        'fawran_overpayment',
      ]) {
        final e = WalletEntry(id: '1', credit: true, source: source, amount: Money.zero, balanceAfter: Money.zero);
        expect(walletSourceText(_ar, e), isNot(_ar.walletTitle), reason: source);
      }
    });

    test('the expiry sentence reads naturally in Arabic', () {
      expect(_ar.walletExpiry(1), contains('يوماً واحداً'));
      expect(_ar.walletExpiry(2), contains('يومين'));
      expect(_ar.walletExpiry(7), contains('7 أيام'));
      expect(_ar.walletExpiry(365), contains('365 يوماً'));
      expect(_en.walletExpiry(30), 'Credit stays usable for 30 days from the day it’s added.');
    });

    testWidgets('shows the balance and every movement', (tester) async {
      await tester.pumpWidget(
        wrapApp(
          Scaffold(
            body: SingleChildScrollView(child: WalletBody(summary: WalletSummary.fromJson(json))),
          ),
        ),
      );
      expect(find.text('QAR 55.00'), findsOneWidget);
      expect(find.text('Paid towards an order'), findsOneWidget);
      expect(find.text('+ QAR 80.00'), findsOneWidget);
      expect(find.text('− QAR 25.00'), findsOneWidget);
      expect(find.textContaining('AB100001'), findsOneWidget);
    });

    test('the dashboard switch comes from app-config, off by default', () {
      expect(PublicConfig.fromJson(const {}).walletEnabled, isFalse);
      expect(PublicConfig.fromJson(const {'wallet_enabled': 'true'}).walletEnabled, isFalse);
      final on = PublicConfig.fromJson(const {'wallet_enabled': true});
      expect(on.walletEnabled, isTrue);
      expect(PublicConfig.fromJson(on.toJson()), on);
    });

    test('albahar://wallet opens the wallet', () {
      expect(DeepLinks.toLocation(Uri.parse('albahar://wallet')), '/wallet');
      expect(DeepLinks.toLocation(Uri.parse('https://albahar.qa/app/wallet')), '/wallet');
    });
  });

  group('cash on delivery paused (COD trust)', () {
    PaymentOption cod(String reason, {Money? max}) =>
        PaymentOption(code: 'cod', available: false, reason: reason, limitMax: max);

    test('a paused cash on delivery suggests card, Fawran or pickup', () {
      final r = paymentReasonOf(cod('cod_restricted'), total: _qar(300));
      expect(r.kind, PaymentReasonKind.codRestricted);
      expect(paymentReasonText(_en, r), contains('Fawran'));
      expect(paymentReasonText(_ar, r), contains('فوران'));
    });

    test('a first order above the limit names the limit', () {
      final r = paymentReasonOf(cod('cod_first_order_limit', max: _qar(500)), total: _qar(900));
      expect(r.kind, PaymentReasonKind.codFirstOrderMax);
      expect(paymentReasonText(_en, r), contains('QAR 500.00'));
      expect(paymentReasonText(_ar, r), contains('QAR 500.00'));
      expect(
        paymentReasonOf(cod('cod_first_order_limit'), total: _qar(900)).kind,
        PaymentReasonKind.codFirstOrderLimit,
      );
    });
  });

  group('invite friends', () {
    final json = {
      'enabled': true,
      'code': 'AB12CD',
      'share_message': 'Join me at Al Bahar: AB12CD',
      'referred_count': 4,
      'pending_count': 1,
      'ordered_count': 2,
      'rewarded_count': 1,
      'return_window_days': 7,
      'reward_to': 'wallet',
      'welcome_coupon': 'WELCOME-AB',
      'friends': [
        {'name': 'Sara', 'status': 'ordered', 'reward_expected_at': '2027-01-05T10:00:00+03:00'},
        {
          'name': 'Ali',
          'status': 'rewarded',
          'reward': {'type': 'balance', 'amount': _m(25), 'to': 'wallet'},
        },
        {'name': 'Mona', 'status': 'pending'},
      ],
    };

    test('reads the progress and the return window', () {
      final r = ReferralInfo.fromJson(json);
      expect(r.orderedCount, 2);
      expect(r.returnWindowDays, 7);
      expect(r.rewardTo, 'wallet');
      expect(r.welcomeCoupon, 'WELCOME-AB');
      expect(r.friends.first.rewardExpectedAt, isNotNull);
      expect(r.friends[1].reward!.formatted, 'QAR 25.00');
      // An older server: no ordered count, the screen shows "waiting" as before.
      expect(ReferralInfo.fromJson(const {'enabled': true, 'code': 'X'}).orderedCount, isNull);
    });

    testWidgets('shows progress, the steps with the return window and the share choices', (tester) async {
      await tester.pumpWidget(
        wrapApp(
          Scaffold(
            body: SingleChildScrollView(child: InviteBody(info: ReferralInfo.fromJson(json))),
          ),
        ),
      );
      expect(find.text('Ordered'), findsWidgets);
      expect(
        find.text('Once the order is delivered and 7 days have passed, your reward is on its way.'),
        findsOneWidget,
      );
      expect(find.text('Money rewards go straight to your Al Bahar wallet.'), findsOneWidget);
      expect(find.byKey(const ValueKey('share-whatsapp')), findsOneWidget);
      expect(find.byKey(const ValueKey('share-sms')), findsOneWidget);
      expect(find.byKey(const ValueKey('invite-welcome-coupon')), findsOneWidget);
      expect(find.text('+ QAR 25.00'), findsOneWidget);
    });

    test('the text message carries the whole invitation', () {
      final uri = inviteSmsUri('Use my code AB & get 10% — https://albahar.qa/?ref=AB');
      expect(uri.scheme, 'sms');
      expect(
        Uri.decodeComponent(uri.toString().substring('sms:?body='.length)),
        'Use my code AB & get 10% — https://albahar.qa/?ref=AB',
      );
    });

    test('the return window reads naturally in Arabic', () {
      expect(_ar.inviteStep3Window(7), contains('7 أيام'));
      expect(_ar.inviteStep3Window(14), contains('14 يوماً'));
      expect(_ar.inviteStep3Window(2), contains('يومين'));
    });
  });
}

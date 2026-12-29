import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/utils/json.dart';
import 'package:flutter/foundation.dart';

/// The Al Bahar wallet (docs/api/WALLET.md). Every field is optional on the wire: an older server, or a wallet switched off in the
/// dashboard, leaves it out and the app behaves as it always did.

/// The quote's `wallet` block, present only while the wallet is switched on.
@immutable
class QuoteWallet {
  const QuoteWallet({
    required this.balance,
    this.use = false,
    this.applied = Money.zero,
    this.coversTotal = false,
    this.amountDue,
  });

  /// Null when the block is missing or the wallet is off.
  static QuoteWallet? maybe(Object? json) {
    if (json is! Map) return null;
    final m = asMap(json);
    if (m['enabled'] != true) return null;
    final balance = Money.maybe(m['balance']);
    if (balance == null) return null;
    return QuoteWallet(
      balance: balance,
      use: asBool(m['use']),
      applied: Money.maybe(m['applied']) ?? Money.zero,
      coversTotal: asBool(m['covers_total']),
      amountDue: Money.maybe(m['amount_due']),
    );
  }

  final Money balance;
  final bool use;
  final Money applied;
  final bool coversTotal;
  final Money? amountDue;
}

/// What the checkout shows about the wallet for one quote.
@immutable
class WalletAtCheckout {
  const WalletAtCheckout({this.offer = false, this.balance, this.applied, this.due, this.coversAll = false});

  /// [wallet] is the quote's block; [applied] and [due] the totals' `wallet_applied` and `amount_due`; [grand] the grand total.
  factory WalletAtCheckout.of(QuoteWallet? wallet, {Money? applied, Money? due, Money? grand}) {
    if (wallet == null || wallet.balance.displayValue <= 0) return none;
    final paid = applied ?? wallet.applied;
    final uses = paid.displayValue > 0;
    return WalletAtCheckout(
      offer: true,
      balance: wallet.balance,
      applied: uses ? paid : null,
      due: due ?? wallet.amountDue ?? grand,
      coversAll: uses && wallet.coversTotal,
    );
  }

  static const none = WalletAtCheckout();

  /// Show "Use my wallet balance": the wallet is on and holds money.
  final bool offer;
  final Money? balance;

  /// What the wallet pays of this order; null when it is not used.
  final Money? applied;

  /// What is left for the chosen way to pay.
  final Money? due;

  /// The wallet pays everything: nothing is left to pay at the door, by card or by transfer.
  final bool coversAll;
}

/// `GET /me/wallet`.
@immutable
class WalletSummary {
  const WalletSummary({
    this.enabled = false,
    this.balance = Money.zero,
    this.lifetimeCredited,
    this.expiryDays,
    this.nextExpiryAt,
    this.entries = const [],
  });

  factory WalletSummary.fromJson(JsonMap json) {
    if (json['enabled'] != true) return const WalletSummary();
    final days = asIntOrNull(json['expiry_days']);
    return WalletSummary(
      enabled: true,
      balance: Money.maybe(json['balance']) ?? Money.zero,
      lifetimeCredited: Money.maybe(json['lifetime_credited']),
      expiryDays: days != null && days > 0 ? days : null,
      nextExpiryAt: asDate(json['next_expiry_at']),
      entries: mapList(json['entries'], WalletEntry.fromJson),
    );
  }

  final bool enabled;
  final Money balance;
  final Money? lifetimeCredited;

  /// Days a credit stays usable; null = it never expires.
  final int? expiryDays;
  final DateTime? nextExpiryAt;
  final List<WalletEntry> entries;
}

@immutable
class WalletEntry {
  const WalletEntry({
    required this.id,
    required this.credit,
    required this.source,
    required this.amount,
    required this.balanceAfter,
    this.title,
    this.orderId,
    this.orderNumber,
    this.createdAt,
    this.expiresAt,
  });

  factory WalletEntry.fromJson(JsonMap json) => WalletEntry(
    id: asString(json['id']),
    credit: asString(json['direction']) == 'credit',
    source: asString(json['source']),
    title: asStringOrNull(json['title']),
    amount: Money.maybe(json['amount']) ?? Money.zero,
    balanceAfter: Money.maybe(json['balance_after']) ?? Money.zero,
    orderId: asStringOrNull(json['order_id']),
    orderNumber: asStringOrNull(json['order_number']),
    createdAt: asDate(json['created_at']),
    expiresAt: asDate(json['expires_at']),
  );

  final String id;
  final bool credit;

  /// `refund`, `order_payment`, `order_payment_reversal`, `referral_reward`, `goodwill`, `correction`, `expiry`, `fawran_overpayment`,
  /// or a newer one (then the server's own [title] is shown).
  final String source;
  final String? title;
  final Money amount;
  final Money balanceAfter;
  final String? orderId;
  final String? orderNumber;
  final DateTime? createdAt;
  final DateTime? expiresAt;
}

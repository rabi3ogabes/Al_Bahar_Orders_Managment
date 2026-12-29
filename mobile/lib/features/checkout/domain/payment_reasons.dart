import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/features/checkout/domain/checkout_models.dart';

/// Why a payment method is not offered, as one of a few kinds the screen turns into a kind sentence. The quote names the reason
/// (`payment_methods[].reason`); every one the server can send is here (see QuoteService::paymentMethods), plus the older
/// `exceeds_cod_limit`. A reason from a newer server becomes [unavailable] ("Not available for this order"), never its code.
enum PaymentReasonKind {
  /// Cash on delivery: the basket is above the highest amount it takes. [PaymentReason.limit] is that amount.
  codMax,

  /// Cash on delivery: the basket is below the lowest amount it takes. [PaymentReason.limit] is that amount.
  codMin,

  /// Cash on delivery does not take a basket of this size (the server did not say the limit).
  codOutside,

  /// Cash on delivery is paused on this customer's account after refused deliveries (docs/api/COD_TRUST.md: `cod_restricted`).
  codRestricted,

  /// Cash on delivery on a first order is available up to [PaymentReason.limit] (`cod_first_order_limit` with `limits.max`).
  codFirstOrderMax,

  /// Cash on delivery is not offered for a first order of this size (`cod_first_order_limit`, no amount said).
  codFirstOrderLimit,

  /// Fawran bank transfer: the basket is above the highest amount it takes. [PaymentReason.limit] is that amount.
  fawranMax,

  /// Fawran bank transfer: the basket is below the lowest amount it takes. [PaymentReason.limit] is that amount.
  fawranMin,

  /// Fawran bank transfer does not take a basket of this size (the server did not say the limit).
  fawranOutside,
  onlineDown,
  deliveryOnly,
  pickupOnly,
  notOfferedInArea,
  notOfferedAtBranch,

  /// Paying on account: this order is more than the credit left on the company's account.
  creditLimit,

  /// Paying on account: the company has an overdue amount; once settled, orders on account open again.
  accountOverdue,

  /// Paying on account is not set up for the company.
  notForCompany,
  unavailable,
}

class PaymentReason {
  const PaymentReason(this.kind, {this.limit, this.total});
  final PaymentReasonKind kind;

  /// The limit that was crossed (codMax / codMin).
  final Money? limit;

  /// The basket total the limit was checked against (codMax / codMin).
  final Money? total;
}

/// The reason behind an unavailable [option]. [total] is the quote's grand total, which the cash-on-delivery limits are checked against.
PaymentReason paymentReasonOf(PaymentOption option, {Money? total}) {
  switch (option.reason) {
    case 'outside_cod_limits':
    case 'exceeds_cod_limit':
      final amount = total?.displayValue;
      final max = option.limitMax;
      final min = option.limitMin;
      if (total != null && amount != null && max != null && amount > max.displayValue) {
        return PaymentReason(PaymentReasonKind.codMax, limit: max, total: total);
      }
      if (total != null && amount != null && min != null && amount < min.displayValue) {
        return PaymentReason(PaymentReasonKind.codMin, limit: min, total: total);
      }
      return const PaymentReason(PaymentReasonKind.codOutside);
    case 'outside_limits':
      // Fawran's own limits (docs/api/FAWRAN.md: `reason: "outside_limits"`, `limits: {min, max}`).
      final amount = total?.displayValue;
      final max = option.limitMax;
      final min = option.limitMin;
      if (total != null && amount != null && max != null && amount > max.displayValue) {
        return PaymentReason(PaymentReasonKind.fawranMax, limit: max, total: total);
      }
      if (total != null && amount != null && min != null && amount < min.displayValue) {
        return PaymentReason(PaymentReasonKind.fawranMin, limit: min, total: total);
      }
      return const PaymentReason(PaymentReasonKind.fawranOutside);
    case 'cod_restricted':
      return const PaymentReason(PaymentReasonKind.codRestricted);
    case 'cod_first_order_limit':
      final max = option.limitMax;
      return max != null
          ? PaymentReason(PaymentReasonKind.codFirstOrderMax, limit: max, total: total)
          : const PaymentReason(PaymentReasonKind.codFirstOrderLimit);
    case 'temporarily_unavailable':
      return const PaymentReason(PaymentReasonKind.onlineDown);
    case 'delivery_only':
      return const PaymentReason(PaymentReasonKind.deliveryOnly);
    case 'pickup_only':
      return const PaymentReason(PaymentReasonKind.pickupOnly);
    case 'not_offered_in_area':
      return const PaymentReason(PaymentReasonKind.notOfferedInArea);
    case 'not_offered_at_branch':
      return const PaymentReason(PaymentReasonKind.notOfferedAtBranch);
    case 'credit_limit_reached':
      return const PaymentReason(PaymentReasonKind.creditLimit);
    case 'account_overdue':
      return const PaymentReason(PaymentReasonKind.accountOverdue);
    case 'not_enabled_for_company':
      return const PaymentReason(PaymentReasonKind.notForCompany);
    default:
      return const PaymentReason(PaymentReasonKind.unavailable);
  }
}

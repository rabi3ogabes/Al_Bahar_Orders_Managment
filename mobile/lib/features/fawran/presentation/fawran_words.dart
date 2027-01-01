import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/features/fawran/domain/fawran_models.dart';
import 'package:albahar_customer/l10n/generated/app_localizations.dart';
import 'package:flutter/material.dart';

/// The name of one way to reach the shop's account: the server's words, or the app's own for a row it built from an older server's fields.
String fawranMethodLabel(AppLocalizations l10n, FawranPayMethod method) {
  if (method.label.isNotEmpty) return method.label;
  return switch (method.type) {
    'mobile' => l10n.fawranMobileLabel,
    'iban' => l10n.fawranIbanLabel,
    _ => method.type.toUpperCase(),
  };
}

/// The icon of one way to reach the shop's account.
IconData fawranMethodIcon(String type) => switch (type) {
  'mobile' => Icons.phone_iphone_rounded,
  'alias' => Icons.alternate_email_rounded,
  'iban' => Icons.account_balance_outlined,
  'cr' || 'er' || 'cl' => Icons.business_rounded,
  _ => Icons.account_balance_wallet_outlined,
};

/// An order's payment status in the customer's words. A Fawran order uses the words of the contract (docs/api/FAWRAN.md): "Waiting for
/// your transfer" until it is reported, "Awaiting verification" while the branch checks it, "Paid" once confirmed and "Transfer not
/// confirmed" after a rejection. Every other method keeps the plain words.
String paymentStatusLabel(AppLocalizations l10n, String? status, {String? method, FawranInfo? fawran}) {
  final s = status ?? 'pending';
  if (method == 'fawran' || fawran != null) {
    if (fawran != null) {
      switch (fawran.state) {
        case FawranState.verified:
          return l10n.paymentStatusPaid;
        case FawranState.awaitingVerification:
          return l10n.paymentStatusFawranVerifying;
        case FawranState.rejected:
          return l10n.paymentStatusFawranRejected;
        case FawranState.expired:
          return l10n.paymentStatusFawranExpired;
        case FawranState.awaitingTransfer:
        case FawranState.unknown:
          break;
      }
    }
    return switch (s) {
      'paid' || 'authorized' => l10n.paymentStatusPaid,
      'processing' => l10n.paymentStatusFawranVerifying,
      'failed' => l10n.paymentStatusFawranRejected,
      'expired' || 'cancelled' => l10n.paymentStatusFawranExpired,
      'refunded' || 'partially_refunded' => l10n.paymentStatusRefunded,
      _ => l10n.paymentStatusFawranWaiting,
    };
  }
  // A company order on account is settled from the monthly statement: it never reads "Awaiting payment".
  if (method == 'on_account' && (s == 'pending' || s == 'unpaid')) return l10n.paymentStatusOnAccount;
  return switch (s) {
    'paid' || 'authorized' => l10n.paymentStatusPaid,
    'failed' || 'expired' || 'cancelled' => l10n.paymentStatusFailed,
    'refunded' || 'partially_refunded' => l10n.paymentStatusRefunded,
    _ => l10n.paymentStatusPending,
  };
}

/// The tone of that label: calm while it waits, amber while it is checked or needs the customer, green once paid, red after a rejection.
StatusTone paymentStatusTone(String? status, {String? method, FawranInfo? fawran}) {
  final fawranOrder = method == 'fawran' || fawran != null;
  final state = fawran?.state;
  if (state == FawranState.verified || status == 'paid' || status == 'authorized') return StatusTone.success;
  if (fawranOrder) {
    if (state == FawranState.rejected || status == 'failed') return StatusTone.danger;
    if (state == FawranState.expired || status == 'expired' || status == 'cancelled') return StatusTone.neutral;
    if (state == FawranState.awaitingVerification || status == 'processing') return StatusTone.info;
    return StatusTone.warning;
  }
  if (status == 'failed' || status == 'expired' || status == 'cancelled') return StatusTone.danger;
  if (status == 'refunded' || status == 'partially_refunded') return StatusTone.neutral;
  return StatusTone.warning;
}

/// The icon beside a Fawran state.
IconData fawranStateIcon(FawranState state) => switch (state) {
  FawranState.awaitingTransfer => Icons.account_balance_outlined,
  FawranState.awaitingVerification => Icons.hourglass_top_rounded,
  FawranState.verified => Icons.verified_rounded,
  FawranState.rejected => Icons.error_outline_rounded,
  FawranState.expired => Icons.timer_off_outlined,
  FawranState.unknown => Icons.receipt_long_outlined,
};

/// The headline of a Fawran state, as the order card and the Fawran screen say it.
String fawranStateTitle(AppLocalizations l10n, FawranState state) => switch (state) {
  FawranState.awaitingTransfer => l10n.fawranCardWaitingTitle,
  FawranState.awaitingVerification => l10n.fawranVerifyingTitle,
  FawranState.verified => l10n.fawranVerifiedTitle,
  FawranState.rejected => l10n.paymentStatusFawranRejected,
  FawranState.expired => l10n.fawranExpiredTitle,
  FawranState.unknown => l10n.payFawran,
};

/// The time left in plain words: `24:13` under an hour, `23 h 59 min` beyond. Digits always read left to right.
String fawranTimeLeft(AppLocalizations l10n, Duration left) {
  if (left.isNegative || left == Duration.zero) return '00:00';
  if (left.inHours >= 1) return l10n.fawranHoursMinutes('${left.inHours}', '${left.inMinutes.remainder(60)}');
  final m = left.inMinutes.toString().padLeft(2, '0');
  final s = left.inSeconds.remainder(60).toString().padLeft(2, '0');
  return '$m:$s';
}

import 'package:albahar_customer/core/models/money.dart';
import 'package:albahar_customer/core/utils/validators.dart';
import 'package:albahar_customer/features/orders/domain/claim_models.dart';

/// The checks of the Fawran report form, the same rules the server applies (docs/api/FAWRAN.md), so the customer hears about a slip at once.
/// The server stays the judge: its own field errors are shown under the same fields.
abstract final class FawranRules {
  /// Longest receipt picture the server takes.
  static const maxReceiptBytes = maxClaimPhotoBytes;

  static const _receiptTypes = {'image/jpeg', 'image/png', 'image/webp'};

  /// The digits of [input] in ASCII, whatever keyboard typed them (Arabic-Indic, Persian).
  static String digits(String input) => AsciiDigitsFormatter.convert(input.trim());

  /// The name on the sending account: 2 to 120 characters.
  static bool isValidSenderName(String input) {
    final t = input.trim();
    return t.length >= 2 && t.length <= 120;
  }

  /// Exactly the last 4 digits of the sending mobile number or IBAN (never more: the server keeps only those).
  static bool isValidAccountHint(String input) => RegExp(r'^\d{4}$').hasMatch(digits(input));

  /// The bank's transfer reference: optional, up to 64 letters, digits and dashes.
  static bool isValidBankReference(String input) => RegExp(r'^[A-Za-z0-9\-]{0,64}$').hasMatch(digits(input));

  /// A money amount as typed (`39`, `39.5`, `٣٩٫٥٠`), with at most two decimals; null when it is not one, or not above zero.
  static String? normalizeAmount(String input) {
    final t = digits(input).replaceAll(',', '');
    if (!RegExp(r'^\d+(\.\d{1,2})?$').hasMatch(t)) return null;
    final value = double.tryParse(t);
    if (value == null || value <= 0) return null;
    return value.toStringAsFixed(2);
  }

  /// The amount typed is not the one the order asks for (a soft warning: the customer may have sent another amount on purpose).
  static bool amountDiffers(String typed, Money expected) {
    final amount = normalizeAmount(typed);
    if (amount == null) return false;
    return (double.parse(amount) - expected.displayValue).abs() >= 0.005;
  }

  /// Why the receipt cannot be sent: `missing` (required and none), `type` (not JPG / PNG / WebP) or `size` (over 8 MB); null when it can.
  static String? receiptProblem(PickedPhoto? receipt, {required bool required}) {
    if (receipt == null) return required ? 'missing' : null;
    final type = receipt.mimeType;
    if (type != null && !_receiptTypes.contains(type)) return 'type';
    if (receipt.bytes.length > maxReceiptBytes) return 'size';
    return null;
  }

  /// The moment the transfer was sent, from a time of day picked on a Qatar clock: today, or yesterday when that time is still ahead
  /// (a transfer is never in the future). [now] is the real instant.
  static DateTime sentAtFromClock(int hour, int minute, {DateTime? now}) {
    final instant = (now ?? DateTime.now()).toUtc();
    final qatar = instant.add(const Duration(hours: 3));
    var candidate = DateTime.utc(qatar.year, qatar.month, qatar.day, hour, minute).subtract(const Duration(hours: 3));
    if (candidate.isAfter(instant)) candidate = candidate.subtract(const Duration(days: 1));
    return candidate;
  }

  /// [instant] as ISO-8601 on Qatar's clock with its offset, e.g. `2026-11-02T15:40:00+03:00` (how the server takes `sent_at`).
  static String qatarIso(DateTime instant) {
    final q = instant.toUtc().add(const Duration(hours: 3));
    String two(int n) => n.toString().padLeft(2, '0');
    return '${q.year.toString().padLeft(4, '0')}-${two(q.month)}-${two(q.day)}'
        'T${two(q.hour)}:${two(q.minute)}:${two(q.second)}+03:00';
  }
}

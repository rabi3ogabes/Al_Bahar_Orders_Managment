import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:albahar_customer/l10n/generated/app_localizations.dart';

/// Who brings the parcel, in the customer's language: the server's own words when it sends them (`provider_label`: "Al Bahar
/// delivery", or the courier company's name), otherwise the app's words for the delivery mode. Never a code such as `internal`; null
/// when there is nothing to say.
String? carrierLabel(AppLocalizations l10n, DeliveryInfo info) {
  final label = info.providerLabel?.trim();
  if (label != null && label.isNotEmpty) return label;
  return switch (info.provider?.trim()) {
    'internal' => l10n.carrierAlBahar,
    'provider' => l10n.carrierCompany,
    _ => null,
  };
}

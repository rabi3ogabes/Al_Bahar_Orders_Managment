import 'package:albahar_customer/core/utils/json.dart';
import 'package:flutter/foundation.dart';

/// Where the customer answered "Order updates on WhatsApp" (stored with the answer, docs/api/WHATSAPP_UPDATES.md).
abstract final class WhatsAppSource {
  static const appAccount = 'app_account';
  static const appCheckout = 'app_checkout';
}

/// `GET/PUT /me/whatsapp-updates`.
@immutable
class WhatsAppUpdatesStatus {
  const WhatsAppUpdatesStatus({
    this.available = false,
    this.optedIn = false,
    this.optedInAt,
    this.source,
    this.phone,
    this.needsPhone = false,
  });

  factory WhatsAppUpdatesStatus.fromJson(JsonMap json) => WhatsAppUpdatesStatus(
    available: json['available'] == true,
    optedIn: json['opted_in'] == true,
    optedInAt: DateTime.tryParse(asString(json['opted_in_at'])),
    source: asStringOrNull(json['source']),
    phone: asStringOrNull(json['phone']),
    needsPhone: json['needs_phone'] == true,
  );

  /// The dashboard switch is on and WhatsApp is connected.
  final bool available;
  final bool optedIn;
  final DateTime? optedInAt;
  final String? source;

  /// The number the messages go to, masked by the server ("+974 •••• 4567").
  final String? phone;

  /// The account has no mobile number yet: the switch cannot be turned on.
  final bool needsPhone;

  /// The account switch: while offered, and for a customer who said yes (so they can always say no).
  bool get showSwitch => available || optedIn;

  /// The one-tap offer at checkout: offered, not answered yes yet, and a mobile number to send to.
  bool get showCheckoutOffer => available && !optedIn && !needsPhone;

  @override
  bool operator ==(Object other) =>
      other is WhatsAppUpdatesStatus &&
      other.available == available &&
      other.optedIn == optedIn &&
      other.optedInAt == optedInAt &&
      other.source == source &&
      other.phone == phone &&
      other.needsPhone == needsPhone;

  @override
  int get hashCode => Object.hash(available, optedIn, optedInAt, source, phone, needsPhone);
}

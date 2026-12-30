import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/public_config/domain/intro_slide_text.dart';
import 'package:albahar_customer/features/public_config/domain/intro_welcome.dart';
import 'package:flutter/foundation.dart';

/// The dashboard's public settings (`GET /app-config`, no sign-in needed). Empty text means "show nothing".
@immutable
class PublicConfig {
  const PublicConfig({
    this.designedByEn = '',
    this.designedByAr = '',
    this.alternatePhoneEnabled = true,
    this.walletEnabled = false,
    this.companyAccountsEnabled = false,
    this.whatsappUpdatesEnabled = false,
    this.showProductBrand = false,
    this.introSlides = const [],
    this.introWelcome,
  });

  factory PublicConfig.fromJson(JsonMap json) {
    final designedBy = asMap(json['designed_by']);
    final intro = asMap(json['intro']);
    return PublicConfig(
      designedByEn: asString(designedBy['en']).trim(),
      designedByAr: asString(designedBy['ar']).trim(),
      // On until the dashboard says otherwise: an older server, a missing key or a wrong type all mean "ask for it as before".
      alternatePhoneEnabled: asBool(json['alternate_phone_enabled'], true),
      // The Al Bahar wallet (docs/api/WALLET.md): off unless the dashboard says it is on (an older server has no such key).
      walletEnabled: json['wallet_enabled'] == true,
      // Off until the dashboard says otherwise: an older server or a missing key never shows the company entry.
      companyAccountsEnabled: json['company_accounts_enabled'] == true,
      // Order updates on WhatsApp (docs/api/WHATSAPP_UPDATES.md): off unless the server says on (switch on AND WhatsApp connected).
      whatsappUpdatesEnabled: json['whatsapp_updates_enabled'] == true,
      // "Show the brand name on products": off unless the server says on (every product name already starts with its brand).
      showProductBrand: json['show_product_brand'] == true,
      // An older server has no `intro`; a missing or wrongly typed value is "no custom words": the app's own text.
      introSlides: asList(intro['slides']).take(introSlideCount).map(IntroSlideText.fromJson).toList(),
      introWelcome: IntroWelcome.fromJson(intro['welcome']),
    );
  }

  /// What the app showed before the server answered (and what it shows when nothing was ever cached).
  static const empty = PublicConfig();

  final String designedByEn;
  final String designedByAr;

  /// Dashboard switch "Alternative phone number" (`alternate_phone_enabled`). Off: the apps neither show nor send the number.
  final bool alternatePhoneEnabled;

  /// Dashboard switch "Customer wallet" (`wallet_enabled`). Off: no wallet page, no checkout choice.
  final bool walletEnabled;

  /// Dashboard switch "Company accounts" (`company_accounts_enabled`, docs/api/COMPANY_ACCOUNTS.md). Off: no company entry in the
  /// account menu and no company choice at checkout.
  final bool companyAccountsEnabled;

  /// Dashboard switch "Order updates on WhatsApp" with WhatsApp connected (`whatsapp_updates_enabled`). Off: the app neither
  /// shows the switch nor offers it at checkout.
  final bool whatsappUpdatesEnabled;

  /// Dashboard switch "Show the brand name on products" (`show_product_brand`). Off: product cards, the quick view and the
  /// product page leave out the brand line.
  final bool showProductBrand;

  /// The dashboard's words for the intro slides (Settings → General & brand → Intro screens), in slide order. Shorter than
  /// [introSlideCount] (an older server, nothing cached) means "the app's own words" for the missing slides: use [introSlide].
  final List<IntroSlideText> introSlides;

  /// The owner's own page in front of the slides (Organization → App first page), or null when there is none.
  final IntroWelcome? introWelcome;

  /// The dashboard's words for slide [index] (0-based), or [IntroSlideText.none] when there are none.
  IntroSlideText introSlide(int index) =>
      index >= 0 && index < introSlides.length ? introSlides[index] : IntroSlideText.none;

  /// The "Designed by" line in [localeCode]'s language, the other language's line when its own is empty, or null (hide it).
  String? designedBy(String localeCode) {
    final (own, other) = localeCode == 'ar' ? (designedByAr, designedByEn) : (designedByEn, designedByAr);
    if (own.isNotEmpty) return own;
    return other.isEmpty ? null : other;
  }

  JsonMap toJson() => {
    'designed_by': {'en': designedByEn, 'ar': designedByAr},
    'alternate_phone_enabled': alternatePhoneEnabled,
    // Kept only when on: an absent key reads as off, so the cached answer of a shop without the wallet is unchanged.
    if (walletEnabled) 'wallet_enabled': true,
    'company_accounts_enabled': companyAccountsEnabled,
    if (whatsappUpdatesEnabled) 'whatsapp_updates_enabled': true,
    if (showProductBrand) 'show_product_brand': true,
    'intro': {
      'slides': [for (final slide in introSlides) slide.toJson()],
      if (introWelcome case final welcome?) 'welcome': welcome.toJson(),
    },
  };

  @override
  bool operator ==(Object other) =>
      other is PublicConfig &&
      other.designedByEn == designedByEn &&
      other.designedByAr == designedByAr &&
      other.alternatePhoneEnabled == alternatePhoneEnabled &&
      other.walletEnabled == walletEnabled &&
      other.companyAccountsEnabled == companyAccountsEnabled &&
      other.whatsappUpdatesEnabled == whatsappUpdatesEnabled &&
      other.showProductBrand == showProductBrand &&
      other.introWelcome == introWelcome &&
      listEquals(other.introSlides, introSlides);

  @override
  int get hashCode => Object.hash(
    designedByEn,
    designedByAr,
    alternatePhoneEnabled,
    walletEnabled,
    companyAccountsEnabled,
    whatsappUpdatesEnabled,
    showProductBrand,
    introWelcome,
    Object.hashAll(introSlides),
  );
}

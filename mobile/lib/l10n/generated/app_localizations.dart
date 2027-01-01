import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:intl/intl.dart' as intl;

import 'app_localizations_ar.dart';
import 'app_localizations_en.dart';

// ignore_for_file: type=lint

/// Callers can lookup localized strings with an instance of AppLocalizations
/// returned by `AppLocalizations.of(context)`.
///
/// Applications need to include `AppLocalizations.delegate()` in their app's
/// `localizationDelegates` list, and the locales they support in the app's
/// `supportedLocales` list. For example:
///
/// ```dart
/// import 'generated/app_localizations.dart';
///
/// return MaterialApp(
///   localizationsDelegates: AppLocalizations.localizationsDelegates,
///   supportedLocales: AppLocalizations.supportedLocales,
///   home: MyApplicationHome(),
/// );
/// ```
///
/// ## Update pubspec.yaml
///
/// Please make sure to update your pubspec.yaml to include the following
/// packages:
///
/// ```yaml
/// dependencies:
///   # Internationalization support.
///   flutter_localizations:
///     sdk: flutter
///   intl: any # Use the pinned version from flutter_localizations
///
///   # Rest of dependencies
/// ```
///
/// ## iOS Applications
///
/// iOS applications define key application metadata, including supported
/// locales, in an Info.plist file that is built into the application bundle.
/// To configure the locales supported by your app, you’ll need to edit this
/// file.
///
/// First, open your project’s ios/Runner.xcworkspace Xcode workspace file.
/// Then, in the Project Navigator, open the Info.plist file under the Runner
/// project’s Runner folder.
///
/// Next, select the Information Property List item, select Add Item from the
/// Editor menu, then select Localizations from the pop-up menu.
///
/// Select and expand the newly-created Localizations item then, for each
/// locale your application supports, add a new item and select the locale
/// you wish to add from the pop-up menu in the Value field. This list should
/// be consistent with the languages listed in the AppLocalizations.supportedLocales
/// property.
abstract class AppLocalizations {
  AppLocalizations(String locale) : localeName = intl.Intl.canonicalizedLocale(locale.toString());

  final String localeName;

  static AppLocalizations of(BuildContext context) {
    return Localizations.of<AppLocalizations>(context, AppLocalizations)!;
  }

  static const LocalizationsDelegate<AppLocalizations> delegate = _AppLocalizationsDelegate();

  /// A list of this localizations delegate along with the default localizations
  /// delegates.
  ///
  /// Returns a list of localizations delegates containing this delegate along with
  /// GlobalMaterialLocalizations.delegate, GlobalCupertinoLocalizations.delegate,
  /// and GlobalWidgetsLocalizations.delegate.
  ///
  /// Additional delegates can be added by appending to this list in
  /// MaterialApp. This list does not have to be used at all if a custom list
  /// of delegates is preferred or required.
  static const List<LocalizationsDelegate<dynamic>> localizationsDelegates = <LocalizationsDelegate<dynamic>>[
    delegate,
    GlobalMaterialLocalizations.delegate,
    GlobalCupertinoLocalizations.delegate,
    GlobalWidgetsLocalizations.delegate,
  ];

  /// A list of this localizations delegate's supported locales.
  static const List<Locale> supportedLocales = <Locale>[Locale('ar'), Locale('en')];

  /// No description provided for @appName.
  ///
  /// In en, this message translates to:
  /// **'Al Bahar'**
  String get appName;

  /// No description provided for @appFullName.
  ///
  /// In en, this message translates to:
  /// **'Al Bahar Home & Living'**
  String get appFullName;

  /// No description provided for @appTagline.
  ///
  /// In en, this message translates to:
  /// **'Considered pieces for a beautiful home'**
  String get appTagline;

  /// No description provided for @retry.
  ///
  /// In en, this message translates to:
  /// **'Try again'**
  String get retry;

  /// No description provided for @cancel.
  ///
  /// In en, this message translates to:
  /// **'Cancel'**
  String get cancel;

  /// No description provided for @confirm.
  ///
  /// In en, this message translates to:
  /// **'Confirm'**
  String get confirm;

  /// No description provided for @save.
  ///
  /// In en, this message translates to:
  /// **'Save'**
  String get save;

  /// No description provided for @delete.
  ///
  /// In en, this message translates to:
  /// **'Delete'**
  String get delete;

  /// No description provided for @edit.
  ///
  /// In en, this message translates to:
  /// **'Edit'**
  String get edit;

  /// No description provided for @close.
  ///
  /// In en, this message translates to:
  /// **'Close'**
  String get close;

  /// No description provided for @done.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get done;

  /// No description provided for @next.
  ///
  /// In en, this message translates to:
  /// **'Next'**
  String get next;

  /// No description provided for @skip.
  ///
  /// In en, this message translates to:
  /// **'Skip'**
  String get skip;

  /// No description provided for @continueLabel.
  ///
  /// In en, this message translates to:
  /// **'Continue'**
  String get continueLabel;

  /// No description provided for @apply.
  ///
  /// In en, this message translates to:
  /// **'Apply'**
  String get apply;

  /// No description provided for @reset.
  ///
  /// In en, this message translates to:
  /// **'Reset'**
  String get reset;

  /// No description provided for @clear.
  ///
  /// In en, this message translates to:
  /// **'Clear'**
  String get clear;

  /// No description provided for @seeAll.
  ///
  /// In en, this message translates to:
  /// **'See all'**
  String get seeAll;

  /// No description provided for @loading.
  ///
  /// In en, this message translates to:
  /// **'Loading…'**
  String get loading;

  /// No description provided for @ok.
  ///
  /// In en, this message translates to:
  /// **'OK'**
  String get ok;

  /// No description provided for @share.
  ///
  /// In en, this message translates to:
  /// **'Share'**
  String get share;

  /// No description provided for @copy.
  ///
  /// In en, this message translates to:
  /// **'Copy'**
  String get copy;

  /// No description provided for @copied.
  ///
  /// In en, this message translates to:
  /// **'Copied to clipboard'**
  String get copied;

  /// No description provided for @search.
  ///
  /// In en, this message translates to:
  /// **'Search'**
  String get search;

  /// No description provided for @optional.
  ///
  /// In en, this message translates to:
  /// **'Optional'**
  String get optional;

  /// No description provided for @fieldRequired.
  ///
  /// In en, this message translates to:
  /// **'This field is required'**
  String get fieldRequired;

  /// No description provided for @add.
  ///
  /// In en, this message translates to:
  /// **'Add'**
  String get add;

  /// No description provided for @remove.
  ///
  /// In en, this message translates to:
  /// **'Remove'**
  String get remove;

  /// No description provided for @change.
  ///
  /// In en, this message translates to:
  /// **'Change'**
  String get change;

  /// No description provided for @call.
  ///
  /// In en, this message translates to:
  /// **'Call'**
  String get call;

  /// No description provided for @directions.
  ///
  /// In en, this message translates to:
  /// **'Directions'**
  String get directions;

  /// No description provided for @signIn.
  ///
  /// In en, this message translates to:
  /// **'Sign in'**
  String get signIn;

  /// No description provided for @signOut.
  ///
  /// In en, this message translates to:
  /// **'Sign out'**
  String get signOut;

  /// No description provided for @signInRequiredTitle.
  ///
  /// In en, this message translates to:
  /// **'Sign in to continue'**
  String get signInRequiredTitle;

  /// No description provided for @signInRequiredMessage.
  ///
  /// In en, this message translates to:
  /// **'Your cart, orders and wishlist are saved to your account.'**
  String get signInRequiredMessage;

  /// No description provided for @back.
  ///
  /// In en, this message translates to:
  /// **'Back'**
  String get back;

  /// No description provided for @menu.
  ///
  /// In en, this message translates to:
  /// **'More options'**
  String get menu;

  /// No description provided for @errorTitle.
  ///
  /// In en, this message translates to:
  /// **'Something went wrong'**
  String get errorTitle;

  /// No description provided for @errorGeneric.
  ///
  /// In en, this message translates to:
  /// **'We couldn’t complete that. Please try again.'**
  String get errorGeneric;

  /// No description provided for @errorOffline.
  ///
  /// In en, this message translates to:
  /// **'You appear to be offline. Check your connection and try again.'**
  String get errorOffline;

  /// No description provided for @errorTimeout.
  ///
  /// In en, this message translates to:
  /// **'The connection is taking too long. Please try again.'**
  String get errorTimeout;

  /// No description provided for @errorServer.
  ///
  /// In en, this message translates to:
  /// **'Our service is having a moment. Please try again shortly.'**
  String get errorServer;

  /// No description provided for @errorNotFound.
  ///
  /// In en, this message translates to:
  /// **'We couldn’t find what you were looking for.'**
  String get errorNotFound;

  /// No description provided for @errorForbidden.
  ///
  /// In en, this message translates to:
  /// **'You don’t have access to this.'**
  String get errorForbidden;

  /// No description provided for @errorRateLimited.
  ///
  /// In en, this message translates to:
  /// **'Too many attempts. Please wait {seconds} seconds.'**
  String errorRateLimited(int seconds);

  /// No description provided for @errorSessionExpired.
  ///
  /// In en, this message translates to:
  /// **'Your session has ended. Please sign in again.'**
  String get errorSessionExpired;

  /// No description provided for @offlineBanner.
  ///
  /// In en, this message translates to:
  /// **'Offline — showing what we can'**
  String get offlineBanner;

  /// No description provided for @notFoundTitle.
  ///
  /// In en, this message translates to:
  /// **'Not found'**
  String get notFoundTitle;

  /// No description provided for @requestReference.
  ///
  /// In en, this message translates to:
  /// **'Reference: {id}'**
  String requestReference(String id);

  /// No description provided for @navHome.
  ///
  /// In en, this message translates to:
  /// **'Home'**
  String get navHome;

  /// No description provided for @navCategories.
  ///
  /// In en, this message translates to:
  /// **'Shop'**
  String get navCategories;

  /// No description provided for @navAuctions.
  ///
  /// In en, this message translates to:
  /// **'Auctions'**
  String get navAuctions;

  /// No description provided for @navCart.
  ///
  /// In en, this message translates to:
  /// **'Cart'**
  String get navCart;

  /// No description provided for @navAccount.
  ///
  /// In en, this message translates to:
  /// **'Account'**
  String get navAccount;

  /// No description provided for @navOrders.
  ///
  /// In en, this message translates to:
  /// **'Orders'**
  String get navOrders;

  /// No description provided for @navWishlist.
  ///
  /// In en, this message translates to:
  /// **'Wishlist'**
  String get navWishlist;

  /// No description provided for @navSearch.
  ///
  /// In en, this message translates to:
  /// **'Search'**
  String get navSearch;

  /// No description provided for @navSupport.
  ///
  /// In en, this message translates to:
  /// **'Help'**
  String get navSupport;

  /// No description provided for @navNotifications.
  ///
  /// In en, this message translates to:
  /// **'Alerts'**
  String get navNotifications;

  /// No description provided for @onboardingTitle1.
  ///
  /// In en, this message translates to:
  /// **'Hala! For homes across Qatar'**
  String get onboardingTitle1;

  /// No description provided for @onboardingBody1.
  ///
  /// In en, this message translates to:
  /// **'Kitchen, cleaning, laundry and everyday home essentials, all in one place. Pick what suits your home.'**
  String get onboardingBody1;

  /// No description provided for @onboardingTitle2.
  ///
  /// In en, this message translates to:
  /// **'From our branches to you'**
  String get onboardingTitle2;

  /// No description provided for @onboardingBody2.
  ///
  /// In en, this message translates to:
  /// **'No trouble: pick a delivery time, or collect from the nearest branch. Stock and prices are live.'**
  String get onboardingBody2;

  /// No description provided for @onboardingTitle3.
  ///
  /// In en, this message translates to:
  /// **'Live auctions and great deals'**
  String get onboardingTitle3;

  /// No description provided for @onboardingBody3.
  ///
  /// In en, this message translates to:
  /// **'Bid live on special items, and catch limited-time deals on the essentials your home needs every day.'**
  String get onboardingBody3;

  /// No description provided for @getStarted.
  ///
  /// In en, this message translates to:
  /// **'Get started'**
  String get getStarted;

  /// No description provided for @languageArabic.
  ///
  /// In en, this message translates to:
  /// **'العربية'**
  String get languageArabic;

  /// No description provided for @languageEnglish.
  ///
  /// In en, this message translates to:
  /// **'English'**
  String get languageEnglish;

  /// No description provided for @loginTitle.
  ///
  /// In en, this message translates to:
  /// **'Welcome'**
  String get loginTitle;

  /// No description provided for @loginSubtitle.
  ///
  /// In en, this message translates to:
  /// **'Enter your Qatar mobile number and we’ll send you a verification code.'**
  String get loginSubtitle;

  /// No description provided for @phoneLabel.
  ///
  /// In en, this message translates to:
  /// **'Mobile number'**
  String get phoneLabel;

  /// No description provided for @phoneHint.
  ///
  /// In en, this message translates to:
  /// **'5512 3456'**
  String get phoneHint;

  /// No description provided for @phoneInvalid.
  ///
  /// In en, this message translates to:
  /// **'Please enter a valid Qatar mobile number.'**
  String get phoneInvalid;

  /// No description provided for @sendCode.
  ///
  /// In en, this message translates to:
  /// **'Send code'**
  String get sendCode;

  /// No description provided for @otpTitle.
  ///
  /// In en, this message translates to:
  /// **'Verify your number'**
  String get otpTitle;

  /// No description provided for @otpSubtitle.
  ///
  /// In en, this message translates to:
  /// **'Enter the 6-digit code sent to {phone}'**
  String otpSubtitle(String phone);

  /// No description provided for @otpCodeLabel.
  ///
  /// In en, this message translates to:
  /// **'Verification code'**
  String get otpCodeLabel;

  /// No description provided for @otpPasteCode.
  ///
  /// In en, this message translates to:
  /// **'Paste code'**
  String get otpPasteCode;

  /// Under the six code boxes when the person tapped Paste code and the clipboard holds no code.
  ///
  /// In en, this message translates to:
  /// **'No 6-digit code is copied yet. Copy it from the message, or type it.'**
  String get otpPasteEmpty;

  /// No description provided for @verify.
  ///
  /// In en, this message translates to:
  /// **'Verify'**
  String get verify;

  /// No description provided for @resendCode.
  ///
  /// In en, this message translates to:
  /// **'Resend code'**
  String get resendCode;

  /// No description provided for @resendIn.
  ///
  /// In en, this message translates to:
  /// **'Resend in {seconds}s'**
  String resendIn(int seconds);

  /// No description provided for @changeNumber.
  ///
  /// In en, this message translates to:
  /// **'Change number'**
  String get changeNumber;

  /// No description provided for @codeSent.
  ///
  /// In en, this message translates to:
  /// **'A new code is on its way.'**
  String get codeSent;

  /// No description provided for @registerTitle.
  ///
  /// In en, this message translates to:
  /// **'Create your account'**
  String get registerTitle;

  /// No description provided for @registerSubtitle.
  ///
  /// In en, this message translates to:
  /// **'Just a few details to personalise your experience.'**
  String get registerSubtitle;

  /// No description provided for @nameLabel.
  ///
  /// In en, this message translates to:
  /// **'Full name'**
  String get nameLabel;

  /// No description provided for @emailLabel.
  ///
  /// In en, this message translates to:
  /// **'Email'**
  String get emailLabel;

  /// No description provided for @passwordLabel.
  ///
  /// In en, this message translates to:
  /// **'Password'**
  String get passwordLabel;

  /// No description provided for @passwordConfirmLabel.
  ///
  /// In en, this message translates to:
  /// **'Confirm password'**
  String get passwordConfirmLabel;

  /// No description provided for @passwordOptionalHint.
  ///
  /// In en, this message translates to:
  /// **'Optional — lets you sign in without a code'**
  String get passwordOptionalHint;

  /// No description provided for @referralCodeLabel.
  ///
  /// In en, this message translates to:
  /// **'Referral code'**
  String get referralCodeLabel;

  /// No description provided for @marketingConsent.
  ///
  /// In en, this message translates to:
  /// **'Send me offers, new collections and auction invitations'**
  String get marketingConsent;

  /// No description provided for @createAccount.
  ///
  /// In en, this message translates to:
  /// **'Create account'**
  String get createAccount;

  /// No description provided for @loginWithPassword.
  ///
  /// In en, this message translates to:
  /// **'Sign in with password'**
  String get loginWithPassword;

  /// No description provided for @loginWithOtp.
  ///
  /// In en, this message translates to:
  /// **'Sign in with a code instead'**
  String get loginWithOtp;

  /// No description provided for @emailOrPhoneLabel.
  ///
  /// In en, this message translates to:
  /// **'Mobile number or email'**
  String get emailOrPhoneLabel;

  /// No description provided for @forgotPassword.
  ///
  /// In en, this message translates to:
  /// **'Forgot password?'**
  String get forgotPassword;

  /// No description provided for @resetPasswordTitle.
  ///
  /// In en, this message translates to:
  /// **'Reset password'**
  String get resetPasswordTitle;

  /// No description provided for @resetPasswordSubtitle.
  ///
  /// In en, this message translates to:
  /// **'We’ll send a code to your mobile number to confirm it’s you.'**
  String get resetPasswordSubtitle;

  /// No description provided for @newPasswordLabel.
  ///
  /// In en, this message translates to:
  /// **'New password'**
  String get newPasswordLabel;

  /// No description provided for @resetPassword.
  ///
  /// In en, this message translates to:
  /// **'Reset password'**
  String get resetPassword;

  /// No description provided for @passwordResetSuccess.
  ///
  /// In en, this message translates to:
  /// **'Your password has been updated. Please sign in.'**
  String get passwordResetSuccess;

  /// No description provided for @passwordsDoNotMatch.
  ///
  /// In en, this message translates to:
  /// **'Passwords do not match.'**
  String get passwordsDoNotMatch;

  /// No description provided for @passwordTooShort.
  ///
  /// In en, this message translates to:
  /// **'Use at least 8 characters, with letters and numbers.'**
  String get passwordTooShort;

  /// No description provided for @termsAgreementPrefix.
  ///
  /// In en, this message translates to:
  /// **'By continuing you agree to our'**
  String get termsAgreementPrefix;

  /// No description provided for @termsAndPrivacy.
  ///
  /// In en, this message translates to:
  /// **'Terms & Privacy Policy'**
  String get termsAndPrivacy;

  /// No description provided for @continueAsGuest.
  ///
  /// In en, this message translates to:
  /// **'Browse as guest'**
  String get continueAsGuest;

  /// No description provided for @welcomeBack.
  ///
  /// In en, this message translates to:
  /// **'Welcome back, {name}'**
  String welcomeBack(String name);

  /// No description provided for @emailInvalid.
  ///
  /// In en, this message translates to:
  /// **'Please enter a valid email address.'**
  String get emailInvalid;

  /// No description provided for @debugCodeHint.
  ///
  /// In en, this message translates to:
  /// **'Codes by message are paused for now. Your default sign-in code is {code}.'**
  String debugCodeHint(String code);

  /// No description provided for @sendResetCode.
  ///
  /// In en, this message translates to:
  /// **'Send reset code'**
  String get sendResetCode;

  /// No description provided for @homeGreeting.
  ///
  /// In en, this message translates to:
  /// **'Good to see you'**
  String get homeGreeting;

  /// No description provided for @homeGreetingNamed.
  ///
  /// In en, this message translates to:
  /// **'Hello, {name}'**
  String homeGreetingNamed(String name);

  /// No description provided for @searchHint.
  ///
  /// In en, this message translates to:
  /// **'Search detergents, tissues, cleaning…'**
  String get searchHint;

  /// No description provided for @homeEmpty.
  ///
  /// In en, this message translates to:
  /// **'Our new collection is being arranged. Check back soon.'**
  String get homeEmpty;

  /// No description provided for @endsIn.
  ///
  /// In en, this message translates to:
  /// **'Ends in {time}'**
  String endsIn(String time);

  /// No description provided for @startsIn.
  ///
  /// In en, this message translates to:
  /// **'Starts in {time}'**
  String startsIn(String time);

  /// No description provided for @preferredBranch.
  ///
  /// In en, this message translates to:
  /// **'Preferred branch'**
  String get preferredBranch;

  /// No description provided for @chooseBranch.
  ///
  /// In en, this message translates to:
  /// **'Choose a branch'**
  String get chooseBranch;

  /// No description provided for @shoppingAt.
  ///
  /// In en, this message translates to:
  /// **'Shopping at {branch}'**
  String shoppingAt(String branch);

  /// No description provided for @shopNow.
  ///
  /// In en, this message translates to:
  /// **'Shop now'**
  String get shopNow;

  /// No description provided for @countdownDays.
  ///
  /// In en, this message translates to:
  /// **'{days}d'**
  String countdownDays(int days);

  /// No description provided for @categoriesTitle.
  ///
  /// In en, this message translates to:
  /// **'Shop by category'**
  String get categoriesTitle;

  /// No description provided for @allInCategory.
  ///
  /// In en, this message translates to:
  /// **'All {category}'**
  String allInCategory(String category);

  /// No description provided for @productsTitle.
  ///
  /// In en, this message translates to:
  /// **'Products'**
  String get productsTitle;

  /// No description provided for @filters.
  ///
  /// In en, this message translates to:
  /// **'Filters'**
  String get filters;

  /// No description provided for @sortBy.
  ///
  /// In en, this message translates to:
  /// **'Sort by'**
  String get sortBy;

  /// No description provided for @sortRelevance.
  ///
  /// In en, this message translates to:
  /// **'Most relevant'**
  String get sortRelevance;

  /// No description provided for @sortPriceLowHigh.
  ///
  /// In en, this message translates to:
  /// **'Price: low to high'**
  String get sortPriceLowHigh;

  /// No description provided for @sortPriceHighLow.
  ///
  /// In en, this message translates to:
  /// **'Price: high to low'**
  String get sortPriceHighLow;

  /// No description provided for @sortNewest.
  ///
  /// In en, this message translates to:
  /// **'Newest'**
  String get sortNewest;

  /// No description provided for @sortRating.
  ///
  /// In en, this message translates to:
  /// **'Top rated'**
  String get sortRating;

  /// No description provided for @sortPopularity.
  ///
  /// In en, this message translates to:
  /// **'Most popular'**
  String get sortPopularity;

  /// No description provided for @priceRange.
  ///
  /// In en, this message translates to:
  /// **'Price (QAR)'**
  String get priceRange;

  /// No description provided for @minPrice.
  ///
  /// In en, this message translates to:
  /// **'Min'**
  String get minPrice;

  /// No description provided for @maxPrice.
  ///
  /// In en, this message translates to:
  /// **'Max'**
  String get maxPrice;

  /// No description provided for @inStockOnly.
  ///
  /// In en, this message translates to:
  /// **'In stock only'**
  String get inStockOnly;

  /// No description provided for @onSaleOnly.
  ///
  /// In en, this message translates to:
  /// **'On sale'**
  String get onSaleOnly;

  /// No description provided for @brandFilter.
  ///
  /// In en, this message translates to:
  /// **'Brand'**
  String get brandFilter;

  /// No description provided for @showResults.
  ///
  /// In en, this message translates to:
  /// **'Show results'**
  String get showResults;

  /// No description provided for @clearAll.
  ///
  /// In en, this message translates to:
  /// **'Clear all'**
  String get clearAll;

  /// No description provided for @noProducts.
  ///
  /// In en, this message translates to:
  /// **'Nothing here yet'**
  String get noProducts;

  /// No description provided for @noProductsMessage.
  ///
  /// In en, this message translates to:
  /// **'Try adjusting your filters or exploring another category.'**
  String get noProductsMessage;

  /// No description provided for @resultsCount.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =0{No results} =1{1 result} other{{count} results}}'**
  String resultsCount(int count);

  /// No description provided for @searchTitle.
  ///
  /// In en, this message translates to:
  /// **'Search'**
  String get searchTitle;

  /// No description provided for @recentSearches.
  ///
  /// In en, this message translates to:
  /// **'Recent searches'**
  String get recentSearches;

  /// No description provided for @clearRecent.
  ///
  /// In en, this message translates to:
  /// **'Clear'**
  String get clearRecent;

  /// No description provided for @searchPrompt.
  ///
  /// In en, this message translates to:
  /// **'Search in Arabic or English, by name, SKU or barcode.'**
  String get searchPrompt;

  /// No description provided for @searchNoResults.
  ///
  /// In en, this message translates to:
  /// **'No results for “{query}”'**
  String searchNoResults(String query);

  /// No description provided for @badgeNew.
  ///
  /// In en, this message translates to:
  /// **'New'**
  String get badgeNew;

  /// No description provided for @badgeSale.
  ///
  /// In en, this message translates to:
  /// **'Sale'**
  String get badgeSale;

  /// No description provided for @badgeBestseller.
  ///
  /// In en, this message translates to:
  /// **'Bestseller'**
  String get badgeBestseller;

  /// No description provided for @outOfStock.
  ///
  /// In en, this message translates to:
  /// **'Out of stock'**
  String get outOfStock;

  /// No description provided for @inStock.
  ///
  /// In en, this message translates to:
  /// **'In stock'**
  String get inStock;

  /// No description provided for @onlyLeft.
  ///
  /// In en, this message translates to:
  /// **'Only {count} left'**
  String onlyLeft(int count);

  /// No description provided for @discountOff.
  ///
  /// In en, this message translates to:
  /// **'-{percent}%'**
  String discountOff(int percent);

  /// No description provided for @subcategories.
  ///
  /// In en, this message translates to:
  /// **'Browse'**
  String get subcategories;

  /// No description provided for @addToCart.
  ///
  /// In en, this message translates to:
  /// **'Add to cart'**
  String get addToCart;

  /// No description provided for @addedToCart.
  ///
  /// In en, this message translates to:
  /// **'Added to your cart'**
  String get addedToCart;

  /// No description provided for @viewCart.
  ///
  /// In en, this message translates to:
  /// **'View cart'**
  String get viewCart;

  /// No description provided for @selectOption.
  ///
  /// In en, this message translates to:
  /// **'Select {attribute}'**
  String selectOption(String attribute);

  /// No description provided for @specifications.
  ///
  /// In en, this message translates to:
  /// **'Specifications'**
  String get specifications;

  /// No description provided for @dimensions.
  ///
  /// In en, this message translates to:
  /// **'Dimensions'**
  String get dimensions;

  /// No description provided for @dimensionLength.
  ///
  /// In en, this message translates to:
  /// **'Length'**
  String get dimensionLength;

  /// No description provided for @dimensionWidth.
  ///
  /// In en, this message translates to:
  /// **'Width'**
  String get dimensionWidth;

  /// No description provided for @dimensionHeight.
  ///
  /// In en, this message translates to:
  /// **'Height'**
  String get dimensionHeight;

  /// No description provided for @weight.
  ///
  /// In en, this message translates to:
  /// **'Weight'**
  String get weight;

  /// No description provided for @warranty.
  ///
  /// In en, this message translates to:
  /// **'Warranty'**
  String get warranty;

  /// No description provided for @warrantyMonths.
  ///
  /// In en, this message translates to:
  /// **'{months, plural, =1{1 month} other{{months} months}}'**
  String warrantyMonths(int months);

  /// No description provided for @warrantyBy.
  ///
  /// In en, this message translates to:
  /// **'Provided by {provider}'**
  String warrantyBy(String provider);

  /// No description provided for @assemblyRequired.
  ///
  /// In en, this message translates to:
  /// **'Assembly required'**
  String get assemblyRequired;

  /// No description provided for @assemblyAvailable.
  ///
  /// In en, this message translates to:
  /// **'Assembly service available'**
  String get assemblyAvailable;

  /// No description provided for @oversizedItem.
  ///
  /// In en, this message translates to:
  /// **'Large item — special delivery'**
  String get oversizedItem;

  /// No description provided for @description.
  ///
  /// In en, this message translates to:
  /// **'Description'**
  String get description;

  /// No description provided for @details.
  ///
  /// In en, this message translates to:
  /// **'Details'**
  String get details;

  /// No description provided for @reviews.
  ///
  /// In en, this message translates to:
  /// **'Reviews'**
  String get reviews;

  /// No description provided for @reviewsCount.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =0{No reviews} =1{1 review} other{{count} reviews}}'**
  String reviewsCount(int count);

  /// No description provided for @writeReview.
  ///
  /// In en, this message translates to:
  /// **'Write a review'**
  String get writeReview;

  /// No description provided for @noReviews.
  ///
  /// In en, this message translates to:
  /// **'Be the first to share your thoughts.'**
  String get noReviews;

  /// No description provided for @relatedProducts.
  ///
  /// In en, this message translates to:
  /// **'You may also like'**
  String get relatedProducts;

  /// No description provided for @completeYourSet.
  ///
  /// In en, this message translates to:
  /// **'Complete your set'**
  String get completeYourSet;

  /// No description provided for @youMayAlsoNeed.
  ///
  /// In en, this message translates to:
  /// **'You may also need'**
  String get youMayAlsoNeed;

  /// No description provided for @availability.
  ///
  /// In en, this message translates to:
  /// **'Availability'**
  String get availability;

  /// No description provided for @availableAt.
  ///
  /// In en, this message translates to:
  /// **'Available at {branch}'**
  String availableAt(String branch);

  /// No description provided for @notInBranch.
  ///
  /// In en, this message translates to:
  /// **'Not sold at {branch}'**
  String notInBranch(String branch);

  /// No description provided for @outOfStockAt.
  ///
  /// In en, this message translates to:
  /// **'Out of stock at {branch}'**
  String outOfStockAt(String branch);

  /// No description provided for @checkOtherBranches.
  ///
  /// In en, this message translates to:
  /// **'Check other branches'**
  String get checkOtherBranches;

  /// No description provided for @branchAvailabilityTitle.
  ///
  /// In en, this message translates to:
  /// **'Stock by branch'**
  String get branchAvailabilityTitle;

  /// No description provided for @availableQty.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =0{None available} =1{1 available} other{{count}+ available}}'**
  String availableQty(int count);

  /// No description provided for @deliveryAvailable.
  ///
  /// In en, this message translates to:
  /// **'Home delivery'**
  String get deliveryAvailable;

  /// No description provided for @pickupAvailable.
  ///
  /// In en, this message translates to:
  /// **'Store pickup'**
  String get pickupAvailable;

  /// No description provided for @notifyBackInStock.
  ///
  /// In en, this message translates to:
  /// **'Notify me when available'**
  String get notifyBackInStock;

  /// No description provided for @alertCreated.
  ///
  /// In en, this message translates to:
  /// **'We’ll let you know.'**
  String get alertCreated;

  /// No description provided for @alertsTitle.
  ///
  /// In en, this message translates to:
  /// **'My alerts'**
  String get alertsTitle;

  /// No description provided for @alertBackInStock.
  ///
  /// In en, this message translates to:
  /// **'Back in stock'**
  String get alertBackInStock;

  /// No description provided for @alertPriceDrop.
  ///
  /// In en, this message translates to:
  /// **'Price drop'**
  String get alertPriceDrop;

  /// No description provided for @alertWaitingStock.
  ///
  /// In en, this message translates to:
  /// **'We’ll tell you when it’s back'**
  String get alertWaitingStock;

  /// No description provided for @alertAvailableNow.
  ///
  /// In en, this message translates to:
  /// **'Available now'**
  String get alertAvailableNow;

  /// No description provided for @alertWatching.
  ///
  /// In en, this message translates to:
  /// **'Watching the price'**
  String get alertWatching;

  /// No description provided for @alertSoldOut.
  ///
  /// In en, this message translates to:
  /// **'Out of stock right now'**
  String get alertSoldOut;

  /// No description provided for @alertSince.
  ///
  /// In en, this message translates to:
  /// **'Since {date}'**
  String alertSince(String date);

  /// No description provided for @alertWas.
  ///
  /// In en, this message translates to:
  /// **'Was {price}'**
  String alertWas(String price);

  /// No description provided for @alertNow.
  ///
  /// In en, this message translates to:
  /// **'Now {price}'**
  String alertNow(String price);

  /// No description provided for @alertDropped.
  ///
  /// In en, this message translates to:
  /// **'{percent}% lower'**
  String alertDropped(int percent);

  /// No description provided for @alertRemove.
  ///
  /// In en, this message translates to:
  /// **'Remove alert'**
  String get alertRemove;

  /// No description provided for @alertRemoved.
  ///
  /// In en, this message translates to:
  /// **'Alert removed'**
  String get alertRemoved;

  /// No description provided for @alertsEmptyTitle.
  ///
  /// In en, this message translates to:
  /// **'No alerts yet'**
  String get alertsEmptyTitle;

  /// No description provided for @alertsEmptyMessage.
  ///
  /// In en, this message translates to:
  /// **'Tap the bell on a product that is out of stock, or choose “Tell me if the price drops” on one you like. It will wait for you here.'**
  String get alertsEmptyMessage;

  /// No description provided for @alertsBrowse.
  ///
  /// In en, this message translates to:
  /// **'Browse products'**
  String get alertsBrowse;

  /// No description provided for @alertNotifyOn.
  ///
  /// In en, this message translates to:
  /// **'We’ll tell you when it’s back. Tap to cancel.'**
  String get alertNotifyOn;

  /// No description provided for @alertPriceToggle.
  ///
  /// In en, this message translates to:
  /// **'Tell me if the price drops'**
  String get alertPriceToggle;

  /// No description provided for @alertPriceOn.
  ///
  /// In en, this message translates to:
  /// **'We’ll tell you if the price drops. Tap to stop.'**
  String get alertPriceOn;

  /// No description provided for @alertPriceCreated.
  ///
  /// In en, this message translates to:
  /// **'Got it. We’ll tell you if the price drops.'**
  String get alertPriceCreated;

  /// No description provided for @alertPriceNeedsConsent.
  ///
  /// In en, this message translates to:
  /// **'Price alerts arrive as offers and news. Turn that on in your notification settings to receive them.'**
  String get alertPriceNeedsConsent;

  /// No description provided for @roomsTitle.
  ///
  /// In en, this message translates to:
  /// **'Shop by room'**
  String get roomsTitle;

  /// No description provided for @roomProductsCount.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 product} other{{count} products}}'**
  String roomProductsCount(int count);

  /// No description provided for @addToWishlist.
  ///
  /// In en, this message translates to:
  /// **'Add to wishlist'**
  String get addToWishlist;

  /// No description provided for @removeFromWishlist.
  ///
  /// In en, this message translates to:
  /// **'Remove from wishlist'**
  String get removeFromWishlist;

  /// No description provided for @saleEnds.
  ///
  /// In en, this message translates to:
  /// **'Offer ends {date}'**
  String saleEnds(String date);

  /// No description provided for @skuLabel.
  ///
  /// In en, this message translates to:
  /// **'SKU {sku}'**
  String skuLabel(String sku);

  /// No description provided for @quantity.
  ///
  /// In en, this message translates to:
  /// **'Quantity'**
  String get quantity;

  /// No description provided for @increaseQuantity.
  ///
  /// In en, this message translates to:
  /// **'Increase quantity'**
  String get increaseQuantity;

  /// No description provided for @decreaseQuantity.
  ///
  /// In en, this message translates to:
  /// **'Decrease quantity'**
  String get decreaseQuantity;

  /// No description provided for @ratingLabel.
  ///
  /// In en, this message translates to:
  /// **'Rated {rating} out of 5'**
  String ratingLabel(String rating);

  /// No description provided for @verifiedPurchase.
  ///
  /// In en, this message translates to:
  /// **'Verified purchase'**
  String get verifiedPurchase;

  /// No description provided for @reportReview.
  ///
  /// In en, this message translates to:
  /// **'Report'**
  String get reportReview;

  /// No description provided for @reviewReported.
  ///
  /// In en, this message translates to:
  /// **'Thanks — our team will review it.'**
  String get reviewReported;

  /// No description provided for @productUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Currently unavailable'**
  String get productUnavailable;

  /// No description provided for @selectBranchToBuy.
  ///
  /// In en, this message translates to:
  /// **'Choose a branch to see price & stock'**
  String get selectBranchToBuy;

  /// No description provided for @extraDeliveryFeePerUnit.
  ///
  /// In en, this message translates to:
  /// **'Extra delivery fee {fee} per item'**
  String extraDeliveryFeePerUnit(String fee);

  /// No description provided for @extraDeliveryFeePerLine.
  ///
  /// In en, this message translates to:
  /// **'Extra delivery fee {fee} for this item, whatever the quantity'**
  String extraDeliveryFeePerLine(String fee);

  /// No description provided for @viewImageFullScreen.
  ///
  /// In en, this message translates to:
  /// **'View image full screen'**
  String get viewImageFullScreen;

  /// No description provided for @imageOf.
  ///
  /// In en, this message translates to:
  /// **'Image {index} of {total}'**
  String imageOf(int index, int total);

  /// No description provided for @questions.
  ///
  /// In en, this message translates to:
  /// **'Questions & answers'**
  String get questions;

  /// No description provided for @askQuestion.
  ///
  /// In en, this message translates to:
  /// **'Ask a question'**
  String get askQuestion;

  /// No description provided for @questionSubmitted.
  ///
  /// In en, this message translates to:
  /// **'Your question was submitted.'**
  String get questionSubmitted;

  /// No description provided for @noQuestions.
  ///
  /// In en, this message translates to:
  /// **'No questions yet.'**
  String get noQuestions;

  /// No description provided for @branchesTitle.
  ///
  /// In en, this message translates to:
  /// **'Our branches'**
  String get branchesTitle;

  /// No description provided for @nearbyBranches.
  ///
  /// In en, this message translates to:
  /// **'Nearby'**
  String get nearbyBranches;

  /// No description provided for @allBranches.
  ///
  /// In en, this message translates to:
  /// **'All'**
  String get allBranches;

  /// No description provided for @useMyLocation.
  ///
  /// In en, this message translates to:
  /// **'Use my location'**
  String get useMyLocation;

  /// No description provided for @locationDenied.
  ///
  /// In en, this message translates to:
  /// **'Location is off'**
  String get locationDenied;

  /// No description provided for @locationDeniedMessage.
  ///
  /// In en, this message translates to:
  /// **'Allow location access to find branches near you, or choose one from the list.'**
  String get locationDeniedMessage;

  /// No description provided for @openSettings.
  ///
  /// In en, this message translates to:
  /// **'Open settings'**
  String get openSettings;

  /// No description provided for @mapView.
  ///
  /// In en, this message translates to:
  /// **'Map'**
  String get mapView;

  /// No description provided for @listView.
  ///
  /// In en, this message translates to:
  /// **'List'**
  String get listView;

  /// No description provided for @openNow.
  ///
  /// In en, this message translates to:
  /// **'Open now'**
  String get openNow;

  /// No description provided for @closedNow.
  ///
  /// In en, this message translates to:
  /// **'Closed'**
  String get closedNow;

  /// No description provided for @closesAt.
  ///
  /// In en, this message translates to:
  /// **'Closes {time}'**
  String closesAt(String time);

  /// No description provided for @opensAt.
  ///
  /// In en, this message translates to:
  /// **'Opens {time}'**
  String opensAt(String time);

  /// No description provided for @distanceKm.
  ///
  /// In en, this message translates to:
  /// **'{km} km'**
  String distanceKm(String km);

  /// No description provided for @selectThisBranch.
  ///
  /// In en, this message translates to:
  /// **'Shop at this branch'**
  String get selectThisBranch;

  /// No description provided for @selectedBranch.
  ///
  /// In en, this message translates to:
  /// **'Your branch'**
  String get selectedBranch;

  /// No description provided for @branchHours.
  ///
  /// In en, this message translates to:
  /// **'Opening hours'**
  String get branchHours;

  /// No description provided for @holidays.
  ///
  /// In en, this message translates to:
  /// **'Holidays & special hours'**
  String get holidays;

  /// No description provided for @closed.
  ///
  /// In en, this message translates to:
  /// **'Closed'**
  String get closed;

  /// No description provided for @breakTime.
  ///
  /// In en, this message translates to:
  /// **'Break {from}–{to}'**
  String breakTime(String from, String to);

  /// No description provided for @branchServices.
  ///
  /// In en, this message translates to:
  /// **'Services'**
  String get branchServices;

  /// No description provided for @serviceCod.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery'**
  String get serviceCod;

  /// No description provided for @servicePayAtPickup.
  ///
  /// In en, this message translates to:
  /// **'Pay at pickup'**
  String get servicePayAtPickup;

  /// No description provided for @branchSelectedToast.
  ///
  /// In en, this message translates to:
  /// **'Now shopping at {name}'**
  String branchSelectedToast(String name);

  /// No description provided for @branchSearchHint.
  ///
  /// In en, this message translates to:
  /// **'Search branches or areas'**
  String get branchSearchHint;

  /// No description provided for @noBranches.
  ///
  /// In en, this message translates to:
  /// **'No branches match your search.'**
  String get noBranches;

  /// No description provided for @branchChangeNote.
  ///
  /// In en, this message translates to:
  /// **'Prices and stock will update for this branch. Existing orders are not affected.'**
  String get branchChangeNote;

  /// No description provided for @mapAttribution.
  ///
  /// In en, this message translates to:
  /// **'© OpenStreetMap contributors'**
  String get mapAttribution;

  /// No description provided for @cartTitle.
  ///
  /// In en, this message translates to:
  /// **'Your cart'**
  String get cartTitle;

  /// No description provided for @cartEmpty.
  ///
  /// In en, this message translates to:
  /// **'Your cart is empty'**
  String get cartEmpty;

  /// No description provided for @cartEmptyMessage.
  ///
  /// In en, this message translates to:
  /// **'Pieces you add will be kept here, ready when you are.'**
  String get cartEmptyMessage;

  /// No description provided for @startShopping.
  ///
  /// In en, this message translates to:
  /// **'Start shopping'**
  String get startShopping;

  /// No description provided for @subtotal.
  ///
  /// In en, this message translates to:
  /// **'Subtotal'**
  String get subtotal;

  /// No description provided for @itemsCount.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =0{No items} =1{1 item} other{{count} items}}'**
  String itemsCount(int count);

  /// No description provided for @couponCode.
  ///
  /// In en, this message translates to:
  /// **'Promo code'**
  String get couponCode;

  /// No description provided for @applyCoupon.
  ///
  /// In en, this message translates to:
  /// **'Apply'**
  String get applyCoupon;

  /// No description provided for @removeCoupon.
  ///
  /// In en, this message translates to:
  /// **'Remove code'**
  String get removeCoupon;

  /// No description provided for @couponApplied.
  ///
  /// In en, this message translates to:
  /// **'Code {code} applied'**
  String couponApplied(String code);

  /// No description provided for @proceedToCheckout.
  ///
  /// In en, this message translates to:
  /// **'Proceed to checkout'**
  String get proceedToCheckout;

  /// No description provided for @itemUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Not available at this branch'**
  String get itemUnavailable;

  /// No description provided for @itemInsufficientStock.
  ///
  /// In en, this message translates to:
  /// **'Only {count} available — please reduce quantity'**
  String itemInsufficientStock(int count);

  /// No description provided for @itemInactive.
  ///
  /// In en, this message translates to:
  /// **'No longer available'**
  String get itemInactive;

  /// No description provided for @priceChangedFrom.
  ///
  /// In en, this message translates to:
  /// **'Price changed from {price}'**
  String priceChangedFrom(String price);

  /// No description provided for @removeItemConfirm.
  ///
  /// In en, this message translates to:
  /// **'Remove this item from your cart?'**
  String get removeItemConfirm;

  /// No description provided for @cartHasIssues.
  ///
  /// In en, this message translates to:
  /// **'Some items need your attention before checkout.'**
  String get cartHasIssues;

  /// No description provided for @totalsCalculatedAtCheckout.
  ///
  /// In en, this message translates to:
  /// **'Delivery and final totals are confirmed at checkout.'**
  String get totalsCalculatedAtCheckout;

  /// No description provided for @checkoutTitle.
  ///
  /// In en, this message translates to:
  /// **'Checkout'**
  String get checkoutTitle;

  /// No description provided for @fulfillmentMethod.
  ///
  /// In en, this message translates to:
  /// **'How would you like to receive it?'**
  String get fulfillmentMethod;

  /// No description provided for @delivery.
  ///
  /// In en, this message translates to:
  /// **'Delivery'**
  String get delivery;

  /// No description provided for @pickup.
  ///
  /// In en, this message translates to:
  /// **'Pickup'**
  String get pickup;

  /// No description provided for @deliveryAddress.
  ///
  /// In en, this message translates to:
  /// **'Delivery address'**
  String get deliveryAddress;

  /// No description provided for @addAddress.
  ///
  /// In en, this message translates to:
  /// **'Add address'**
  String get addAddress;

  /// No description provided for @pickupBranch.
  ///
  /// In en, this message translates to:
  /// **'Pickup branch'**
  String get pickupBranch;

  /// No description provided for @pickupSlot.
  ///
  /// In en, this message translates to:
  /// **'Pickup time'**
  String get pickupSlot;

  /// No description provided for @noSlots.
  ///
  /// In en, this message translates to:
  /// **'No pickup times on this day.'**
  String get noSlots;

  /// No description provided for @slotFull.
  ///
  /// In en, this message translates to:
  /// **'Full'**
  String get slotFull;

  /// No description provided for @slotPast.
  ///
  /// In en, this message translates to:
  /// **'Time passed'**
  String get slotPast;

  /// No description provided for @slotClosed.
  ///
  /// In en, this message translates to:
  /// **'Closed'**
  String get slotClosed;

  /// No description provided for @slotRemaining.
  ///
  /// In en, this message translates to:
  /// **'{count} left'**
  String slotRemaining(int count);

  /// No description provided for @paymentMethod.
  ///
  /// In en, this message translates to:
  /// **'Payment'**
  String get paymentMethod;

  /// No description provided for @paySadad.
  ///
  /// In en, this message translates to:
  /// **'SADAD online payment'**
  String get paySadad;

  /// No description provided for @payCod.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery'**
  String get payCod;

  /// No description provided for @payAtPickup.
  ///
  /// In en, this message translates to:
  /// **'Pay at pickup'**
  String get payAtPickup;

  /// No description provided for @paymentUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Not available for this order.'**
  String get paymentUnavailable;

  /// No description provided for @loyaltyPoints.
  ///
  /// In en, this message translates to:
  /// **'Loyalty points'**
  String get loyaltyPoints;

  /// No description provided for @usePoints.
  ///
  /// In en, this message translates to:
  /// **'Redeem points'**
  String get usePoints;

  /// No description provided for @pointsBalance.
  ///
  /// In en, this message translates to:
  /// **'Balance: {points} pts'**
  String pointsBalance(int points);

  /// No description provided for @maxRedeemable.
  ///
  /// In en, this message translates to:
  /// **'Up to {points} pts on this order'**
  String maxRedeemable(int points);

  /// No description provided for @pointsToEarn.
  ///
  /// In en, this message translates to:
  /// **'You’ll earn {points} pts'**
  String pointsToEarn(int points);

  /// No description provided for @orderSummary.
  ///
  /// In en, this message translates to:
  /// **'Order summary'**
  String get orderSummary;

  /// No description provided for @discount.
  ///
  /// In en, this message translates to:
  /// **'Discount'**
  String get discount;

  /// No description provided for @deliveryFee.
  ///
  /// In en, this message translates to:
  /// **'Delivery'**
  String get deliveryFee;

  /// No description provided for @deliveryFreeWithCode.
  ///
  /// In en, this message translates to:
  /// **'Free delivery with code {code}'**
  String deliveryFreeWithCode(String code);

  /// No description provided for @deliveryFeeWas.
  ///
  /// In en, this message translates to:
  /// **'Was {fee}'**
  String deliveryFeeWas(String fee);

  /// No description provided for @serviceFee.
  ///
  /// In en, this message translates to:
  /// **'Service fee'**
  String get serviceFee;

  /// No description provided for @codFee.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery fee'**
  String get codFee;

  /// No description provided for @bulkyDeliveryFee.
  ///
  /// In en, this message translates to:
  /// **'Extra delivery fee for bulky items'**
  String get bulkyDeliveryFee;

  /// No description provided for @bulkyDeliveryEach.
  ///
  /// In en, this message translates to:
  /// **'×{quantity} · {fee} each'**
  String bulkyDeliveryEach(int quantity, String fee);

  /// No description provided for @bulkyDeliveryOnce.
  ///
  /// In en, this message translates to:
  /// **'×{quantity} · charged once'**
  String bulkyDeliveryOnce(int quantity);

  /// No description provided for @bulkyDeliveryIncluded.
  ///
  /// In en, this message translates to:
  /// **'Already included in the delivery fee above.'**
  String get bulkyDeliveryIncluded;

  /// No description provided for @bulkyDeliveryShow.
  ///
  /// In en, this message translates to:
  /// **'Show details'**
  String get bulkyDeliveryShow;

  /// No description provided for @bulkyDeliveryHide.
  ///
  /// In en, this message translates to:
  /// **'Hide details'**
  String get bulkyDeliveryHide;

  /// No description provided for @quoteRefreshFailed.
  ///
  /// In en, this message translates to:
  /// **'Your totals couldn’t be refreshed. Please try again.'**
  String get quoteRefreshFailed;

  /// No description provided for @placingOrderWait.
  ///
  /// In en, this message translates to:
  /// **'We’re placing your order. Please wait a moment.'**
  String get placingOrderWait;

  /// No description provided for @paymentWaitBack.
  ///
  /// In en, this message translates to:
  /// **'We’re confirming your payment. Please wait a moment.'**
  String get paymentWaitBack;

  /// No description provided for @tax.
  ///
  /// In en, this message translates to:
  /// **'Tax'**
  String get tax;

  /// No description provided for @loyaltyDiscount.
  ///
  /// In en, this message translates to:
  /// **'Points redeemed'**
  String get loyaltyDiscount;

  /// No description provided for @grandTotal.
  ///
  /// In en, this message translates to:
  /// **'Total'**
  String get grandTotal;

  /// No description provided for @splitFulfillmentTitle.
  ///
  /// In en, this message translates to:
  /// **'Your order arrives in {count} parts'**
  String splitFulfillmentTitle(int count);

  /// No description provided for @splitFulfillmentMessage.
  ///
  /// In en, this message translates to:
  /// **'Items are prepared at different branches to get everything to you sooner.'**
  String get splitFulfillmentMessage;

  /// No description provided for @fulfilledFrom.
  ///
  /// In en, this message translates to:
  /// **'From {branch}'**
  String fulfilledFrom(String branch);

  /// No description provided for @etaMinutes.
  ///
  /// In en, this message translates to:
  /// **'Estimated {time}'**
  String etaMinutes(String time);

  /// No description provided for @hoursShort.
  ///
  /// In en, this message translates to:
  /// **'{hours} h'**
  String hoursShort(int hours);

  /// No description provided for @minutesShort.
  ///
  /// In en, this message translates to:
  /// **'{minutes} min'**
  String minutesShort(int minutes);

  /// No description provided for @allowSplit.
  ///
  /// In en, this message translates to:
  /// **'Allow split shipments'**
  String get allowSplit;

  /// No description provided for @allowSplitHint.
  ///
  /// In en, this message translates to:
  /// **'Receive items from multiple branches'**
  String get allowSplitHint;

  /// No description provided for @customerNotes.
  ///
  /// In en, this message translates to:
  /// **'Notes for our team'**
  String get customerNotes;

  /// No description provided for @placeOrder.
  ///
  /// In en, this message translates to:
  /// **'Place order'**
  String get placeOrder;

  /// No description provided for @quoteChangedTitle.
  ///
  /// In en, this message translates to:
  /// **'Your totals were updated'**
  String get quoteChangedTitle;

  /// No description provided for @quoteChangedMessage.
  ///
  /// In en, this message translates to:
  /// **'Prices, stock or fees changed since you started checkout. Please review the new totals.'**
  String get quoteChangedMessage;

  /// No description provided for @reviewAndConfirm.
  ///
  /// In en, this message translates to:
  /// **'Review & confirm'**
  String get reviewAndConfirm;

  /// No description provided for @previousTotal.
  ///
  /// In en, this message translates to:
  /// **'Previously {amount}'**
  String previousTotal(String amount);

  /// No description provided for @cannotPlaceOrder.
  ///
  /// In en, this message translates to:
  /// **'This order can’t be placed yet'**
  String get cannotPlaceOrder;

  /// No description provided for @orderPlaced.
  ///
  /// In en, this message translates to:
  /// **'Thank you!'**
  String get orderPlaced;

  /// No description provided for @orderPlacedMessage.
  ///
  /// In en, this message translates to:
  /// **'Order {number} is confirmed.'**
  String orderPlacedMessage(String number);

  /// No description provided for @viewOrder.
  ///
  /// In en, this message translates to:
  /// **'View order'**
  String get viewOrder;

  /// No description provided for @continueShopping.
  ///
  /// In en, this message translates to:
  /// **'Continue shopping'**
  String get continueShopping;

  /// No description provided for @selectAddressFirst.
  ///
  /// In en, this message translates to:
  /// **'Choose a delivery address'**
  String get selectAddressFirst;

  /// No description provided for @selectBranchFirst.
  ///
  /// In en, this message translates to:
  /// **'Choose a pickup branch'**
  String get selectBranchFirst;

  /// No description provided for @selectPaymentFirst.
  ///
  /// In en, this message translates to:
  /// **'Choose a payment method'**
  String get selectPaymentFirst;

  /// No description provided for @calculating.
  ///
  /// In en, this message translates to:
  /// **'Calculating…'**
  String get calculating;

  /// No description provided for @free.
  ///
  /// In en, this message translates to:
  /// **'Free'**
  String get free;

  /// No description provided for @deliveryDate.
  ///
  /// In en, this message translates to:
  /// **'Delivery date'**
  String get deliveryDate;

  /// No description provided for @paymentTitle.
  ///
  /// In en, this message translates to:
  /// **'Payment'**
  String get paymentTitle;

  /// No description provided for @paymentPending.
  ///
  /// In en, this message translates to:
  /// **'Waiting for payment confirmation…'**
  String get paymentPending;

  /// No description provided for @paymentPendingHint.
  ///
  /// In en, this message translates to:
  /// **'This can take a moment. Please don’t close the app.'**
  String get paymentPendingHint;

  /// No description provided for @paymentPaid.
  ///
  /// In en, this message translates to:
  /// **'Payment received'**
  String get paymentPaid;

  /// No description provided for @paymentFailed.
  ///
  /// In en, this message translates to:
  /// **'Payment was not completed'**
  String get paymentFailed;

  /// No description provided for @paymentExpired.
  ///
  /// In en, this message translates to:
  /// **'Payment session expired'**
  String get paymentExpired;

  /// No description provided for @paymentCancelled.
  ///
  /// In en, this message translates to:
  /// **'Payment cancelled'**
  String get paymentCancelled;

  /// No description provided for @paymentStillPending.
  ///
  /// In en, this message translates to:
  /// **'We haven’t received confirmation yet. You can check again or view your order.'**
  String get paymentStillPending;

  /// No description provided for @checkAgain.
  ///
  /// In en, this message translates to:
  /// **'Check again'**
  String get checkAgain;

  /// No description provided for @retryPayment.
  ///
  /// In en, this message translates to:
  /// **'Try payment again'**
  String get retryPayment;

  /// No description provided for @payNow.
  ///
  /// In en, this message translates to:
  /// **'Pay now'**
  String get payNow;

  /// No description provided for @openingPayment.
  ///
  /// In en, this message translates to:
  /// **'Opening secure SADAD payment…'**
  String get openingPayment;

  /// No description provided for @ordersTitle.
  ///
  /// In en, this message translates to:
  /// **'My orders'**
  String get ordersTitle;

  /// No description provided for @noOrders.
  ///
  /// In en, this message translates to:
  /// **'No orders yet'**
  String get noOrders;

  /// No description provided for @noOrdersMessage.
  ///
  /// In en, this message translates to:
  /// **'When you place an order, you can follow it here.'**
  String get noOrdersMessage;

  /// No description provided for @orderNumber.
  ///
  /// In en, this message translates to:
  /// **'Order {number}'**
  String orderNumber(String number);

  /// No description provided for @placedOn.
  ///
  /// In en, this message translates to:
  /// **'Placed {date}'**
  String placedOn(String date);

  /// No description provided for @orderItems.
  ///
  /// In en, this message translates to:
  /// **'Items'**
  String get orderItems;

  /// No description provided for @orderTimeline.
  ///
  /// In en, this message translates to:
  /// **'Progress'**
  String get orderTimeline;

  /// No description provided for @cancelOrder.
  ///
  /// In en, this message translates to:
  /// **'Cancel order'**
  String get cancelOrder;

  /// No description provided for @cancelOrderTitle.
  ///
  /// In en, this message translates to:
  /// **'Cancel this order?'**
  String get cancelOrderTitle;

  /// No description provided for @cancelReason.
  ///
  /// In en, this message translates to:
  /// **'Reason'**
  String get cancelReason;

  /// No description provided for @cancelReasonChangedMind.
  ///
  /// In en, this message translates to:
  /// **'I changed my mind'**
  String get cancelReasonChangedMind;

  /// No description provided for @cancelReasonMistake.
  ///
  /// In en, this message translates to:
  /// **'Ordered by mistake'**
  String get cancelReasonMistake;

  /// No description provided for @cancelReasonDelay.
  ///
  /// In en, this message translates to:
  /// **'Delivery takes too long'**
  String get cancelReasonDelay;

  /// No description provided for @cancelReasonPrice.
  ///
  /// In en, this message translates to:
  /// **'Found a better price'**
  String get cancelReasonPrice;

  /// No description provided for @cancelReasonOther.
  ///
  /// In en, this message translates to:
  /// **'Other'**
  String get cancelReasonOther;

  /// No description provided for @cancelDetails.
  ///
  /// In en, this message translates to:
  /// **'Tell us more (optional)'**
  String get cancelDetails;

  /// No description provided for @cancelRequested.
  ///
  /// In en, this message translates to:
  /// **'Cancellation requested — we’ll confirm shortly.'**
  String get cancelRequested;

  /// No description provided for @cancelApproved.
  ///
  /// In en, this message translates to:
  /// **'Your order has been cancelled.'**
  String get cancelApproved;

  /// No description provided for @keepOrder.
  ///
  /// In en, this message translates to:
  /// **'Keep order'**
  String get keepOrder;

  /// No description provided for @reorder.
  ///
  /// In en, this message translates to:
  /// **'Order again'**
  String get reorder;

  /// No description provided for @reorderDone.
  ///
  /// In en, this message translates to:
  /// **'Available items were added to your cart.'**
  String get reorderDone;

  /// No description provided for @reorderSkipped.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 item is no longer available.} other{{count} items are no longer available.}}'**
  String reorderSkipped(int count);

  /// No description provided for @downloadInvoice.
  ///
  /// In en, this message translates to:
  /// **'Download invoice (PDF)'**
  String get downloadInvoice;

  /// No description provided for @pickupPass.
  ///
  /// In en, this message translates to:
  /// **'Pickup pass'**
  String get pickupPass;

  /// No description provided for @pickupPassTitle.
  ///
  /// In en, this message translates to:
  /// **'Your pickup pass'**
  String get pickupPassTitle;

  /// No description provided for @pickupPassInstructions.
  ///
  /// In en, this message translates to:
  /// **'Show this code at the branch counter to collect your order.'**
  String get pickupPassInstructions;

  /// Under the short code below the pickup QR.
  ///
  /// In en, this message translates to:
  /// **'If it can\'t be scanned, give the staff member this code.'**
  String get pickupCodeHint;

  /// Screen reader label of the short code under the pickup QR; code is spelled one character at a time.
  ///
  /// In en, this message translates to:
  /// **'Pickup code: {code}'**
  String pickupCodeLabel(String code);

  /// No description provided for @passExpires.
  ///
  /// In en, this message translates to:
  /// **'Valid until {time}'**
  String passExpires(String time);

  /// No description provided for @trackDelivery.
  ///
  /// In en, this message translates to:
  /// **'Delivery tracking'**
  String get trackDelivery;

  /// No description provided for @driver.
  ///
  /// In en, this message translates to:
  /// **'Driver'**
  String get driver;

  /// No description provided for @trackingNumber.
  ///
  /// In en, this message translates to:
  /// **'Tracking number'**
  String get trackingNumber;

  /// No description provided for @deliveryProvider.
  ///
  /// In en, this message translates to:
  /// **'Carrier'**
  String get deliveryProvider;

  /// No description provided for @carrierAlBahar.
  ///
  /// In en, this message translates to:
  /// **'Al Bahar delivery'**
  String get carrierAlBahar;

  /// No description provided for @carrierCompany.
  ///
  /// In en, this message translates to:
  /// **'Delivery company'**
  String get carrierCompany;

  /// No description provided for @eta.
  ///
  /// In en, this message translates to:
  /// **'Estimated arrival'**
  String get eta;

  /// No description provided for @shipment.
  ///
  /// In en, this message translates to:
  /// **'Shipment {number}'**
  String shipment(String number);

  /// No description provided for @shippingTo.
  ///
  /// In en, this message translates to:
  /// **'Delivering to'**
  String get shippingTo;

  /// No description provided for @paymentLabel.
  ///
  /// In en, this message translates to:
  /// **'Payment'**
  String get paymentLabel;

  /// No description provided for @filterAll.
  ///
  /// In en, this message translates to:
  /// **'All'**
  String get filterAll;

  /// No description provided for @filterActive.
  ///
  /// In en, this message translates to:
  /// **'Active'**
  String get filterActive;

  /// No description provided for @filterCompleted.
  ///
  /// In en, this message translates to:
  /// **'Completed'**
  String get filterCompleted;

  /// No description provided for @filterCancelled.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get filterCancelled;

  /// No description provided for @contactSupport.
  ///
  /// In en, this message translates to:
  /// **'Get help with this order'**
  String get contactSupport;

  /// No description provided for @requestReturn.
  ///
  /// In en, this message translates to:
  /// **'Report a problem or return'**
  String get requestReturn;

  /// No description provided for @returnRequested.
  ///
  /// In en, this message translates to:
  /// **'Sent. Our team will look at it shortly.'**
  String get returnRequested;

  /// No description provided for @selectItemsToReturn.
  ///
  /// In en, this message translates to:
  /// **'Select items to return'**
  String get selectItemsToReturn;

  /// No description provided for @slotLabel.
  ///
  /// In en, this message translates to:
  /// **'{date}, {from}–{to}'**
  String slotLabel(String date, String from, String to);

  /// No description provided for @wishlistTitle.
  ///
  /// In en, this message translates to:
  /// **'Wishlist'**
  String get wishlistTitle;

  /// No description provided for @wishlistEmpty.
  ///
  /// In en, this message translates to:
  /// **'Nothing saved yet'**
  String get wishlistEmpty;

  /// No description provided for @wishlistEmptyMessage.
  ///
  /// In en, this message translates to:
  /// **'Tap the heart on any piece to keep it here.'**
  String get wishlistEmptyMessage;

  /// No description provided for @addedToWishlist.
  ///
  /// In en, this message translates to:
  /// **'Saved to your wishlist'**
  String get addedToWishlist;

  /// No description provided for @removedFromWishlist.
  ///
  /// In en, this message translates to:
  /// **'Removed from your wishlist'**
  String get removedFromWishlist;

  /// No description provided for @auctionsTitle.
  ///
  /// In en, this message translates to:
  /// **'Auctions'**
  String get auctionsTitle;

  /// No description provided for @auctionUpcoming.
  ///
  /// In en, this message translates to:
  /// **'Upcoming'**
  String get auctionUpcoming;

  /// No description provided for @auctionLive.
  ///
  /// In en, this message translates to:
  /// **'Live'**
  String get auctionLive;

  /// No description provided for @auctionCompleted.
  ///
  /// In en, this message translates to:
  /// **'Ended'**
  String get auctionCompleted;

  /// No description provided for @noAuctions.
  ///
  /// In en, this message translates to:
  /// **'No auctions here right now'**
  String get noAuctions;

  /// No description provided for @noAuctionsMessage.
  ///
  /// In en, this message translates to:
  /// **'Turn on auction notifications to hear about the next one.'**
  String get noAuctionsMessage;

  /// No description provided for @lotsCount.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 lot} other{{count} lots}}'**
  String lotsCount(int count);

  /// No description provided for @lotNumber.
  ///
  /// In en, this message translates to:
  /// **'Lot {number}'**
  String lotNumber(int number);

  /// No description provided for @currentBid.
  ///
  /// In en, this message translates to:
  /// **'Current bid'**
  String get currentBid;

  /// No description provided for @startingPrice.
  ///
  /// In en, this message translates to:
  /// **'Starting price'**
  String get startingPrice;

  /// No description provided for @minNextBid.
  ///
  /// In en, this message translates to:
  /// **'Minimum next bid'**
  String get minNextBid;

  /// No description provided for @minIncrement.
  ///
  /// In en, this message translates to:
  /// **'Increment'**
  String get minIncrement;

  /// No description provided for @buyNowPrice.
  ///
  /// In en, this message translates to:
  /// **'Buy now'**
  String get buyNowPrice;

  /// No description provided for @reserveMet.
  ///
  /// In en, this message translates to:
  /// **'Reserve met'**
  String get reserveMet;

  /// No description provided for @reserveNotMet.
  ///
  /// In en, this message translates to:
  /// **'Reserve not met'**
  String get reserveNotMet;

  /// No description provided for @bidCount.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =0{No bids} =1{1 bid} other{{count} bids}}'**
  String bidCount(int count);

  /// No description provided for @placeBid.
  ///
  /// In en, this message translates to:
  /// **'Place bid'**
  String get placeBid;

  /// No description provided for @bidAmount.
  ///
  /// In en, this message translates to:
  /// **'Your bid (QAR)'**
  String get bidAmount;

  /// No description provided for @bidPlaced.
  ///
  /// In en, this message translates to:
  /// **'Bid placed'**
  String get bidPlaced;

  /// No description provided for @bidTooLow.
  ///
  /// In en, this message translates to:
  /// **'Bid at least {amount}'**
  String bidTooLow(String amount);

  /// No description provided for @youAreLeading.
  ///
  /// In en, this message translates to:
  /// **'You’re the highest bidder'**
  String get youAreLeading;

  /// No description provided for @youWereOutbid.
  ///
  /// In en, this message translates to:
  /// **'You’ve been outbid'**
  String get youWereOutbid;

  /// No description provided for @youWon.
  ///
  /// In en, this message translates to:
  /// **'You won this lot'**
  String get youWon;

  /// No description provided for @youLost.
  ///
  /// In en, this message translates to:
  /// **'This lot went to another bidder'**
  String get youLost;

  /// No description provided for @autoBid.
  ///
  /// In en, this message translates to:
  /// **'Auto-bid'**
  String get autoBid;

  /// No description provided for @autoBidHint.
  ///
  /// In en, this message translates to:
  /// **'We’ll bid for you, one increment at a time, up to your maximum.'**
  String get autoBidHint;

  /// No description provided for @autoBidMax.
  ///
  /// In en, this message translates to:
  /// **'Maximum amount (QAR)'**
  String get autoBidMax;

  /// No description provided for @autoBidActive.
  ///
  /// In en, this message translates to:
  /// **'Auto-bid up to {amount}'**
  String autoBidActive(String amount);

  /// No description provided for @setAutoBid.
  ///
  /// In en, this message translates to:
  /// **'Set auto-bid'**
  String get setAutoBid;

  /// No description provided for @cancelAutoBid.
  ///
  /// In en, this message translates to:
  /// **'Stop auto-bid'**
  String get cancelAutoBid;

  /// No description provided for @watch.
  ///
  /// In en, this message translates to:
  /// **'Watch'**
  String get watch;

  /// No description provided for @watching.
  ///
  /// In en, this message translates to:
  /// **'Watching'**
  String get watching;

  /// No description provided for @registerToBid.
  ///
  /// In en, this message translates to:
  /// **'Register to bid'**
  String get registerToBid;

  /// No description provided for @acceptTerms.
  ///
  /// In en, this message translates to:
  /// **'I have read and accept the auction terms'**
  String get acceptTerms;

  /// No description provided for @auctionTerms.
  ///
  /// In en, this message translates to:
  /// **'Auction terms'**
  String get auctionTerms;

  /// No description provided for @registeredPaddle.
  ///
  /// In en, this message translates to:
  /// **'Registered · Paddle {paddle}'**
  String registeredPaddle(String paddle);

  /// No description provided for @registrationPending.
  ///
  /// In en, this message translates to:
  /// **'Registration pending approval'**
  String get registrationPending;

  /// No description provided for @depositRequired.
  ///
  /// In en, this message translates to:
  /// **'A refundable deposit of {amount} is required'**
  String depositRequired(String amount);

  /// No description provided for @payDeposit.
  ///
  /// In en, this message translates to:
  /// **'Pay deposit'**
  String get payDeposit;

  /// No description provided for @bidHistory.
  ///
  /// In en, this message translates to:
  /// **'Bid history'**
  String get bidHistory;

  /// No description provided for @noBids.
  ///
  /// In en, this message translates to:
  /// **'No bids yet — be the first.'**
  String get noBids;

  /// No description provided for @lotExtended.
  ///
  /// In en, this message translates to:
  /// **'Time extended'**
  String get lotExtended;

  /// No description provided for @lotEnded.
  ///
  /// In en, this message translates to:
  /// **'Bidding has ended'**
  String get lotEnded;

  /// No description provided for @lotNotStarted.
  ///
  /// In en, this message translates to:
  /// **'Bidding hasn’t started'**
  String get lotNotStarted;

  /// No description provided for @lotStatusScheduled.
  ///
  /// In en, this message translates to:
  /// **'Scheduled'**
  String get lotStatusScheduled;

  /// No description provided for @lotStatusOpen.
  ///
  /// In en, this message translates to:
  /// **'Open'**
  String get lotStatusOpen;

  /// No description provided for @lotStatusClosing.
  ///
  /// In en, this message translates to:
  /// **'Closing'**
  String get lotStatusClosing;

  /// No description provided for @lotStatusClosed.
  ///
  /// In en, this message translates to:
  /// **'Closed'**
  String get lotStatusClosed;

  /// No description provided for @lotStatusSold.
  ///
  /// In en, this message translates to:
  /// **'Sold'**
  String get lotStatusSold;

  /// No description provided for @lotStatusUnsold.
  ///
  /// In en, this message translates to:
  /// **'Unsold'**
  String get lotStatusUnsold;

  /// No description provided for @lotStatusCancelled.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get lotStatusCancelled;

  /// No description provided for @myAuctions.
  ///
  /// In en, this message translates to:
  /// **'My auctions'**
  String get myAuctions;

  /// No description provided for @myBids.
  ///
  /// In en, this message translates to:
  /// **'Bids'**
  String get myBids;

  /// No description provided for @myWatchlist.
  ///
  /// In en, this message translates to:
  /// **'Watchlist'**
  String get myWatchlist;

  /// No description provided for @myWins.
  ///
  /// In en, this message translates to:
  /// **'Wins'**
  String get myWins;

  /// No description provided for @checkoutWin.
  ///
  /// In en, this message translates to:
  /// **'Complete purchase'**
  String get checkoutWin;

  /// No description provided for @winCheckoutTitle.
  ///
  /// In en, this message translates to:
  /// **'Complete your win'**
  String get winCheckoutTitle;

  /// No description provided for @realtimeLive.
  ///
  /// In en, this message translates to:
  /// **'Live'**
  String get realtimeLive;

  /// No description provided for @realtimeReconnecting.
  ///
  /// In en, this message translates to:
  /// **'Reconnecting…'**
  String get realtimeReconnecting;

  /// No description provided for @confirmBidTitle.
  ///
  /// In en, this message translates to:
  /// **'Place this bid?'**
  String get confirmBidTitle;

  /// No description provided for @confirmBidMessage.
  ///
  /// In en, this message translates to:
  /// **'You’re bidding {amount}. Bids are binding.'**
  String confirmBidMessage(String amount);

  /// No description provided for @lots.
  ///
  /// In en, this message translates to:
  /// **'Lots'**
  String get lots;

  /// No description provided for @viewLot.
  ///
  /// In en, this message translates to:
  /// **'View lot'**
  String get viewLot;

  /// No description provided for @auctionStartsAt.
  ///
  /// In en, this message translates to:
  /// **'Starts {date}'**
  String auctionStartsAt(String date);

  /// No description provided for @auctionEndedAt.
  ///
  /// In en, this message translates to:
  /// **'Ended {date}'**
  String auctionEndedAt(String date);

  /// No description provided for @winningBid.
  ///
  /// In en, this message translates to:
  /// **'Winning bid'**
  String get winningBid;

  /// No description provided for @payBy.
  ///
  /// In en, this message translates to:
  /// **'Pay by {date}'**
  String payBy(String date);

  /// No description provided for @watchAdded.
  ///
  /// In en, this message translates to:
  /// **'Added to your watchlist'**
  String get watchAdded;

  /// No description provided for @watchRemoved.
  ///
  /// In en, this message translates to:
  /// **'Removed from your watchlist'**
  String get watchRemoved;

  /// No description provided for @notificationsTitle.
  ///
  /// In en, this message translates to:
  /// **'Notifications'**
  String get notificationsTitle;

  /// No description provided for @noNotifications.
  ///
  /// In en, this message translates to:
  /// **'You’re all caught up'**
  String get noNotifications;

  /// No description provided for @noNotificationsMessage.
  ///
  /// In en, this message translates to:
  /// **'Order updates and auction alerts will appear here.'**
  String get noNotificationsMessage;

  /// No description provided for @markAllRead.
  ///
  /// In en, this message translates to:
  /// **'Mark all read'**
  String get markAllRead;

  /// No description provided for @accountTitle.
  ///
  /// In en, this message translates to:
  /// **'Account'**
  String get accountTitle;

  /// No description provided for @guestAccountTitle.
  ///
  /// In en, this message translates to:
  /// **'Make it yours'**
  String get guestAccountTitle;

  /// No description provided for @guestAccountMessage.
  ///
  /// In en, this message translates to:
  /// **'Sign in to track orders, save favourites and join auctions.'**
  String get guestAccountMessage;

  /// No description provided for @myOrders.
  ///
  /// In en, this message translates to:
  /// **'Orders'**
  String get myOrders;

  /// No description provided for @myAddresses.
  ///
  /// In en, this message translates to:
  /// **'Addresses'**
  String get myAddresses;

  /// No description provided for @myWishlist.
  ///
  /// In en, this message translates to:
  /// **'Wishlist'**
  String get myWishlist;

  /// No description provided for @loyaltyAndReferral.
  ///
  /// In en, this message translates to:
  /// **'Rewards & referrals'**
  String get loyaltyAndReferral;

  /// No description provided for @notificationPreferences.
  ///
  /// In en, this message translates to:
  /// **'Notification preferences'**
  String get notificationPreferences;

  /// No description provided for @support.
  ///
  /// In en, this message translates to:
  /// **'Help & support'**
  String get support;

  /// No description provided for @settings.
  ///
  /// In en, this message translates to:
  /// **'Settings'**
  String get settings;

  /// No description provided for @editProfile.
  ///
  /// In en, this message translates to:
  /// **'Edit profile'**
  String get editProfile;

  /// No description provided for @profileSaved.
  ///
  /// In en, this message translates to:
  /// **'Profile updated'**
  String get profileSaved;

  /// No description provided for @dateOfBirth.
  ///
  /// In en, this message translates to:
  /// **'Date of birth'**
  String get dateOfBirth;

  /// No description provided for @gender.
  ///
  /// In en, this message translates to:
  /// **'Gender'**
  String get gender;

  /// No description provided for @male.
  ///
  /// In en, this message translates to:
  /// **'Male'**
  String get male;

  /// No description provided for @female.
  ///
  /// In en, this message translates to:
  /// **'Female'**
  String get female;

  /// No description provided for @notSpecified.
  ///
  /// In en, this message translates to:
  /// **'Not specified'**
  String get notSpecified;

  /// No description provided for @changePassword.
  ///
  /// In en, this message translates to:
  /// **'Change password'**
  String get changePassword;

  /// No description provided for @setPassword.
  ///
  /// In en, this message translates to:
  /// **'Set a password'**
  String get setPassword;

  /// No description provided for @currentPassword.
  ///
  /// In en, this message translates to:
  /// **'Current password'**
  String get currentPassword;

  /// No description provided for @passwordChanged.
  ///
  /// In en, this message translates to:
  /// **'Password updated'**
  String get passwordChanged;

  /// No description provided for @staffSignInIdentifier.
  ///
  /// In en, this message translates to:
  /// **'Email or mobile number'**
  String get staffSignInIdentifier;

  /// No description provided for @staffSignInRequired.
  ///
  /// In en, this message translates to:
  /// **'Enter your email or mobile number and your password.'**
  String get staffSignInRequired;

  /// No description provided for @staffNoAccessTitle.
  ///
  /// In en, this message translates to:
  /// **'No access to orders'**
  String get staffNoAccessTitle;

  /// No description provided for @staffNoAccessMessage.
  ///
  /// In en, this message translates to:
  /// **'Your account has no orders access in this app. Use the dashboard on a tablet or computer.'**
  String get staffNoAccessMessage;

  /// No description provided for @staffNoAccessCheckAgain.
  ///
  /// In en, this message translates to:
  /// **'Check again'**
  String get staffNoAccessCheckAgain;

  /// No description provided for @staffPwTitle.
  ///
  /// In en, this message translates to:
  /// **'Choose your own password'**
  String get staffPwTitle;

  /// No description provided for @staffPwIntro.
  ///
  /// In en, this message translates to:
  /// **'Your manager gave you a temporary password. Choose your own to continue.'**
  String get staffPwIntro;

  /// No description provided for @staffPwCurrent.
  ///
  /// In en, this message translates to:
  /// **'Temporary password'**
  String get staffPwCurrent;

  /// No description provided for @staffPwNew.
  ///
  /// In en, this message translates to:
  /// **'New password'**
  String get staffPwNew;

  /// No description provided for @staffPwRepeat.
  ///
  /// In en, this message translates to:
  /// **'Repeat new password'**
  String get staffPwRepeat;

  /// No description provided for @staffPwCurrentName.
  ///
  /// In en, this message translates to:
  /// **'temporary password'**
  String get staffPwCurrentName;

  /// No description provided for @staffPwNewName.
  ///
  /// In en, this message translates to:
  /// **'new password'**
  String get staffPwNewName;

  /// No description provided for @staffPwRepeatName.
  ///
  /// In en, this message translates to:
  /// **'repeated password'**
  String get staffPwRepeatName;

  /// No description provided for @staffPwShowField.
  ///
  /// In en, this message translates to:
  /// **'Show {field}'**
  String staffPwShowField(String field);

  /// No description provided for @staffPwHideField.
  ///
  /// In en, this message translates to:
  /// **'Hide {field}'**
  String staffPwHideField(String field);

  /// No description provided for @staffPwRulesTitle.
  ///
  /// In en, this message translates to:
  /// **'Your new password needs'**
  String get staffPwRulesTitle;

  /// No description provided for @staffPwRuleLength.
  ///
  /// In en, this message translates to:
  /// **'At least 12 characters'**
  String get staffPwRuleLength;

  /// No description provided for @staffPwRuleCase.
  ///
  /// In en, this message translates to:
  /// **'An upper case and a lower case letter'**
  String get staffPwRuleCase;

  /// No description provided for @staffPwRuleNumber.
  ///
  /// In en, this message translates to:
  /// **'A number'**
  String get staffPwRuleNumber;

  /// No description provided for @staffPwRuleDifferent.
  ///
  /// In en, this message translates to:
  /// **'Different from the temporary password'**
  String get staffPwRuleDifferent;

  /// No description provided for @staffPwSubmit.
  ///
  /// In en, this message translates to:
  /// **'Save and continue'**
  String get staffPwSubmit;

  /// No description provided for @staffPwWrongCurrent.
  ///
  /// In en, this message translates to:
  /// **'That is not the temporary password. Check the one your manager gave you.'**
  String get staffPwWrongCurrent;

  /// No description provided for @memberSince.
  ///
  /// In en, this message translates to:
  /// **'Member since {date}'**
  String memberSince(String date);

  /// No description provided for @addressesTitle.
  ///
  /// In en, this message translates to:
  /// **'Saved addresses'**
  String get addressesTitle;

  /// No description provided for @noAddresses.
  ///
  /// In en, this message translates to:
  /// **'No saved addresses'**
  String get noAddresses;

  /// No description provided for @noAddressesMessage.
  ///
  /// In en, this message translates to:
  /// **'Add an address for faster checkout.'**
  String get noAddressesMessage;

  /// No description provided for @newAddress.
  ///
  /// In en, this message translates to:
  /// **'New address'**
  String get newAddress;

  /// No description provided for @editAddress.
  ///
  /// In en, this message translates to:
  /// **'Edit address'**
  String get editAddress;

  /// No description provided for @addressLabel.
  ///
  /// In en, this message translates to:
  /// **'Label'**
  String get addressLabel;

  /// No description provided for @addressLabelHint.
  ///
  /// In en, this message translates to:
  /// **'Home, Office…'**
  String get addressLabelHint;

  /// No description provided for @recipientName.
  ///
  /// In en, this message translates to:
  /// **'Recipient name'**
  String get recipientName;

  /// No description provided for @recipientPhone.
  ///
  /// In en, this message translates to:
  /// **'Recipient mobile'**
  String get recipientPhone;

  /// No description provided for @deliveryZone.
  ///
  /// In en, this message translates to:
  /// **'Delivery zone'**
  String get deliveryZone;

  /// No description provided for @zoneNumber.
  ///
  /// In en, this message translates to:
  /// **'Zone'**
  String get zoneNumber;

  /// No description provided for @streetNumber.
  ///
  /// In en, this message translates to:
  /// **'Street'**
  String get streetNumber;

  /// No description provided for @buildingNumber.
  ///
  /// In en, this message translates to:
  /// **'Building'**
  String get buildingNumber;

  /// No description provided for @unitNumber.
  ///
  /// In en, this message translates to:
  /// **'Unit / flat'**
  String get unitNumber;

  /// No description provided for @area.
  ///
  /// In en, this message translates to:
  /// **'Area'**
  String get area;

  /// No description provided for @city.
  ///
  /// In en, this message translates to:
  /// **'City'**
  String get city;

  /// No description provided for @landmark.
  ///
  /// In en, this message translates to:
  /// **'Landmark'**
  String get landmark;

  /// No description provided for @instructions.
  ///
  /// In en, this message translates to:
  /// **'Delivery instructions'**
  String get instructions;

  /// No description provided for @pinOnMap.
  ///
  /// In en, this message translates to:
  /// **'Pin location on map'**
  String get pinOnMap;

  /// No description provided for @pinSet.
  ///
  /// In en, this message translates to:
  /// **'Location pinned'**
  String get pinSet;

  /// No description provided for @moveMapToPin.
  ///
  /// In en, this message translates to:
  /// **'Move the map to place the pin on your door'**
  String get moveMapToPin;

  /// No description provided for @confirmLocation.
  ///
  /// In en, this message translates to:
  /// **'Confirm location'**
  String get confirmLocation;

  /// No description provided for @setAsDefault.
  ///
  /// In en, this message translates to:
  /// **'Set as default'**
  String get setAsDefault;

  /// No description provided for @defaultAddress.
  ///
  /// In en, this message translates to:
  /// **'Default'**
  String get defaultAddress;

  /// No description provided for @deleteAddressConfirm.
  ///
  /// In en, this message translates to:
  /// **'Delete this address?'**
  String get deleteAddressConfirm;

  /// No description provided for @addressSaved.
  ///
  /// In en, this message translates to:
  /// **'Address saved'**
  String get addressSaved;

  /// No description provided for @addressRequirement.
  ///
  /// In en, this message translates to:
  /// **'Enter zone, street and building numbers — or pin your location on the map.'**
  String get addressRequirement;

  /// No description provided for @useCurrentLocation.
  ///
  /// In en, this message translates to:
  /// **'Use current location'**
  String get useCurrentLocation;

  /// No description provided for @saveAddress.
  ///
  /// In en, this message translates to:
  /// **'Save address'**
  String get saveAddress;

  /// No description provided for @qatarAddressHint.
  ///
  /// In en, this message translates to:
  /// **'Find these numbers on the blue plate by your door.'**
  String get qatarAddressHint;

  /// No description provided for @channelPush.
  ///
  /// In en, this message translates to:
  /// **'Push'**
  String get channelPush;

  /// No description provided for @channelSms.
  ///
  /// In en, this message translates to:
  /// **'SMS'**
  String get channelSms;

  /// No description provided for @channelWhatsapp.
  ///
  /// In en, this message translates to:
  /// **'WhatsApp'**
  String get channelWhatsapp;

  /// No description provided for @channelEmail.
  ///
  /// In en, this message translates to:
  /// **'Email'**
  String get channelEmail;

  /// No description provided for @categoryTransactional.
  ///
  /// In en, this message translates to:
  /// **'Orders & account'**
  String get categoryTransactional;

  /// No description provided for @categoryTransactionalDesc.
  ///
  /// In en, this message translates to:
  /// **'Order, payment, delivery and security updates'**
  String get categoryTransactionalDesc;

  /// No description provided for @categoryMarketing.
  ///
  /// In en, this message translates to:
  /// **'Offers & inspiration'**
  String get categoryMarketing;

  /// No description provided for @categoryMarketingDesc.
  ///
  /// In en, this message translates to:
  /// **'New collections, promotions and events'**
  String get categoryMarketingDesc;

  /// No description provided for @categoryAuction.
  ///
  /// In en, this message translates to:
  /// **'Auctions'**
  String get categoryAuction;

  /// No description provided for @categoryAuctionDesc.
  ///
  /// In en, this message translates to:
  /// **'Outbid alerts, wins and upcoming auctions'**
  String get categoryAuctionDesc;

  /// No description provided for @prefsSaved.
  ///
  /// In en, this message translates to:
  /// **'Preferences saved'**
  String get prefsSaved;

  /// No description provided for @transactionalNote.
  ///
  /// In en, this message translates to:
  /// **'Some essential order messages are always sent.'**
  String get transactionalNote;

  /// No description provided for @loyaltyTitle.
  ///
  /// In en, this message translates to:
  /// **'Rewards'**
  String get loyaltyTitle;

  /// No description provided for @pointsUnit.
  ///
  /// In en, this message translates to:
  /// **'{points} pts'**
  String pointsUnit(int points);

  /// No description provided for @tierLabel.
  ///
  /// In en, this message translates to:
  /// **'{tier} member'**
  String tierLabel(String tier);

  /// No description provided for @pointsWorth.
  ///
  /// In en, this message translates to:
  /// **'Worth {value}'**
  String pointsWorth(String value);

  /// No description provided for @lifetimeEarned.
  ///
  /// In en, this message translates to:
  /// **'Lifetime earned: {points} pts'**
  String lifetimeEarned(int points);

  /// No description provided for @loyaltyHistory.
  ///
  /// In en, this message translates to:
  /// **'Points activity'**
  String get loyaltyHistory;

  /// No description provided for @noLoyaltyHistory.
  ///
  /// In en, this message translates to:
  /// **'Earn points with every purchase.'**
  String get noLoyaltyHistory;

  /// No description provided for @pointsExpire.
  ///
  /// In en, this message translates to:
  /// **'Expires {date}'**
  String pointsExpire(String date);

  /// No description provided for @referralTitle.
  ///
  /// In en, this message translates to:
  /// **'Invite friends'**
  String get referralTitle;

  /// No description provided for @referralBody.
  ///
  /// In en, this message translates to:
  /// **'Share your code. When friends shop, you both earn rewards.'**
  String get referralBody;

  /// No description provided for @yourCode.
  ///
  /// In en, this message translates to:
  /// **'Your code'**
  String get yourCode;

  /// No description provided for @shareReferral.
  ///
  /// In en, this message translates to:
  /// **'Share invite'**
  String get shareReferral;

  /// No description provided for @referralShareText.
  ///
  /// In en, this message translates to:
  /// **'Discover Al Bahar Home & Living. Use my code {code}: {url}'**
  String referralShareText(String code, String url);

  /// No description provided for @inviteHowTitle.
  ///
  /// In en, this message translates to:
  /// **'How it works'**
  String get inviteHowTitle;

  /// No description provided for @inviteStep1.
  ///
  /// In en, this message translates to:
  /// **'Share your code or link with a friend.'**
  String get inviteStep1;

  /// No description provided for @inviteStep2.
  ///
  /// In en, this message translates to:
  /// **'Your friend signs up and places a first order.'**
  String get inviteStep2;

  /// No description provided for @inviteStep3.
  ///
  /// In en, this message translates to:
  /// **'You get your reward once that order is completed.'**
  String get inviteStep3;

  /// No description provided for @inviteYourReward.
  ///
  /// In en, this message translates to:
  /// **'Your reward'**
  String get inviteYourReward;

  /// No description provided for @inviteFriendReward.
  ///
  /// In en, this message translates to:
  /// **'Your friend gets'**
  String get inviteFriendReward;

  /// No description provided for @inviteFriendsTitle.
  ///
  /// In en, this message translates to:
  /// **'Your friends'**
  String get inviteFriendsTitle;

  /// No description provided for @inviteNoFriends.
  ///
  /// In en, this message translates to:
  /// **'No friends yet. Share your code to get started.'**
  String get inviteNoFriends;

  /// No description provided for @inviteStatusPending.
  ///
  /// In en, this message translates to:
  /// **'Waiting for first order'**
  String get inviteStatusPending;

  /// No description provided for @inviteStatusRewarded.
  ///
  /// In en, this message translates to:
  /// **'Reward earned'**
  String get inviteStatusRewarded;

  /// No description provided for @inviteStatusClosed.
  ///
  /// In en, this message translates to:
  /// **'Not eligible'**
  String get inviteStatusClosed;

  /// No description provided for @inviteEarned.
  ///
  /// In en, this message translates to:
  /// **'Earned'**
  String get inviteEarned;

  /// No description provided for @inviteWaiting.
  ///
  /// In en, this message translates to:
  /// **'Waiting'**
  String get inviteWaiting;

  /// No description provided for @inviteCardBody.
  ///
  /// In en, this message translates to:
  /// **'Share the app and earn a reward for every friend who orders.'**
  String get inviteCardBody;

  /// No description provided for @inviteOpen.
  ///
  /// In en, this message translates to:
  /// **'Invite friends'**
  String get inviteOpen;

  /// No description provided for @inviteMinOrder.
  ///
  /// In en, this message translates to:
  /// **'First order of {amount} or more.'**
  String inviteMinOrder(String amount);

  /// No description provided for @inviteCodeSemantics.
  ///
  /// In en, this message translates to:
  /// **'Your invite code {code}'**
  String inviteCodeSemantics(String code);

  /// No description provided for @referredCount.
  ///
  /// In en, this message translates to:
  /// **'Friends joined'**
  String get referredCount;

  /// No description provided for @rewardedCount.
  ///
  /// In en, this message translates to:
  /// **'Rewards earned'**
  String get rewardedCount;

  /// No description provided for @writeReviewTitle.
  ///
  /// In en, this message translates to:
  /// **'Your review'**
  String get writeReviewTitle;

  /// No description provided for @yourRating.
  ///
  /// In en, this message translates to:
  /// **'How would you rate it?'**
  String get yourRating;

  /// No description provided for @reviewTitleLabel.
  ///
  /// In en, this message translates to:
  /// **'Headline'**
  String get reviewTitleLabel;

  /// No description provided for @reviewBodyLabel.
  ///
  /// In en, this message translates to:
  /// **'Tell others about it'**
  String get reviewBodyLabel;

  /// No description provided for @addPhotos.
  ///
  /// In en, this message translates to:
  /// **'Add photos'**
  String get addPhotos;

  /// No description provided for @maxPhotos.
  ///
  /// In en, this message translates to:
  /// **'Up to {count} photos'**
  String maxPhotos(int count);

  /// No description provided for @submitReview.
  ///
  /// In en, this message translates to:
  /// **'Submit review'**
  String get submitReview;

  /// No description provided for @reviewSubmitted.
  ///
  /// In en, this message translates to:
  /// **'Thank you! Your review will appear once approved.'**
  String get reviewSubmitted;

  /// No description provided for @ratingRequired.
  ///
  /// In en, this message translates to:
  /// **'Please choose a rating.'**
  String get ratingRequired;

  /// No description provided for @removePhoto.
  ///
  /// In en, this message translates to:
  /// **'Remove photo'**
  String get removePhoto;

  /// No description provided for @fromCamera.
  ///
  /// In en, this message translates to:
  /// **'Camera'**
  String get fromCamera;

  /// No description provided for @fromGallery.
  ///
  /// In en, this message translates to:
  /// **'Photo library'**
  String get fromGallery;

  /// No description provided for @starLabel.
  ///
  /// In en, this message translates to:
  /// **'{count} stars'**
  String starLabel(int count);

  /// No description provided for @supportTitle.
  ///
  /// In en, this message translates to:
  /// **'Help & support'**
  String get supportTitle;

  /// No description provided for @newTicket.
  ///
  /// In en, this message translates to:
  /// **'New request'**
  String get newTicket;

  /// No description provided for @noTickets.
  ///
  /// In en, this message translates to:
  /// **'No support requests'**
  String get noTickets;

  /// No description provided for @noTicketsMessage.
  ///
  /// In en, this message translates to:
  /// **'Need a hand? Our team replies in Arabic and English.'**
  String get noTicketsMessage;

  /// No description provided for @ticketCategory.
  ///
  /// In en, this message translates to:
  /// **'Topic'**
  String get ticketCategory;

  /// No description provided for @ticketCategoryOrder.
  ///
  /// In en, this message translates to:
  /// **'An order'**
  String get ticketCategoryOrder;

  /// No description provided for @ticketCategoryPayment.
  ///
  /// In en, this message translates to:
  /// **'Payment or refund'**
  String get ticketCategoryPayment;

  /// No description provided for @ticketCategoryDelivery.
  ///
  /// In en, this message translates to:
  /// **'Delivery or pickup'**
  String get ticketCategoryDelivery;

  /// No description provided for @ticketCategoryProduct.
  ///
  /// In en, this message translates to:
  /// **'A product'**
  String get ticketCategoryProduct;

  /// No description provided for @ticketCategoryAuction.
  ///
  /// In en, this message translates to:
  /// **'Auctions'**
  String get ticketCategoryAuction;

  /// No description provided for @ticketCategoryAccount.
  ///
  /// In en, this message translates to:
  /// **'My account'**
  String get ticketCategoryAccount;

  /// No description provided for @ticketCategoryOther.
  ///
  /// In en, this message translates to:
  /// **'Something else'**
  String get ticketCategoryOther;

  /// No description provided for @ticketSubject.
  ///
  /// In en, this message translates to:
  /// **'Subject'**
  String get ticketSubject;

  /// No description provided for @ticketMessage.
  ///
  /// In en, this message translates to:
  /// **'How can we help?'**
  String get ticketMessage;

  /// No description provided for @relatedOrder.
  ///
  /// In en, this message translates to:
  /// **'Related order'**
  String get relatedOrder;

  /// No description provided for @noRelatedOrder.
  ///
  /// In en, this message translates to:
  /// **'None'**
  String get noRelatedOrder;

  /// No description provided for @ticketCreated.
  ///
  /// In en, this message translates to:
  /// **'Request sent. We’ll reply here.'**
  String get ticketCreated;

  /// No description provided for @typeMessage.
  ///
  /// In en, this message translates to:
  /// **'Write a message…'**
  String get typeMessage;

  /// No description provided for @send.
  ///
  /// In en, this message translates to:
  /// **'Send'**
  String get send;

  /// No description provided for @ticketStatusOpen.
  ///
  /// In en, this message translates to:
  /// **'Open'**
  String get ticketStatusOpen;

  /// No description provided for @ticketStatusPending.
  ///
  /// In en, this message translates to:
  /// **'Awaiting reply'**
  String get ticketStatusPending;

  /// No description provided for @ticketStatusResolved.
  ///
  /// In en, this message translates to:
  /// **'Resolved'**
  String get ticketStatusResolved;

  /// No description provided for @ticketStatusClosed.
  ///
  /// In en, this message translates to:
  /// **'Closed'**
  String get ticketStatusClosed;

  /// No description provided for @supportTeam.
  ///
  /// In en, this message translates to:
  /// **'Al Bahar support'**
  String get supportTeam;

  /// No description provided for @you.
  ///
  /// In en, this message translates to:
  /// **'You'**
  String get you;

  /// No description provided for @settingsTitle.
  ///
  /// In en, this message translates to:
  /// **'Settings'**
  String get settingsTitle;

  /// No description provided for @language.
  ///
  /// In en, this message translates to:
  /// **'Language'**
  String get language;

  /// No description provided for @appearance.
  ///
  /// In en, this message translates to:
  /// **'Appearance'**
  String get appearance;

  /// No description provided for @themeSystem.
  ///
  /// In en, this message translates to:
  /// **'System'**
  String get themeSystem;

  /// No description provided for @themeLight.
  ///
  /// In en, this message translates to:
  /// **'Light'**
  String get themeLight;

  /// No description provided for @themeDark.
  ///
  /// In en, this message translates to:
  /// **'Dark'**
  String get themeDark;

  /// No description provided for @legal.
  ///
  /// In en, this message translates to:
  /// **'About & legal'**
  String get legal;

  /// No description provided for @termsOfService.
  ///
  /// In en, this message translates to:
  /// **'Terms of service'**
  String get termsOfService;

  /// No description provided for @privacyPolicy.
  ///
  /// In en, this message translates to:
  /// **'Privacy policy'**
  String get privacyPolicy;

  /// No description provided for @aboutUs.
  ///
  /// In en, this message translates to:
  /// **'About Al Bahar'**
  String get aboutUs;

  /// No description provided for @faq.
  ///
  /// In en, this message translates to:
  /// **'FAQ'**
  String get faq;

  /// No description provided for @returnsPolicy.
  ///
  /// In en, this message translates to:
  /// **'Returns policy'**
  String get returnsPolicy;

  /// No description provided for @contactUs.
  ///
  /// In en, this message translates to:
  /// **'Contact us'**
  String get contactUs;

  /// No description provided for @appVersion.
  ///
  /// In en, this message translates to:
  /// **'Version {version}'**
  String appVersion(String version);

  /// No description provided for @privacy.
  ///
  /// In en, this message translates to:
  /// **'Privacy'**
  String get privacy;

  /// No description provided for @deleteAccount.
  ///
  /// In en, this message translates to:
  /// **'Delete account'**
  String get deleteAccount;

  /// No description provided for @deleteAccountTitle.
  ///
  /// In en, this message translates to:
  /// **'Delete your account?'**
  String get deleteAccountTitle;

  /// No description provided for @deleteAccountWarning.
  ///
  /// In en, this message translates to:
  /// **'Your account will be scheduled for deletion after a 14-day grace period. Your personal data will then be anonymised; order and invoice records required by law are retained. You can cancel any time before then.'**
  String get deleteAccountWarning;

  /// No description provided for @deleteAccountReason.
  ///
  /// In en, this message translates to:
  /// **'Why are you leaving? (optional)'**
  String get deleteAccountReason;

  /// No description provided for @deleteAccountTypeToConfirm.
  ///
  /// In en, this message translates to:
  /// **'Type {word} to confirm'**
  String deleteAccountTypeToConfirm(String word);

  /// No description provided for @deleteWord.
  ///
  /// In en, this message translates to:
  /// **'DELETE'**
  String get deleteWord;

  /// No description provided for @deleteAccountRequested.
  ///
  /// In en, this message translates to:
  /// **'Deletion scheduled for {date}'**
  String deleteAccountRequested(String date);

  /// No description provided for @cancelDeletion.
  ///
  /// In en, this message translates to:
  /// **'Cancel deletion'**
  String get cancelDeletion;

  /// No description provided for @deletionCancelled.
  ///
  /// In en, this message translates to:
  /// **'Your account will not be deleted.'**
  String get deletionCancelled;

  /// No description provided for @logoutConfirm.
  ///
  /// In en, this message translates to:
  /// **'Sign out of Al Bahar on this device?'**
  String get logoutConfirm;

  /// No description provided for @logoutAllDevices.
  ///
  /// In en, this message translates to:
  /// **'Sign out of all devices'**
  String get logoutAllDevices;

  /// No description provided for @marketingConsentToggle.
  ///
  /// In en, this message translates to:
  /// **'Marketing messages'**
  String get marketingConsentToggle;

  /// No description provided for @paymentStatusPending.
  ///
  /// In en, this message translates to:
  /// **'Pending'**
  String get paymentStatusPending;

  /// No description provided for @paymentStatusPaid.
  ///
  /// In en, this message translates to:
  /// **'Paid'**
  String get paymentStatusPaid;

  /// No description provided for @paymentStatusFailed.
  ///
  /// In en, this message translates to:
  /// **'Failed'**
  String get paymentStatusFailed;

  /// No description provided for @paymentStatusRefunded.
  ///
  /// In en, this message translates to:
  /// **'Refunded'**
  String get paymentStatusRefunded;

  /// No description provided for @paymentMethodLabel.
  ///
  /// In en, this message translates to:
  /// **'{method}'**
  String paymentMethodLabel(String method);

  /// No description provided for @deliverySlotTitle.
  ///
  /// In en, this message translates to:
  /// **'Delivery time'**
  String get deliverySlotTitle;

  /// No description provided for @deliverySlotMoreDates.
  ///
  /// In en, this message translates to:
  /// **'More dates'**
  String get deliverySlotMoreDates;

  /// No description provided for @deliverySlotNoDates.
  ///
  /// In en, this message translates to:
  /// **'No delivery times in the next 7 days. Try “More dates”.'**
  String get deliverySlotNoDates;

  /// No description provided for @deliverySlotNoSlotsDay.
  ///
  /// In en, this message translates to:
  /// **'No delivery times on this day.'**
  String get deliverySlotNoSlotsDay;

  /// No description provided for @deliverySlotRequiredHint.
  ///
  /// In en, this message translates to:
  /// **'Choose a delivery time to place your order'**
  String get deliverySlotRequiredHint;

  /// No description provided for @deliverySlotRequiredError.
  ///
  /// In en, this message translates to:
  /// **'Please choose a delivery time for this order.'**
  String get deliverySlotRequiredError;

  /// No description provided for @deliverySlotUnavailableError.
  ///
  /// In en, this message translates to:
  /// **'That delivery time is no longer available. Please choose another.'**
  String get deliverySlotUnavailableError;

  /// No description provided for @deliverySlotSummary.
  ///
  /// In en, this message translates to:
  /// **'Delivery: {date}, {from} – {to}'**
  String deliverySlotSummary(String date, String from, String to);

  /// No description provided for @pickupSlotUnavailableError.
  ///
  /// In en, this message translates to:
  /// **'That pickup time is no longer available. Please choose another.'**
  String get pickupSlotUnavailableError;

  /// No description provided for @slotEarliestBadge.
  ///
  /// In en, this message translates to:
  /// **'Earliest available'**
  String get slotEarliestBadge;

  /// No description provided for @slotAutoHint.
  ///
  /// In en, this message translates to:
  /// **'We chose the earliest time for you. Tap another time to change it.'**
  String get slotAutoHint;

  /// No description provided for @slotReplacedNotice.
  ///
  /// In en, this message translates to:
  /// **'That time just became unavailable, so we chose the next earliest. Tap another time to change it.'**
  String get slotReplacedNotice;

  /// No description provided for @slotsEmptyTitleDelivery.
  ///
  /// In en, this message translates to:
  /// **'No delivery times are open right now'**
  String get slotsEmptyTitleDelivery;

  /// No description provided for @slotsEmptyBodyDelivery.
  ///
  /// In en, this message translates to:
  /// **'Delivery times open up to two weeks ahead and none are free yet. Check again soon, choose store pickup, or contact us.'**
  String get slotsEmptyBodyDelivery;

  /// No description provided for @slotsEmptyTitlePickup.
  ///
  /// In en, this message translates to:
  /// **'No pickup times are open right now'**
  String get slotsEmptyTitlePickup;

  /// No description provided for @slotsEmptyBodyPickup.
  ///
  /// In en, this message translates to:
  /// **'This branch has no free pickup time in the next two weeks. Try another branch, choose delivery, or contact us.'**
  String get slotsEmptyBodyPickup;

  /// No description provided for @slotsCheckAgain.
  ///
  /// In en, this message translates to:
  /// **'Check again'**
  String get slotsCheckAgain;

  /// No description provided for @slotsSwitchToPickup.
  ///
  /// In en, this message translates to:
  /// **'Choose pickup instead'**
  String get slotsSwitchToPickup;

  /// No description provided for @slotsSwitchToDelivery.
  ///
  /// In en, this message translates to:
  /// **'Choose delivery instead'**
  String get slotsSwitchToDelivery;

  /// No description provided for @pickupSlotSummary.
  ///
  /// In en, this message translates to:
  /// **'Pickup: {date}, {from} – {to}'**
  String pickupSlotSummary(String date, String from, String to);

  /// No description provided for @alternatePhoneLabel.
  ///
  /// In en, this message translates to:
  /// **'Alternative phone number'**
  String get alternatePhoneLabel;

  /// No description provided for @alternatePhoneHelper.
  ///
  /// In en, this message translates to:
  /// **'So the driver can reach you if your main number isn’t answered.'**
  String get alternatePhoneHelper;

  /// No description provided for @alternatePhoneNone.
  ///
  /// In en, this message translates to:
  /// **'I don’t have another number'**
  String get alternatePhoneNone;

  /// No description provided for @alternatePhoneRequiredHint.
  ///
  /// In en, this message translates to:
  /// **'Add an alternative number, or tick “I don’t have another number”'**
  String get alternatePhoneRequiredHint;

  /// No description provided for @alternatePhoneInvalid.
  ///
  /// In en, this message translates to:
  /// **'Enter a valid Qatar mobile number: 8 digits starting with 3, 5, 6 or 7.'**
  String get alternatePhoneInvalid;

  /// No description provided for @alternatePhoneSame.
  ///
  /// In en, this message translates to:
  /// **'This is your main number. Enter a different one.'**
  String get alternatePhoneSame;

  /// No description provided for @alternatePhoneProfileHelper.
  ///
  /// In en, this message translates to:
  /// **'The driver may call this number if your main number isn’t answered. Leave it empty if you have none.'**
  String get alternatePhoneProfileHelper;

  /// No description provided for @alternatePhoneSavedNote.
  ///
  /// In en, this message translates to:
  /// **'Saved in your profile for your next order.'**
  String get alternatePhoneSavedNote;

  /// No description provided for @coloursTitle.
  ///
  /// In en, this message translates to:
  /// **'Colours'**
  String get coloursTitle;

  /// No description provided for @coloursHint.
  ///
  /// In en, this message translates to:
  /// **'Choose how many of each colour'**
  String get coloursHint;

  /// No description provided for @addItemsToBag.
  ///
  /// In en, this message translates to:
  /// **'Add {count} to bag'**
  String addItemsToBag(int count);

  /// No description provided for @colourOutOfStock.
  ///
  /// In en, this message translates to:
  /// **'Out of stock'**
  String get colourOutOfStock;

  /// No description provided for @pickAtLeastOne.
  ///
  /// In en, this message translates to:
  /// **'Pick a quantity for at least one colour'**
  String get pickAtLeastOne;

  /// No description provided for @didYouMean.
  ///
  /// In en, this message translates to:
  /// **'Did you mean “{term}”?'**
  String didYouMean(String term);

  /// No description provided for @searchSeeAll.
  ///
  /// In en, this message translates to:
  /// **'See all results for “{term}”'**
  String searchSeeAll(String term);

  /// No description provided for @buyAgainTitle.
  ///
  /// In en, this message translates to:
  /// **'Buy again'**
  String get buyAgainTitle;

  /// No description provided for @buyAgainAdd.
  ///
  /// In en, this message translates to:
  /// **'Add'**
  String get buyAgainAdd;

  /// No description provided for @buyAgainBought.
  ///
  /// In en, this message translates to:
  /// **'Bought {count} times'**
  String buyAgainBought(int count);

  /// No description provided for @chooseOptions.
  ///
  /// In en, this message translates to:
  /// **'Choose options'**
  String get chooseOptions;

  /// No description provided for @orderStepPlaced.
  ///
  /// In en, this message translates to:
  /// **'Placed'**
  String get orderStepPlaced;

  /// No description provided for @orderStepPreparing.
  ///
  /// In en, this message translates to:
  /// **'Preparing'**
  String get orderStepPreparing;

  /// No description provided for @orderStepReady.
  ///
  /// In en, this message translates to:
  /// **'Ready'**
  String get orderStepReady;

  /// No description provided for @orderStepOnTheWay.
  ///
  /// In en, this message translates to:
  /// **'On the way'**
  String get orderStepOnTheWay;

  /// No description provided for @orderStepDone.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get orderStepDone;

  /// No description provided for @orderLivePendingPayment.
  ///
  /// In en, this message translates to:
  /// **'Waiting for payment'**
  String get orderLivePendingPayment;

  /// No description provided for @orderLiveConfirmed.
  ///
  /// In en, this message translates to:
  /// **'Order confirmed'**
  String get orderLiveConfirmed;

  /// No description provided for @orderLivePreparing.
  ///
  /// In en, this message translates to:
  /// **'We are preparing your order'**
  String get orderLivePreparing;

  /// No description provided for @orderLiveOnTheWay.
  ///
  /// In en, this message translates to:
  /// **'Your order is on the way'**
  String get orderLiveOnTheWay;

  /// No description provided for @orderLiveReady.
  ///
  /// In en, this message translates to:
  /// **'Ready for pickup'**
  String get orderLiveReady;

  /// No description provided for @orderNumberLabel.
  ///
  /// In en, this message translates to:
  /// **'Order {number}'**
  String orderNumberLabel(String number);

  /// No description provided for @orderMoreCount.
  ///
  /// In en, this message translates to:
  /// **'+{count} more'**
  String orderMoreCount(int count);

  /// No description provided for @trackOrder.
  ///
  /// In en, this message translates to:
  /// **'Track order'**
  String get trackOrder;

  /// No description provided for @trackTitle.
  ///
  /// In en, this message translates to:
  /// **'Live tracking'**
  String get trackTitle;

  /// No description provided for @trackDriverOnWay.
  ///
  /// In en, this message translates to:
  /// **'Your driver is on the way'**
  String get trackDriverOnWay;

  /// No description provided for @trackWaiting.
  ///
  /// In en, this message translates to:
  /// **'Your driver will appear here once the order is picked up'**
  String get trackWaiting;

  /// No description provided for @trackYou.
  ///
  /// In en, this message translates to:
  /// **'Delivery address'**
  String get trackYou;

  /// No description provided for @trackBranch.
  ///
  /// In en, this message translates to:
  /// **'Branch'**
  String get trackBranch;

  /// No description provided for @trackUpdated.
  ///
  /// In en, this message translates to:
  /// **'Updated live'**
  String get trackUpdated;

  /// No description provided for @freshTaglineHome.
  ///
  /// In en, this message translates to:
  /// **'What are we stocking up on today?'**
  String get freshTaglineHome;

  /// No description provided for @freshTaglineCart.
  ///
  /// In en, this message translates to:
  /// **'Review your items before checkout.'**
  String get freshTaglineCart;

  /// No description provided for @freshTaglineWishlist.
  ///
  /// In en, this message translates to:
  /// **'Things you love, saved for later.'**
  String get freshTaglineWishlist;

  /// No description provided for @freshTaglineOrders.
  ///
  /// In en, this message translates to:
  /// **'Track every order in one place.'**
  String get freshTaglineOrders;

  /// No description provided for @freshTaglineOrder.
  ///
  /// In en, this message translates to:
  /// **'Everything about this order.'**
  String get freshTaglineOrder;

  /// No description provided for @freshTaglineTrack.
  ///
  /// In en, this message translates to:
  /// **'Follow your delivery step by step.'**
  String get freshTaglineTrack;

  /// No description provided for @freshTaglineAccount.
  ///
  /// In en, this message translates to:
  /// **'Your details, addresses and preferences.'**
  String get freshTaglineAccount;

  /// No description provided for @freshTaglineCategories.
  ///
  /// In en, this message translates to:
  /// **'Everything for your home, aisle by aisle.'**
  String get freshTaglineCategories;

  /// No description provided for @freshTaglineSearch.
  ///
  /// In en, this message translates to:
  /// **'Search the whole store.'**
  String get freshTaglineSearch;

  /// No description provided for @freshBestSellers.
  ///
  /// In en, this message translates to:
  /// **'Best sellers'**
  String get freshBestSellers;

  /// No description provided for @freshNewArrivals.
  ///
  /// In en, this message translates to:
  /// **'New arrivals'**
  String get freshNewArrivals;

  /// No description provided for @discardChangesTitle.
  ///
  /// In en, this message translates to:
  /// **'Discard changes?'**
  String get discardChangesTitle;

  /// No description provided for @discardChangesMessage.
  ///
  /// In en, this message translates to:
  /// **'You have unsaved changes. If you leave now they will be lost.'**
  String get discardChangesMessage;

  /// No description provided for @discard.
  ///
  /// In en, this message translates to:
  /// **'Discard'**
  String get discard;

  /// No description provided for @keepEditing.
  ///
  /// In en, this message translates to:
  /// **'Keep editing'**
  String get keepEditing;

  /// No description provided for @showPassword.
  ///
  /// In en, this message translates to:
  /// **'Show password'**
  String get showPassword;

  /// No description provided for @hidePassword.
  ///
  /// In en, this message translates to:
  /// **'Hide password'**
  String get hidePassword;

  /// No description provided for @otpIncomplete.
  ///
  /// In en, this message translates to:
  /// **'Enter the full code from your message.'**
  String get otpIncomplete;

  /// No description provided for @minLengthError.
  ///
  /// In en, this message translates to:
  /// **'Please write at least {count} characters.'**
  String minLengthError(String count);

  /// No description provided for @ticketCategoryReturn.
  ///
  /// In en, this message translates to:
  /// **'Return'**
  String get ticketCategoryReturn;

  /// No description provided for @enterValidAmount.
  ///
  /// In en, this message translates to:
  /// **'Enter a valid amount.'**
  String get enterValidAmount;

  /// No description provided for @mapSemantics.
  ///
  /// In en, this message translates to:
  /// **'Map'**
  String get mapSemantics;

  /// No description provided for @mapRecenter.
  ///
  /// In en, this message translates to:
  /// **'Show everything'**
  String get mapRecenter;

  /// No description provided for @mapFollow.
  ///
  /// In en, this message translates to:
  /// **'Follow live position'**
  String get mapFollow;

  /// No description provided for @mapCompass.
  ///
  /// In en, this message translates to:
  /// **'Turn the map back to north'**
  String get mapCompass;

  /// No description provided for @mapZoomIn.
  ///
  /// In en, this message translates to:
  /// **'Zoom in'**
  String get mapZoomIn;

  /// No description provided for @mapZoomOut.
  ///
  /// In en, this message translates to:
  /// **'Zoom out'**
  String get mapZoomOut;

  /// No description provided for @mapMyLocation.
  ///
  /// In en, this message translates to:
  /// **'My location'**
  String get mapMyLocation;

  /// No description provided for @mapYouAreHere.
  ///
  /// In en, this message translates to:
  /// **'You are here'**
  String get mapYouAreHere;

  /// No description provided for @mapTilesUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Map tiles unavailable'**
  String get mapTilesUnavailable;

  /// No description provided for @mapAttributionTitle.
  ///
  /// In en, this message translates to:
  /// **'Map data'**
  String get mapAttributionTitle;

  /// No description provided for @mapOpenLink.
  ///
  /// In en, this message translates to:
  /// **'Open {label}'**
  String mapOpenLink(String label);

  /// No description provided for @mapDistanceM.
  ///
  /// In en, this message translates to:
  /// **'{count} m'**
  String mapDistanceM(int count);

  /// No description provided for @mapDistanceKm.
  ///
  /// In en, this message translates to:
  /// **'{value} km'**
  String mapDistanceKm(String value);

  /// No description provided for @mapJustNow.
  ///
  /// In en, this message translates to:
  /// **'just now'**
  String get mapJustNow;

  /// No description provided for @mapMinutesAgo.
  ///
  /// In en, this message translates to:
  /// **'{count} min ago'**
  String mapMinutesAgo(int count);

  /// No description provided for @mapHoursAgo.
  ///
  /// In en, this message translates to:
  /// **'{count} h ago'**
  String mapHoursAgo(int count);

  /// No description provided for @mapLastSeen.
  ///
  /// In en, this message translates to:
  /// **'Last seen {ago}'**
  String mapLastSeen(String ago);

  /// No description provided for @mapCluster.
  ///
  /// In en, this message translates to:
  /// **'{count} drivers close together. Tap to zoom in.'**
  String mapCluster(int count);

  /// No description provided for @mapStatusMoving.
  ///
  /// In en, this message translates to:
  /// **'Moving'**
  String get mapStatusMoving;

  /// No description provided for @mapStatusIdle.
  ///
  /// In en, this message translates to:
  /// **'Waiting'**
  String get mapStatusIdle;

  /// No description provided for @mapStatusOffline.
  ///
  /// In en, this message translates to:
  /// **'Offline'**
  String get mapStatusOffline;

  /// No description provided for @mapDriverSemantics.
  ///
  /// In en, this message translates to:
  /// **'{name}, {status}'**
  String mapDriverSemantics(String name, String status);

  /// No description provided for @mapNavigateWith.
  ///
  /// In en, this message translates to:
  /// **'Navigate with'**
  String get mapNavigateWith;

  /// No description provided for @trackMapSemantics.
  ///
  /// In en, this message translates to:
  /// **'Live map of your delivery'**
  String get trackMapSemantics;

  /// No description provided for @trackDriverNamed.
  ///
  /// In en, this message translates to:
  /// **'{name} is on the way'**
  String trackDriverNamed(String name);

  /// No description provided for @trackEta.
  ///
  /// In en, this message translates to:
  /// **'Arriving in ~{minutes} min'**
  String trackEta(int minutes);

  /// No description provided for @trackEtaSoon.
  ///
  /// In en, this message translates to:
  /// **'Arriving any moment'**
  String get trackEtaSoon;

  /// No description provided for @trackAway.
  ///
  /// In en, this message translates to:
  /// **'{distance} away'**
  String trackAway(String distance);

  /// No description provided for @trackCall.
  ///
  /// In en, this message translates to:
  /// **'Call driver'**
  String get trackCall;

  /// No description provided for @trackNumberCopied.
  ///
  /// In en, this message translates to:
  /// **'Phone number copied'**
  String get trackNumberCopied;

  /// No description provided for @trackPickupTitle.
  ///
  /// In en, this message translates to:
  /// **'Your driver is collecting your order'**
  String get trackPickupTitle;

  /// No description provided for @trackPickupBody.
  ///
  /// In en, this message translates to:
  /// **'Picking it up from {branch}.'**
  String trackPickupBody(String branch);

  /// No description provided for @trackPickupBodyPlain.
  ///
  /// In en, this message translates to:
  /// **'Picking it up from the branch.'**
  String get trackPickupBodyPlain;

  /// No description provided for @trackNotAssignedTitle.
  ///
  /// In en, this message translates to:
  /// **'We are getting your order ready'**
  String get trackNotAssignedTitle;

  /// No description provided for @trackDeliveredTitle.
  ///
  /// In en, this message translates to:
  /// **'Delivered'**
  String get trackDeliveredTitle;

  /// No description provided for @trackDeliveredAt.
  ///
  /// In en, this message translates to:
  /// **'Delivered at {time}'**
  String trackDeliveredAt(String time);

  /// No description provided for @trackDeliveredBody.
  ///
  /// In en, this message translates to:
  /// **'Thank you for shopping with Al Bahar. The map is paused.'**
  String get trackDeliveredBody;

  /// No description provided for @trackClosedTitle.
  ///
  /// In en, this message translates to:
  /// **'Nothing to follow'**
  String get trackClosedTitle;

  /// No description provided for @trackClosedBody.
  ///
  /// In en, this message translates to:
  /// **'This order is no longer being delivered.'**
  String get trackClosedBody;

  /// No description provided for @trackLocating.
  ///
  /// In en, this message translates to:
  /// **'Waiting for your driver\'s location…'**
  String get trackLocating;

  /// No description provided for @trackOffline.
  ///
  /// In en, this message translates to:
  /// **'You are offline. Showing the last known position.'**
  String get trackOffline;

  /// No description provided for @trackLive.
  ///
  /// In en, this message translates to:
  /// **'Live'**
  String get trackLive;

  /// No description provided for @trackReconnecting.
  ///
  /// In en, this message translates to:
  /// **'Reconnecting…'**
  String get trackReconnecting;

  /// No description provided for @trackOfflineShort.
  ///
  /// In en, this message translates to:
  /// **'Offline'**
  String get trackOfflineShort;

  /// No description provided for @trackStepsShow.
  ///
  /// In en, this message translates to:
  /// **'Order status'**
  String get trackStepsShow;

  /// No description provided for @trackStepsHide.
  ///
  /// In en, this message translates to:
  /// **'Hide order status'**
  String get trackStepsHide;

  /// No description provided for @trackStepConfirmed.
  ///
  /// In en, this message translates to:
  /// **'Order confirmed'**
  String get trackStepConfirmed;

  /// No description provided for @trackStepPreparing.
  ///
  /// In en, this message translates to:
  /// **'Being prepared'**
  String get trackStepPreparing;

  /// No description provided for @trackStepOnTheWay.
  ///
  /// In en, this message translates to:
  /// **'On the way'**
  String get trackStepOnTheWay;

  /// No description provided for @trackStepDelivered.
  ///
  /// In en, this message translates to:
  /// **'Delivered'**
  String get trackStepDelivered;

  /// No description provided for @trackStepDone.
  ///
  /// In en, this message translates to:
  /// **'done'**
  String get trackStepDone;

  /// No description provided for @trackStepCurrent.
  ///
  /// In en, this message translates to:
  /// **'current step'**
  String get trackStepCurrent;

  /// No description provided for @trackStepPending.
  ///
  /// In en, this message translates to:
  /// **'not yet'**
  String get trackStepPending;

  /// No description provided for @trackUnavailableTitle.
  ///
  /// In en, this message translates to:
  /// **'Live tracking is unavailable'**
  String get trackUnavailableTitle;

  /// No description provided for @trackUnavailableBody.
  ///
  /// In en, this message translates to:
  /// **'We cannot show your driver right now. You will still be notified when your order arrives.'**
  String get trackUnavailableBody;

  /// No description provided for @pinOutsideQatar.
  ///
  /// In en, this message translates to:
  /// **'This spot is outside Qatar. Move the map to your address.'**
  String get pinOutsideQatar;

  /// No description provided for @pinLocateForever.
  ///
  /// In en, this message translates to:
  /// **'Location access is turned off for this app. Open settings to allow it.'**
  String get pinLocateForever;

  /// No description provided for @pinLocateServiceOff.
  ///
  /// In en, this message translates to:
  /// **'Turn on location (GPS) on your phone to use it here.'**
  String get pinLocateServiceOff;

  /// No description provided for @pinLocateFailed.
  ///
  /// In en, this message translates to:
  /// **'We could not find your location. Move the map to your address instead.'**
  String get pinLocateFailed;

  /// No description provided for @pinTapToChange.
  ///
  /// In en, this message translates to:
  /// **'Tap to move the pin'**
  String get pinTapToChange;

  /// No description provided for @pinInvalid.
  ///
  /// In en, this message translates to:
  /// **'Choose a valid spot on the map.'**
  String get pinInvalid;

  /// No description provided for @pinCenterSemantics.
  ///
  /// In en, this message translates to:
  /// **'Pin position. Move the map to change it.'**
  String get pinCenterSemantics;

  /// No description provided for @liveOrderStatusPlaced.
  ///
  /// In en, this message translates to:
  /// **'Your order has been placed'**
  String get liveOrderStatusPlaced;

  /// No description provided for @liveOrderStatusPreparing.
  ///
  /// In en, this message translates to:
  /// **'We are preparing your order'**
  String get liveOrderStatusPreparing;

  /// No description provided for @liveOrderStatusOnTheWay.
  ///
  /// In en, this message translates to:
  /// **'Your order is on the way'**
  String get liveOrderStatusOnTheWay;

  /// No description provided for @liveOrderStatusReady.
  ///
  /// In en, this message translates to:
  /// **'Your order is ready for pickup'**
  String get liveOrderStatusReady;

  /// No description provided for @liveOrderStatusDelivered.
  ///
  /// In en, this message translates to:
  /// **'Your order has been delivered'**
  String get liveOrderStatusDelivered;

  /// No description provided for @liveOrderStatusCollected.
  ///
  /// In en, this message translates to:
  /// **'Thanks for picking up your order'**
  String get liveOrderStatusCollected;

  /// No description provided for @liveOrderStatusCancelled.
  ///
  /// In en, this message translates to:
  /// **'Your order was cancelled'**
  String get liveOrderStatusCancelled;

  /// No description provided for @liveOrderStatusFailed.
  ///
  /// In en, this message translates to:
  /// **'We could not deliver your order'**
  String get liveOrderStatusFailed;

  /// No description provided for @liveOrderHeadlineNumber.
  ///
  /// In en, this message translates to:
  /// **'Order #{number}'**
  String liveOrderHeadlineNumber(String number);

  /// No description provided for @liveOrderHeadlineDelivered.
  ///
  /// In en, this message translates to:
  /// **'Delivered at {time}'**
  String liveOrderHeadlineDelivered(String time);

  /// No description provided for @liveOrderHeadlineCollected.
  ///
  /// In en, this message translates to:
  /// **'Collected at {time}'**
  String liveOrderHeadlineCollected(String time);

  /// No description provided for @liveOrderHeadlineCancelled.
  ///
  /// In en, this message translates to:
  /// **'Order cancelled'**
  String get liveOrderHeadlineCancelled;

  /// No description provided for @liveOrderHeadlineFailed.
  ///
  /// In en, this message translates to:
  /// **'Delivery failed'**
  String get liveOrderHeadlineFailed;

  /// No description provided for @liveOrderArrivesAt.
  ///
  /// In en, this message translates to:
  /// **'Arrives at {time}'**
  String liveOrderArrivesAt(String time);

  /// No description provided for @liveOrderArrivesBetween.
  ///
  /// In en, this message translates to:
  /// **'Arrives at {start} – {end}'**
  String liveOrderArrivesBetween(String start, String end);

  /// No description provided for @liveOrderStagePlaced.
  ///
  /// In en, this message translates to:
  /// **'Placed'**
  String get liveOrderStagePlaced;

  /// No description provided for @liveOrderStagePreparing.
  ///
  /// In en, this message translates to:
  /// **'Preparing'**
  String get liveOrderStagePreparing;

  /// No description provided for @liveOrderStageOnTheWay.
  ///
  /// In en, this message translates to:
  /// **'On the way'**
  String get liveOrderStageOnTheWay;

  /// No description provided for @liveOrderStageReady.
  ///
  /// In en, this message translates to:
  /// **'Ready'**
  String get liveOrderStageReady;

  /// No description provided for @liveOrderStageDelivered.
  ///
  /// In en, this message translates to:
  /// **'Delivered'**
  String get liveOrderStageDelivered;

  /// No description provided for @liveOrderStageCollected.
  ///
  /// In en, this message translates to:
  /// **'Collected'**
  String get liveOrderStageCollected;

  /// No description provided for @liveOrderPermissionTitle.
  ///
  /// In en, this message translates to:
  /// **'Follow your order live'**
  String get liveOrderPermissionTitle;

  /// No description provided for @liveOrderPermissionBody.
  ///
  /// In en, this message translates to:
  /// **'Turn on notifications to see your order status and arrival time right on your lock screen.'**
  String get liveOrderPermissionBody;

  /// No description provided for @liveOrderPermissionAllow.
  ///
  /// In en, this message translates to:
  /// **'Allow notifications'**
  String get liveOrderPermissionAllow;

  /// No description provided for @liveOrderPermissionLater.
  ///
  /// In en, this message translates to:
  /// **'Not now'**
  String get liveOrderPermissionLater;

  /// No description provided for @liveOrderPermissionBlockedTitle.
  ///
  /// In en, this message translates to:
  /// **'Notifications are off'**
  String get liveOrderPermissionBlockedTitle;

  /// No description provided for @liveOrderPermissionBlockedBody.
  ///
  /// In en, this message translates to:
  /// **'Turn them on in settings to follow your order live.'**
  String get liveOrderPermissionBlockedBody;

  /// No description provided for @notificationAskTitle.
  ///
  /// In en, this message translates to:
  /// **'Stay updated on your orders and offers'**
  String get notificationAskTitle;

  /// No description provided for @notificationAskBody.
  ///
  /// In en, this message translates to:
  /// **'Turn on notifications to get order updates, delivery news and offers right on this phone.'**
  String get notificationAskBody;

  /// No description provided for @notificationAskBlockedBody.
  ///
  /// In en, this message translates to:
  /// **'Turn them on in settings to get order updates, delivery news and offers.'**
  String get notificationAskBlockedBody;

  /// No description provided for @notificationStatusTitle.
  ///
  /// In en, this message translates to:
  /// **'Notifications are off on this phone'**
  String get notificationStatusTitle;

  /// No description provided for @notificationStatusNotAsked.
  ///
  /// In en, this message translates to:
  /// **'You have not allowed notifications yet, so order updates and offers will not show up as alerts here. Your notifications inside the app still work.'**
  String get notificationStatusNotAsked;

  /// No description provided for @notificationStatusBlocked.
  ///
  /// In en, this message translates to:
  /// **'Alerts are switched off in this phone\'s settings, so order updates and offers will not show up here. Your notifications inside the app still work.'**
  String get notificationStatusBlocked;

  /// No description provided for @notificationStatusAllow.
  ///
  /// In en, this message translates to:
  /// **'Turn on notifications'**
  String get notificationStatusAllow;

  /// No description provided for @quickView.
  ///
  /// In en, this message translates to:
  /// **'Quick view'**
  String get quickView;

  /// No description provided for @quickViewOf.
  ///
  /// In en, this message translates to:
  /// **'Quick view: {name}'**
  String quickViewOf(String name);

  /// No description provided for @viewFullDetails.
  ///
  /// In en, this message translates to:
  /// **'View full details'**
  String get viewFullDetails;

  /// No description provided for @openFullPage.
  ///
  /// In en, this message translates to:
  /// **'Open full page'**
  String get openFullPage;

  /// No description provided for @showResultsCount.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{Show 1 result} other{Show {count} results}}'**
  String showResultsCount(int count);

  /// No description provided for @savedToast.
  ///
  /// In en, this message translates to:
  /// **'Saved'**
  String get savedToast;

  /// No description provided for @keepShopping.
  ///
  /// In en, this message translates to:
  /// **'Keep shopping'**
  String get keepShopping;

  /// No description provided for @scanTitle.
  ///
  /// In en, this message translates to:
  /// **'Scan to add'**
  String get scanTitle;

  /// No description provided for @scanHint.
  ///
  /// In en, this message translates to:
  /// **'Point the camera at a product barcode or QR code.'**
  String get scanHint;

  /// No description provided for @scanLooking.
  ///
  /// In en, this message translates to:
  /// **'Looking for this product…'**
  String get scanLooking;

  /// No description provided for @scanClose.
  ///
  /// In en, this message translates to:
  /// **'Close scanner'**
  String get scanClose;

  /// No description provided for @scanTorchOn.
  ///
  /// In en, this message translates to:
  /// **'Turn the light on'**
  String get scanTorchOn;

  /// No description provided for @scanTorchOff.
  ///
  /// In en, this message translates to:
  /// **'Turn the light off'**
  String get scanTorchOff;

  /// No description provided for @scanEnterCode.
  ///
  /// In en, this message translates to:
  /// **'Enter a code manually'**
  String get scanEnterCode;

  /// No description provided for @scanManualTitle.
  ///
  /// In en, this message translates to:
  /// **'Enter a code'**
  String get scanManualTitle;

  /// No description provided for @scanManualHint.
  ///
  /// In en, this message translates to:
  /// **'Type the number under the barcode, or the product code.'**
  String get scanManualHint;

  /// No description provided for @scanManualLabel.
  ///
  /// In en, this message translates to:
  /// **'Barcode or product code'**
  String get scanManualLabel;

  /// No description provided for @scanManualAdd.
  ///
  /// In en, this message translates to:
  /// **'Find and add'**
  String get scanManualAdd;

  /// No description provided for @scanManualEmpty.
  ///
  /// In en, this message translates to:
  /// **'Type a code first.'**
  String get scanManualEmpty;

  /// No description provided for @scanUndo.
  ///
  /// In en, this message translates to:
  /// **'Undo'**
  String get scanUndo;

  /// No description provided for @scanRemoved.
  ///
  /// In en, this message translates to:
  /// **'Taken out of your cart'**
  String get scanRemoved;

  /// No description provided for @scanKeepScanning.
  ///
  /// In en, this message translates to:
  /// **'Keep scanning'**
  String get scanKeepScanning;

  /// No description provided for @scanNotFoundTitle.
  ///
  /// In en, this message translates to:
  /// **'We couldn\'t find this product'**
  String get scanNotFoundTitle;

  /// No description provided for @scanNotFoundMessage.
  ///
  /// In en, this message translates to:
  /// **'Try again or search by name.'**
  String get scanNotFoundMessage;

  /// No description provided for @scanSearchByName.
  ///
  /// In en, this message translates to:
  /// **'Search by name'**
  String get scanSearchByName;

  /// No description provided for @scanOutOfStockTitle.
  ///
  /// In en, this message translates to:
  /// **'Out of stock'**
  String get scanOutOfStockTitle;

  /// No description provided for @scanOutOfStockMessage.
  ///
  /// In en, this message translates to:
  /// **'{name} is out of stock right now.'**
  String scanOutOfStockMessage(String name);

  /// No description provided for @scanUnavailableTitle.
  ///
  /// In en, this message translates to:
  /// **'Not available here'**
  String get scanUnavailableTitle;

  /// No description provided for @scanUnavailableMessage.
  ///
  /// In en, this message translates to:
  /// **'{name} isn\'t sold at your branch.'**
  String scanUnavailableMessage(String name);

  /// No description provided for @scanLimitTitle.
  ///
  /// In en, this message translates to:
  /// **'That\'s all we have'**
  String get scanLimitTitle;

  /// No description provided for @scanLimitMessage.
  ///
  /// In en, this message translates to:
  /// **'{max, plural, =1{Only 1 is available, and it is already in your cart.} other{Only {max} are available, and they are already in your cart.}}'**
  String scanLimitMessage(int max);

  /// No description provided for @scanChoiceTitle.
  ///
  /// In en, this message translates to:
  /// **'Choose an option'**
  String get scanChoiceTitle;

  /// No description provided for @scanChoiceMessage.
  ///
  /// In en, this message translates to:
  /// **'{name} comes in more than one option.'**
  String scanChoiceMessage(String name);

  /// No description provided for @scanChoiceAction.
  ///
  /// In en, this message translates to:
  /// **'Choose option'**
  String get scanChoiceAction;

  /// No description provided for @scanOfflineTitle.
  ///
  /// In en, this message translates to:
  /// **'You\'re offline'**
  String get scanOfflineTitle;

  /// No description provided for @scanOfflineMessage.
  ///
  /// In en, this message translates to:
  /// **'Scanning needs a connection. Nothing was added.'**
  String get scanOfflineMessage;

  /// No description provided for @scanSignInTitle.
  ///
  /// In en, this message translates to:
  /// **'Sign in to add this'**
  String get scanSignInTitle;

  /// No description provided for @scanSignInMessage.
  ///
  /// In en, this message translates to:
  /// **'{name} was found. Sign in to put it in your cart.'**
  String scanSignInMessage(String name);

  /// No description provided for @scanFailedTitle.
  ///
  /// In en, this message translates to:
  /// **'We couldn\'t add this'**
  String get scanFailedTitle;

  /// No description provided for @scanPermissionTitle.
  ///
  /// In en, this message translates to:
  /// **'Camera access is off'**
  String get scanPermissionTitle;

  /// No description provided for @scanPermissionMessage.
  ///
  /// In en, this message translates to:
  /// **'Allow the camera in Settings to scan barcodes, or type the code instead.'**
  String get scanPermissionMessage;

  /// No description provided for @scanCameraUnavailableTitle.
  ///
  /// In en, this message translates to:
  /// **'The camera isn\'t available'**
  String get scanCameraUnavailableTitle;

  /// No description provided for @scanCameraUnavailableMessage.
  ///
  /// In en, this message translates to:
  /// **'You can still add a product by typing its code or searching by name.'**
  String get scanCameraUnavailableMessage;

  /// No description provided for @scanCameraStarting.
  ///
  /// In en, this message translates to:
  /// **'Starting the camera…'**
  String get scanCameraStarting;

  /// No description provided for @scanAddedAnnouncement.
  ///
  /// In en, this message translates to:
  /// **'{name} added to your cart'**
  String scanAddedAnnouncement(String name);

  /// No description provided for @scanWindowLabel.
  ///
  /// In en, this message translates to:
  /// **'Scanner view. Hold a barcode inside the frame.'**
  String get scanWindowLabel;

  /// No description provided for @scanToAddSubtitle.
  ///
  /// In en, this message translates to:
  /// **'Add items by scanning their barcode.'**
  String get scanToAddSubtitle;

  /// No description provided for @navScan.
  ///
  /// In en, this message translates to:
  /// **'Scan'**
  String get navScan;

  /// No description provided for @navDeals.
  ///
  /// In en, this message translates to:
  /// **'Deals'**
  String get navDeals;

  /// No description provided for @dealsTitle.
  ///
  /// In en, this message translates to:
  /// **'Deals'**
  String get dealsTitle;

  /// No description provided for @dealsLiveSection.
  ///
  /// In en, this message translates to:
  /// **'On sale now'**
  String get dealsLiveSection;

  /// No description provided for @dealsUpcomingSection.
  ///
  /// In en, this message translates to:
  /// **'Upcoming'**
  String get dealsUpcomingSection;

  /// No description provided for @dealsEmptyTitle.
  ///
  /// In en, this message translates to:
  /// **'No deals right now'**
  String get dealsEmptyTitle;

  /// No description provided for @dealsEmptyMessage.
  ///
  /// In en, this message translates to:
  /// **'New deals drop often. Check back soon.'**
  String get dealsEmptyMessage;

  /// No description provided for @dealsBrowseShop.
  ///
  /// In en, this message translates to:
  /// **'Browse the shop'**
  String get dealsBrowseShop;

  /// No description provided for @dealsSeeProducts.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{See the product} other{See all {count} products}}'**
  String dealsSeeProducts(int count);

  /// No description provided for @dealEndedTitle.
  ///
  /// In en, this message translates to:
  /// **'This deal has ended'**
  String get dealEndedTitle;

  /// No description provided for @dealEndedMessage.
  ///
  /// In en, this message translates to:
  /// **'Have a look at the deals on sale now.'**
  String get dealEndedMessage;

  /// No description provided for @dealsSeeCurrent.
  ///
  /// In en, this message translates to:
  /// **'See current deals'**
  String get dealsSeeCurrent;

  /// No description provided for @dealNoProducts.
  ///
  /// In en, this message translates to:
  /// **'The products of this deal will appear here.'**
  String get dealNoProducts;

  /// No description provided for @dealLimitPerOrder.
  ///
  /// In en, this message translates to:
  /// **'Limit {count} per order'**
  String dealLimitPerOrder(int count);

  /// No description provided for @dealLimitPerCustomer.
  ///
  /// In en, this message translates to:
  /// **'Limit {count} per customer'**
  String dealLimitPerCustomer(int count);

  /// No description provided for @dealEndsIn.
  ///
  /// In en, this message translates to:
  /// **'Ends in'**
  String get dealEndsIn;

  /// No description provided for @dealStartsIn.
  ///
  /// In en, this message translates to:
  /// **'Starts in'**
  String get dealStartsIn;

  /// No description provided for @dealShopCta.
  ///
  /// In en, this message translates to:
  /// **'Shop the deal'**
  String get dealShopCta;

  /// No description provided for @dealSoldOutNotice.
  ///
  /// In en, this message translates to:
  /// **'This deal is sold out'**
  String get dealSoldOutNotice;

  /// No description provided for @dealEnded.
  ///
  /// In en, this message translates to:
  /// **'Deal ended'**
  String get dealEnded;

  /// No description provided for @dealUnitDays.
  ///
  /// In en, this message translates to:
  /// **'Days'**
  String get dealUnitDays;

  /// No description provided for @dealUnitHours.
  ///
  /// In en, this message translates to:
  /// **'Hours'**
  String get dealUnitHours;

  /// No description provided for @dealUnitMinutes.
  ///
  /// In en, this message translates to:
  /// **'Mins'**
  String get dealUnitMinutes;

  /// No description provided for @dealUnitSeconds.
  ///
  /// In en, this message translates to:
  /// **'Secs'**
  String get dealUnitSeconds;

  /// No description provided for @dealShortDays.
  ///
  /// In en, this message translates to:
  /// **'d'**
  String get dealShortDays;

  /// No description provided for @dealShortHours.
  ///
  /// In en, this message translates to:
  /// **'h'**
  String get dealShortHours;

  /// No description provided for @dealShortMinutes.
  ///
  /// In en, this message translates to:
  /// **'m'**
  String get dealShortMinutes;

  /// No description provided for @dealShortSeconds.
  ///
  /// In en, this message translates to:
  /// **'s'**
  String get dealShortSeconds;

  /// No description provided for @dealSpokenDays.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 day} other{{count} days}}'**
  String dealSpokenDays(int count);

  /// No description provided for @dealSpokenHours.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 hour} other{{count} hours}}'**
  String dealSpokenHours(int count);

  /// No description provided for @dealSpokenMinutes.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 minute} other{{count} minutes}}'**
  String dealSpokenMinutes(int count);

  /// No description provided for @dealSpokenLessThanMinute.
  ///
  /// In en, this message translates to:
  /// **'less than a minute'**
  String get dealSpokenLessThanMinute;

  /// No description provided for @dealSpokenSeparator.
  ///
  /// In en, this message translates to:
  /// **', '**
  String get dealSpokenSeparator;

  /// No description provided for @dealOffSpoken.
  ///
  /// In en, this message translates to:
  /// **'{percent}% off'**
  String dealOffSpoken(int percent);

  /// No description provided for @dealYourLimit.
  ///
  /// In en, this message translates to:
  /// **'You reached your limit for this deal'**
  String get dealYourLimit;

  /// No description provided for @dealYourLimitHint.
  ///
  /// In en, this message translates to:
  /// **'The regular price applies to this product.'**
  String get dealYourLimitHint;

  /// No description provided for @dealCustomerRemaining.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{You can buy 1 more at the deal price} other{You can buy {count} more at the deal price}}'**
  String dealCustomerRemaining(int count);

  /// No description provided for @dealSavingsRow.
  ///
  /// In en, this message translates to:
  /// **'Deal savings'**
  String get dealSavingsRow;

  /// No description provided for @dealPriceOn.
  ///
  /// In en, this message translates to:
  /// **'Deal price on {deal} of {total}'**
  String dealPriceOn(int deal, int total);

  /// No description provided for @dealPriceOnAll.
  ///
  /// In en, this message translates to:
  /// **'Deal price on all {total}'**
  String dealPriceOnAll(int total);

  /// No description provided for @dealNoteLimitOrder.
  ///
  /// In en, this message translates to:
  /// **'limit {count} per order'**
  String dealNoteLimitOrder(int count);

  /// No description provided for @dealNoteLimitOrderReached.
  ///
  /// In en, this message translates to:
  /// **'per-order limit reached'**
  String get dealNoteLimitOrderReached;

  /// No description provided for @dealNoteLimitCustomer.
  ///
  /// In en, this message translates to:
  /// **'your account limit is reached'**
  String get dealNoteLimitCustomer;

  /// No description provided for @dealNoteSoldOut.
  ///
  /// In en, this message translates to:
  /// **'deal sold out'**
  String get dealNoteSoldOut;

  /// No description provided for @dealNoteEnded.
  ///
  /// In en, this message translates to:
  /// **'deal ended'**
  String get dealNoteEnded;

  /// No description provided for @dealChangedBanner.
  ///
  /// In en, this message translates to:
  /// **'A deal changed, your total was updated'**
  String get dealChangedBanner;

  /// No description provided for @dealSavedEach.
  ///
  /// In en, this message translates to:
  /// **'saved {amount} each'**
  String dealSavedEach(String amount);

  /// No description provided for @switchLanguageTo.
  ///
  /// In en, this message translates to:
  /// **'Switch language to {language}'**
  String switchLanguageTo(String language);

  /// No description provided for @onboardingArtLabel1.
  ///
  /// In en, this message translates to:
  /// **'Illustration of the Doha skyline at dusk, with a traditional dhow on the water'**
  String get onboardingArtLabel1;

  /// No description provided for @onboardingArtLabel2.
  ///
  /// In en, this message translates to:
  /// **'Illustration of a map of Qatar with branch pins and a delivery route to a home'**
  String get onboardingArtLabel2;

  /// No description provided for @onboardingArtLabel3.
  ///
  /// In en, this message translates to:
  /// **'Illustration of a majlis with a coffee dallah, sadu cushions and an auction gavel'**
  String get onboardingArtLabel3;

  /// No description provided for @invoiceNotReady.
  ///
  /// In en, this message translates to:
  /// **'Your invoice is ready once the order is paid.'**
  String get invoiceNotReady;

  /// No description provided for @invoiceFailed.
  ///
  /// In en, this message translates to:
  /// **'We couldn’t prepare your invoice. Please try again.'**
  String get invoiceFailed;

  /// No description provided for @invoiceSaved.
  ///
  /// In en, this message translates to:
  /// **'Invoice downloaded.'**
  String get invoiceSaved;

  /// No description provided for @returnsUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Returns aren’t available for this order right now.'**
  String get returnsUnavailable;

  /// No description provided for @orderUpdatedTitle.
  ///
  /// In en, this message translates to:
  /// **'Your order was updated by the branch'**
  String get orderUpdatedTitle;

  /// No description provided for @orderUpdatedReasonOutOfStock.
  ///
  /// In en, this message translates to:
  /// **'Some items ran out of stock at the branch.'**
  String get orderUpdatedReasonOutOfStock;

  /// No description provided for @orderUpdatedReasonNotFound.
  ///
  /// In en, this message translates to:
  /// **'The branch couldn’t find some of your items.'**
  String get orderUpdatedReasonNotFound;

  /// No description provided for @orderUpdatedReasonDamaged.
  ///
  /// In en, this message translates to:
  /// **'Some items were found damaged.'**
  String get orderUpdatedReasonDamaged;

  /// No description provided for @orderUpdatedReasonQuality.
  ///
  /// In en, this message translates to:
  /// **'Some items didn’t pass the branch’s quality check.'**
  String get orderUpdatedReasonQuality;

  /// No description provided for @orderUpdatedReasonOther.
  ///
  /// In en, this message translates to:
  /// **'The branch had to change some of your items.'**
  String get orderUpdatedReasonOther;

  /// No description provided for @orderUpdatedNote.
  ///
  /// In en, this message translates to:
  /// **'Note from the branch: “{note}”'**
  String orderUpdatedNote(String note);

  /// No description provided for @orderUpdatedWhatChanged.
  ///
  /// In en, this message translates to:
  /// **'What changed'**
  String get orderUpdatedWhatChanged;

  /// No description provided for @orderUpdatedLineReduced.
  ///
  /// In en, this message translates to:
  /// **'{name}: reduced from {from} to {to}'**
  String orderUpdatedLineReduced(String name, int from, int to);

  /// No description provided for @orderUpdatedLineRemoved.
  ///
  /// In en, this message translates to:
  /// **'{name} was removed'**
  String orderUpdatedLineRemoved(String name);

  /// No description provided for @orderUpdatedLineReplaced.
  ///
  /// In en, this message translates to:
  /// **'{name} was replaced by {replacement}'**
  String orderUpdatedLineReplaced(String name, String replacement);

  /// No description provided for @orderUpdatedLineReplacedPlain.
  ///
  /// In en, this message translates to:
  /// **'{name} was replaced'**
  String orderUpdatedLineReplacedPlain(String name);

  /// No description provided for @orderUpdatedNewTotal.
  ///
  /// In en, this message translates to:
  /// **'New total'**
  String get orderUpdatedNewTotal;

  /// No description provided for @orderUpdatedBefore.
  ///
  /// In en, this message translates to:
  /// **'Before: {amount}'**
  String orderUpdatedBefore(String amount);

  /// No description provided for @orderUpdatedInvoice.
  ///
  /// In en, this message translates to:
  /// **'Your invoice was updated too.'**
  String get orderUpdatedInvoice;

  /// No description provided for @orderUpdatedRevision.
  ///
  /// In en, this message translates to:
  /// **'Update {number}'**
  String orderUpdatedRevision(int number);

  /// No description provided for @orderUpdatedCancelled.
  ///
  /// In en, this message translates to:
  /// **'Every item was unavailable, so the order was cancelled.'**
  String get orderUpdatedCancelled;

  /// No description provided for @orderItemNotAvailable.
  ///
  /// In en, this message translates to:
  /// **'Not available'**
  String get orderItemNotAvailable;

  /// No description provided for @orderItemReplacedBy.
  ///
  /// In en, this message translates to:
  /// **'Replaced by {name}'**
  String orderItemReplacedBy(String name);

  /// No description provided for @orderItemReplacement.
  ///
  /// In en, this message translates to:
  /// **'Replacement'**
  String get orderItemReplacement;

  /// No description provided for @orderItemReplaces.
  ///
  /// In en, this message translates to:
  /// **'Replaces {name}'**
  String orderItemReplaces(String name);

  /// No description provided for @orderItemReducedFrom.
  ///
  /// In en, this message translates to:
  /// **'Reduced from {count}'**
  String orderItemReducedFrom(int count);

  /// No description provided for @orderUpdatedChip.
  ///
  /// In en, this message translates to:
  /// **'Updated'**
  String get orderUpdatedChip;

  /// No description provided for @downloadUpdatedInvoice.
  ///
  /// In en, this message translates to:
  /// **'Download updated invoice (PDF)'**
  String get downloadUpdatedInvoice;

  /// No description provided for @homeBannerPosition.
  ///
  /// In en, this message translates to:
  /// **'Banner {position} of {total}'**
  String homeBannerPosition(int position, int total);

  /// No description provided for @homeLinkOpenFailed.
  ///
  /// In en, this message translates to:
  /// **'We couldn’t open this link.'**
  String get homeLinkOpenFailed;

  /// No description provided for @paymentReasonCodMax.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery is available up to {max}. Your basket is {total}.'**
  String paymentReasonCodMax(String max, String total);

  /// No description provided for @paymentReasonCodMin.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery is available from {min}. Your basket is {total}.'**
  String paymentReasonCodMin(String min, String total);

  /// No description provided for @paymentReasonCodOutside.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery is not available for an order of this size.'**
  String get paymentReasonCodOutside;

  /// No description provided for @paymentReasonOnlineDown.
  ///
  /// In en, this message translates to:
  /// **'Online payment is not available right now. Please try again in a little while.'**
  String get paymentReasonOnlineDown;

  /// No description provided for @paymentReasonDeliveryOnly.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery is only for orders we bring to your door.'**
  String get paymentReasonDeliveryOnly;

  /// No description provided for @paymentReasonPickupOnly.
  ///
  /// In en, this message translates to:
  /// **'Pay at pickup is only for orders you collect from the branch.'**
  String get paymentReasonPickupOnly;

  /// No description provided for @paymentReasonNotInArea.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery is not offered for your delivery area.'**
  String get paymentReasonNotInArea;

  /// No description provided for @paymentReasonNotAtBranch.
  ///
  /// In en, this message translates to:
  /// **'This branch does not take payment at pickup.'**
  String get paymentReasonNotAtBranch;

  /// No description provided for @payNoneTitle.
  ///
  /// In en, this message translates to:
  /// **'Let’s find a way to pay for this order'**
  String get payNoneTitle;

  /// No description provided for @payNoneText.
  ///
  /// In en, this message translates to:
  /// **'None of the payment options fits this order right now. Your basket is safe, and here are easy ways to continue.'**
  String get payNoneText;

  /// No description provided for @payNoneCollect.
  ///
  /// In en, this message translates to:
  /// **'Collect from {branch} and pay there'**
  String payNoneCollect(String branch);

  /// No description provided for @payNoneCall.
  ///
  /// In en, this message translates to:
  /// **'Call the branch'**
  String get payNoneCall;

  /// No description provided for @payNoneShare.
  ///
  /// In en, this message translates to:
  /// **'Share this basket'**
  String get payNoneShare;

  /// No description provided for @payNoneSaved.
  ///
  /// In en, this message translates to:
  /// **'Your basket stays saved. Sharing it lets someone in the family help you choose or pay.'**
  String get payNoneSaved;

  /// No description provided for @payNoneHint.
  ///
  /// In en, this message translates to:
  /// **'There is no payment method for this order yet. See the options in the Payment step.'**
  String get payNoneHint;

  /// No description provided for @payNoneShareIntro.
  ///
  /// In en, this message translates to:
  /// **'Hello! I am choosing from Al Bahar Home & Living and would love your help with this basket:'**
  String get payNoneShareIntro;

  /// No description provided for @payNoneShareTotal.
  ///
  /// In en, this message translates to:
  /// **'Total: {total}'**
  String payNoneShareTotal(String total);

  /// No description provided for @returnStatusTitle.
  ///
  /// In en, this message translates to:
  /// **'Return request {number}'**
  String returnStatusTitle(String number);

  /// No description provided for @returnStatusRequested.
  ///
  /// In en, this message translates to:
  /// **'Your return request was received on {date}. Our team will review it and contact you soon.'**
  String returnStatusRequested(String date);

  /// No description provided for @returnStatusApproved.
  ///
  /// In en, this message translates to:
  /// **'Your return was approved on {date}. Our team will contact you about the next step.'**
  String returnStatusApproved(String date);

  /// No description provided for @returnStatusRejected.
  ///
  /// In en, this message translates to:
  /// **'We could not accept this return request (decided on {date}).'**
  String returnStatusRejected(String date);

  /// No description provided for @returnStatusReceived.
  ///
  /// In en, this message translates to:
  /// **'We have received your returned items. We will contact you about your refund.'**
  String get returnStatusReceived;

  /// No description provided for @returnStatusRefunded.
  ///
  /// In en, this message translates to:
  /// **'Your return is complete and a refund has been raised.'**
  String get returnStatusRefunded;

  /// No description provided for @returnStatusClosed.
  ///
  /// In en, this message translates to:
  /// **'This return is closed.'**
  String get returnStatusClosed;

  /// No description provided for @returnStatusOther.
  ///
  /// In en, this message translates to:
  /// **'Our team is looking after your return request.'**
  String get returnStatusOther;

  /// No description provided for @returnStatusNote.
  ///
  /// In en, this message translates to:
  /// **'Message from our team: “{note}”'**
  String returnStatusNote(String note);

  /// No description provided for @returnStatusRejectedHelp.
  ///
  /// In en, this message translates to:
  /// **'If you have a question, or something has changed, please contact us and we will be glad to help.'**
  String get returnStatusRejectedHelp;

  /// No description provided for @returnFormIntro.
  ///
  /// In en, this message translates to:
  /// **'Tell us what happened and which items it is about. We will review it and reply here.'**
  String get returnFormIntro;

  /// No description provided for @returnUpTo.
  ///
  /// In en, this message translates to:
  /// **'Up to {count} can be returned'**
  String returnUpTo(int count);

  /// No description provided for @returnNothing.
  ///
  /// In en, this message translates to:
  /// **'Nothing in this order can be returned.'**
  String get returnNothing;

  /// No description provided for @returnNoteLabel.
  ///
  /// In en, this message translates to:
  /// **'Anything else we should know? (optional)'**
  String get returnNoteLabel;

  /// No description provided for @returnErrNotAllowed.
  ///
  /// In en, this message translates to:
  /// **'These items can’t be returned right now. They may already be in a request, or the return period may have ended. Please contact us and we will help.'**
  String get returnErrNotAllowed;

  /// No description provided for @returnErrItems.
  ///
  /// In en, this message translates to:
  /// **'Please choose at least one item to return.'**
  String get returnErrItems;

  /// No description provided for @returnErrReason.
  ///
  /// In en, this message translates to:
  /// **'Please tell us why you are returning.'**
  String get returnErrReason;

  /// No description provided for @reviewWhichTitle.
  ///
  /// In en, this message translates to:
  /// **'Which item would you like to review?'**
  String get reviewWhichTitle;

  /// No description provided for @callDriver.
  ///
  /// In en, this message translates to:
  /// **'Call your driver'**
  String get callDriver;

  /// No description provided for @claimTypeLabel.
  ///
  /// In en, this message translates to:
  /// **'What happened?'**
  String get claimTypeLabel;

  /// No description provided for @claimTypeDamaged.
  ///
  /// In en, this message translates to:
  /// **'Damaged on arrival'**
  String get claimTypeDamaged;

  /// No description provided for @claimTypeDamagedHint.
  ///
  /// In en, this message translates to:
  /// **'Add at least one photo of the damage.'**
  String get claimTypeDamagedHint;

  /// No description provided for @claimTypeWrong.
  ///
  /// In en, this message translates to:
  /// **'Wrong item'**
  String get claimTypeWrong;

  /// No description provided for @claimTypeWrongHint.
  ///
  /// In en, this message translates to:
  /// **'Add a photo of what you received.'**
  String get claimTypeWrongHint;

  /// No description provided for @claimTypeMissing.
  ///
  /// In en, this message translates to:
  /// **'Something is missing from the box'**
  String get claimTypeMissing;

  /// No description provided for @claimTypeMissingHint.
  ///
  /// In en, this message translates to:
  /// **'Tell us what was not in the box.'**
  String get claimTypeMissingHint;

  /// No description provided for @claimTypeQuality.
  ///
  /// In en, this message translates to:
  /// **'Quality problem'**
  String get claimTypeQuality;

  /// No description provided for @claimTypeQualityHint.
  ///
  /// In en, this message translates to:
  /// **'Tell us what is wrong. Photos help.'**
  String get claimTypeQualityHint;

  /// No description provided for @claimTypeChangedMind.
  ///
  /// In en, this message translates to:
  /// **'I changed my mind'**
  String get claimTypeChangedMind;

  /// No description provided for @claimTypeChangedMindHint.
  ///
  /// In en, this message translates to:
  /// **'Send it back for a refund.'**
  String get claimTypeChangedMindHint;

  /// No description provided for @claimPhotosTitle.
  ///
  /// In en, this message translates to:
  /// **'Photos'**
  String get claimPhotosTitle;

  /// No description provided for @claimPhotosRequired.
  ///
  /// In en, this message translates to:
  /// **'Needed for this kind of claim'**
  String get claimPhotosRequired;

  /// No description provided for @claimPhotosOptional.
  ///
  /// In en, this message translates to:
  /// **'Optional, but they help us decide faster'**
  String get claimPhotosOptional;

  /// No description provided for @claimPhotoCamera.
  ///
  /// In en, this message translates to:
  /// **'Take a photo'**
  String get claimPhotoCamera;

  /// No description provided for @claimPhotoGallery.
  ///
  /// In en, this message translates to:
  /// **'Choose photos'**
  String get claimPhotoGallery;

  /// No description provided for @claimPhotoCount.
  ///
  /// In en, this message translates to:
  /// **'{n} of {max} photos'**
  String claimPhotoCount(int n, int max);

  /// No description provided for @claimPhotoRemove.
  ///
  /// In en, this message translates to:
  /// **'Remove photo'**
  String get claimPhotoRemove;

  /// No description provided for @claimPhotoAlt.
  ///
  /// In en, this message translates to:
  /// **'Photo {n} of your claim'**
  String claimPhotoAlt(int n);

  /// No description provided for @claimPhotoFailed.
  ///
  /// In en, this message translates to:
  /// **'This photo could not be shown.'**
  String get claimPhotoFailed;

  /// No description provided for @claimPhotoClose.
  ///
  /// In en, this message translates to:
  /// **'Close photo'**
  String get claimPhotoClose;

  /// No description provided for @claimErrPhotos.
  ///
  /// In en, this message translates to:
  /// **'Please add at least one clear photo (JPEG, PNG or WebP, up to 5, each under 8 MB).'**
  String get claimErrPhotos;

  /// No description provided for @claimErrPhotoType.
  ///
  /// In en, this message translates to:
  /// **'Photos must be JPEG, PNG or WebP.'**
  String get claimErrPhotoType;

  /// No description provided for @claimErrPhotoSize.
  ///
  /// In en, this message translates to:
  /// **'Each photo must be under 8 MB.'**
  String get claimErrPhotoSize;

  /// No description provided for @claimErrPhotoCount.
  ///
  /// In en, this message translates to:
  /// **'You can add up to 5 photos.'**
  String get claimErrPhotoCount;

  /// No description provided for @claimErrNote.
  ///
  /// In en, this message translates to:
  /// **'Please keep your message under 500 characters.'**
  String get claimErrNote;

  /// No description provided for @claimErrLocked.
  ///
  /// In en, this message translates to:
  /// **'Our team has already looked at this claim, so it can no longer be changed. Please contact us if something needs adding.'**
  String get claimErrLocked;

  /// No description provided for @claimStepReceived.
  ///
  /// In en, this message translates to:
  /// **'Claim received'**
  String get claimStepReceived;

  /// No description provided for @claimStepUnderReview.
  ///
  /// In en, this message translates to:
  /// **'Under review'**
  String get claimStepUnderReview;

  /// No description provided for @claimStepDecision.
  ///
  /// In en, this message translates to:
  /// **'Decision'**
  String get claimStepDecision;

  /// No description provided for @claimStepApproved.
  ///
  /// In en, this message translates to:
  /// **'Approved'**
  String get claimStepApproved;

  /// No description provided for @claimStepRejected.
  ///
  /// In en, this message translates to:
  /// **'Not approved'**
  String get claimStepRejected;

  /// No description provided for @claimStepHandover.
  ///
  /// In en, this message translates to:
  /// **'How it comes back'**
  String get claimStepHandover;

  /// No description provided for @claimStepPickup.
  ///
  /// In en, this message translates to:
  /// **'Pickup arranged'**
  String get claimStepPickup;

  /// No description provided for @claimStepBranch.
  ///
  /// In en, this message translates to:
  /// **'Bring it to the branch'**
  String get claimStepBranch;

  /// No description provided for @claimStepBranchDetail.
  ///
  /// In en, this message translates to:
  /// **'Please bring the item to {branch}.'**
  String claimStepBranchDetail(String branch);

  /// No description provided for @claimStepItemReceived.
  ///
  /// In en, this message translates to:
  /// **'Item received'**
  String get claimStepItemReceived;

  /// No description provided for @claimStepRefunded.
  ///
  /// In en, this message translates to:
  /// **'Refunded'**
  String get claimStepRefunded;

  /// No description provided for @claimStepRefundDone.
  ///
  /// In en, this message translates to:
  /// **'{amount} refunded {how}.'**
  String claimStepRefundDone(String amount, String how);

  /// No description provided for @claimStepRefundWait.
  ///
  /// In en, this message translates to:
  /// **'{amount} refund is on its way {how}.'**
  String claimStepRefundWait(String amount, String how);

  /// No description provided for @claimStepCancelled.
  ///
  /// In en, this message translates to:
  /// **'You cancelled this claim'**
  String get claimStepCancelled;

  /// No description provided for @claimStepOther.
  ///
  /// In en, this message translates to:
  /// **'Update'**
  String get claimStepOther;

  /// No description provided for @claimRefundOriginal.
  ///
  /// In en, this message translates to:
  /// **'to your original payment method'**
  String get claimRefundOriginal;

  /// No description provided for @claimRefundCash.
  ///
  /// In en, this message translates to:
  /// **'in cash'**
  String get claimRefundCash;

  /// No description provided for @claimRefundBank.
  ///
  /// In en, this message translates to:
  /// **'by bank transfer'**
  String get claimRefundBank;

  /// No description provided for @claimRefundOther.
  ///
  /// In en, this message translates to:
  /// **'to you'**
  String get claimRefundOther;

  /// No description provided for @claimTitle.
  ///
  /// In en, this message translates to:
  /// **'Claim {number}'**
  String claimTitle(String number);

  /// No description provided for @claimSentOn.
  ///
  /// In en, this message translates to:
  /// **'Sent {date}'**
  String claimSentOn(String date);

  /// No description provided for @claimTimelineLabel.
  ///
  /// In en, this message translates to:
  /// **'Where your claim stands'**
  String get claimTimelineLabel;

  /// No description provided for @claimAdd.
  ///
  /// In en, this message translates to:
  /// **'Add a photo or a note'**
  String get claimAdd;

  /// No description provided for @claimAddHint.
  ///
  /// In en, this message translates to:
  /// **'Our team has not decided yet. Anything you add reaches them straight away.'**
  String get claimAddHint;

  /// No description provided for @claimAddSubmit.
  ///
  /// In en, this message translates to:
  /// **'Send to our team'**
  String get claimAddSubmit;

  /// No description provided for @claimAdded.
  ///
  /// In en, this message translates to:
  /// **'Sent to our team.'**
  String get claimAdded;

  /// No description provided for @claimCancel.
  ///
  /// In en, this message translates to:
  /// **'Cancel this claim'**
  String get claimCancel;

  /// No description provided for @claimCancelConfirm.
  ///
  /// In en, this message translates to:
  /// **'You can send a new one while the period is still open.'**
  String get claimCancelConfirm;

  /// No description provided for @claimCancelKeep.
  ///
  /// In en, this message translates to:
  /// **'Keep it'**
  String get claimCancelKeep;

  /// No description provided for @claimCancelled.
  ///
  /// In en, this message translates to:
  /// **'Claim cancelled.'**
  String get claimCancelled;

  /// No description provided for @claimYourNote.
  ///
  /// In en, this message translates to:
  /// **'Your message'**
  String get claimYourNote;

  /// No description provided for @claimWindowUntil.
  ///
  /// In en, this message translates to:
  /// **'You can report a problem until {date}'**
  String claimWindowUntil(String date);

  /// No description provided for @returnStatusUnderReview.
  ///
  /// In en, this message translates to:
  /// **'A member of our team is looking at your claim now.'**
  String get returnStatusUnderReview;

  /// No description provided for @returnStatusCancelled.
  ///
  /// In en, this message translates to:
  /// **'You cancelled this claim.'**
  String get returnStatusCancelled;

  /// No description provided for @substTitle.
  ///
  /// In en, this message translates to:
  /// **'Please choose a replacement'**
  String get substTitle;

  /// No description provided for @substAsk.
  ///
  /// In en, this message translates to:
  /// **'We do not have {item}. Replace it with {replacement}?'**
  String substAsk(String item, String replacement);

  /// No description provided for @substPriceSame.
  ///
  /// In en, this message translates to:
  /// **'same price'**
  String get substPriceSame;

  /// No description provided for @substPriceLess.
  ///
  /// In en, this message translates to:
  /// **'{amount} less'**
  String substPriceLess(String amount);

  /// No description provided for @substPriceLine.
  ///
  /// In en, this message translates to:
  /// **'Price: {note}. You never pay more than you ordered.'**
  String substPriceLine(String note);

  /// No description provided for @substYouOrdered.
  ///
  /// In en, this message translates to:
  /// **'You ordered'**
  String get substYouOrdered;

  /// No description provided for @substReplacement.
  ///
  /// In en, this message translates to:
  /// **'Replacement'**
  String get substReplacement;

  /// No description provided for @substQty.
  ///
  /// In en, this message translates to:
  /// **'× {n}'**
  String substQty(int n);

  /// No description provided for @substTimeLeft.
  ///
  /// In en, this message translates to:
  /// **'About {n} min left to answer (while the shop is open)'**
  String substTimeLeft(int n);

  /// No description provided for @substTimeUp.
  ///
  /// In en, this message translates to:
  /// **'Time is up. We are settling it now.'**
  String get substTimeUp;

  /// No description provided for @substFallbackRemove.
  ///
  /// In en, this message translates to:
  /// **'If we do not hear from you, we will remove it from your order and refund you.'**
  String get substFallbackRemove;

  /// No description provided for @substFallbackKeep.
  ///
  /// In en, this message translates to:
  /// **'If we do not hear from you, we will keep the replacement at no extra cost.'**
  String get substFallbackKeep;

  /// No description provided for @substAccept.
  ///
  /// In en, this message translates to:
  /// **'Accept the replacement'**
  String get substAccept;

  /// No description provided for @substDecline.
  ///
  /// In en, this message translates to:
  /// **'No, remove it and refund me'**
  String get substDecline;

  /// No description provided for @substAcceptedToast.
  ///
  /// In en, this message translates to:
  /// **'Thank you. We will prepare the replacement.'**
  String get substAcceptedToast;

  /// No description provided for @substDeclinedToast.
  ///
  /// In en, this message translates to:
  /// **'Done. We removed it and are arranging your refund.'**
  String get substDeclinedToast;

  /// No description provided for @substOutcomeAccepted.
  ///
  /// In en, this message translates to:
  /// **'You accepted the replacement.'**
  String get substOutcomeAccepted;

  /// No description provided for @substOutcomeDeclined.
  ///
  /// In en, this message translates to:
  /// **'You declined the replacement. The item was removed and any payment is being refunded.'**
  String get substOutcomeDeclined;

  /// No description provided for @substOutcomeExpiredRemoved.
  ///
  /// In en, this message translates to:
  /// **'No answer in time, so the item was removed and any payment is being refunded.'**
  String get substOutcomeExpiredRemoved;

  /// No description provided for @substOutcomeExpiredKept.
  ///
  /// In en, this message translates to:
  /// **'No answer in time, so we kept the replacement at no extra cost.'**
  String get substOutcomeExpiredKept;

  /// No description provided for @substOutcomeCancelled.
  ///
  /// In en, this message translates to:
  /// **'This question is closed.'**
  String get substOutcomeCancelled;

  /// No description provided for @substErrGone.
  ///
  /// In en, this message translates to:
  /// **'We could not find this question. Please reload the order.'**
  String get substErrGone;

  /// No description provided for @substErrAnswered.
  ///
  /// In en, this message translates to:
  /// **'You already answered this differently.'**
  String get substErrAnswered;

  /// No description provided for @substErrExpired.
  ///
  /// In en, this message translates to:
  /// **'The time to answer ran out, so the shop settings applied. The order shows what happened.'**
  String get substErrExpired;

  /// No description provided for @substErrClosed.
  ///
  /// In en, this message translates to:
  /// **'This question is closed: the order has moved on.'**
  String get substErrClosed;

  /// No description provided for @promiseConfirmDelivery.
  ///
  /// In en, this message translates to:
  /// **'We will confirm your delivery date'**
  String get promiseConfirmDelivery;

  /// No description provided for @promiseConfirmPickup.
  ///
  /// In en, this message translates to:
  /// **'We will confirm your pick-up time'**
  String get promiseConfirmPickup;

  /// No description provided for @promiseAddressHint.
  ///
  /// In en, this message translates to:
  /// **'The exact date depends on your address.'**
  String get promiseAddressHint;

  /// No description provided for @assemblyAdd.
  ///
  /// In en, this message translates to:
  /// **'Add assembly and installation'**
  String get assemblyAdd;

  /// No description provided for @assemblyFeeEach.
  ///
  /// In en, this message translates to:
  /// **'+{fee} each'**
  String assemblyFeeEach(String fee);

  /// No description provided for @assemblyNote.
  ///
  /// In en, this message translates to:
  /// **'Done at your door. For delivery orders only.'**
  String get assemblyNote;

  /// No description provided for @assemblyLineTotal.
  ///
  /// In en, this message translates to:
  /// **'{amount} for this item'**
  String assemblyLineTotal(String amount);

  /// No description provided for @assemblyRow.
  ///
  /// In en, this message translates to:
  /// **'Assembly and installation'**
  String get assemblyRow;

  /// No description provided for @orderAssemblyLine.
  ///
  /// In en, this message translates to:
  /// **'Assembly and installation: {amount}'**
  String orderAssemblyLine(String amount);

  /// No description provided for @shareOnWhatsApp.
  ///
  /// In en, this message translates to:
  /// **'Share on WhatsApp'**
  String get shareOnWhatsApp;

  /// No description provided for @shareOtherWays.
  ///
  /// In en, this message translates to:
  /// **'More ways to share'**
  String get shareOtherWays;

  /// No description provided for @shareProductIntro.
  ///
  /// In en, this message translates to:
  /// **'Take a look at this at Al Bahar Home & Living:'**
  String get shareProductIntro;

  /// No description provided for @shareProductPrice.
  ///
  /// In en, this message translates to:
  /// **'Price: {price}'**
  String shareProductPrice(String price);

  /// No description provided for @shareBasketIntro.
  ///
  /// In en, this message translates to:
  /// **'Here is what I picked at Al Bahar Home & Living:'**
  String get shareBasketIntro;

  /// No description provided for @shareBasketTotal.
  ///
  /// In en, this message translates to:
  /// **'Total: {total}'**
  String shareBasketTotal(String total);

  /// No description provided for @shareBasketAction.
  ///
  /// In en, this message translates to:
  /// **'Send my cart on WhatsApp'**
  String get shareBasketAction;

  /// No description provided for @shareWhatsAppMissing.
  ///
  /// In en, this message translates to:
  /// **'WhatsApp could not be opened. Pick another way to share.'**
  String get shareWhatsAppMissing;

  /// No description provided for @guestCheckoutNote.
  ///
  /// In en, this message translates to:
  /// **'Your cart is kept on this phone. You sign in or create an account at checkout.'**
  String get guestCheckoutNote;

  /// No description provided for @guestChangesTitle.
  ///
  /// In en, this message translates to:
  /// **'Your cart changed'**
  String get guestChangesTitle;

  /// No description provided for @guestChangePrice.
  ///
  /// In en, this message translates to:
  /// **'The price of {name} changed from {from} to {to}.'**
  String guestChangePrice(String name, String from, String to);

  /// No description provided for @guestChangeReduced.
  ///
  /// In en, this message translates to:
  /// **'Only {count} of {name} are available now, so the quantity was lowered.'**
  String guestChangeReduced(String name, int count);

  /// No description provided for @guestChangeUnavailable.
  ///
  /// In en, this message translates to:
  /// **'{name} is no longer available.'**
  String guestChangeUnavailable(String name);

  /// No description provided for @guestChangeAssembly.
  ///
  /// In en, this message translates to:
  /// **'Assembly is no longer offered for {name}.'**
  String guestChangeAssembly(String name);

  /// No description provided for @slotOfferTitle.
  ///
  /// In en, this message translates to:
  /// **'Choose a new delivery time'**
  String get slotOfferTitle;

  /// No description provided for @slotOfferIntro.
  ///
  /// In en, this message translates to:
  /// **'We could not deliver your order. Pick a time that suits you and we will bring it then.'**
  String get slotOfferIntro;

  /// No description provided for @slotOfferUntil.
  ///
  /// In en, this message translates to:
  /// **'Please choose before {when}.'**
  String slotOfferUntil(String when);

  /// No description provided for @slotOfferConfirm.
  ///
  /// In en, this message translates to:
  /// **'Confirm this time'**
  String get slotOfferConfirm;

  /// No description provided for @slotOfferTaken.
  ///
  /// In en, this message translates to:
  /// **'Taken'**
  String get slotOfferTaken;

  /// No description provided for @slotOfferAllTaken.
  ///
  /// In en, this message translates to:
  /// **'Those times were just taken. We will call you to arrange a new one.'**
  String get slotOfferAllTaken;

  /// No description provided for @slotOfferExpired.
  ///
  /// In en, this message translates to:
  /// **'This offer has ended. We will call you to arrange a new time.'**
  String get slotOfferExpired;

  /// No description provided for @slotOfferChosen.
  ///
  /// In en, this message translates to:
  /// **'Your new delivery time'**
  String get slotOfferChosen;

  /// No description provided for @slotOfferChosenToast.
  ///
  /// In en, this message translates to:
  /// **'Thank you. We will deliver on {time}.'**
  String slotOfferChosenToast(String time);

  /// No description provided for @slotOfferErrGone.
  ///
  /// In en, this message translates to:
  /// **'We could not find this offer. Please reload the order.'**
  String get slotOfferErrGone;

  /// No description provided for @slotOfferErrChosen.
  ///
  /// In en, this message translates to:
  /// **'A new time was already chosen for this order.'**
  String get slotOfferErrChosen;

  /// No description provided for @slotOfferErrClosed.
  ///
  /// In en, this message translates to:
  /// **'The branch has already arranged your delivery.'**
  String get slotOfferErrClosed;

  /// No description provided for @slotOfferErrTaken.
  ///
  /// In en, this message translates to:
  /// **'That time was just taken. Please choose another.'**
  String get slotOfferErrTaken;

  /// No description provided for @proofDelivered.
  ///
  /// In en, this message translates to:
  /// **'Delivered on {when}'**
  String proofDelivered(String when);

  /// No description provided for @proofDeliveredBy.
  ///
  /// In en, this message translates to:
  /// **'Delivered on {when} · received by {name}'**
  String proofDeliveredBy(String when, String name);

  /// No description provided for @proofPhotoLabel.
  ///
  /// In en, this message translates to:
  /// **'Photo of your delivery'**
  String get proofPhotoLabel;

  /// No description provided for @proofPhotoFailed.
  ///
  /// In en, this message translates to:
  /// **'The photo could not be loaded.'**
  String get proofPhotoFailed;

  /// No description provided for @assemblyDoneOn.
  ///
  /// In en, this message translates to:
  /// **'Assembled on {when}'**
  String assemblyDoneOn(String when);

  /// No description provided for @assemblyNotDone.
  ///
  /// In en, this message translates to:
  /// **'The assembly was not done: {reason}. The branch will contact you.'**
  String assemblyNotDone(String reason);

  /// No description provided for @otpSubtitleWhatsApp.
  ///
  /// In en, this message translates to:
  /// **'Enter the 6-digit code we sent on WhatsApp to {phone}'**
  String otpSubtitleWhatsApp(String phone);

  /// No description provided for @otpSentByWhatsApp.
  ///
  /// In en, this message translates to:
  /// **'Sent on WhatsApp'**
  String get otpSentByWhatsApp;

  /// No description provided for @otpSentBySms.
  ///
  /// In en, this message translates to:
  /// **'Sent by text message (SMS)'**
  String get otpSentBySms;

  /// No description provided for @otpSendBySms.
  ///
  /// In en, this message translates to:
  /// **'Didn’t get it? Send by SMS'**
  String get otpSendBySms;

  /// No description provided for @otpSendBySmsInstead.
  ///
  /// In en, this message translates to:
  /// **'Send the code by SMS instead'**
  String get otpSendBySmsInstead;

  /// No description provided for @codeSentBySms.
  ///
  /// In en, this message translates to:
  /// **'A new code is on its way by text message.'**
  String get codeSentBySms;

  /// No description provided for @otpSendFailed.
  ///
  /// In en, this message translates to:
  /// **'We couldn’t send your code right now. Please try again in a moment.'**
  String get otpSendFailed;

  /// No description provided for @paymentDueTitle.
  ///
  /// In en, this message translates to:
  /// **'Complete your payment'**
  String get paymentDueTitle;

  /// No description provided for @paymentFailedTitle.
  ///
  /// In en, this message translates to:
  /// **'Your card payment didn’t go through'**
  String get paymentFailedTitle;

  /// No description provided for @paymentDueBy.
  ///
  /// In en, this message translates to:
  /// **'Please pay by {time} to confirm your order.'**
  String paymentDueBy(String time);

  /// No description provided for @payOnDeliveryInstead.
  ///
  /// In en, this message translates to:
  /// **'Pay on delivery instead'**
  String get payOnDeliveryInstead;

  /// No description provided for @payAtShowroomInstead.
  ///
  /// In en, this message translates to:
  /// **'Pay at the branch instead'**
  String get payAtShowroomInstead;

  /// No description provided for @payOnDeliveryConfirmTitle.
  ///
  /// In en, this message translates to:
  /// **'Pay on delivery instead?'**
  String get payOnDeliveryConfirmTitle;

  /// No description provided for @payAtShowroomConfirmTitle.
  ///
  /// In en, this message translates to:
  /// **'Pay at the branch instead?'**
  String get payAtShowroomConfirmTitle;

  /// No description provided for @payOnDeliveryConfirmBody.
  ///
  /// In en, this message translates to:
  /// **'Your order will be confirmed now and you’ll pay {amount} to the driver on delivery. Any unfinished card payment will be cancelled.'**
  String payOnDeliveryConfirmBody(String amount);

  /// No description provided for @payAtShowroomConfirmBody.
  ///
  /// In en, this message translates to:
  /// **'Your order will be confirmed now and you’ll pay {amount} at the branch when you collect it. Any unfinished card payment will be cancelled.'**
  String payAtShowroomConfirmBody(String amount);

  /// No description provided for @paymentSwitchOrderTotal.
  ///
  /// In en, this message translates to:
  /// **'the order total'**
  String get paymentSwitchOrderTotal;

  /// No description provided for @payOnDeliverySwitched.
  ///
  /// In en, this message translates to:
  /// **'Your order is confirmed. Pay on delivery.'**
  String get payOnDeliverySwitched;

  /// No description provided for @payAtShowroomSwitched.
  ///
  /// In en, this message translates to:
  /// **'Your order is confirmed. Pay at the branch when you collect it.'**
  String get payAtShowroomSwitched;

  /// No description provided for @paymentSwitchPaid.
  ///
  /// In en, this message translates to:
  /// **'Your card payment went through. Nothing more to pay.'**
  String get paymentSwitchPaid;

  /// No description provided for @sharePaymentLink.
  ///
  /// In en, this message translates to:
  /// **'Share payment link'**
  String get sharePaymentLink;

  /// No description provided for @paymentLinkHelp.
  ///
  /// In en, this message translates to:
  /// **'Anyone with this link can pay this order until {time}.'**
  String paymentLinkHelp(String time);

  /// No description provided for @paymentLinkHelpPlain.
  ///
  /// In en, this message translates to:
  /// **'Anyone with this link can pay this order.'**
  String get paymentLinkHelpPlain;

  /// No description provided for @paymentLinkCopied.
  ///
  /// In en, this message translates to:
  /// **'Payment link copied'**
  String get paymentLinkCopied;

  /// No description provided for @paymentLinkShareSubject.
  ///
  /// In en, this message translates to:
  /// **'Payment link for order {number}'**
  String paymentLinkShareSubject(String number);

  /// No description provided for @paymentLinkShareText.
  ///
  /// In en, this message translates to:
  /// **'Here’s the secure SADAD link to pay for my Al Bahar Home & Living order {number} ({amount}): {url}'**
  String paymentLinkShareText(String number, String amount, String url);

  /// No description provided for @paymentLinkShareTextPlain.
  ///
  /// In en, this message translates to:
  /// **'Here’s the secure SADAD link to pay for my Al Bahar Home & Living order {number}: {url}'**
  String paymentLinkShareTextPlain(String number, String url);

  /// No description provided for @claimCancelTitle.
  ///
  /// In en, this message translates to:
  /// **'Cancel this claim?'**
  String get claimCancelTitle;

  /// No description provided for @signOutBody.
  ///
  /// In en, this message translates to:
  /// **'Your orders and saved details stay with your account. You can sign in again at any time.'**
  String get signOutBody;

  /// No description provided for @logoutAllDevicesTitle.
  ///
  /// In en, this message translates to:
  /// **'Sign out of all devices?'**
  String get logoutAllDevicesTitle;

  /// No description provided for @logoutAllDevicesBody.
  ///
  /// In en, this message translates to:
  /// **'You’ll be signed out on every phone and browser, including this one.'**
  String get logoutAllDevicesBody;

  /// No description provided for @payFawran.
  ///
  /// In en, this message translates to:
  /// **'Fawran bank transfer'**
  String get payFawran;

  /// No description provided for @payFawranHint.
  ///
  /// In en, this message translates to:
  /// **'Transfer from your bank app. We confirm it arrived, then prepare your order.'**
  String get payFawranHint;

  /// No description provided for @paymentReasonFawranMax.
  ///
  /// In en, this message translates to:
  /// **'Fawran bank transfer is available up to {max}. Your basket is {total}.'**
  String paymentReasonFawranMax(String max, String total);

  /// No description provided for @paymentReasonFawranMin.
  ///
  /// In en, this message translates to:
  /// **'Fawran bank transfer is available from {min}. Your basket is {total}.'**
  String paymentReasonFawranMin(String min, String total);

  /// No description provided for @paymentReasonFawranOutside.
  ///
  /// In en, this message translates to:
  /// **'Fawran bank transfer is not available for an order of this size.'**
  String get paymentReasonFawranOutside;

  /// No description provided for @paymentStatusFawranWaiting.
  ///
  /// In en, this message translates to:
  /// **'Waiting for your transfer'**
  String get paymentStatusFawranWaiting;

  /// No description provided for @paymentStatusFawranVerifying.
  ///
  /// In en, this message translates to:
  /// **'Awaiting verification'**
  String get paymentStatusFawranVerifying;

  /// No description provided for @paymentStatusFawranRejected.
  ///
  /// In en, this message translates to:
  /// **'Transfer not confirmed'**
  String get paymentStatusFawranRejected;

  /// No description provided for @paymentStatusFawranExpired.
  ///
  /// In en, this message translates to:
  /// **'Not paid in time'**
  String get paymentStatusFawranExpired;

  /// No description provided for @fawranScreenTitle.
  ///
  /// In en, this message translates to:
  /// **'Pay by Fawran'**
  String get fawranScreenTitle;

  /// No description provided for @fawranAmountLabel.
  ///
  /// In en, this message translates to:
  /// **'Amount to transfer'**
  String get fawranAmountLabel;

  /// No description provided for @fawranExactAmount.
  ///
  /// In en, this message translates to:
  /// **'Send exactly this amount so we can match it quickly.'**
  String get fawranExactAmount;

  /// No description provided for @fawranTimeLeft.
  ///
  /// In en, this message translates to:
  /// **'Time left to send it'**
  String get fawranTimeLeft;

  /// No description provided for @fawranDueBy.
  ///
  /// In en, this message translates to:
  /// **'Send it and tell us by {time}. After that the order is cancelled and the items go back on the shelf.'**
  String fawranDueBy(String time);

  /// No description provided for @fawranHoursMinutes.
  ///
  /// In en, this message translates to:
  /// **'{hours} h {minutes} min'**
  String fawranHoursMinutes(String hours, String minutes);

  /// No description provided for @fawranTimeUp.
  ///
  /// In en, this message translates to:
  /// **'The time to report this transfer has passed'**
  String get fawranTimeUp;

  /// No description provided for @fawranTimeUpBody.
  ///
  /// In en, this message translates to:
  /// **'If you already sent the money, please contact us and we’ll sort it out.'**
  String get fawranTimeUpBody;

  /// No description provided for @fawranStepsTitle.
  ///
  /// In en, this message translates to:
  /// **'How to pay'**
  String get fawranStepsTitle;

  /// No description provided for @fawranStep1.
  ///
  /// In en, this message translates to:
  /// **'Open your bank app and choose Fawran.'**
  String get fawranStep1;

  /// No description provided for @fawranStep2.
  ///
  /// In en, this message translates to:
  /// **'Send the exact amount to the account below.'**
  String get fawranStep2;

  /// No description provided for @fawranStep3.
  ///
  /// In en, this message translates to:
  /// **'Write your order number in the transfer note, then tap “I’ve sent it”.'**
  String get fawranStep3;

  /// No description provided for @fawranPayToTitle.
  ///
  /// In en, this message translates to:
  /// **'Send it to'**
  String get fawranPayToTitle;

  /// No description provided for @fawranMobileLabel.
  ///
  /// In en, this message translates to:
  /// **'Fawran mobile number'**
  String get fawranMobileLabel;

  /// No description provided for @fawranIbanLabel.
  ///
  /// In en, this message translates to:
  /// **'IBAN'**
  String get fawranIbanLabel;

  /// No description provided for @fawranAccountNameLabel.
  ///
  /// In en, this message translates to:
  /// **'Account name'**
  String get fawranAccountNameLabel;

  /// No description provided for @fawranBankLabel.
  ///
  /// In en, this message translates to:
  /// **'Bank'**
  String get fawranBankLabel;

  /// Above the ways to reach the shop's Fawran account (mobile number, alias, IBAN, CR number…) when there is more than one.
  ///
  /// In en, this message translates to:
  /// **'Use any one of these:'**
  String get fawranAnyOneOfThese;

  /// Before the steps in the bank app's New Fawran beneficiary screen, e.g. Fawran › New beneficiary › Corporate › CR.
  ///
  /// In en, this message translates to:
  /// **'In your bank app:'**
  String get fawranInYourBankApp;

  /// No description provided for @fawranCopyValue.
  ///
  /// In en, this message translates to:
  /// **'Copy {label}'**
  String fawranCopyValue(String label);

  /// No description provided for @fawranCopiedValue.
  ///
  /// In en, this message translates to:
  /// **'{label} copied'**
  String fawranCopiedValue(String label);

  /// No description provided for @fawranReferenceTitle.
  ///
  /// In en, this message translates to:
  /// **'Order reference'**
  String get fawranReferenceTitle;

  /// No description provided for @fawranReferenceHint.
  ///
  /// In en, this message translates to:
  /// **'Write this in the transfer note so we can find your transfer quickly.'**
  String get fawranReferenceHint;

  /// No description provided for @fawranSentIt.
  ///
  /// In en, this message translates to:
  /// **'I’ve sent it'**
  String get fawranSentIt;

  /// No description provided for @fawranSendAgain.
  ///
  /// In en, this message translates to:
  /// **'Send the details again'**
  String get fawranSendAgain;

  /// No description provided for @fawranNoPayTo.
  ///
  /// In en, this message translates to:
  /// **'The account details aren’t available right now. Pull down to refresh, or contact us.'**
  String get fawranNoPayTo;

  /// No description provided for @fawranRejectedBody.
  ///
  /// In en, this message translates to:
  /// **'We couldn’t confirm your transfer. Check the details and send them again by {time}, or choose another way to pay.'**
  String fawranRejectedBody(String time);

  /// No description provided for @fawranRejectedBodyNoTime.
  ///
  /// In en, this message translates to:
  /// **'We couldn’t confirm your transfer. Check the details and send them again, or choose another way to pay.'**
  String get fawranRejectedBodyNoTime;

  /// No description provided for @fawranReasonLabel.
  ///
  /// In en, this message translates to:
  /// **'Reason: {reason}'**
  String fawranReasonLabel(String reason);

  /// No description provided for @fawranReviewNote.
  ///
  /// In en, this message translates to:
  /// **'Note from the branch: {note}'**
  String fawranReviewNote(String note);

  /// No description provided for @fawranVerifyingTitle.
  ///
  /// In en, this message translates to:
  /// **'We’re checking your transfer'**
  String get fawranVerifyingTitle;

  /// No description provided for @fawranVerifyingBody.
  ///
  /// In en, this message translates to:
  /// **'Our team is confirming the money arrived. This usually takes a few minutes during branch hours. We’ll notify you as soon as it’s confirmed, so you can leave this screen.'**
  String get fawranVerifyingBody;

  /// No description provided for @fawranReportedAt.
  ///
  /// In en, this message translates to:
  /// **'Reported {time}'**
  String fawranReportedAt(String time);

  /// No description provided for @fawranStageSent.
  ///
  /// In en, this message translates to:
  /// **'Transfer sent'**
  String get fawranStageSent;

  /// No description provided for @fawranStageChecking.
  ///
  /// In en, this message translates to:
  /// **'Being verified'**
  String get fawranStageChecking;

  /// No description provided for @fawranStageConfirmed.
  ///
  /// In en, this message translates to:
  /// **'Order confirmed'**
  String get fawranStageConfirmed;

  /// No description provided for @fawranLiveUpdates.
  ///
  /// In en, this message translates to:
  /// **'This page updates by itself.'**
  String get fawranLiveUpdates;

  /// No description provided for @fawranVerifiedTitle.
  ///
  /// In en, this message translates to:
  /// **'Payment confirmed'**
  String get fawranVerifiedTitle;

  /// No description provided for @fawranVerifiedBody.
  ///
  /// In en, this message translates to:
  /// **'Thank you! Your transfer arrived and we’re preparing your order now.'**
  String get fawranVerifiedBody;

  /// No description provided for @fawranExpiredTitle.
  ///
  /// In en, this message translates to:
  /// **'Time to pay has run out'**
  String get fawranExpiredTitle;

  /// No description provided for @fawranExpiredBody.
  ///
  /// In en, this message translates to:
  /// **'We didn’t receive your transfer details in time, so the order was cancelled and the items went back on the shelf. If you already sent the money, contact us and we’ll sort it out.'**
  String get fawranExpiredBody;

  /// No description provided for @fawranNotFawranTitle.
  ///
  /// In en, this message translates to:
  /// **'This order isn’t paid by Fawran any more'**
  String get fawranNotFawranTitle;

  /// No description provided for @fawranUnknownBody.
  ///
  /// In en, this message translates to:
  /// **'Open the order to see where it stands.'**
  String get fawranUnknownBody;

  /// No description provided for @fawranViewOrder.
  ///
  /// In en, this message translates to:
  /// **'View order'**
  String get fawranViewOrder;

  /// No description provided for @fawranCardWaitingTitle.
  ///
  /// In en, this message translates to:
  /// **'Send your Fawran transfer'**
  String get fawranCardWaitingTitle;

  /// No description provided for @fawranCardWaitingBody.
  ///
  /// In en, this message translates to:
  /// **'Send {amount} and tell us by {time}.'**
  String fawranCardWaitingBody(String amount, String time);

  /// No description provided for @fawranCardWaitingBodyNoTime.
  ///
  /// In en, this message translates to:
  /// **'Send {amount} from your bank app, then tell us.'**
  String fawranCardWaitingBodyNoTime(String amount);

  /// No description provided for @fawranCardOpen.
  ///
  /// In en, this message translates to:
  /// **'Pay by Fawran'**
  String get fawranCardOpen;

  /// No description provided for @fawranCardDetails.
  ///
  /// In en, this message translates to:
  /// **'View transfer details'**
  String get fawranCardDetails;

  /// No description provided for @fawranCardVerifyingBody.
  ///
  /// In en, this message translates to:
  /// **'We’ll let you know as soon as the branch confirms it.'**
  String get fawranCardVerifyingBody;

  /// No description provided for @fawranOtherWays.
  ///
  /// In en, this message translates to:
  /// **'Prefer another way to pay?'**
  String get fawranOtherWays;

  /// No description provided for @fawranReportTitle.
  ///
  /// In en, this message translates to:
  /// **'Tell us about your transfer'**
  String get fawranReportTitle;

  /// No description provided for @fawranReportIntro.
  ///
  /// In en, this message translates to:
  /// **'These details help the branch find your transfer in the bank account.'**
  String get fawranReportIntro;

  /// No description provided for @fawranSenderName.
  ///
  /// In en, this message translates to:
  /// **'Name on the sending account'**
  String get fawranSenderName;

  /// No description provided for @fawranAccountHint.
  ///
  /// In en, this message translates to:
  /// **'Last 4 digits of your account'**
  String get fawranAccountHint;

  /// No description provided for @fawranAccountHintHelp.
  ///
  /// In en, this message translates to:
  /// **'From the mobile number or IBAN you sent from.'**
  String get fawranAccountHintHelp;

  /// No description provided for @fawranAmountSent.
  ///
  /// In en, this message translates to:
  /// **'Amount sent'**
  String get fawranAmountSent;

  /// No description provided for @fawranAmountDiffers.
  ///
  /// In en, this message translates to:
  /// **'This differs from the order total of {amount}. Check it before sending.'**
  String fawranAmountDiffers(String amount);

  /// No description provided for @fawranSenderBank.
  ///
  /// In en, this message translates to:
  /// **'Your bank (optional)'**
  String get fawranSenderBank;

  /// No description provided for @fawranBankReference.
  ///
  /// In en, this message translates to:
  /// **'Transfer reference (optional)'**
  String get fawranBankReference;

  /// No description provided for @fawranBankReferenceHelp.
  ///
  /// In en, this message translates to:
  /// **'The reference number shown in your bank app.'**
  String get fawranBankReferenceHelp;

  /// No description provided for @fawranSentAt.
  ///
  /// In en, this message translates to:
  /// **'Time sent (optional)'**
  String get fawranSentAt;

  /// No description provided for @fawranSentAtPick.
  ///
  /// In en, this message translates to:
  /// **'Choose the time'**
  String get fawranSentAtPick;

  /// No description provided for @fawranClear.
  ///
  /// In en, this message translates to:
  /// **'Clear'**
  String get fawranClear;

  /// No description provided for @fawranReceipt.
  ///
  /// In en, this message translates to:
  /// **'Receipt screenshot'**
  String get fawranReceipt;

  /// No description provided for @fawranReceiptRequired.
  ///
  /// In en, this message translates to:
  /// **'Required: a screenshot of the confirmation in your bank app.'**
  String get fawranReceiptRequired;

  /// No description provided for @fawranReceiptOptional.
  ///
  /// In en, this message translates to:
  /// **'Optional: a screenshot speeds up the check.'**
  String get fawranReceiptOptional;

  /// No description provided for @fawranReceiptCamera.
  ///
  /// In en, this message translates to:
  /// **'Take photo'**
  String get fawranReceiptCamera;

  /// No description provided for @fawranReceiptGallery.
  ///
  /// In en, this message translates to:
  /// **'Choose screenshot'**
  String get fawranReceiptGallery;

  /// No description provided for @fawranReceiptReplace.
  ///
  /// In en, this message translates to:
  /// **'Replace'**
  String get fawranReceiptReplace;

  /// No description provided for @fawranReceiptRemove.
  ///
  /// In en, this message translates to:
  /// **'Remove'**
  String get fawranReceiptRemove;

  /// No description provided for @fawranReceiptMissing.
  ///
  /// In en, this message translates to:
  /// **'Add the receipt screenshot to continue.'**
  String get fawranReceiptMissing;

  /// No description provided for @fawranReceiptTooBig.
  ///
  /// In en, this message translates to:
  /// **'This picture is larger than 8 MB. Please choose a smaller one.'**
  String get fawranReceiptTooBig;

  /// No description provided for @fawranReceiptWrongType.
  ///
  /// In en, this message translates to:
  /// **'Please choose a JPG, PNG or WebP picture.'**
  String get fawranReceiptWrongType;

  /// No description provided for @fawranSubmit.
  ///
  /// In en, this message translates to:
  /// **'Send for verification'**
  String get fawranSubmit;

  /// No description provided for @fawranSubmitted.
  ///
  /// In en, this message translates to:
  /// **'Thank you! We’re checking your transfer now.'**
  String get fawranSubmitted;

  /// No description provided for @fawranNameError.
  ///
  /// In en, this message translates to:
  /// **'Enter the name on the account (at least 2 letters).'**
  String get fawranNameError;

  /// No description provided for @fawranHintError.
  ///
  /// In en, this message translates to:
  /// **'Enter exactly 4 digits.'**
  String get fawranHintError;

  /// No description provided for @fawranAmountError.
  ///
  /// In en, this message translates to:
  /// **'Enter the amount you sent.'**
  String get fawranAmountError;

  /// No description provided for @fawranReferenceError.
  ///
  /// In en, this message translates to:
  /// **'Use letters, numbers and dashes only.'**
  String get fawranReferenceError;

  /// No description provided for @fawranSentAtFuture.
  ///
  /// In en, this message translates to:
  /// **'That time hasn’t come yet. Choose when you sent it.'**
  String get fawranSentAtFuture;

  /// No description provided for @fawranCheckFields.
  ///
  /// In en, this message translates to:
  /// **'Please check the highlighted details.'**
  String get fawranCheckFields;

  /// No description provided for @fawranReportNotAllowed.
  ///
  /// In en, this message translates to:
  /// **'We already have your transfer details, or this order can’t take them any more.'**
  String get fawranReportNotAllowed;

  /// No description provided for @fawranReportWindowPassed.
  ///
  /// In en, this message translates to:
  /// **'The time to report this transfer has passed. If you already sent the money, please contact us.'**
  String get fawranReportWindowPassed;

  /// No description provided for @fawranTooManyTries.
  ///
  /// In en, this message translates to:
  /// **'You’ve tried a few times. Please wait a little and try again.'**
  String get fawranTooManyTries;

  /// No description provided for @fawranOfflineKept.
  ///
  /// In en, this message translates to:
  /// **'You’re offline. Your details are still here: try again when you’re connected.'**
  String get fawranOfflineKept;

  /// No description provided for @fawranYouSent.
  ///
  /// In en, this message translates to:
  /// **'What you sent'**
  String get fawranYouSent;

  /// No description provided for @fawranSentFrom.
  ///
  /// In en, this message translates to:
  /// **'From'**
  String get fawranSentFrom;

  /// No description provided for @fawranSentReference.
  ///
  /// In en, this message translates to:
  /// **'Bank reference'**
  String get fawranSentReference;

  /// No description provided for @fawranSentTime.
  ///
  /// In en, this message translates to:
  /// **'Time sent'**
  String get fawranSentTime;

  /// No description provided for @fawranReceiptAttached.
  ///
  /// In en, this message translates to:
  /// **'Receipt attached'**
  String get fawranReceiptAttached;

  /// No description provided for @fawranTooManyTriesIn.
  ///
  /// In en, this message translates to:
  /// **'You’ve tried a few times. Please try again in {minutes} min.'**
  String fawranTooManyTriesIn(int minutes);

  /// No description provided for @walletTitle.
  ///
  /// In en, this message translates to:
  /// **'Al Bahar wallet'**
  String get walletTitle;

  /// No description provided for @walletLead.
  ///
  /// In en, this message translates to:
  /// **'Refunds and rewards land here instantly. Use your balance at checkout: it pays first, and the rest goes on your usual way to pay.'**
  String get walletLead;

  /// No description provided for @walletExpiry.
  ///
  /// In en, this message translates to:
  /// **'{days, plural, =1{Credit stays usable for one day from the day it’s added.} other{Credit stays usable for {days} days from the day it’s added.}}'**
  String walletExpiry(int days);

  /// No description provided for @walletExpiryNext.
  ///
  /// In en, this message translates to:
  /// **'{days, plural, =1{Credit stays usable for one day. The next amount ends on {date}.} other{Credit stays usable for {days} days. The next amount ends on {date}.}}'**
  String walletExpiryNext(int days, String date);

  /// No description provided for @walletUsableUntil.
  ///
  /// In en, this message translates to:
  /// **'usable until {date}'**
  String walletUsableUntil(String date);

  /// No description provided for @walletHowRefunds.
  ///
  /// In en, this message translates to:
  /// **'Faster refunds'**
  String get walletHowRefunds;

  /// No description provided for @walletHowRefundsBody.
  ///
  /// In en, this message translates to:
  /// **'Money back on a cancelled or returned item can come straight to your wallet, with no waiting for the bank.'**
  String get walletHowRefundsBody;

  /// No description provided for @walletHowPay.
  ///
  /// In en, this message translates to:
  /// **'Pay part or all'**
  String get walletHowPay;

  /// No description provided for @walletHowPayBody.
  ///
  /// In en, this message translates to:
  /// **'Turn on “Use my wallet balance” at checkout. If it covers the order, you’re done; if not, pay the rest as you like.'**
  String get walletHowPayBody;

  /// No description provided for @walletHowRewards.
  ///
  /// In en, this message translates to:
  /// **'Rewards'**
  String get walletHowRewards;

  /// No description provided for @walletHowRewardsBody.
  ///
  /// In en, this message translates to:
  /// **'Thank-you credits and rewards for inviting friends are added here too.'**
  String get walletHowRewardsBody;

  /// No description provided for @walletHistory.
  ///
  /// In en, this message translates to:
  /// **'Wallet activity'**
  String get walletHistory;

  /// No description provided for @walletNoHistory.
  ///
  /// In en, this message translates to:
  /// **'No activity yet. Refunds and rewards will appear here.'**
  String get walletNoHistory;

  /// No description provided for @walletBalanceAfter.
  ///
  /// In en, this message translates to:
  /// **'Balance {balance}'**
  String walletBalanceAfter(String balance);

  /// No description provided for @walletOffTitle.
  ///
  /// In en, this message translates to:
  /// **'The wallet isn’t available right now'**
  String get walletOffTitle;

  /// No description provided for @walletOffBody.
  ///
  /// In en, this message translates to:
  /// **'Your balance is safe with us. You’ll see it here again as soon as the wallet is back.'**
  String get walletOffBody;

  /// No description provided for @walletSourceRefund.
  ///
  /// In en, this message translates to:
  /// **'Refund'**
  String get walletSourceRefund;

  /// No description provided for @walletSourceOrderPayment.
  ///
  /// In en, this message translates to:
  /// **'Paid towards an order'**
  String get walletSourceOrderPayment;

  /// No description provided for @walletSourceOrderReversal.
  ///
  /// In en, this message translates to:
  /// **'Returned from an order'**
  String get walletSourceOrderReversal;

  /// No description provided for @walletSourceReferral.
  ///
  /// In en, this message translates to:
  /// **'Reward for inviting a friend'**
  String get walletSourceReferral;

  /// No description provided for @walletSourceGoodwill.
  ///
  /// In en, this message translates to:
  /// **'A thank-you from Al Bahar'**
  String get walletSourceGoodwill;

  /// No description provided for @walletSourceCorrection.
  ///
  /// In en, this message translates to:
  /// **'Balance correction'**
  String get walletSourceCorrection;

  /// No description provided for @walletSourceExpiry.
  ///
  /// In en, this message translates to:
  /// **'Credit expired'**
  String get walletSourceExpiry;

  /// No description provided for @walletSourceFawranOverpayment.
  ///
  /// In en, this message translates to:
  /// **'Extra amount from a Fawran transfer'**
  String get walletSourceFawranOverpayment;

  /// No description provided for @walletCheckoutUse.
  ///
  /// In en, this message translates to:
  /// **'Use my wallet balance ({balance})'**
  String walletCheckoutUse(String balance);

  /// No description provided for @walletCheckoutHint.
  ///
  /// In en, this message translates to:
  /// **'You have {balance} in your Al Bahar wallet.'**
  String walletCheckoutHint(String balance);

  /// No description provided for @walletCheckoutCoversAll.
  ///
  /// In en, this message translates to:
  /// **'Your wallet covers this order in full. Nothing more to pay.'**
  String get walletCheckoutCoversAll;

  /// No description provided for @walletCheckoutPartial.
  ///
  /// In en, this message translates to:
  /// **'{applied} from your wallet. {due} left to pay with the option below.'**
  String walletCheckoutPartial(String applied, String due);

  /// No description provided for @walletPaidFrom.
  ///
  /// In en, this message translates to:
  /// **'From your wallet'**
  String get walletPaidFrom;

  /// No description provided for @walletLeftToPay.
  ///
  /// In en, this message translates to:
  /// **'Left to pay'**
  String get walletLeftToPay;

  /// No description provided for @paymentReasonCodRestricted.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery is paused on your account for now. You can pay by card or Fawran transfer, or collect from a branch.'**
  String get paymentReasonCodRestricted;

  /// No description provided for @paymentReasonCodFirstOrderMax.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery is available up to {max} on a first order. Card, Fawran transfer and branch pickup are all welcome.'**
  String paymentReasonCodFirstOrderMax(String max);

  /// No description provided for @paymentReasonCodFirstOrderLimit.
  ///
  /// In en, this message translates to:
  /// **'For a first order of this size, please pay by card or Fawran transfer, or collect from a branch.'**
  String get paymentReasonCodFirstOrderLimit;

  /// No description provided for @inviteStep3Window.
  ///
  /// In en, this message translates to:
  /// **'{days, plural, =1{Once the order is delivered and a day has passed, your reward is on its way.} other{Once the order is delivered and {days} days have passed, your reward is on its way.}}'**
  String inviteStep3Window(int days);

  /// No description provided for @inviteRewardToWallet.
  ///
  /// In en, this message translates to:
  /// **'Money rewards go straight to your Al Bahar wallet.'**
  String get inviteRewardToWallet;

  /// No description provided for @inviteRewardToPoints.
  ///
  /// In en, this message translates to:
  /// **'Rewards are added to your reward points.'**
  String get inviteRewardToPoints;

  /// No description provided for @inviteRewardToCoupon.
  ///
  /// In en, this message translates to:
  /// **'Rewards come as a personal coupon.'**
  String get inviteRewardToCoupon;

  /// No description provided for @inviteFairPlay.
  ///
  /// In en, this message translates to:
  /// **'Invitations are for new customers with their own phone number. Rewards for cancelled or refunded orders are not paid.'**
  String get inviteFairPlay;

  /// No description provided for @inviteWelcomeTitle.
  ///
  /// In en, this message translates to:
  /// **'Your welcome gift'**
  String get inviteWelcomeTitle;

  /// No description provided for @inviteWelcomeBody.
  ///
  /// In en, this message translates to:
  /// **'Use this coupon on your first order.'**
  String get inviteWelcomeBody;

  /// No description provided for @inviteRewardExpected.
  ///
  /// In en, this message translates to:
  /// **'Reward expected {date}'**
  String inviteRewardExpected(String date);

  /// No description provided for @inviteStatusOrdered.
  ///
  /// In en, this message translates to:
  /// **'Ordered'**
  String get inviteStatusOrdered;

  /// No description provided for @inviteOrdered.
  ///
  /// In en, this message translates to:
  /// **'Ordered'**
  String get inviteOrdered;

  /// No description provided for @inviteSms.
  ///
  /// In en, this message translates to:
  /// **'Text message'**
  String get inviteSms;

  /// No description provided for @kitsEyebrow.
  ///
  /// In en, this message translates to:
  /// **'Ready-made kits'**
  String get kitsEyebrow;

  /// No description provided for @kitsHomeTitle.
  ///
  /// In en, this message translates to:
  /// **'Ready-made kits, better together'**
  String get kitsHomeTitle;

  /// No description provided for @kitsTitle.
  ///
  /// In en, this message translates to:
  /// **'Ready-made kits'**
  String get kitsTitle;

  /// No description provided for @kitsSubtitle.
  ///
  /// In en, this message translates to:
  /// **'Hand-picked sets of home essentials at one better price, delivered together from one branch.'**
  String get kitsSubtitle;

  /// No description provided for @kitsSeeAll.
  ///
  /// In en, this message translates to:
  /// **'All kits'**
  String get kitsSeeAll;

  /// No description provided for @kitsProductTitle.
  ///
  /// In en, this message translates to:
  /// **'Save more with a kit'**
  String get kitsProductTitle;

  /// No description provided for @kitsCategoryTitle.
  ///
  /// In en, this message translates to:
  /// **'Kits for this aisle'**
  String get kitsCategoryTitle;

  /// No description provided for @kitItemsCount.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 item} other{{count} items}}'**
  String kitItemsCount(int count);

  /// No description provided for @kitSavePercent.
  ///
  /// In en, this message translates to:
  /// **'Save {percent}%'**
  String kitSavePercent(int percent);

  /// No description provided for @kitSaveMoney.
  ///
  /// In en, this message translates to:
  /// **'Save {amount}'**
  String kitSaveMoney(String amount);

  /// No description provided for @kitInsteadOf.
  ///
  /// In en, this message translates to:
  /// **'Instead of {amount}'**
  String kitInsteadOf(String amount);

  /// No description provided for @kitAdd.
  ///
  /// In en, this message translates to:
  /// **'Add kit'**
  String get kitAdd;

  /// No description provided for @kitAdded.
  ///
  /// In en, this message translates to:
  /// **'Kit added to your cart'**
  String get kitAdded;

  /// No description provided for @kitSoldOut.
  ///
  /// In en, this message translates to:
  /// **'Not available at your branch right now'**
  String get kitSoldOut;

  /// No description provided for @kitLimitReached.
  ///
  /// In en, this message translates to:
  /// **'You have the most of this kit allowed'**
  String get kitLimitReached;

  /// No description provided for @kitLimitPerCustomer.
  ///
  /// In en, this message translates to:
  /// **'Up to {count} per customer'**
  String kitLimitPerCustomer(int count);

  /// No description provided for @kitInside.
  ///
  /// In en, this message translates to:
  /// **'In this kit'**
  String get kitInside;

  /// No description provided for @kitEnds.
  ///
  /// In en, this message translates to:
  /// **'Offer ends {date}'**
  String kitEnds(String date);

  /// No description provided for @kitSignIn.
  ///
  /// In en, this message translates to:
  /// **'Sign in to add a kit to your cart.'**
  String get kitSignIn;

  /// No description provided for @kitCartLabel.
  ///
  /// In en, this message translates to:
  /// **'Kit'**
  String get kitCartLabel;

  /// No description provided for @kitCartSaving.
  ///
  /// In en, this message translates to:
  /// **'You save {amount}'**
  String kitCartSaving(String amount);

  /// No description provided for @kitIssueUnavailable.
  ///
  /// In en, this message translates to:
  /// **'This kit is no longer available. Please remove it.'**
  String get kitIssueUnavailable;

  /// No description provided for @kitIssueLimit.
  ///
  /// In en, this message translates to:
  /// **'More than you can buy of this kit. Please lower the number.'**
  String get kitIssueLimit;

  /// No description provided for @kitIssueStock.
  ///
  /// In en, this message translates to:
  /// **'Not enough in stock for this many. Please lower the number.'**
  String get kitIssueStock;

  /// No description provided for @kitPriceChanged.
  ///
  /// In en, this message translates to:
  /// **'The price of this kit has changed since you added it.'**
  String get kitPriceChanged;

  /// No description provided for @kitRemove.
  ///
  /// In en, this message translates to:
  /// **'Remove kit'**
  String get kitRemove;

  /// No description provided for @kitNotFound.
  ///
  /// In en, this message translates to:
  /// **'This kit is no longer available'**
  String get kitNotFound;

  /// No description provided for @kitsEmpty.
  ///
  /// In en, this message translates to:
  /// **'No kits right now'**
  String get kitsEmpty;

  /// No description provided for @kitsEmptyMessage.
  ///
  /// In en, this message translates to:
  /// **'New kits arrive often. Have a look around the shop meanwhile.'**
  String get kitsEmptyMessage;

  /// No description provided for @kitOrderLabel.
  ///
  /// In en, this message translates to:
  /// **'Kit: {name}'**
  String kitOrderLabel(String name);

  /// No description provided for @kitOrderSaved.
  ///
  /// In en, this message translates to:
  /// **'Saved {amount}'**
  String kitOrderSaved(String amount);

  /// No description provided for @kitSavingsRow.
  ///
  /// In en, this message translates to:
  /// **'Kits'**
  String get kitSavingsRow;

  /// No description provided for @kitQuantity.
  ///
  /// In en, this message translates to:
  /// **'Number of kits'**
  String get kitQuantity;

  /// No description provided for @rateTitle.
  ///
  /// In en, this message translates to:
  /// **'How was your order?'**
  String get rateTitle;

  /// No description provided for @rateSubtitle.
  ///
  /// In en, this message translates to:
  /// **'Your opinion helps us serve you better.'**
  String get rateSubtitle;

  /// No description provided for @rateOrder.
  ///
  /// In en, this message translates to:
  /// **'Your order'**
  String get rateOrder;

  /// No description provided for @rateDriver.
  ///
  /// In en, this message translates to:
  /// **'Your driver {name}'**
  String rateDriver(String name);

  /// No description provided for @rateStars.
  ///
  /// In en, this message translates to:
  /// **'{count} out of 5'**
  String rateStars(int count);

  /// No description provided for @rateWord1.
  ///
  /// In en, this message translates to:
  /// **'Very poor'**
  String get rateWord1;

  /// No description provided for @rateWord2.
  ///
  /// In en, this message translates to:
  /// **'Poor'**
  String get rateWord2;

  /// No description provided for @rateWord3.
  ///
  /// In en, this message translates to:
  /// **'Okay'**
  String get rateWord3;

  /// No description provided for @rateWord4.
  ///
  /// In en, this message translates to:
  /// **'Good'**
  String get rateWord4;

  /// No description provided for @rateWord5.
  ///
  /// In en, this message translates to:
  /// **'Excellent'**
  String get rateWord5;

  /// No description provided for @rateComment.
  ///
  /// In en, this message translates to:
  /// **'Anything to add? (optional)'**
  String get rateComment;

  /// No description provided for @rateDriverComment.
  ///
  /// In en, this message translates to:
  /// **'A word for the driver (optional)'**
  String get rateDriverComment;

  /// No description provided for @rateSend.
  ///
  /// In en, this message translates to:
  /// **'Send my rating'**
  String get rateSend;

  /// No description provided for @rateThanks.
  ///
  /// In en, this message translates to:
  /// **'Thank you for your rating'**
  String get rateThanks;

  /// No description provided for @rateThanksLow.
  ///
  /// In en, this message translates to:
  /// **'We are sorry it was not perfect. Our team will look into it and may contact you.'**
  String get rateThanksLow;

  /// No description provided for @rateThanksText.
  ///
  /// In en, this message translates to:
  /// **'We read every rating. It helps us keep our service at its best.'**
  String get rateThanksText;

  /// No description provided for @rateProducts.
  ///
  /// In en, this message translates to:
  /// **'Rate what you bought'**
  String get rateProducts;

  /// No description provided for @rateProductsText.
  ///
  /// In en, this message translates to:
  /// **'A few words help other customers choose.'**
  String get rateProductsText;

  /// No description provided for @rateReview.
  ///
  /// In en, this message translates to:
  /// **'Write a review'**
  String get rateReview;

  /// No description provided for @rateReviewed.
  ///
  /// In en, this message translates to:
  /// **'Reviewed'**
  String get rateReviewed;

  /// No description provided for @rateUntil.
  ///
  /// In en, this message translates to:
  /// **'You can rate this order until {date}'**
  String rateUntil(String date);

  /// No description provided for @ratePick.
  ///
  /// In en, this message translates to:
  /// **'Choose the stars first'**
  String get ratePick;

  /// No description provided for @alertFromWishlist.
  ///
  /// In en, this message translates to:
  /// **'From your wishlist'**
  String get alertFromWishlist;

  /// No description provided for @alertsStopAll.
  ///
  /// In en, this message translates to:
  /// **'Stop all alerts'**
  String get alertsStopAll;

  /// No description provided for @alertsStopAllConfirm.
  ///
  /// In en, this message translates to:
  /// **'Stop every alert? We will also stop watching the prices of your wishlist.'**
  String get alertsStopAllConfirm;

  /// No description provided for @alertsStopAllYes.
  ///
  /// In en, this message translates to:
  /// **'Yes, stop all'**
  String get alertsStopAllYes;

  /// No description provided for @alertsStoppedAll.
  ///
  /// In en, this message translates to:
  /// **'All alerts stopped'**
  String get alertsStoppedAll;

  /// No description provided for @alertsCalmNote.
  ///
  /// In en, this message translates to:
  /// **'We send you at most one message a day about your alerts.'**
  String get alertsCalmNote;

  /// No description provided for @listSeparator.
  ///
  /// In en, this message translates to:
  /// **', '**
  String get listSeparator;

  /// No description provided for @repeatTitle.
  ///
  /// In en, this message translates to:
  /// **'Repeat orders'**
  String get repeatTitle;

  /// No description provided for @repeatBadge.
  ///
  /// In en, this message translates to:
  /// **'Repeat'**
  String get repeatBadge;

  /// No description provided for @repeatIntro.
  ///
  /// In en, this message translates to:
  /// **'Your household essentials, delivered on your rhythm at today\'s prices. Skip, pause or change anything whenever you like.'**
  String get repeatIntro;

  /// No description provided for @repeatIntroSaving.
  ///
  /// In en, this message translates to:
  /// **'Your household essentials, delivered on your rhythm at today\'s prices, with {percent}% off every repeat order. Skip, pause or change anything whenever you like.'**
  String repeatIntroSaving(String percent);

  /// No description provided for @repeatOff.
  ///
  /// In en, this message translates to:
  /// **'Repeat orders aren\'t available right now. You can still order again from any past order.'**
  String get repeatOff;

  /// No description provided for @repeatNone.
  ///
  /// In en, this message translates to:
  /// **'No repeat orders yet'**
  String get repeatNone;

  /// No description provided for @repeatNoneText.
  ///
  /// In en, this message translates to:
  /// **'Open any past order or your bag and tap “Repeat this order” to have it delivered every few weeks.'**
  String get repeatNoneText;

  /// No description provided for @repeatThis.
  ///
  /// In en, this message translates to:
  /// **'Repeat this order'**
  String get repeatThis;

  /// No description provided for @repeatFromCart.
  ///
  /// In en, this message translates to:
  /// **'Make it a repeat order'**
  String get repeatFromCart;

  /// No description provided for @repeatSetupTitle.
  ///
  /// In en, this message translates to:
  /// **'Set up a repeat order'**
  String get repeatSetupTitle;

  /// No description provided for @repeatEditTitle.
  ///
  /// In en, this message translates to:
  /// **'Change repeat order'**
  String get repeatEditTitle;

  /// No description provided for @repeatSetupText.
  ///
  /// In en, this message translates to:
  /// **'We place it for you on each date at that day\'s prices and remind you the evening before.'**
  String get repeatSetupText;

  /// No description provided for @repeatSetupTextSaving.
  ///
  /// In en, this message translates to:
  /// **'We place it for you on each date at that day\'s prices, with {percent}% off, and remind you the evening before.'**
  String repeatSetupTextSaving(String percent);

  /// No description provided for @repeatSkippedItems.
  ///
  /// In en, this message translates to:
  /// **'These are no longer available, so we left them out: {names}'**
  String repeatSkippedItems(String names);

  /// No description provided for @repeatItems.
  ///
  /// In en, this message translates to:
  /// **'Items'**
  String get repeatItems;

  /// No description provided for @repeatItemUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Not available right now. If it\'s still out on the day, we\'ll send the rest and let you know.'**
  String get repeatItemUnavailable;

  /// No description provided for @repeatRemoveItem.
  ///
  /// In en, this message translates to:
  /// **'Remove'**
  String get repeatRemoveItem;

  /// No description provided for @repeatHowOften.
  ///
  /// In en, this message translates to:
  /// **'How often'**
  String get repeatHowOften;

  /// No description provided for @repeatEveryWeek.
  ///
  /// In en, this message translates to:
  /// **'Every week'**
  String get repeatEveryWeek;

  /// No description provided for @repeatEveryNWeeks.
  ///
  /// In en, this message translates to:
  /// **'Every {weeks} weeks'**
  String repeatEveryNWeeks(int weeks);

  /// No description provided for @repeatFirstDate.
  ///
  /// In en, this message translates to:
  /// **'First delivery'**
  String get repeatFirstDate;

  /// No description provided for @repeatNextDate.
  ///
  /// In en, this message translates to:
  /// **'Next delivery'**
  String get repeatNextDate;

  /// No description provided for @repeatThenOn.
  ///
  /// In en, this message translates to:
  /// **'Then: {dates}'**
  String repeatThenOn(String dates);

  /// No description provided for @repeatWhenNote.
  ///
  /// In en, this message translates to:
  /// **'We\'ll remind you the day before at {reminder} and place the order at {place} on the day.'**
  String repeatWhenNote(String reminder, String place);

  /// No description provided for @repeatWhere.
  ///
  /// In en, this message translates to:
  /// **'Delivery or pickup'**
  String get repeatWhere;

  /// No description provided for @repeatDelivery.
  ///
  /// In en, this message translates to:
  /// **'Delivery'**
  String get repeatDelivery;

  /// No description provided for @repeatPickup.
  ///
  /// In en, this message translates to:
  /// **'Pickup'**
  String get repeatPickup;

  /// No description provided for @repeatAddress.
  ///
  /// In en, this message translates to:
  /// **'Delivery address'**
  String get repeatAddress;

  /// No description provided for @repeatChooseAddress.
  ///
  /// In en, this message translates to:
  /// **'Choose an address'**
  String get repeatChooseAddress;

  /// No description provided for @repeatBranch.
  ///
  /// In en, this message translates to:
  /// **'Pickup branch'**
  String get repeatBranch;

  /// No description provided for @repeatChooseBranch.
  ///
  /// In en, this message translates to:
  /// **'Choose a branch'**
  String get repeatChooseBranch;

  /// No description provided for @repeatWindow.
  ///
  /// In en, this message translates to:
  /// **'Preferred time'**
  String get repeatWindow;

  /// No description provided for @repeatWindowAny.
  ///
  /// In en, this message translates to:
  /// **'Any time'**
  String get repeatWindowAny;

  /// No description provided for @repeatWindowMorning.
  ///
  /// In en, this message translates to:
  /// **'Morning'**
  String get repeatWindowMorning;

  /// No description provided for @repeatWindowAfternoon.
  ///
  /// In en, this message translates to:
  /// **'Afternoon'**
  String get repeatWindowAfternoon;

  /// No description provided for @repeatWindowEvening.
  ///
  /// In en, this message translates to:
  /// **'Evening'**
  String get repeatWindowEvening;

  /// No description provided for @repeatPayment.
  ///
  /// In en, this message translates to:
  /// **'Payment'**
  String get repeatPayment;

  /// No description provided for @repeatMethodSadad.
  ///
  /// In en, this message translates to:
  /// **'Card (SADAD)'**
  String get repeatMethodSadad;

  /// No description provided for @repeatMethodCod.
  ///
  /// In en, this message translates to:
  /// **'Cash on delivery'**
  String get repeatMethodCod;

  /// No description provided for @repeatMethodPayAtPickup.
  ///
  /// In en, this message translates to:
  /// **'Pay at pickup'**
  String get repeatMethodPayAtPickup;

  /// No description provided for @repeatMethodFawran.
  ///
  /// In en, this message translates to:
  /// **'Fawran bank transfer'**
  String get repeatMethodFawran;

  /// No description provided for @repeatMethodNoteSadad.
  ///
  /// In en, this message translates to:
  /// **'We\'ll send you a secure payment link each time an order is placed.'**
  String get repeatMethodNoteSadad;

  /// No description provided for @repeatMethodNoteCod.
  ///
  /// In en, this message translates to:
  /// **'Pay the driver when it arrives.'**
  String get repeatMethodNoteCod;

  /// No description provided for @repeatMethodNotePayAtPickup.
  ///
  /// In en, this message translates to:
  /// **'Pay at the branch when you collect it.'**
  String get repeatMethodNotePayAtPickup;

  /// No description provided for @repeatMethodNoteFawran.
  ///
  /// In en, this message translates to:
  /// **'Send the transfer after each order is placed; we confirm it before it goes out.'**
  String get repeatMethodNoteFawran;

  /// No description provided for @repeatNoPayment.
  ///
  /// In en, this message translates to:
  /// **'We\'ll show the payment options once the items and address are set.'**
  String get repeatNoPayment;

  /// No description provided for @repeatEstimate.
  ///
  /// In en, this message translates to:
  /// **'Today\'s estimate'**
  String get repeatEstimate;

  /// No description provided for @repeatSavingLine.
  ///
  /// In en, this message translates to:
  /// **'Repeat order saving ({percent}%)'**
  String repeatSavingLine(String percent);

  /// No description provided for @repeatOtherSavings.
  ///
  /// In en, this message translates to:
  /// **'Other savings'**
  String get repeatOtherSavings;

  /// No description provided for @repeatDeliveryFee.
  ///
  /// In en, this message translates to:
  /// **'Delivery'**
  String get repeatDeliveryFee;

  /// No description provided for @repeatFree.
  ///
  /// In en, this message translates to:
  /// **'Free'**
  String get repeatFree;

  /// No description provided for @repeatEachOrder.
  ///
  /// In en, this message translates to:
  /// **'Each order'**
  String get repeatEachOrder;

  /// No description provided for @repeatPricesNote.
  ///
  /// In en, this message translates to:
  /// **'Each order uses that day\'s prices. If the total changes by much, we\'ll tell you in the reminder.'**
  String get repeatPricesNote;

  /// No description provided for @repeatStart.
  ///
  /// In en, this message translates to:
  /// **'Start repeat order'**
  String get repeatStart;

  /// No description provided for @repeatSave.
  ///
  /// In en, this message translates to:
  /// **'Save changes'**
  String get repeatSave;

  /// No description provided for @repeatCreated.
  ///
  /// In en, this message translates to:
  /// **'Your repeat order is set up. We\'ll remind you the day before.'**
  String get repeatCreated;

  /// No description provided for @repeatSaved.
  ///
  /// In en, this message translates to:
  /// **'Changes saved.'**
  String get repeatSaved;

  /// No description provided for @repeatErrNoItems.
  ///
  /// In en, this message translates to:
  /// **'Please keep at least one item.'**
  String get repeatErrNoItems;

  /// No description provided for @repeatErrAddress.
  ///
  /// In en, this message translates to:
  /// **'Please choose a delivery address.'**
  String get repeatErrAddress;

  /// No description provided for @repeatErrBranch.
  ///
  /// In en, this message translates to:
  /// **'Please choose a pickup branch.'**
  String get repeatErrBranch;

  /// No description provided for @repeatErrPayment.
  ///
  /// In en, this message translates to:
  /// **'Please choose how you\'d like to pay.'**
  String get repeatErrPayment;

  /// No description provided for @repeatErrDate.
  ///
  /// In en, this message translates to:
  /// **'Please choose a date from tomorrow onwards.'**
  String get repeatErrDate;

  /// No description provided for @repeatNextOn.
  ///
  /// In en, this message translates to:
  /// **'Next: {date}'**
  String repeatNextOn(String date);

  /// No description provided for @repeatPausedText.
  ///
  /// In en, this message translates to:
  /// **'Paused. Nothing will be placed until you resume it.'**
  String get repeatPausedText;

  /// No description provided for @repeatAboutEach.
  ///
  /// In en, this message translates to:
  /// **'About, per order'**
  String get repeatAboutEach;

  /// No description provided for @repeatYouSave.
  ///
  /// In en, this message translates to:
  /// **'You save {amount} ({percent}%)'**
  String repeatYouSave(String amount, String percent);

  /// No description provided for @repeatPickupAt.
  ///
  /// In en, this message translates to:
  /// **'Pickup at {branch}'**
  String repeatPickupAt(String branch);

  /// No description provided for @repeatActionEdit.
  ///
  /// In en, this message translates to:
  /// **'Change'**
  String get repeatActionEdit;

  /// No description provided for @repeatActionSkip.
  ///
  /// In en, this message translates to:
  /// **'Skip next'**
  String get repeatActionSkip;

  /// No description provided for @repeatActionPause.
  ///
  /// In en, this message translates to:
  /// **'Pause'**
  String get repeatActionPause;

  /// No description provided for @repeatActionResume.
  ///
  /// In en, this message translates to:
  /// **'Resume'**
  String get repeatActionResume;

  /// No description provided for @repeatActionCancel.
  ///
  /// In en, this message translates to:
  /// **'Cancel'**
  String get repeatActionCancel;

  /// No description provided for @repeatDoneSkip.
  ///
  /// In en, this message translates to:
  /// **'Skipped. The next one is on {date}.'**
  String repeatDoneSkip(String date);

  /// No description provided for @repeatDonePause.
  ///
  /// In en, this message translates to:
  /// **'Paused. Resume it whenever you\'re ready.'**
  String get repeatDonePause;

  /// No description provided for @repeatDoneResume.
  ///
  /// In en, this message translates to:
  /// **'Welcome back. The next one is on {date}.'**
  String repeatDoneResume(String date);

  /// No description provided for @repeatDoneCancel.
  ///
  /// In en, this message translates to:
  /// **'Repeat order cancelled.'**
  String get repeatDoneCancel;

  /// No description provided for @repeatCancelTitle.
  ///
  /// In en, this message translates to:
  /// **'Cancel this repeat order?'**
  String get repeatCancelTitle;

  /// No description provided for @repeatCancelBody.
  ///
  /// In en, this message translates to:
  /// **'No more orders will be placed from it. Orders already placed are not affected.'**
  String get repeatCancelBody;

  /// No description provided for @repeatCancelConfirm.
  ///
  /// In en, this message translates to:
  /// **'Yes, cancel it'**
  String get repeatCancelConfirm;

  /// No description provided for @repeatKeep.
  ///
  /// In en, this message translates to:
  /// **'Keep it'**
  String get repeatKeep;

  /// No description provided for @repeatHistory.
  ///
  /// In en, this message translates to:
  /// **'Past dates'**
  String get repeatHistory;

  /// No description provided for @repeatHistoryNone.
  ///
  /// In en, this message translates to:
  /// **'Nothing yet. The first order will appear here.'**
  String get repeatHistoryNone;

  /// No description provided for @repeatLeftOut.
  ///
  /// In en, this message translates to:
  /// **'Left out: {names}'**
  String repeatLeftOut(String names);

  /// No description provided for @lowTitle.
  ///
  /// In en, this message translates to:
  /// **'Running low?'**
  String get lowTitle;

  /// No description provided for @lowIntro.
  ///
  /// In en, this message translates to:
  /// **'Based on how often you buy them, these may be running out soon. Tick what you need and we\'ll add it to your bag.'**
  String get lowIntro;

  /// No description provided for @lowOff.
  ///
  /// In en, this message translates to:
  /// **'These reminders aren\'t available right now.'**
  String get lowOff;

  /// No description provided for @lowNone.
  ///
  /// In en, this message translates to:
  /// **'Nothing running low'**
  String get lowNone;

  /// No description provided for @lowNoneText.
  ///
  /// In en, this message translates to:
  /// **'When something you buy regularly is about to run out, you\'ll find it here.'**
  String get lowNoneText;

  /// No description provided for @lowAllMuted.
  ///
  /// In en, this message translates to:
  /// **'“Running low?” reminders are off for you.'**
  String get lowAllMuted;

  /// No description provided for @lowTurnOn.
  ///
  /// In en, this message translates to:
  /// **'Turn them on'**
  String get lowTurnOn;

  /// No description provided for @lowOverdue.
  ///
  /// In en, this message translates to:
  /// **'Probably finished by now'**
  String get lowOverdue;

  /// No description provided for @lowDueToday.
  ///
  /// In en, this message translates to:
  /// **'Probably running out today'**
  String get lowDueToday;

  /// No description provided for @lowDueTomorrow.
  ///
  /// In en, this message translates to:
  /// **'Probably running out tomorrow'**
  String get lowDueTomorrow;

  /// No description provided for @lowDueIn.
  ///
  /// In en, this message translates to:
  /// **'Probably running out in {days} days'**
  String lowDueIn(int days);

  /// No description provided for @lowBasisLearned.
  ///
  /// In en, this message translates to:
  /// **'You usually buy it every {days} days'**
  String lowBasisLearned(int days);

  /// No description provided for @lowBasisTypical.
  ///
  /// In en, this message translates to:
  /// **'Usually reordered after about {days} days'**
  String lowBasisTypical(int days);

  /// No description provided for @lowMuteOne.
  ///
  /// In en, this message translates to:
  /// **'Don\'t remind me'**
  String get lowMuteOne;

  /// No description provided for @lowMuted.
  ///
  /// In en, this message translates to:
  /// **'We won\'t remind you about {name} again.'**
  String lowMuted(String name);

  /// No description provided for @lowReorder.
  ///
  /// In en, this message translates to:
  /// **'Add {count} to bag'**
  String lowReorder(int count);

  /// No description provided for @lowMakeRepeat.
  ///
  /// In en, this message translates to:
  /// **'Make it a repeat order'**
  String get lowMakeRepeat;

  /// No description provided for @lowAddedAll.
  ///
  /// In en, this message translates to:
  /// **'Added {count} to your bag.'**
  String lowAddedAll(int count);

  /// No description provided for @lowAddedSome.
  ///
  /// In en, this message translates to:
  /// **'Added {count} to your bag. Not available right now: {names}'**
  String lowAddedSome(int count, String names);

  /// No description provided for @lowAddedNone.
  ///
  /// In en, this message translates to:
  /// **'These aren\'t available right now. Please try again later.'**
  String get lowAddedNone;

  /// No description provided for @lowSettingsTitle.
  ///
  /// In en, this message translates to:
  /// **'“Running low?” reminders'**
  String get lowSettingsTitle;

  /// No description provided for @lowSettingsText.
  ///
  /// In en, this message translates to:
  /// **'At most one gentle reminder a week, never at night.'**
  String get lowSettingsText;

  /// No description provided for @lowMutedTitle.
  ///
  /// In en, this message translates to:
  /// **'You asked us not to remind you about:'**
  String get lowMutedTitle;

  /// No description provided for @lowUnmute.
  ///
  /// In en, this message translates to:
  /// **'Remind me again'**
  String get lowUnmute;

  /// No description provided for @accountCompany.
  ///
  /// In en, this message translates to:
  /// **'Company account'**
  String get accountCompany;

  /// No description provided for @companyOffTitle.
  ///
  /// In en, this message translates to:
  /// **'Company accounts are not open yet'**
  String get companyOffTitle;

  /// No description provided for @companyOffText.
  ///
  /// In en, this message translates to:
  /// **'Buying for a business? This service will appear here as soon as it opens.'**
  String get companyOffText;

  /// No description provided for @companyEyebrow.
  ///
  /// In en, this message translates to:
  /// **'Company account'**
  String get companyEyebrow;

  /// No description provided for @companyIntroTitle.
  ///
  /// In en, this message translates to:
  /// **'Buy for your business, the smart way'**
  String get companyIntroTitle;

  /// No description provided for @companyIntroText.
  ///
  /// In en, this message translates to:
  /// **'Open a company account for your office, hotel, clinic or team. Your colleagues order under one account, every invoice carries your company details, and your prices are set for you.'**
  String get companyIntroText;

  /// No description provided for @companyPerkPrices.
  ///
  /// In en, this message translates to:
  /// **'Company prices'**
  String get companyPerkPrices;

  /// No description provided for @companyPerkPricesText.
  ///
  /// In en, this message translates to:
  /// **'Your agreed prices appear across the store and at checkout.'**
  String get companyPerkPricesText;

  /// No description provided for @companyPerkTeam.
  ///
  /// In en, this message translates to:
  /// **'Your whole team'**
  String get companyPerkTeam;

  /// No description provided for @companyPerkTeamText.
  ///
  /// In en, this message translates to:
  /// **'Invite colleagues by phone and choose who manages the account.'**
  String get companyPerkTeamText;

  /// No description provided for @companyPerkInvoices.
  ///
  /// In en, this message translates to:
  /// **'Proper invoices'**
  String get companyPerkInvoices;

  /// No description provided for @companyPerkInvoicesText.
  ///
  /// In en, this message translates to:
  /// **'Your company name, CR number and PO number on every invoice.'**
  String get companyPerkInvoicesText;

  /// No description provided for @companyPerkAccount.
  ///
  /// In en, this message translates to:
  /// **'Pay on account'**
  String get companyPerkAccount;

  /// No description provided for @companyPerkAccountText.
  ///
  /// In en, this message translates to:
  /// **'Approved companies can order now and settle from a monthly statement.'**
  String get companyPerkAccountText;

  /// No description provided for @companyOptional.
  ///
  /// In en, this message translates to:
  /// **'optional'**
  String get companyOptional;

  /// No description provided for @companyApplyTitle.
  ///
  /// In en, this message translates to:
  /// **'Apply for a company account'**
  String get companyApplyTitle;

  /// No description provided for @companyApplyTitleChanges.
  ///
  /// In en, this message translates to:
  /// **'Update your application'**
  String get companyApplyTitleChanges;

  /// No description provided for @companyApplyText.
  ///
  /// In en, this message translates to:
  /// **'It takes two minutes. Our team reviews every application personally.'**
  String get companyApplyText;

  /// No description provided for @companyApplyReviewNote.
  ///
  /// In en, this message translates to:
  /// **'We will let you know the outcome by notification.'**
  String get companyApplyReviewNote;

  /// No description provided for @companyApplySend.
  ///
  /// In en, this message translates to:
  /// **'Send application'**
  String get companyApplySend;

  /// No description provided for @companyApplyResend.
  ///
  /// In en, this message translates to:
  /// **'Send the update'**
  String get companyApplyResend;

  /// No description provided for @companyApplySent.
  ///
  /// In en, this message translates to:
  /// **'Thank you. Your application is with our team.'**
  String get companyApplySent;

  /// No description provided for @companyApplyResent.
  ///
  /// In en, this message translates to:
  /// **'Thank you. Your updated application is with our team.'**
  String get companyApplyResent;

  /// No description provided for @companyApplyAgain.
  ///
  /// In en, this message translates to:
  /// **'Apply again'**
  String get companyApplyAgain;

  /// No description provided for @companyFieldNameEn.
  ///
  /// In en, this message translates to:
  /// **'Company name (English)'**
  String get companyFieldNameEn;

  /// No description provided for @companyFieldNameAr.
  ///
  /// In en, this message translates to:
  /// **'Company name (Arabic)'**
  String get companyFieldNameAr;

  /// No description provided for @companyFieldCr.
  ///
  /// In en, this message translates to:
  /// **'CR number'**
  String get companyFieldCr;

  /// No description provided for @companyFieldCrHint.
  ///
  /// In en, this message translates to:
  /// **'Commercial registration, as printed on your certificate.'**
  String get companyFieldCrHint;

  /// No description provided for @companyFieldContact.
  ///
  /// In en, this message translates to:
  /// **'Contact person'**
  String get companyFieldContact;

  /// No description provided for @companyFieldPhone.
  ///
  /// In en, this message translates to:
  /// **'Contact phone'**
  String get companyFieldPhone;

  /// No description provided for @companyFieldEmail.
  ///
  /// In en, this message translates to:
  /// **'Contact email'**
  String get companyFieldEmail;

  /// No description provided for @companyFieldAddress.
  ///
  /// In en, this message translates to:
  /// **'Delivery address'**
  String get companyFieldAddress;

  /// No description provided for @companyFieldSpend.
  ///
  /// In en, this message translates to:
  /// **'Expected monthly spend'**
  String get companyFieldSpend;

  /// No description provided for @companyFieldDocument.
  ///
  /// In en, this message translates to:
  /// **'CR document'**
  String get companyFieldDocument;

  /// No description provided for @companyFieldDocumentHint.
  ///
  /// In en, this message translates to:
  /// **'A photo or PDF of your commercial registration helps us approve you faster (up to 5 MB).'**
  String get companyFieldDocumentHint;

  /// No description provided for @companyDocChoose.
  ///
  /// In en, this message translates to:
  /// **'Choose a file'**
  String get companyDocChoose;

  /// No description provided for @companyDocChange.
  ///
  /// In en, this message translates to:
  /// **'Change file'**
  String get companyDocChange;

  /// No description provided for @companyDocRemove.
  ///
  /// In en, this message translates to:
  /// **'Remove the file'**
  String get companyDocRemove;

  /// No description provided for @companyDocKept.
  ///
  /// In en, this message translates to:
  /// **'The document you sent before is kept.'**
  String get companyDocKept;

  /// No description provided for @companyDocPrivate.
  ///
  /// In en, this message translates to:
  /// **'Only our accounts team can see this document.'**
  String get companyDocPrivate;

  /// No description provided for @companySpendUnder5k.
  ///
  /// In en, this message translates to:
  /// **'Under QAR 5,000 a month'**
  String get companySpendUnder5k;

  /// No description provided for @companySpend5k20k.
  ///
  /// In en, this message translates to:
  /// **'QAR 5,000 to 20,000 a month'**
  String get companySpend5k20k;

  /// No description provided for @companySpend20k50k.
  ///
  /// In en, this message translates to:
  /// **'QAR 20,000 to 50,000 a month'**
  String get companySpend20k50k;

  /// No description provided for @companySpendOver50k.
  ///
  /// In en, this message translates to:
  /// **'Over QAR 50,000 a month'**
  String get companySpendOver50k;

  /// No description provided for @companyErrName.
  ///
  /// In en, this message translates to:
  /// **'Please enter the company name in English.'**
  String get companyErrName;

  /// No description provided for @companyErrCr.
  ///
  /// In en, this message translates to:
  /// **'Please enter the CR number (letters, digits, - or /).'**
  String get companyErrCr;

  /// No description provided for @companyErrContact.
  ///
  /// In en, this message translates to:
  /// **'Please enter the contact person\'s name.'**
  String get companyErrContact;

  /// No description provided for @companyErrPhone.
  ///
  /// In en, this message translates to:
  /// **'Please enter a Qatar mobile number of 8 digits.'**
  String get companyErrPhone;

  /// No description provided for @companyErrEmail.
  ///
  /// In en, this message translates to:
  /// **'Please enter a valid email address.'**
  String get companyErrEmail;

  /// No description provided for @companyErrAddress.
  ///
  /// In en, this message translates to:
  /// **'Please choose the delivery address.'**
  String get companyErrAddress;

  /// No description provided for @companyErrSpend.
  ///
  /// In en, this message translates to:
  /// **'Please choose the expected monthly spend.'**
  String get companyErrSpend;

  /// No description provided for @companyErrDocType.
  ///
  /// In en, this message translates to:
  /// **'Please choose a photo (JPG, PNG, WebP) or a PDF.'**
  String get companyErrDocType;

  /// No description provided for @companyErrDocSize.
  ///
  /// In en, this message translates to:
  /// **'This file is larger than 5 MB. Please choose a smaller one.'**
  String get companyErrDocSize;

  /// No description provided for @companyErrOff.
  ///
  /// In en, this message translates to:
  /// **'Company accounts are not available right now.'**
  String get companyErrOff;

  /// No description provided for @companyErrBusy.
  ///
  /// In en, this message translates to:
  /// **'That was a lot of requests in a short time. Please try again in a little while.'**
  String get companyErrBusy;

  /// No description provided for @companyStatusTitle.
  ///
  /// In en, this message translates to:
  /// **'Your application'**
  String get companyStatusTitle;

  /// No description provided for @companyStatusReviewText.
  ///
  /// In en, this message translates to:
  /// **'Thank you. Our team is reviewing your application and will let you know by notification.'**
  String get companyStatusReviewText;

  /// No description provided for @companyStatusChangesText.
  ///
  /// In en, this message translates to:
  /// **'Our team needs a small change before approving. Please update the details below and send them again.'**
  String get companyStatusChangesText;

  /// No description provided for @companyStatusDeclinedText.
  ///
  /// In en, this message translates to:
  /// **'We could not approve this application. You are welcome to apply again with updated details.'**
  String get companyStatusDeclinedText;

  /// No description provided for @companyStatusReason.
  ///
  /// In en, this message translates to:
  /// **'Note from our team'**
  String get companyStatusReason;

  /// No description provided for @companyStatusSent.
  ///
  /// In en, this message translates to:
  /// **'Sent'**
  String get companyStatusSent;

  /// No description provided for @companyInviteWaiting.
  ///
  /// In en, this message translates to:
  /// **'Invitations'**
  String get companyInviteWaiting;

  /// No description provided for @companyInviteTitle.
  ///
  /// In en, this message translates to:
  /// **'{name} invited you to their company account'**
  String companyInviteTitle(String name);

  /// No description provided for @companyInviteAs.
  ///
  /// In en, this message translates to:
  /// **'You would join as {role}.'**
  String companyInviteAs(String role);

  /// No description provided for @companyInviteAccept.
  ///
  /// In en, this message translates to:
  /// **'Join'**
  String get companyInviteAccept;

  /// No description provided for @companyInviteDecline.
  ///
  /// In en, this message translates to:
  /// **'Not now'**
  String get companyInviteDecline;

  /// No description provided for @companyInviteJoined.
  ///
  /// In en, this message translates to:
  /// **'Welcome aboard. You can now order for your company.'**
  String get companyInviteJoined;

  /// No description provided for @companyInviteDeclined.
  ///
  /// In en, this message translates to:
  /// **'Invitation declined.'**
  String get companyInviteDeclined;

  /// No description provided for @companyRoleAdmin.
  ///
  /// In en, this message translates to:
  /// **'Admin'**
  String get companyRoleAdmin;

  /// No description provided for @companyRoleBuyer.
  ///
  /// In en, this message translates to:
  /// **'Buyer'**
  String get companyRoleBuyer;

  /// No description provided for @companyRoleAdminText.
  ///
  /// In en, this message translates to:
  /// **'Admins order for the company, manage colleagues and see the account and statements.'**
  String get companyRoleAdminText;

  /// No description provided for @companyRoleBuyerText.
  ///
  /// In en, this message translates to:
  /// **'Buyers order for the company at its prices.'**
  String get companyRoleBuyerText;

  /// No description provided for @companyOwner.
  ///
  /// In en, this message translates to:
  /// **'Owner'**
  String get companyOwner;

  /// No description provided for @companySuspended.
  ///
  /// In en, this message translates to:
  /// **'Paused'**
  String get companySuspended;

  /// No description provided for @companySuspendedText.
  ///
  /// In en, this message translates to:
  /// **'This company account is paused for now, so orders are placed at the usual prices. Please contact us and we will help right away.'**
  String get companySuspendedText;

  /// No description provided for @companyContactUs.
  ///
  /// In en, this message translates to:
  /// **'Contact us'**
  String get companyContactUs;

  /// No description provided for @companyTabMembers.
  ///
  /// In en, this message translates to:
  /// **'Colleagues'**
  String get companyTabMembers;

  /// No description provided for @companyTabAccount.
  ///
  /// In en, this message translates to:
  /// **'Account'**
  String get companyTabAccount;

  /// No description provided for @companyTabStatement.
  ///
  /// In en, this message translates to:
  /// **'Statements'**
  String get companyTabStatement;

  /// No description provided for @companyFactPrices.
  ///
  /// In en, this message translates to:
  /// **'Your prices'**
  String get companyFactPrices;

  /// No description provided for @companyFactPricesValue.
  ///
  /// In en, this message translates to:
  /// **'{n}% off across the store'**
  String companyFactPricesValue(String n);

  /// No description provided for @companyFactPricesSpecial.
  ///
  /// In en, this message translates to:
  /// **'Agreed prices on selected items'**
  String get companyFactPricesSpecial;

  /// No description provided for @companyFactInvoices.
  ///
  /// In en, this message translates to:
  /// **'Invoices'**
  String get companyFactInvoices;

  /// No description provided for @companyFactInvoicesValue.
  ///
  /// In en, this message translates to:
  /// **'Company name, CR and PO number'**
  String get companyFactInvoicesValue;

  /// No description provided for @companyFactOnAccount.
  ///
  /// In en, this message translates to:
  /// **'Pay on account'**
  String get companyFactOnAccount;

  /// No description provided for @companyFactOnAccountValue.
  ///
  /// In en, this message translates to:
  /// **'Available, {days}-day terms'**
  String companyFactOnAccountValue(String days);

  /// No description provided for @companyFactOnAccountOff.
  ///
  /// In en, this message translates to:
  /// **'Not set up'**
  String get companyFactOnAccountOff;

  /// No description provided for @companyHowToOrder.
  ///
  /// In en, this message translates to:
  /// **'At checkout, choose your company to get these prices and put the order on the company\'s invoice.'**
  String get companyHowToOrder;

  /// No description provided for @companyMembersTitle.
  ///
  /// In en, this message translates to:
  /// **'Colleagues'**
  String get companyMembersTitle;

  /// No description provided for @companyMembersCount.
  ///
  /// In en, this message translates to:
  /// **'{n} of {max}'**
  String companyMembersCount(String n, String max);

  /// No description provided for @companyMembersNoName.
  ///
  /// In en, this message translates to:
  /// **'Colleague'**
  String get companyMembersNoName;

  /// No description provided for @companyMembersYou.
  ///
  /// In en, this message translates to:
  /// **'you'**
  String get companyMembersYou;

  /// No description provided for @companyMembersSince.
  ///
  /// In en, this message translates to:
  /// **'since {d}'**
  String companyMembersSince(String d);

  /// No description provided for @companyMembersRole.
  ///
  /// In en, this message translates to:
  /// **'Role'**
  String get companyMembersRole;

  /// No description provided for @companyMembersRemove.
  ///
  /// In en, this message translates to:
  /// **'Remove'**
  String get companyMembersRemove;

  /// No description provided for @companyMembersRemoveLabel.
  ///
  /// In en, this message translates to:
  /// **'Remove {name}'**
  String companyMembersRemoveLabel(String name);

  /// No description provided for @companyMembersRemoveTitle.
  ///
  /// In en, this message translates to:
  /// **'Remove {name}?'**
  String companyMembersRemoveTitle(String name);

  /// No description provided for @companyMembersRemoveText.
  ///
  /// In en, this message translates to:
  /// **'They will no longer order for the company. Their past orders stay on the account.'**
  String get companyMembersRemoveText;

  /// No description provided for @companyMembersRemoved.
  ///
  /// In en, this message translates to:
  /// **'Colleague removed.'**
  String get companyMembersRemoved;

  /// No description provided for @companyMembersRoleChanged.
  ///
  /// In en, this message translates to:
  /// **'Role updated.'**
  String get companyMembersRoleChanged;

  /// No description provided for @companyMembersInviteTitle.
  ///
  /// In en, this message translates to:
  /// **'Invite a colleague'**
  String get companyMembersInviteTitle;

  /// No description provided for @companyMembersInviteText.
  ///
  /// In en, this message translates to:
  /// **'They receive the invitation in their account when they sign in with this number.'**
  String get companyMembersInviteText;

  /// No description provided for @companyMembersInvite.
  ///
  /// In en, this message translates to:
  /// **'Invite'**
  String get companyMembersInvite;

  /// No description provided for @companyMembersInvited.
  ///
  /// In en, this message translates to:
  /// **'Invitation sent.'**
  String get companyMembersInvited;

  /// No description provided for @companyMembersFull.
  ///
  /// In en, this message translates to:
  /// **'The company has reached its number of colleagues. Remove someone or cancel an invitation to add another.'**
  String get companyMembersFull;

  /// No description provided for @companyMembersPending.
  ///
  /// In en, this message translates to:
  /// **'Waiting to join'**
  String get companyMembersPending;

  /// No description provided for @companyMembersExpires.
  ///
  /// In en, this message translates to:
  /// **'until {d}'**
  String companyMembersExpires(String d);

  /// No description provided for @companyMembersRevoke.
  ///
  /// In en, this message translates to:
  /// **'Cancel invitation'**
  String get companyMembersRevoke;

  /// No description provided for @companyMembersRevoked.
  ///
  /// In en, this message translates to:
  /// **'Invitation cancelled.'**
  String get companyMembersRevoked;

  /// No description provided for @companyMembersLeave.
  ///
  /// In en, this message translates to:
  /// **'Leave the company'**
  String get companyMembersLeave;

  /// No description provided for @companyMembersLeaveTitle.
  ///
  /// In en, this message translates to:
  /// **'Leave {name}?'**
  String companyMembersLeaveTitle(String name);

  /// No description provided for @companyMembersLeaveText.
  ///
  /// In en, this message translates to:
  /// **'You will order at your personal prices again. Your company orders stay with the company.'**
  String get companyMembersLeaveText;

  /// No description provided for @companyMembersLeft.
  ///
  /// In en, this message translates to:
  /// **'You have left the company account.'**
  String get companyMembersLeft;

  /// No description provided for @companyAccountBalance.
  ///
  /// In en, this message translates to:
  /// **'Balance due'**
  String get companyAccountBalance;

  /// No description provided for @companyAccountCredit.
  ///
  /// In en, this message translates to:
  /// **'In your favour'**
  String get companyAccountCredit;

  /// No description provided for @companyAccountOverdue.
  ///
  /// In en, this message translates to:
  /// **'Overdue'**
  String get companyAccountOverdue;

  /// No description provided for @companyAccountOverdueTitle.
  ///
  /// In en, this message translates to:
  /// **'{amount} is past its due date'**
  String companyAccountOverdueTitle(String amount);

  /// No description provided for @companyAccountOverdueText.
  ///
  /// In en, this message translates to:
  /// **'New orders on account are paused until it is settled. Paying is quick: the details are below.'**
  String get companyAccountOverdueText;

  /// No description provided for @companyAccountAvailable.
  ///
  /// In en, this message translates to:
  /// **'Credit available'**
  String get companyAccountAvailable;

  /// No description provided for @companyAccountLimit.
  ///
  /// In en, this message translates to:
  /// **'Limit {amount}'**
  String companyAccountLimit(String amount);

  /// No description provided for @companyAccountTerms.
  ///
  /// In en, this message translates to:
  /// **'Payment terms'**
  String get companyAccountTerms;

  /// No description provided for @companyAccountTermsValue.
  ///
  /// In en, this message translates to:
  /// **'{days} days'**
  String companyAccountTermsValue(String days);

  /// No description provided for @companyAccountOldestDue.
  ///
  /// In en, this message translates to:
  /// **'Oldest due {d}'**
  String companyAccountOldestDue(String d);

  /// No description provided for @companyAccountOnAccountOff.
  ///
  /// In en, this message translates to:
  /// **'Paying on account is not set up for your company. Orders are paid when placed, as usual.'**
  String get companyAccountOnAccountOff;

  /// No description provided for @companyAccountOpenOrders.
  ///
  /// In en, this message translates to:
  /// **'Open orders'**
  String get companyAccountOpenOrders;

  /// No description provided for @companyAccountDue.
  ///
  /// In en, this message translates to:
  /// **'Due {d}'**
  String companyAccountDue(String d);

  /// No description provided for @companyAccountWasDue.
  ///
  /// In en, this message translates to:
  /// **'Was due {d}'**
  String companyAccountWasDue(String d);

  /// No description provided for @companyAccountAllSettled.
  ///
  /// In en, this message translates to:
  /// **'Everything is settled. Thank you.'**
  String get companyAccountAllSettled;

  /// No description provided for @companyAccountHowToPay.
  ///
  /// In en, this message translates to:
  /// **'How to pay'**
  String get companyAccountHowToPay;

  /// No description provided for @companyAccountHowToPayText.
  ///
  /// In en, this message translates to:
  /// **'Send a bank transfer or Fawran payment to the details below. Our team records it on your account.'**
  String get companyAccountHowToPayText;

  /// No description provided for @companyAccountNoDetails.
  ///
  /// In en, this message translates to:
  /// **'Our accounts team will share the payment details with you. Please contact us.'**
  String get companyAccountNoDetails;

  /// No description provided for @companyAccountReference.
  ///
  /// In en, this message translates to:
  /// **'Payment reference'**
  String get companyAccountReference;

  /// No description provided for @companyStatementTitle.
  ///
  /// In en, this message translates to:
  /// **'Monthly statement'**
  String get companyStatementTitle;

  /// No description provided for @companyStatementText.
  ///
  /// In en, this message translates to:
  /// **'Orders, payments and adjustments on your account, month by month.'**
  String get companyStatementText;

  /// No description provided for @companyStatementMonth.
  ///
  /// In en, this message translates to:
  /// **'Month'**
  String get companyStatementMonth;

  /// No description provided for @companyStatementPdf.
  ///
  /// In en, this message translates to:
  /// **'Download PDF'**
  String get companyStatementPdf;

  /// No description provided for @companyStatementPdfEn.
  ///
  /// In en, this message translates to:
  /// **'English PDF'**
  String get companyStatementPdfEn;

  /// No description provided for @companyStatementPdfAr.
  ///
  /// In en, this message translates to:
  /// **'Arabic PDF'**
  String get companyStatementPdfAr;

  /// No description provided for @companyStatementOpening.
  ///
  /// In en, this message translates to:
  /// **'Opening balance'**
  String get companyStatementOpening;

  /// No description provided for @companyStatementDebits.
  ///
  /// In en, this message translates to:
  /// **'Charges'**
  String get companyStatementDebits;

  /// No description provided for @companyStatementCredits.
  ///
  /// In en, this message translates to:
  /// **'Payments and credits'**
  String get companyStatementCredits;

  /// No description provided for @companyStatementClosing.
  ///
  /// In en, this message translates to:
  /// **'Closing balance'**
  String get companyStatementClosing;

  /// No description provided for @companyStatementDate.
  ///
  /// In en, this message translates to:
  /// **'Date'**
  String get companyStatementDate;

  /// No description provided for @companyStatementItem.
  ///
  /// In en, this message translates to:
  /// **'Details'**
  String get companyStatementItem;

  /// No description provided for @companyStatementDebit.
  ///
  /// In en, this message translates to:
  /// **'Charge'**
  String get companyStatementDebit;

  /// No description provided for @companyStatementCredit.
  ///
  /// In en, this message translates to:
  /// **'Credit'**
  String get companyStatementCredit;

  /// No description provided for @companyStatementBalance.
  ///
  /// In en, this message translates to:
  /// **'Balance'**
  String get companyStatementBalance;

  /// No description provided for @companyStatementEmpty.
  ///
  /// In en, this message translates to:
  /// **'Nothing on the account this month.'**
  String get companyStatementEmpty;

  /// No description provided for @companyCheckoutTitle.
  ///
  /// In en, this message translates to:
  /// **'Who is this order for?'**
  String get companyCheckoutTitle;

  /// No description provided for @companyCheckoutPersonal.
  ///
  /// In en, this message translates to:
  /// **'Personal'**
  String get companyCheckoutPersonal;

  /// No description provided for @companyCheckoutPersonalSub.
  ///
  /// In en, this message translates to:
  /// **'Your own prices and invoice'**
  String get companyCheckoutPersonalSub;

  /// No description provided for @companyCheckoutCompanySub.
  ///
  /// In en, this message translates to:
  /// **'Company prices and invoice'**
  String get companyCheckoutCompanySub;

  /// No description provided for @companyCheckoutPo.
  ///
  /// In en, this message translates to:
  /// **'PO number'**
  String get companyCheckoutPo;

  /// No description provided for @companyCheckoutPoHint.
  ///
  /// In en, this message translates to:
  /// **'Optional. Printed on the invoice.'**
  String get companyCheckoutPoHint;

  /// No description provided for @companyCheckoutSavings.
  ///
  /// In en, this message translates to:
  /// **'Your company prices save {amount} on this order.'**
  String companyCheckoutSavings(String amount);

  /// No description provided for @companyPriceYours.
  ///
  /// In en, this message translates to:
  /// **'Your company price'**
  String get companyPriceYours;

  /// No description provided for @companyOrderFor.
  ///
  /// In en, this message translates to:
  /// **'For {name}'**
  String companyOrderFor(String name);

  /// No description provided for @companyOrderPo.
  ///
  /// In en, this message translates to:
  /// **'PO {po}'**
  String companyOrderPo(String po);

  /// No description provided for @payOnAccount.
  ///
  /// In en, this message translates to:
  /// **'Pay on company account'**
  String get payOnAccount;

  /// No description provided for @payOnAccountHint.
  ///
  /// In en, this message translates to:
  /// **'Added to your company account, payable within {days} days. Credit available: {available}.'**
  String payOnAccountHint(String days, String available);

  /// No description provided for @payOnAccountHintPlain.
  ///
  /// In en, this message translates to:
  /// **'Added to your company account and settled from your monthly statement.'**
  String get payOnAccountHintPlain;

  /// No description provided for @paymentReasonCreditLimit.
  ///
  /// In en, this message translates to:
  /// **'This order is more than the credit left on your company account.'**
  String get paymentReasonCreditLimit;

  /// No description provided for @paymentReasonAccountOverdue.
  ///
  /// In en, this message translates to:
  /// **'Your company account has an overdue amount. Once it is settled, you can order on account again.'**
  String get paymentReasonAccountOverdue;

  /// No description provided for @paymentReasonNotForCompany.
  ///
  /// In en, this message translates to:
  /// **'Paying on account is not set up for your company.'**
  String get paymentReasonNotForCompany;

  /// No description provided for @paymentStatusOnAccount.
  ///
  /// In en, this message translates to:
  /// **'On company account'**
  String get paymentStatusOnAccount;

  /// No description provided for @companyDocTakePhoto.
  ///
  /// In en, this message translates to:
  /// **'Take a photo'**
  String get companyDocTakePhoto;

  /// No description provided for @companyDocPickPhoto.
  ///
  /// In en, this message translates to:
  /// **'Choose a photo'**
  String get companyDocPickPhoto;

  /// No description provided for @companyDocHintApp.
  ///
  /// In en, this message translates to:
  /// **'A photo of your commercial registration helps us approve you faster (up to 5 MB).'**
  String get companyDocHintApp;

  /// No description provided for @companyErrDocTypeApp.
  ///
  /// In en, this message translates to:
  /// **'Please choose a photo (JPG, PNG or WebP).'**
  String get companyErrDocTypeApp;

  /// No description provided for @companyStatementSaved.
  ///
  /// In en, this message translates to:
  /// **'Statement saved.'**
  String get companyStatementSaved;

  /// No description provided for @companyStatementFailed.
  ///
  /// In en, this message translates to:
  /// **'We could not prepare the statement. Please try again.'**
  String get companyStatementFailed;

  /// No description provided for @companyPriceUsual.
  ///
  /// In en, this message translates to:
  /// **'Usual price {price}'**
  String companyPriceUsual(String price);

  /// No description provided for @companyMembersPhone.
  ///
  /// In en, this message translates to:
  /// **'Colleague mobile number'**
  String get companyMembersPhone;

  /// No description provided for @companyAccountMenuHint.
  ///
  /// In en, this message translates to:
  /// **'Prices, colleagues and statements'**
  String get companyAccountMenuHint;

  /// No description provided for @companyApplyMenuHint.
  ///
  /// In en, this message translates to:
  /// **'Buying for a business? Apply here'**
  String get companyApplyMenuHint;

  /// No description provided for @bluePlateTitle.
  ///
  /// In en, this message translates to:
  /// **'Blue plate'**
  String get bluePlateTitle;

  /// No description provided for @bluePlateRange.
  ///
  /// In en, this message translates to:
  /// **'{field} is a number from 1 to {max}.'**
  String bluePlateRange(String field, int max);

  /// No description provided for @bluePlateIncomplete.
  ///
  /// In en, this message translates to:
  /// **'Enter all three numbers from the plate: zone, street and building.'**
  String get bluePlateIncomplete;

  /// No description provided for @bluePlateUnit.
  ///
  /// In en, this message translates to:
  /// **'Unit'**
  String get bluePlateUnit;

  /// No description provided for @whatsAppUpdatesTitle.
  ///
  /// In en, this message translates to:
  /// **'Order updates on WhatsApp'**
  String get whatsAppUpdatesTitle;

  /// No description provided for @whatsAppUpdatesText.
  ///
  /// In en, this message translates to:
  /// **'A message when your order is confirmed, out for delivery with live tracking, ready for pickup or delivered, and when a refund is made.'**
  String get whatsAppUpdatesText;

  /// No description provided for @whatsAppUpdatesSwitch.
  ///
  /// In en, this message translates to:
  /// **'Send me order updates on WhatsApp'**
  String get whatsAppUpdatesSwitch;

  /// No description provided for @whatsAppUpdatesSentTo.
  ///
  /// In en, this message translates to:
  /// **'Sent to {phone}. You can turn this off any time.'**
  String whatsAppUpdatesSentTo(String phone);

  /// No description provided for @whatsAppUpdatesNeedsPhone.
  ///
  /// In en, this message translates to:
  /// **'Add a mobile number to your profile to get updates on WhatsApp.'**
  String get whatsAppUpdatesNeedsPhone;

  /// No description provided for @whatsAppUpdatesOnToast.
  ///
  /// In en, this message translates to:
  /// **'You will get order updates on WhatsApp.'**
  String get whatsAppUpdatesOnToast;

  /// No description provided for @whatsAppUpdatesOffToast.
  ///
  /// In en, this message translates to:
  /// **'WhatsApp order updates are off.'**
  String get whatsAppUpdatesOffToast;

  /// No description provided for @whatsAppUpdatesUnavailable.
  ///
  /// In en, this message translates to:
  /// **'WhatsApp updates are not available right now. Please try again later.'**
  String get whatsAppUpdatesUnavailable;

  /// No description provided for @whatsAppUpdatesSaveFailed.
  ///
  /// In en, this message translates to:
  /// **'We could not save your choice. Please try again.'**
  String get whatsAppUpdatesSaveFailed;

  /// No description provided for @whatsAppOfferTitle.
  ///
  /// In en, this message translates to:
  /// **'Get order updates on WhatsApp?'**
  String get whatsAppOfferTitle;

  /// No description provided for @whatsAppOfferText.
  ///
  /// In en, this message translates to:
  /// **'Confirmation, live tracking and delivery messages, for this order and the next ones.'**
  String get whatsAppOfferText;

  /// No description provided for @whatsAppOfferYes.
  ///
  /// In en, this message translates to:
  /// **'Yes, on WhatsApp'**
  String get whatsAppOfferYes;

  /// No description provided for @whatsAppOfferDone.
  ///
  /// In en, this message translates to:
  /// **'Done. Updates will come on WhatsApp. You can change this in Notification preferences.'**
  String get whatsAppOfferDone;
}

class _AppLocalizationsDelegate extends LocalizationsDelegate<AppLocalizations> {
  const _AppLocalizationsDelegate();

  @override
  Future<AppLocalizations> load(Locale locale) {
    return SynchronousFuture<AppLocalizations>(lookupAppLocalizations(locale));
  }

  @override
  bool isSupported(Locale locale) => <String>['ar', 'en'].contains(locale.languageCode);

  @override
  bool shouldReload(_AppLocalizationsDelegate old) => false;
}

AppLocalizations lookupAppLocalizations(Locale locale) {
  // Lookup logic when only language code is specified.
  switch (locale.languageCode) {
    case 'ar':
      return AppLocalizationsAr();
    case 'en':
      return AppLocalizationsEn();
  }

  throw FlutterError(
    'AppLocalizations.delegate failed to load unsupported locale "$locale". This is likely '
    'an issue with the localizations generation tool. Please file an issue '
    'on GitHub with a reproducible sample app and the gen-l10n configuration '
    'that was used.',
  );
}

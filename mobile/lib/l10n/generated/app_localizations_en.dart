// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for English (`en`).
class AppLocalizationsEn extends AppLocalizations {
  AppLocalizationsEn([String locale = 'en']) : super(locale);

  @override
  String get appName => 'Al Bahar';

  @override
  String get appFullName => 'Al Bahar Home & Living';

  @override
  String get appTagline => 'Considered pieces for a beautiful home';

  @override
  String get retry => 'Try again';

  @override
  String get cancel => 'Cancel';

  @override
  String get confirm => 'Confirm';

  @override
  String get save => 'Save';

  @override
  String get delete => 'Delete';

  @override
  String get edit => 'Edit';

  @override
  String get close => 'Close';

  @override
  String get done => 'Done';

  @override
  String get next => 'Next';

  @override
  String get skip => 'Skip';

  @override
  String get continueLabel => 'Continue';

  @override
  String get apply => 'Apply';

  @override
  String get reset => 'Reset';

  @override
  String get clear => 'Clear';

  @override
  String get seeAll => 'See all';

  @override
  String get loading => 'Loading…';

  @override
  String get ok => 'OK';

  @override
  String get share => 'Share';

  @override
  String get copy => 'Copy';

  @override
  String get copied => 'Copied to clipboard';

  @override
  String get search => 'Search';

  @override
  String get optional => 'Optional';

  @override
  String get fieldRequired => 'This field is required';

  @override
  String get add => 'Add';

  @override
  String get remove => 'Remove';

  @override
  String get change => 'Change';

  @override
  String get call => 'Call';

  @override
  String get directions => 'Directions';

  @override
  String get signIn => 'Sign in';

  @override
  String get signOut => 'Sign out';

  @override
  String get signInRequiredTitle => 'Sign in to continue';

  @override
  String get signInRequiredMessage => 'Your cart, orders and wishlist are saved to your account.';

  @override
  String get back => 'Back';

  @override
  String get menu => 'More options';

  @override
  String get errorTitle => 'Something went wrong';

  @override
  String get errorGeneric => 'We couldn’t complete that. Please try again.';

  @override
  String get errorOffline => 'You appear to be offline. Check your connection and try again.';

  @override
  String get errorTimeout => 'The connection is taking too long. Please try again.';

  @override
  String get errorServer => 'Our service is having a moment. Please try again shortly.';

  @override
  String get errorNotFound => 'We couldn’t find what you were looking for.';

  @override
  String get errorForbidden => 'You don’t have access to this.';

  @override
  String errorRateLimited(int seconds) {
    return 'Too many attempts. Please wait $seconds seconds.';
  }

  @override
  String get errorSessionExpired => 'Your session has ended. Please sign in again.';

  @override
  String get offlineBanner => 'Offline — showing what we can';

  @override
  String get notFoundTitle => 'Not found';

  @override
  String requestReference(String id) {
    return 'Reference: $id';
  }

  @override
  String get navHome => 'Home';

  @override
  String get navCategories => 'Shop';

  @override
  String get navAuctions => 'Auctions';

  @override
  String get navCart => 'Cart';

  @override
  String get navAccount => 'Account';

  @override
  String get navOrders => 'Orders';

  @override
  String get navWishlist => 'Wishlist';

  @override
  String get navSearch => 'Search';

  @override
  String get navSupport => 'Help';

  @override
  String get navNotifications => 'Alerts';

  @override
  String get onboardingTitle1 => 'Hala! For homes across Qatar';

  @override
  String get onboardingBody1 =>
      'Kitchen, cleaning, laundry and everyday home essentials, all in one place. Pick what suits your home.';

  @override
  String get onboardingTitle2 => 'From our branches to you';

  @override
  String get onboardingBody2 =>
      'No trouble: pick a delivery time, or collect from the nearest branch. Stock and prices are live.';

  @override
  String get onboardingTitle3 => 'Live auctions and great deals';

  @override
  String get onboardingBody3 =>
      'Bid live on special items, and catch limited-time deals on the essentials your home needs every day.';

  @override
  String get getStarted => 'Get started';

  @override
  String get languageArabic => 'العربية';

  @override
  String get languageEnglish => 'English';

  @override
  String get loginTitle => 'Welcome';

  @override
  String get loginSubtitle => 'Enter your Qatar mobile number and we’ll send you a verification code.';

  @override
  String get phoneLabel => 'Mobile number';

  @override
  String get phoneHint => '5512 3456';

  @override
  String get phoneInvalid => 'Please enter a valid Qatar mobile number.';

  @override
  String get sendCode => 'Send code';

  @override
  String get otpTitle => 'Verify your number';

  @override
  String otpSubtitle(String phone) {
    return 'Enter the 6-digit code sent to $phone';
  }

  @override
  String get otpCodeLabel => 'Verification code';

  @override
  String get otpPasteCode => 'Paste code';

  @override
  String get otpPasteEmpty => 'No 6-digit code is copied yet. Copy it from the message, or type it.';

  @override
  String get verify => 'Verify';

  @override
  String get resendCode => 'Resend code';

  @override
  String resendIn(int seconds) {
    return 'Resend in ${seconds}s';
  }

  @override
  String get changeNumber => 'Change number';

  @override
  String get codeSent => 'A new code is on its way.';

  @override
  String get registerTitle => 'Create your account';

  @override
  String get registerSubtitle => 'Just a few details to personalise your experience.';

  @override
  String get nameLabel => 'Full name';

  @override
  String get emailLabel => 'Email';

  @override
  String get passwordLabel => 'Password';

  @override
  String get passwordConfirmLabel => 'Confirm password';

  @override
  String get passwordOptionalHint => 'Optional — lets you sign in without a code';

  @override
  String get referralCodeLabel => 'Referral code';

  @override
  String get marketingConsent => 'Send me offers, new collections and auction invitations';

  @override
  String get createAccount => 'Create account';

  @override
  String get loginWithPassword => 'Sign in with password';

  @override
  String get loginWithOtp => 'Sign in with a code instead';

  @override
  String get emailOrPhoneLabel => 'Mobile number or email';

  @override
  String get forgotPassword => 'Forgot password?';

  @override
  String get resetPasswordTitle => 'Reset password';

  @override
  String get resetPasswordSubtitle => 'We’ll send a code to your mobile number to confirm it’s you.';

  @override
  String get newPasswordLabel => 'New password';

  @override
  String get resetPassword => 'Reset password';

  @override
  String get passwordResetSuccess => 'Your password has been updated. Please sign in.';

  @override
  String get passwordsDoNotMatch => 'Passwords do not match.';

  @override
  String get passwordTooShort => 'Use at least 8 characters, with letters and numbers.';

  @override
  String get termsAgreementPrefix => 'By continuing you agree to our';

  @override
  String get termsAndPrivacy => 'Terms & Privacy Policy';

  @override
  String get continueAsGuest => 'Browse as guest';

  @override
  String welcomeBack(String name) {
    return 'Welcome back, $name';
  }

  @override
  String get emailInvalid => 'Please enter a valid email address.';

  @override
  String debugCodeHint(String code) {
    return 'Codes by message are paused for now. Your default sign-in code is $code.';
  }

  @override
  String get sendResetCode => 'Send reset code';

  @override
  String get homeGreeting => 'Good to see you';

  @override
  String homeGreetingNamed(String name) {
    return 'Hello, $name';
  }

  @override
  String get searchHint => 'Search detergents, tissues, cleaning…';

  @override
  String get homeEmpty => 'Our new collection is being arranged. Check back soon.';

  @override
  String endsIn(String time) {
    return 'Ends in $time';
  }

  @override
  String startsIn(String time) {
    return 'Starts in $time';
  }

  @override
  String get preferredBranch => 'Preferred branch';

  @override
  String get chooseBranch => 'Choose a branch';

  @override
  String shoppingAt(String branch) {
    return 'Shopping at $branch';
  }

  @override
  String get shopNow => 'Shop now';

  @override
  String countdownDays(int days) {
    return '${days}d';
  }

  @override
  String get categoriesTitle => 'Shop by category';

  @override
  String allInCategory(String category) {
    return 'All $category';
  }

  @override
  String get productsTitle => 'Products';

  @override
  String get filters => 'Filters';

  @override
  String get sortBy => 'Sort by';

  @override
  String get sortRelevance => 'Most relevant';

  @override
  String get sortPriceLowHigh => 'Price: low to high';

  @override
  String get sortPriceHighLow => 'Price: high to low';

  @override
  String get sortNewest => 'Newest';

  @override
  String get sortRating => 'Top rated';

  @override
  String get sortPopularity => 'Most popular';

  @override
  String get priceRange => 'Price (QAR)';

  @override
  String get minPrice => 'Min';

  @override
  String get maxPrice => 'Max';

  @override
  String get inStockOnly => 'In stock only';

  @override
  String get onSaleOnly => 'On sale';

  @override
  String get brandFilter => 'Brand';

  @override
  String get showResults => 'Show results';

  @override
  String get clearAll => 'Clear all';

  @override
  String get noProducts => 'Nothing here yet';

  @override
  String get noProductsMessage => 'Try adjusting your filters or exploring another category.';

  @override
  String resultsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count results',
      one: '1 result',
      zero: 'No results',
    );
    return '$_temp0';
  }

  @override
  String get searchTitle => 'Search';

  @override
  String get recentSearches => 'Recent searches';

  @override
  String get clearRecent => 'Clear';

  @override
  String get searchPrompt => 'Search in Arabic or English, by name, SKU or barcode.';

  @override
  String searchNoResults(String query) {
    return 'No results for “$query”';
  }

  @override
  String get badgeNew => 'New';

  @override
  String get badgeSale => 'Sale';

  @override
  String get badgeBestseller => 'Bestseller';

  @override
  String get outOfStock => 'Out of stock';

  @override
  String get inStock => 'In stock';

  @override
  String onlyLeft(int count) {
    return 'Only $count left';
  }

  @override
  String discountOff(int percent) {
    return '-$percent%';
  }

  @override
  String get subcategories => 'Browse';

  @override
  String get addToCart => 'Add to cart';

  @override
  String get addedToCart => 'Added to your cart';

  @override
  String get viewCart => 'View cart';

  @override
  String selectOption(String attribute) {
    return 'Select $attribute';
  }

  @override
  String get specifications => 'Specifications';

  @override
  String get dimensions => 'Dimensions';

  @override
  String get dimensionLength => 'Length';

  @override
  String get dimensionWidth => 'Width';

  @override
  String get dimensionHeight => 'Height';

  @override
  String get weight => 'Weight';

  @override
  String get warranty => 'Warranty';

  @override
  String warrantyMonths(int months) {
    String _temp0 = intl.Intl.pluralLogic(months, locale: localeName, other: '$months months', one: '1 month');
    return '$_temp0';
  }

  @override
  String warrantyBy(String provider) {
    return 'Provided by $provider';
  }

  @override
  String get assemblyRequired => 'Assembly required';

  @override
  String get assemblyAvailable => 'Assembly service available';

  @override
  String get oversizedItem => 'Large item — special delivery';

  @override
  String get description => 'Description';

  @override
  String get details => 'Details';

  @override
  String get reviews => 'Reviews';

  @override
  String reviewsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count reviews',
      one: '1 review',
      zero: 'No reviews',
    );
    return '$_temp0';
  }

  @override
  String get writeReview => 'Write a review';

  @override
  String get noReviews => 'Be the first to share your thoughts.';

  @override
  String get relatedProducts => 'You may also like';

  @override
  String get completeYourSet => 'Complete your set';

  @override
  String get youMayAlsoNeed => 'You may also need';

  @override
  String get availability => 'Availability';

  @override
  String availableAt(String branch) {
    return 'Available at $branch';
  }

  @override
  String notInBranch(String branch) {
    return 'Not sold at $branch';
  }

  @override
  String outOfStockAt(String branch) {
    return 'Out of stock at $branch';
  }

  @override
  String get checkOtherBranches => 'Check other branches';

  @override
  String get branchAvailabilityTitle => 'Stock by branch';

  @override
  String availableQty(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count+ available',
      one: '1 available',
      zero: 'None available',
    );
    return '$_temp0';
  }

  @override
  String get deliveryAvailable => 'Home delivery';

  @override
  String get pickupAvailable => 'Store pickup';

  @override
  String get notifyBackInStock => 'Notify me when available';

  @override
  String get alertCreated => 'We’ll let you know.';

  @override
  String get alertsTitle => 'My alerts';

  @override
  String get alertBackInStock => 'Back in stock';

  @override
  String get alertPriceDrop => 'Price drop';

  @override
  String get alertWaitingStock => 'We’ll tell you when it’s back';

  @override
  String get alertAvailableNow => 'Available now';

  @override
  String get alertWatching => 'Watching the price';

  @override
  String get alertSoldOut => 'Out of stock right now';

  @override
  String alertSince(String date) {
    return 'Since $date';
  }

  @override
  String alertWas(String price) {
    return 'Was $price';
  }

  @override
  String alertNow(String price) {
    return 'Now $price';
  }

  @override
  String alertDropped(int percent) {
    return '$percent% lower';
  }

  @override
  String get alertRemove => 'Remove alert';

  @override
  String get alertRemoved => 'Alert removed';

  @override
  String get alertsEmptyTitle => 'No alerts yet';

  @override
  String get alertsEmptyMessage =>
      'Tap the bell on a product that is out of stock, or choose “Tell me if the price drops” on one you like. It will wait for you here.';

  @override
  String get alertsBrowse => 'Browse products';

  @override
  String get alertNotifyOn => 'We’ll tell you when it’s back. Tap to cancel.';

  @override
  String get alertPriceToggle => 'Tell me if the price drops';

  @override
  String get alertPriceOn => 'We’ll tell you if the price drops. Tap to stop.';

  @override
  String get alertPriceCreated => 'Got it. We’ll tell you if the price drops.';

  @override
  String get alertPriceNeedsConsent =>
      'Price alerts arrive as offers and news. Turn that on in your notification settings to receive them.';

  @override
  String get roomsTitle => 'Shop by room';

  @override
  String roomProductsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(count, locale: localeName, other: '$count products', one: '1 product');
    return '$_temp0';
  }

  @override
  String get addToWishlist => 'Add to wishlist';

  @override
  String get removeFromWishlist => 'Remove from wishlist';

  @override
  String saleEnds(String date) {
    return 'Offer ends $date';
  }

  @override
  String skuLabel(String sku) {
    return 'SKU $sku';
  }

  @override
  String get quantity => 'Quantity';

  @override
  String get increaseQuantity => 'Increase quantity';

  @override
  String get decreaseQuantity => 'Decrease quantity';

  @override
  String ratingLabel(String rating) {
    return 'Rated $rating out of 5';
  }

  @override
  String get verifiedPurchase => 'Verified purchase';

  @override
  String get reportReview => 'Report';

  @override
  String get reviewReported => 'Thanks — our team will review it.';

  @override
  String get productUnavailable => 'Currently unavailable';

  @override
  String get selectBranchToBuy => 'Choose a branch to see price & stock';

  @override
  String extraDeliveryFeePerUnit(String fee) {
    return 'Extra delivery fee $fee per item';
  }

  @override
  String extraDeliveryFeePerLine(String fee) {
    return 'Extra delivery fee $fee for this item, whatever the quantity';
  }

  @override
  String get viewImageFullScreen => 'View image full screen';

  @override
  String imageOf(int index, int total) {
    return 'Image $index of $total';
  }

  @override
  String get questions => 'Questions & answers';

  @override
  String get askQuestion => 'Ask a question';

  @override
  String get questionSubmitted => 'Your question was submitted.';

  @override
  String get noQuestions => 'No questions yet.';

  @override
  String get branchesTitle => 'Our branches';

  @override
  String get nearbyBranches => 'Nearby';

  @override
  String get allBranches => 'All';

  @override
  String get useMyLocation => 'Use my location';

  @override
  String get locationDenied => 'Location is off';

  @override
  String get locationDeniedMessage => 'Allow location access to find branches near you, or choose one from the list.';

  @override
  String get openSettings => 'Open settings';

  @override
  String get mapView => 'Map';

  @override
  String get listView => 'List';

  @override
  String get openNow => 'Open now';

  @override
  String get closedNow => 'Closed';

  @override
  String closesAt(String time) {
    return 'Closes $time';
  }

  @override
  String opensAt(String time) {
    return 'Opens $time';
  }

  @override
  String distanceKm(String km) {
    return '$km km';
  }

  @override
  String get selectThisBranch => 'Shop at this branch';

  @override
  String get selectedBranch => 'Your branch';

  @override
  String get branchHours => 'Opening hours';

  @override
  String get holidays => 'Holidays & special hours';

  @override
  String get closed => 'Closed';

  @override
  String breakTime(String from, String to) {
    return 'Break $from–$to';
  }

  @override
  String get branchServices => 'Services';

  @override
  String get serviceCod => 'Cash on delivery';

  @override
  String get servicePayAtPickup => 'Pay at pickup';

  @override
  String branchSelectedToast(String name) {
    return 'Now shopping at $name';
  }

  @override
  String get branchSearchHint => 'Search branches or areas';

  @override
  String get noBranches => 'No branches match your search.';

  @override
  String get branchChangeNote => 'Prices and stock will update for this branch. Existing orders are not affected.';

  @override
  String get mapAttribution => '© OpenStreetMap contributors';

  @override
  String get cartTitle => 'Your cart';

  @override
  String get cartEmpty => 'Your cart is empty';

  @override
  String get cartEmptyMessage => 'Pieces you add will be kept here, ready when you are.';

  @override
  String get startShopping => 'Start shopping';

  @override
  String get subtotal => 'Subtotal';

  @override
  String itemsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count items',
      one: '1 item',
      zero: 'No items',
    );
    return '$_temp0';
  }

  @override
  String get couponCode => 'Promo code';

  @override
  String get applyCoupon => 'Apply';

  @override
  String get removeCoupon => 'Remove code';

  @override
  String couponApplied(String code) {
    return 'Code $code applied';
  }

  @override
  String get proceedToCheckout => 'Proceed to checkout';

  @override
  String get itemUnavailable => 'Not available at this branch';

  @override
  String itemInsufficientStock(int count) {
    return 'Only $count available — please reduce quantity';
  }

  @override
  String get itemInactive => 'No longer available';

  @override
  String priceChangedFrom(String price) {
    return 'Price changed from $price';
  }

  @override
  String get removeItemConfirm => 'Remove this item from your cart?';

  @override
  String get cartHasIssues => 'Some items need your attention before checkout.';

  @override
  String get totalsCalculatedAtCheckout => 'Delivery and final totals are confirmed at checkout.';

  @override
  String get checkoutTitle => 'Checkout';

  @override
  String get fulfillmentMethod => 'How would you like to receive it?';

  @override
  String get delivery => 'Delivery';

  @override
  String get pickup => 'Pickup';

  @override
  String get deliveryAddress => 'Delivery address';

  @override
  String get addAddress => 'Add address';

  @override
  String get pickupBranch => 'Pickup branch';

  @override
  String get pickupSlot => 'Pickup time';

  @override
  String get noSlots => 'No pickup times on this day.';

  @override
  String get slotFull => 'Full';

  @override
  String get slotPast => 'Time passed';

  @override
  String get slotClosed => 'Closed';

  @override
  String slotRemaining(int count) {
    return '$count left';
  }

  @override
  String get paymentMethod => 'Payment';

  @override
  String get paySadad => 'SADAD online payment';

  @override
  String get payCod => 'Cash on delivery';

  @override
  String get payAtPickup => 'Pay at pickup';

  @override
  String get paymentUnavailable => 'Not available for this order.';

  @override
  String get loyaltyPoints => 'Loyalty points';

  @override
  String get usePoints => 'Redeem points';

  @override
  String pointsBalance(int points) {
    return 'Balance: $points pts';
  }

  @override
  String maxRedeemable(int points) {
    return 'Up to $points pts on this order';
  }

  @override
  String pointsToEarn(int points) {
    return 'You’ll earn $points pts';
  }

  @override
  String get orderSummary => 'Order summary';

  @override
  String get discount => 'Discount';

  @override
  String get deliveryFee => 'Delivery';

  @override
  String deliveryFreeWithCode(String code) {
    return 'Free delivery with code $code';
  }

  @override
  String deliveryFeeWas(String fee) {
    return 'Was $fee';
  }

  @override
  String get serviceFee => 'Service fee';

  @override
  String get codFee => 'Cash on delivery fee';

  @override
  String get bulkyDeliveryFee => 'Extra delivery fee for bulky items';

  @override
  String bulkyDeliveryEach(int quantity, String fee) {
    return '×$quantity · $fee each';
  }

  @override
  String bulkyDeliveryOnce(int quantity) {
    return '×$quantity · charged once';
  }

  @override
  String get bulkyDeliveryIncluded => 'Already included in the delivery fee above.';

  @override
  String get bulkyDeliveryShow => 'Show details';

  @override
  String get bulkyDeliveryHide => 'Hide details';

  @override
  String get quoteRefreshFailed => 'Your totals couldn’t be refreshed. Please try again.';

  @override
  String get placingOrderWait => 'We’re placing your order. Please wait a moment.';

  @override
  String get paymentWaitBack => 'We’re confirming your payment. Please wait a moment.';

  @override
  String get tax => 'Tax';

  @override
  String get loyaltyDiscount => 'Points redeemed';

  @override
  String get grandTotal => 'Total';

  @override
  String splitFulfillmentTitle(int count) {
    return 'Your order arrives in $count parts';
  }

  @override
  String get splitFulfillmentMessage => 'Items are prepared at different branches to get everything to you sooner.';

  @override
  String fulfilledFrom(String branch) {
    return 'From $branch';
  }

  @override
  String etaMinutes(String time) {
    return 'Estimated $time';
  }

  @override
  String hoursShort(int hours) {
    return '$hours h';
  }

  @override
  String minutesShort(int minutes) {
    return '$minutes min';
  }

  @override
  String get allowSplit => 'Allow split shipments';

  @override
  String get allowSplitHint => 'Receive items from multiple branches';

  @override
  String get customerNotes => 'Notes for our team';

  @override
  String get placeOrder => 'Place order';

  @override
  String get quoteChangedTitle => 'Your totals were updated';

  @override
  String get quoteChangedMessage =>
      'Prices, stock or fees changed since you started checkout. Please review the new totals.';

  @override
  String get reviewAndConfirm => 'Review & confirm';

  @override
  String previousTotal(String amount) {
    return 'Previously $amount';
  }

  @override
  String get cannotPlaceOrder => 'This order can’t be placed yet';

  @override
  String get orderPlaced => 'Thank you!';

  @override
  String orderPlacedMessage(String number) {
    return 'Order $number is confirmed.';
  }

  @override
  String get viewOrder => 'View order';

  @override
  String get continueShopping => 'Continue shopping';

  @override
  String get selectAddressFirst => 'Choose a delivery address';

  @override
  String get selectBranchFirst => 'Choose a pickup branch';

  @override
  String get selectPaymentFirst => 'Choose a payment method';

  @override
  String get calculating => 'Calculating…';

  @override
  String get free => 'Free';

  @override
  String get deliveryDate => 'Delivery date';

  @override
  String get paymentTitle => 'Payment';

  @override
  String get paymentPending => 'Waiting for payment confirmation…';

  @override
  String get paymentPendingHint => 'This can take a moment. Please don’t close the app.';

  @override
  String get paymentPaid => 'Payment received';

  @override
  String get paymentFailed => 'Payment was not completed';

  @override
  String get paymentExpired => 'Payment session expired';

  @override
  String get paymentCancelled => 'Payment cancelled';

  @override
  String get paymentStillPending => 'We haven’t received confirmation yet. You can check again or view your order.';

  @override
  String get checkAgain => 'Check again';

  @override
  String get retryPayment => 'Try payment again';

  @override
  String get payNow => 'Pay now';

  @override
  String get openingPayment => 'Opening secure SADAD payment…';

  @override
  String get ordersTitle => 'My orders';

  @override
  String get noOrders => 'No orders yet';

  @override
  String get noOrdersMessage => 'When you place an order, you can follow it here.';

  @override
  String orderNumber(String number) {
    return 'Order $number';
  }

  @override
  String placedOn(String date) {
    return 'Placed $date';
  }

  @override
  String get orderItems => 'Items';

  @override
  String get orderTimeline => 'Progress';

  @override
  String get cancelOrder => 'Cancel order';

  @override
  String get cancelOrderTitle => 'Cancel this order?';

  @override
  String get cancelReason => 'Reason';

  @override
  String get cancelReasonChangedMind => 'I changed my mind';

  @override
  String get cancelReasonMistake => 'Ordered by mistake';

  @override
  String get cancelReasonDelay => 'Delivery takes too long';

  @override
  String get cancelReasonPrice => 'Found a better price';

  @override
  String get cancelReasonOther => 'Other';

  @override
  String get cancelDetails => 'Tell us more (optional)';

  @override
  String get cancelRequested => 'Cancellation requested — we’ll confirm shortly.';

  @override
  String get cancelApproved => 'Your order has been cancelled.';

  @override
  String get keepOrder => 'Keep order';

  @override
  String get reorder => 'Order again';

  @override
  String get reorderDone => 'Available items were added to your cart.';

  @override
  String reorderSkipped(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count items are no longer available.',
      one: '1 item is no longer available.',
    );
    return '$_temp0';
  }

  @override
  String get downloadInvoice => 'Download invoice (PDF)';

  @override
  String get pickupPass => 'Pickup pass';

  @override
  String get pickupPassTitle => 'Your pickup pass';

  @override
  String get pickupPassInstructions => 'Show this code at the branch counter to collect your order.';

  @override
  String get pickupCodeHint => 'If it can\'t be scanned, give the staff member this code.';

  @override
  String pickupCodeLabel(String code) {
    return 'Pickup code: $code';
  }

  @override
  String passExpires(String time) {
    return 'Valid until $time';
  }

  @override
  String get trackDelivery => 'Delivery tracking';

  @override
  String get driver => 'Driver';

  @override
  String get trackingNumber => 'Tracking number';

  @override
  String get deliveryProvider => 'Carrier';

  @override
  String get carrierAlBahar => 'Al Bahar delivery';

  @override
  String get carrierCompany => 'Delivery company';

  @override
  String get eta => 'Estimated arrival';

  @override
  String shipment(String number) {
    return 'Shipment $number';
  }

  @override
  String get shippingTo => 'Delivering to';

  @override
  String get paymentLabel => 'Payment';

  @override
  String get filterAll => 'All';

  @override
  String get filterActive => 'Active';

  @override
  String get filterCompleted => 'Completed';

  @override
  String get filterCancelled => 'Cancelled';

  @override
  String get contactSupport => 'Get help with this order';

  @override
  String get requestReturn => 'Report a problem or return';

  @override
  String get returnRequested => 'Sent. Our team will look at it shortly.';

  @override
  String get selectItemsToReturn => 'Select items to return';

  @override
  String slotLabel(String date, String from, String to) {
    return '$date, $from–$to';
  }

  @override
  String get wishlistTitle => 'Wishlist';

  @override
  String get wishlistEmpty => 'Nothing saved yet';

  @override
  String get wishlistEmptyMessage => 'Tap the heart on any piece to keep it here.';

  @override
  String get addedToWishlist => 'Saved to your wishlist';

  @override
  String get removedFromWishlist => 'Removed from your wishlist';

  @override
  String get auctionsTitle => 'Auctions';

  @override
  String get auctionUpcoming => 'Upcoming';

  @override
  String get auctionLive => 'Live';

  @override
  String get auctionCompleted => 'Ended';

  @override
  String get noAuctions => 'No auctions here right now';

  @override
  String get noAuctionsMessage => 'Turn on auction notifications to hear about the next one.';

  @override
  String lotsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(count, locale: localeName, other: '$count lots', one: '1 lot');
    return '$_temp0';
  }

  @override
  String lotNumber(int number) {
    return 'Lot $number';
  }

  @override
  String get currentBid => 'Current bid';

  @override
  String get startingPrice => 'Starting price';

  @override
  String get minNextBid => 'Minimum next bid';

  @override
  String get minIncrement => 'Increment';

  @override
  String get buyNowPrice => 'Buy now';

  @override
  String get reserveMet => 'Reserve met';

  @override
  String get reserveNotMet => 'Reserve not met';

  @override
  String bidCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count bids',
      one: '1 bid',
      zero: 'No bids',
    );
    return '$_temp0';
  }

  @override
  String get placeBid => 'Place bid';

  @override
  String get bidAmount => 'Your bid (QAR)';

  @override
  String get bidPlaced => 'Bid placed';

  @override
  String bidTooLow(String amount) {
    return 'Bid at least $amount';
  }

  @override
  String get youAreLeading => 'You’re the highest bidder';

  @override
  String get youWereOutbid => 'You’ve been outbid';

  @override
  String get youWon => 'You won this lot';

  @override
  String get youLost => 'This lot went to another bidder';

  @override
  String get autoBid => 'Auto-bid';

  @override
  String get autoBidHint => 'We’ll bid for you, one increment at a time, up to your maximum.';

  @override
  String get autoBidMax => 'Maximum amount (QAR)';

  @override
  String autoBidActive(String amount) {
    return 'Auto-bid up to $amount';
  }

  @override
  String get setAutoBid => 'Set auto-bid';

  @override
  String get cancelAutoBid => 'Stop auto-bid';

  @override
  String get watch => 'Watch';

  @override
  String get watching => 'Watching';

  @override
  String get registerToBid => 'Register to bid';

  @override
  String get acceptTerms => 'I have read and accept the auction terms';

  @override
  String get auctionTerms => 'Auction terms';

  @override
  String registeredPaddle(String paddle) {
    return 'Registered · Paddle $paddle';
  }

  @override
  String get registrationPending => 'Registration pending approval';

  @override
  String depositRequired(String amount) {
    return 'A refundable deposit of $amount is required';
  }

  @override
  String get payDeposit => 'Pay deposit';

  @override
  String get bidHistory => 'Bid history';

  @override
  String get noBids => 'No bids yet — be the first.';

  @override
  String get lotExtended => 'Time extended';

  @override
  String get lotEnded => 'Bidding has ended';

  @override
  String get lotNotStarted => 'Bidding hasn’t started';

  @override
  String get lotStatusScheduled => 'Scheduled';

  @override
  String get lotStatusOpen => 'Open';

  @override
  String get lotStatusClosing => 'Closing';

  @override
  String get lotStatusClosed => 'Closed';

  @override
  String get lotStatusSold => 'Sold';

  @override
  String get lotStatusUnsold => 'Unsold';

  @override
  String get lotStatusCancelled => 'Cancelled';

  @override
  String get myAuctions => 'My auctions';

  @override
  String get myBids => 'Bids';

  @override
  String get myWatchlist => 'Watchlist';

  @override
  String get myWins => 'Wins';

  @override
  String get checkoutWin => 'Complete purchase';

  @override
  String get winCheckoutTitle => 'Complete your win';

  @override
  String get realtimeLive => 'Live';

  @override
  String get realtimeReconnecting => 'Reconnecting…';

  @override
  String get confirmBidTitle => 'Place this bid?';

  @override
  String confirmBidMessage(String amount) {
    return 'You’re bidding $amount. Bids are binding.';
  }

  @override
  String get lots => 'Lots';

  @override
  String get viewLot => 'View lot';

  @override
  String auctionStartsAt(String date) {
    return 'Starts $date';
  }

  @override
  String auctionEndedAt(String date) {
    return 'Ended $date';
  }

  @override
  String get winningBid => 'Winning bid';

  @override
  String payBy(String date) {
    return 'Pay by $date';
  }

  @override
  String get watchAdded => 'Added to your watchlist';

  @override
  String get watchRemoved => 'Removed from your watchlist';

  @override
  String get notificationsTitle => 'Notifications';

  @override
  String get noNotifications => 'You’re all caught up';

  @override
  String get noNotificationsMessage => 'Order updates and auction alerts will appear here.';

  @override
  String get markAllRead => 'Mark all read';

  @override
  String get accountTitle => 'Account';

  @override
  String get guestAccountTitle => 'Make it yours';

  @override
  String get guestAccountMessage => 'Sign in to track orders, save favourites and join auctions.';

  @override
  String get myOrders => 'Orders';

  @override
  String get myAddresses => 'Addresses';

  @override
  String get myWishlist => 'Wishlist';

  @override
  String get loyaltyAndReferral => 'Rewards & referrals';

  @override
  String get notificationPreferences => 'Notification preferences';

  @override
  String get support => 'Help & support';

  @override
  String get settings => 'Settings';

  @override
  String get editProfile => 'Edit profile';

  @override
  String get profileSaved => 'Profile updated';

  @override
  String get dateOfBirth => 'Date of birth';

  @override
  String get gender => 'Gender';

  @override
  String get male => 'Male';

  @override
  String get female => 'Female';

  @override
  String get notSpecified => 'Not specified';

  @override
  String get changePassword => 'Change password';

  @override
  String get setPassword => 'Set a password';

  @override
  String get currentPassword => 'Current password';

  @override
  String get passwordChanged => 'Password updated';

  @override
  String get staffSignInIdentifier => 'Email or mobile number';

  @override
  String get staffSignInRequired => 'Enter your email or mobile number and your password.';

  @override
  String get staffNoAccessTitle => 'No access to orders';

  @override
  String get staffNoAccessMessage =>
      'Your account has no orders access in this app. Use the dashboard on a tablet or computer.';

  @override
  String get staffNoAccessCheckAgain => 'Check again';

  @override
  String get staffPwTitle => 'Choose your own password';

  @override
  String get staffPwIntro => 'Your manager gave you a temporary password. Choose your own to continue.';

  @override
  String get staffPwCurrent => 'Temporary password';

  @override
  String get staffPwNew => 'New password';

  @override
  String get staffPwRepeat => 'Repeat new password';

  @override
  String get staffPwCurrentName => 'temporary password';

  @override
  String get staffPwNewName => 'new password';

  @override
  String get staffPwRepeatName => 'repeated password';

  @override
  String staffPwShowField(String field) {
    return 'Show $field';
  }

  @override
  String staffPwHideField(String field) {
    return 'Hide $field';
  }

  @override
  String get staffPwRulesTitle => 'Your new password needs';

  @override
  String get staffPwRuleLength => 'At least 12 characters';

  @override
  String get staffPwRuleCase => 'An upper case and a lower case letter';

  @override
  String get staffPwRuleNumber => 'A number';

  @override
  String get staffPwRuleDifferent => 'Different from the temporary password';

  @override
  String get staffPwSubmit => 'Save and continue';

  @override
  String get staffPwWrongCurrent => 'That is not the temporary password. Check the one your manager gave you.';

  @override
  String memberSince(String date) {
    return 'Member since $date';
  }

  @override
  String get addressesTitle => 'Saved addresses';

  @override
  String get noAddresses => 'No saved addresses';

  @override
  String get noAddressesMessage => 'Add an address for faster checkout.';

  @override
  String get newAddress => 'New address';

  @override
  String get editAddress => 'Edit address';

  @override
  String get addressLabel => 'Label';

  @override
  String get addressLabelHint => 'Home, Office…';

  @override
  String get recipientName => 'Recipient name';

  @override
  String get recipientPhone => 'Recipient mobile';

  @override
  String get deliveryZone => 'Delivery zone';

  @override
  String get zoneNumber => 'Zone';

  @override
  String get streetNumber => 'Street';

  @override
  String get buildingNumber => 'Building';

  @override
  String get unitNumber => 'Unit / flat';

  @override
  String get area => 'Area';

  @override
  String get city => 'City';

  @override
  String get landmark => 'Landmark';

  @override
  String get instructions => 'Delivery instructions';

  @override
  String get pinOnMap => 'Pin location on map';

  @override
  String get pinSet => 'Location pinned';

  @override
  String get moveMapToPin => 'Move the map to place the pin on your door';

  @override
  String get confirmLocation => 'Confirm location';

  @override
  String get setAsDefault => 'Set as default';

  @override
  String get defaultAddress => 'Default';

  @override
  String get deleteAddressConfirm => 'Delete this address?';

  @override
  String get addressSaved => 'Address saved';

  @override
  String get addressRequirement => 'Enter zone, street and building numbers — or pin your location on the map.';

  @override
  String get useCurrentLocation => 'Use current location';

  @override
  String get saveAddress => 'Save address';

  @override
  String get qatarAddressHint => 'Find these numbers on the blue plate by your door.';

  @override
  String get channelPush => 'Push';

  @override
  String get channelSms => 'SMS';

  @override
  String get channelWhatsapp => 'WhatsApp';

  @override
  String get channelEmail => 'Email';

  @override
  String get categoryTransactional => 'Orders & account';

  @override
  String get categoryTransactionalDesc => 'Order, payment, delivery and security updates';

  @override
  String get categoryMarketing => 'Offers & inspiration';

  @override
  String get categoryMarketingDesc => 'New collections, promotions and events';

  @override
  String get categoryAuction => 'Auctions';

  @override
  String get categoryAuctionDesc => 'Outbid alerts, wins and upcoming auctions';

  @override
  String get prefsSaved => 'Preferences saved';

  @override
  String get transactionalNote => 'Some essential order messages are always sent.';

  @override
  String get loyaltyTitle => 'Rewards';

  @override
  String pointsUnit(int points) {
    return '$points pts';
  }

  @override
  String tierLabel(String tier) {
    return '$tier member';
  }

  @override
  String pointsWorth(String value) {
    return 'Worth $value';
  }

  @override
  String lifetimeEarned(int points) {
    return 'Lifetime earned: $points pts';
  }

  @override
  String get loyaltyHistory => 'Points activity';

  @override
  String get noLoyaltyHistory => 'Earn points with every purchase.';

  @override
  String pointsExpire(String date) {
    return 'Expires $date';
  }

  @override
  String get referralTitle => 'Invite friends';

  @override
  String get referralBody => 'Share your code. When friends shop, you both earn rewards.';

  @override
  String get yourCode => 'Your code';

  @override
  String get shareReferral => 'Share invite';

  @override
  String referralShareText(String code, String url) {
    return 'Discover Al Bahar Home & Living. Use my code $code: $url';
  }

  @override
  String get inviteHowTitle => 'How it works';

  @override
  String get inviteStep1 => 'Share your code or link with a friend.';

  @override
  String get inviteStep2 => 'Your friend signs up and places a first order.';

  @override
  String get inviteStep3 => 'You get your reward once that order is completed.';

  @override
  String get inviteYourReward => 'Your reward';

  @override
  String get inviteFriendReward => 'Your friend gets';

  @override
  String get inviteFriendsTitle => 'Your friends';

  @override
  String get inviteNoFriends => 'No friends yet. Share your code to get started.';

  @override
  String get inviteStatusPending => 'Waiting for first order';

  @override
  String get inviteStatusRewarded => 'Reward earned';

  @override
  String get inviteStatusClosed => 'Not eligible';

  @override
  String get inviteEarned => 'Earned';

  @override
  String get inviteWaiting => 'Waiting';

  @override
  String get inviteCardBody => 'Share the app and earn a reward for every friend who orders.';

  @override
  String get inviteOpen => 'Invite friends';

  @override
  String inviteMinOrder(String amount) {
    return 'First order of $amount or more.';
  }

  @override
  String inviteCodeSemantics(String code) {
    return 'Your invite code $code';
  }

  @override
  String get referredCount => 'Friends joined';

  @override
  String get rewardedCount => 'Rewards earned';

  @override
  String get writeReviewTitle => 'Your review';

  @override
  String get yourRating => 'How would you rate it?';

  @override
  String get reviewTitleLabel => 'Headline';

  @override
  String get reviewBodyLabel => 'Tell others about it';

  @override
  String get addPhotos => 'Add photos';

  @override
  String maxPhotos(int count) {
    return 'Up to $count photos';
  }

  @override
  String get submitReview => 'Submit review';

  @override
  String get reviewSubmitted => 'Thank you! Your review will appear once approved.';

  @override
  String get ratingRequired => 'Please choose a rating.';

  @override
  String get removePhoto => 'Remove photo';

  @override
  String get fromCamera => 'Camera';

  @override
  String get fromGallery => 'Photo library';

  @override
  String starLabel(int count) {
    return '$count stars';
  }

  @override
  String get supportTitle => 'Help & support';

  @override
  String get newTicket => 'New request';

  @override
  String get noTickets => 'No support requests';

  @override
  String get noTicketsMessage => 'Need a hand? Our team replies in Arabic and English.';

  @override
  String get ticketCategory => 'Topic';

  @override
  String get ticketCategoryOrder => 'An order';

  @override
  String get ticketCategoryPayment => 'Payment or refund';

  @override
  String get ticketCategoryDelivery => 'Delivery or pickup';

  @override
  String get ticketCategoryProduct => 'A product';

  @override
  String get ticketCategoryAuction => 'Auctions';

  @override
  String get ticketCategoryAccount => 'My account';

  @override
  String get ticketCategoryOther => 'Something else';

  @override
  String get ticketSubject => 'Subject';

  @override
  String get ticketMessage => 'How can we help?';

  @override
  String get relatedOrder => 'Related order';

  @override
  String get noRelatedOrder => 'None';

  @override
  String get ticketCreated => 'Request sent. We’ll reply here.';

  @override
  String get typeMessage => 'Write a message…';

  @override
  String get send => 'Send';

  @override
  String get ticketStatusOpen => 'Open';

  @override
  String get ticketStatusPending => 'Awaiting reply';

  @override
  String get ticketStatusResolved => 'Resolved';

  @override
  String get ticketStatusClosed => 'Closed';

  @override
  String get supportTeam => 'Al Bahar support';

  @override
  String get you => 'You';

  @override
  String get settingsTitle => 'Settings';

  @override
  String get language => 'Language';

  @override
  String get appearance => 'Appearance';

  @override
  String get themeSystem => 'System';

  @override
  String get themeLight => 'Light';

  @override
  String get themeDark => 'Dark';

  @override
  String get legal => 'About & legal';

  @override
  String get termsOfService => 'Terms of service';

  @override
  String get privacyPolicy => 'Privacy policy';

  @override
  String get aboutUs => 'About Al Bahar';

  @override
  String get faq => 'FAQ';

  @override
  String get returnsPolicy => 'Returns policy';

  @override
  String get contactUs => 'Contact us';

  @override
  String appVersion(String version) {
    return 'Version $version';
  }

  @override
  String get privacy => 'Privacy';

  @override
  String get deleteAccount => 'Delete account';

  @override
  String get deleteAccountTitle => 'Delete your account?';

  @override
  String get deleteAccountWarning =>
      'Your account will be scheduled for deletion after a 14-day grace period. Your personal data will then be anonymised; order and invoice records required by law are retained. You can cancel any time before then.';

  @override
  String get deleteAccountReason => 'Why are you leaving? (optional)';

  @override
  String deleteAccountTypeToConfirm(String word) {
    return 'Type $word to confirm';
  }

  @override
  String get deleteWord => 'DELETE';

  @override
  String deleteAccountRequested(String date) {
    return 'Deletion scheduled for $date';
  }

  @override
  String get cancelDeletion => 'Cancel deletion';

  @override
  String get deletionCancelled => 'Your account will not be deleted.';

  @override
  String get logoutConfirm => 'Sign out of Al Bahar on this device?';

  @override
  String get logoutAllDevices => 'Sign out of all devices';

  @override
  String get marketingConsentToggle => 'Marketing messages';

  @override
  String get paymentStatusPending => 'Pending';

  @override
  String get paymentStatusPaid => 'Paid';

  @override
  String get paymentStatusFailed => 'Failed';

  @override
  String get paymentStatusRefunded => 'Refunded';

  @override
  String paymentMethodLabel(String method) {
    return '$method';
  }

  @override
  String get deliverySlotTitle => 'Delivery time';

  @override
  String get deliverySlotMoreDates => 'More dates';

  @override
  String get deliverySlotNoDates => 'No delivery times in the next 7 days. Try “More dates”.';

  @override
  String get deliverySlotNoSlotsDay => 'No delivery times on this day.';

  @override
  String get deliverySlotRequiredHint => 'Choose a delivery time to place your order';

  @override
  String get deliverySlotRequiredError => 'Please choose a delivery time for this order.';

  @override
  String get deliverySlotUnavailableError => 'That delivery time is no longer available. Please choose another.';

  @override
  String deliverySlotSummary(String date, String from, String to) {
    return 'Delivery: $date, $from – $to';
  }

  @override
  String get pickupSlotUnavailableError => 'That pickup time is no longer available. Please choose another.';

  @override
  String get slotEarliestBadge => 'Earliest available';

  @override
  String get slotAutoHint => 'We chose the earliest time for you. Tap another time to change it.';

  @override
  String get slotReplacedNotice =>
      'That time just became unavailable, so we chose the next earliest. Tap another time to change it.';

  @override
  String get slotsEmptyTitleDelivery => 'No delivery times are open right now';

  @override
  String get slotsEmptyBodyDelivery =>
      'Delivery times open up to two weeks ahead and none are free yet. Check again soon, choose store pickup, or contact us.';

  @override
  String get slotsEmptyTitlePickup => 'No pickup times are open right now';

  @override
  String get slotsEmptyBodyPickup =>
      'This branch has no free pickup time in the next two weeks. Try another branch, choose delivery, or contact us.';

  @override
  String get slotsCheckAgain => 'Check again';

  @override
  String get slotsSwitchToPickup => 'Choose pickup instead';

  @override
  String get slotsSwitchToDelivery => 'Choose delivery instead';

  @override
  String pickupSlotSummary(String date, String from, String to) {
    return 'Pickup: $date, $from – $to';
  }

  @override
  String get alternatePhoneLabel => 'Alternative phone number';

  @override
  String get alternatePhoneHelper => 'So the driver can reach you if your main number isn’t answered.';

  @override
  String get alternatePhoneNone => 'I don’t have another number';

  @override
  String get alternatePhoneRequiredHint => 'Add an alternative number, or tick “I don’t have another number”';

  @override
  String get alternatePhoneInvalid => 'Enter a valid Qatar mobile number: 8 digits starting with 3, 5, 6 or 7.';

  @override
  String get alternatePhoneSame => 'This is your main number. Enter a different one.';

  @override
  String get alternatePhoneProfileHelper =>
      'The driver may call this number if your main number isn’t answered. Leave it empty if you have none.';

  @override
  String get alternatePhoneSavedNote => 'Saved in your profile for your next order.';

  @override
  String get coloursTitle => 'Colours';

  @override
  String get coloursHint => 'Choose how many of each colour';

  @override
  String addItemsToBag(int count) {
    return 'Add $count to bag';
  }

  @override
  String get colourOutOfStock => 'Out of stock';

  @override
  String get pickAtLeastOne => 'Pick a quantity for at least one colour';

  @override
  String didYouMean(String term) {
    return 'Did you mean “$term”?';
  }

  @override
  String searchSeeAll(String term) {
    return 'See all results for “$term”';
  }

  @override
  String get buyAgainTitle => 'Buy again';

  @override
  String get buyAgainAdd => 'Add';

  @override
  String buyAgainBought(int count) {
    return 'Bought $count times';
  }

  @override
  String get chooseOptions => 'Choose options';

  @override
  String get orderStepPlaced => 'Placed';

  @override
  String get orderStepPreparing => 'Preparing';

  @override
  String get orderStepReady => 'Ready';

  @override
  String get orderStepOnTheWay => 'On the way';

  @override
  String get orderStepDone => 'Done';

  @override
  String get orderLivePendingPayment => 'Waiting for payment';

  @override
  String get orderLiveConfirmed => 'Order confirmed';

  @override
  String get orderLivePreparing => 'We are preparing your order';

  @override
  String get orderLiveOnTheWay => 'Your order is on the way';

  @override
  String get orderLiveReady => 'Ready for pickup';

  @override
  String orderNumberLabel(String number) {
    return 'Order $number';
  }

  @override
  String orderMoreCount(int count) {
    return '+$count more';
  }

  @override
  String get trackOrder => 'Track order';

  @override
  String get trackTitle => 'Live tracking';

  @override
  String get trackDriverOnWay => 'Your driver is on the way';

  @override
  String get trackWaiting => 'Your driver will appear here once the order is picked up';

  @override
  String get trackYou => 'Delivery address';

  @override
  String get trackBranch => 'Branch';

  @override
  String get trackUpdated => 'Updated live';

  @override
  String get freshTaglineHome => 'What are we stocking up on today?';

  @override
  String get freshTaglineCart => 'Review your items before checkout.';

  @override
  String get freshTaglineWishlist => 'Things you love, saved for later.';

  @override
  String get freshTaglineOrders => 'Track every order in one place.';

  @override
  String get freshTaglineOrder => 'Everything about this order.';

  @override
  String get freshTaglineTrack => 'Follow your delivery step by step.';

  @override
  String get freshTaglineAccount => 'Your details, addresses and preferences.';

  @override
  String get freshTaglineCategories => 'Everything for your home, aisle by aisle.';

  @override
  String get freshTaglineSearch => 'Search the whole store.';

  @override
  String get freshBestSellers => 'Best sellers';

  @override
  String get freshNewArrivals => 'New arrivals';

  @override
  String get discardChangesTitle => 'Discard changes?';

  @override
  String get discardChangesMessage => 'You have unsaved changes. If you leave now they will be lost.';

  @override
  String get discard => 'Discard';

  @override
  String get keepEditing => 'Keep editing';

  @override
  String get showPassword => 'Show password';

  @override
  String get hidePassword => 'Hide password';

  @override
  String get otpIncomplete => 'Enter the full code from your message.';

  @override
  String minLengthError(String count) {
    return 'Please write at least $count characters.';
  }

  @override
  String get ticketCategoryReturn => 'Return';

  @override
  String get enterValidAmount => 'Enter a valid amount.';

  @override
  String get mapSemantics => 'Map';

  @override
  String get mapRecenter => 'Show everything';

  @override
  String get mapFollow => 'Follow live position';

  @override
  String get mapCompass => 'Turn the map back to north';

  @override
  String get mapZoomIn => 'Zoom in';

  @override
  String get mapZoomOut => 'Zoom out';

  @override
  String get mapMyLocation => 'My location';

  @override
  String get mapYouAreHere => 'You are here';

  @override
  String get mapTilesUnavailable => 'Map tiles unavailable';

  @override
  String get mapAttributionTitle => 'Map data';

  @override
  String mapOpenLink(String label) {
    return 'Open $label';
  }

  @override
  String mapDistanceM(int count) {
    return '$count m';
  }

  @override
  String mapDistanceKm(String value) {
    return '$value km';
  }

  @override
  String get mapJustNow => 'just now';

  @override
  String mapMinutesAgo(int count) {
    return '$count min ago';
  }

  @override
  String mapHoursAgo(int count) {
    return '$count h ago';
  }

  @override
  String mapLastSeen(String ago) {
    return 'Last seen $ago';
  }

  @override
  String mapCluster(int count) {
    return '$count drivers close together. Tap to zoom in.';
  }

  @override
  String get mapStatusMoving => 'Moving';

  @override
  String get mapStatusIdle => 'Waiting';

  @override
  String get mapStatusOffline => 'Offline';

  @override
  String mapDriverSemantics(String name, String status) {
    return '$name, $status';
  }

  @override
  String get mapNavigateWith => 'Navigate with';

  @override
  String get trackMapSemantics => 'Live map of your delivery';

  @override
  String trackDriverNamed(String name) {
    return '$name is on the way';
  }

  @override
  String trackEta(int minutes) {
    return 'Arriving in ~$minutes min';
  }

  @override
  String get trackEtaSoon => 'Arriving any moment';

  @override
  String trackAway(String distance) {
    return '$distance away';
  }

  @override
  String get trackCall => 'Call driver';

  @override
  String get trackNumberCopied => 'Phone number copied';

  @override
  String get trackPickupTitle => 'Your driver is collecting your order';

  @override
  String trackPickupBody(String branch) {
    return 'Picking it up from $branch.';
  }

  @override
  String get trackPickupBodyPlain => 'Picking it up from the branch.';

  @override
  String get trackNotAssignedTitle => 'We are getting your order ready';

  @override
  String get trackDeliveredTitle => 'Delivered';

  @override
  String trackDeliveredAt(String time) {
    return 'Delivered at $time';
  }

  @override
  String get trackDeliveredBody => 'Thank you for shopping with Al Bahar. The map is paused.';

  @override
  String get trackClosedTitle => 'Nothing to follow';

  @override
  String get trackClosedBody => 'This order is no longer being delivered.';

  @override
  String get trackLocating => 'Waiting for your driver\'s location…';

  @override
  String get trackOffline => 'You are offline. Showing the last known position.';

  @override
  String get trackLive => 'Live';

  @override
  String get trackReconnecting => 'Reconnecting…';

  @override
  String get trackOfflineShort => 'Offline';

  @override
  String get trackStepsShow => 'Order status';

  @override
  String get trackStepsHide => 'Hide order status';

  @override
  String get trackStepConfirmed => 'Order confirmed';

  @override
  String get trackStepPreparing => 'Being prepared';

  @override
  String get trackStepOnTheWay => 'On the way';

  @override
  String get trackStepDelivered => 'Delivered';

  @override
  String get trackStepDone => 'done';

  @override
  String get trackStepCurrent => 'current step';

  @override
  String get trackStepPending => 'not yet';

  @override
  String get trackUnavailableTitle => 'Live tracking is unavailable';

  @override
  String get trackUnavailableBody =>
      'We cannot show your driver right now. You will still be notified when your order arrives.';

  @override
  String get pinOutsideQatar => 'This spot is outside Qatar. Move the map to your address.';

  @override
  String get pinLocateForever => 'Location access is turned off for this app. Open settings to allow it.';

  @override
  String get pinLocateServiceOff => 'Turn on location (GPS) on your phone to use it here.';

  @override
  String get pinLocateFailed => 'We could not find your location. Move the map to your address instead.';

  @override
  String get pinTapToChange => 'Tap to move the pin';

  @override
  String get pinInvalid => 'Choose a valid spot on the map.';

  @override
  String get pinCenterSemantics => 'Pin position. Move the map to change it.';

  @override
  String get liveOrderStatusPlaced => 'Your order has been placed';

  @override
  String get liveOrderStatusPreparing => 'We are preparing your order';

  @override
  String get liveOrderStatusOnTheWay => 'Your order is on the way';

  @override
  String get liveOrderStatusReady => 'Your order is ready for pickup';

  @override
  String get liveOrderStatusDelivered => 'Your order has been delivered';

  @override
  String get liveOrderStatusCollected => 'Thanks for picking up your order';

  @override
  String get liveOrderStatusCancelled => 'Your order was cancelled';

  @override
  String get liveOrderStatusFailed => 'We could not deliver your order';

  @override
  String liveOrderHeadlineNumber(String number) {
    return 'Order #$number';
  }

  @override
  String liveOrderHeadlineDelivered(String time) {
    return 'Delivered at $time';
  }

  @override
  String liveOrderHeadlineCollected(String time) {
    return 'Collected at $time';
  }

  @override
  String get liveOrderHeadlineCancelled => 'Order cancelled';

  @override
  String get liveOrderHeadlineFailed => 'Delivery failed';

  @override
  String liveOrderArrivesAt(String time) {
    return 'Arrives at $time';
  }

  @override
  String liveOrderArrivesBetween(String start, String end) {
    return 'Arrives at $start – $end';
  }

  @override
  String get liveOrderStagePlaced => 'Placed';

  @override
  String get liveOrderStagePreparing => 'Preparing';

  @override
  String get liveOrderStageOnTheWay => 'On the way';

  @override
  String get liveOrderStageReady => 'Ready';

  @override
  String get liveOrderStageDelivered => 'Delivered';

  @override
  String get liveOrderStageCollected => 'Collected';

  @override
  String get liveOrderPermissionTitle => 'Follow your order live';

  @override
  String get liveOrderPermissionBody =>
      'Turn on notifications to see your order status and arrival time right on your lock screen.';

  @override
  String get liveOrderPermissionAllow => 'Allow notifications';

  @override
  String get liveOrderPermissionLater => 'Not now';

  @override
  String get liveOrderPermissionBlockedTitle => 'Notifications are off';

  @override
  String get liveOrderPermissionBlockedBody => 'Turn them on in settings to follow your order live.';

  @override
  String get notificationAskTitle => 'Stay updated on your orders and offers';

  @override
  String get notificationAskBody =>
      'Turn on notifications to get order updates, delivery news and offers right on this phone.';

  @override
  String get notificationAskBlockedBody => 'Turn them on in settings to get order updates, delivery news and offers.';

  @override
  String get notificationStatusTitle => 'Notifications are off on this phone';

  @override
  String get notificationStatusNotAsked =>
      'You have not allowed notifications yet, so order updates and offers will not show up as alerts here. Your notifications inside the app still work.';

  @override
  String get notificationStatusBlocked =>
      'Alerts are switched off in this phone\'s settings, so order updates and offers will not show up here. Your notifications inside the app still work.';

  @override
  String get notificationStatusAllow => 'Turn on notifications';

  @override
  String get quickView => 'Quick view';

  @override
  String quickViewOf(String name) {
    return 'Quick view: $name';
  }

  @override
  String get viewFullDetails => 'View full details';

  @override
  String get openFullPage => 'Open full page';

  @override
  String showResultsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Show $count results',
      one: 'Show 1 result',
    );
    return '$_temp0';
  }

  @override
  String get savedToast => 'Saved';

  @override
  String get keepShopping => 'Keep shopping';

  @override
  String get scanTitle => 'Scan to add';

  @override
  String get scanHint => 'Point the camera at a product barcode or QR code.';

  @override
  String get scanLooking => 'Looking for this product…';

  @override
  String get scanClose => 'Close scanner';

  @override
  String get scanTorchOn => 'Turn the light on';

  @override
  String get scanTorchOff => 'Turn the light off';

  @override
  String get scanEnterCode => 'Enter a code manually';

  @override
  String get scanManualTitle => 'Enter a code';

  @override
  String get scanManualHint => 'Type the number under the barcode, or the product code.';

  @override
  String get scanManualLabel => 'Barcode or product code';

  @override
  String get scanManualAdd => 'Find and add';

  @override
  String get scanManualEmpty => 'Type a code first.';

  @override
  String get scanUndo => 'Undo';

  @override
  String get scanRemoved => 'Taken out of your cart';

  @override
  String get scanKeepScanning => 'Keep scanning';

  @override
  String get scanNotFoundTitle => 'We couldn\'t find this product';

  @override
  String get scanNotFoundMessage => 'Try again or search by name.';

  @override
  String get scanSearchByName => 'Search by name';

  @override
  String get scanOutOfStockTitle => 'Out of stock';

  @override
  String scanOutOfStockMessage(String name) {
    return '$name is out of stock right now.';
  }

  @override
  String get scanUnavailableTitle => 'Not available here';

  @override
  String scanUnavailableMessage(String name) {
    return '$name isn\'t sold at your branch.';
  }

  @override
  String get scanLimitTitle => 'That\'s all we have';

  @override
  String scanLimitMessage(int max) {
    String _temp0 = intl.Intl.pluralLogic(
      max,
      locale: localeName,
      other: 'Only $max are available, and they are already in your cart.',
      one: 'Only 1 is available, and it is already in your cart.',
    );
    return '$_temp0';
  }

  @override
  String get scanChoiceTitle => 'Choose an option';

  @override
  String scanChoiceMessage(String name) {
    return '$name comes in more than one option.';
  }

  @override
  String get scanChoiceAction => 'Choose option';

  @override
  String get scanOfflineTitle => 'You\'re offline';

  @override
  String get scanOfflineMessage => 'Scanning needs a connection. Nothing was added.';

  @override
  String get scanSignInTitle => 'Sign in to add this';

  @override
  String scanSignInMessage(String name) {
    return '$name was found. Sign in to put it in your cart.';
  }

  @override
  String get scanFailedTitle => 'We couldn\'t add this';

  @override
  String get scanPermissionTitle => 'Camera access is off';

  @override
  String get scanPermissionMessage => 'Allow the camera in Settings to scan barcodes, or type the code instead.';

  @override
  String get scanCameraUnavailableTitle => 'The camera isn\'t available';

  @override
  String get scanCameraUnavailableMessage => 'You can still add a product by typing its code or searching by name.';

  @override
  String get scanCameraStarting => 'Starting the camera…';

  @override
  String scanAddedAnnouncement(String name) {
    return '$name added to your cart';
  }

  @override
  String get scanWindowLabel => 'Scanner view. Hold a barcode inside the frame.';

  @override
  String get scanToAddSubtitle => 'Add items by scanning their barcode.';

  @override
  String get navScan => 'Scan';

  @override
  String get navDeals => 'Deals';

  @override
  String get dealsTitle => 'Deals';

  @override
  String get dealsLiveSection => 'On sale now';

  @override
  String get dealsUpcomingSection => 'Upcoming';

  @override
  String get dealsEmptyTitle => 'No deals right now';

  @override
  String get dealsEmptyMessage => 'New deals drop often. Check back soon.';

  @override
  String get dealsBrowseShop => 'Browse the shop';

  @override
  String dealsSeeProducts(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'See all $count products',
      one: 'See the product',
    );
    return '$_temp0';
  }

  @override
  String get dealEndedTitle => 'This deal has ended';

  @override
  String get dealEndedMessage => 'Have a look at the deals on sale now.';

  @override
  String get dealsSeeCurrent => 'See current deals';

  @override
  String get dealNoProducts => 'The products of this deal will appear here.';

  @override
  String dealLimitPerOrder(int count) {
    return 'Limit $count per order';
  }

  @override
  String dealLimitPerCustomer(int count) {
    return 'Limit $count per customer';
  }

  @override
  String get dealEndsIn => 'Ends in';

  @override
  String get dealStartsIn => 'Starts in';

  @override
  String get dealShopCta => 'Shop the deal';

  @override
  String get dealSoldOutNotice => 'This deal is sold out';

  @override
  String get dealEnded => 'Deal ended';

  @override
  String get dealUnitDays => 'Days';

  @override
  String get dealUnitHours => 'Hours';

  @override
  String get dealUnitMinutes => 'Mins';

  @override
  String get dealUnitSeconds => 'Secs';

  @override
  String get dealShortDays => 'd';

  @override
  String get dealShortHours => 'h';

  @override
  String get dealShortMinutes => 'm';

  @override
  String get dealShortSeconds => 's';

  @override
  String dealSpokenDays(int count) {
    String _temp0 = intl.Intl.pluralLogic(count, locale: localeName, other: '$count days', one: '1 day');
    return '$_temp0';
  }

  @override
  String dealSpokenHours(int count) {
    String _temp0 = intl.Intl.pluralLogic(count, locale: localeName, other: '$count hours', one: '1 hour');
    return '$_temp0';
  }

  @override
  String dealSpokenMinutes(int count) {
    String _temp0 = intl.Intl.pluralLogic(count, locale: localeName, other: '$count minutes', one: '1 minute');
    return '$_temp0';
  }

  @override
  String get dealSpokenLessThanMinute => 'less than a minute';

  @override
  String get dealSpokenSeparator => ', ';

  @override
  String dealOffSpoken(int percent) {
    return '$percent% off';
  }

  @override
  String get dealYourLimit => 'You reached your limit for this deal';

  @override
  String get dealYourLimitHint => 'The regular price applies to this product.';

  @override
  String dealCustomerRemaining(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'You can buy $count more at the deal price',
      one: 'You can buy 1 more at the deal price',
    );
    return '$_temp0';
  }

  @override
  String get dealSavingsRow => 'Deal savings';

  @override
  String dealPriceOn(int deal, int total) {
    return 'Deal price on $deal of $total';
  }

  @override
  String dealPriceOnAll(int total) {
    return 'Deal price on all $total';
  }

  @override
  String dealNoteLimitOrder(int count) {
    return 'limit $count per order';
  }

  @override
  String get dealNoteLimitOrderReached => 'per-order limit reached';

  @override
  String get dealNoteLimitCustomer => 'your account limit is reached';

  @override
  String get dealNoteSoldOut => 'deal sold out';

  @override
  String get dealNoteEnded => 'deal ended';

  @override
  String get dealChangedBanner => 'A deal changed, your total was updated';

  @override
  String dealSavedEach(String amount) {
    return 'saved $amount each';
  }

  @override
  String switchLanguageTo(String language) {
    return 'Switch language to $language';
  }

  @override
  String get onboardingArtLabel1 => 'Illustration of the Doha skyline at dusk, with a traditional dhow on the water';

  @override
  String get onboardingArtLabel2 => 'Illustration of a map of Qatar with branch pins and a delivery route to a home';

  @override
  String get onboardingArtLabel3 => 'Illustration of a majlis with a coffee dallah, sadu cushions and an auction gavel';

  @override
  String get invoiceNotReady => 'Your invoice is ready once the order is paid.';

  @override
  String get invoiceFailed => 'We couldn’t prepare your invoice. Please try again.';

  @override
  String get invoiceSaved => 'Invoice downloaded.';

  @override
  String get returnsUnavailable => 'Returns aren’t available for this order right now.';

  @override
  String get orderUpdatedTitle => 'Your order was updated by the branch';

  @override
  String get orderUpdatedReasonOutOfStock => 'Some items ran out of stock at the branch.';

  @override
  String get orderUpdatedReasonNotFound => 'The branch couldn’t find some of your items.';

  @override
  String get orderUpdatedReasonDamaged => 'Some items were found damaged.';

  @override
  String get orderUpdatedReasonQuality => 'Some items didn’t pass the branch’s quality check.';

  @override
  String get orderUpdatedReasonOther => 'The branch had to change some of your items.';

  @override
  String orderUpdatedNote(String note) {
    return 'Note from the branch: “$note”';
  }

  @override
  String get orderUpdatedWhatChanged => 'What changed';

  @override
  String orderUpdatedLineReduced(String name, int from, int to) {
    return '$name: reduced from $from to $to';
  }

  @override
  String orderUpdatedLineRemoved(String name) {
    return '$name was removed';
  }

  @override
  String orderUpdatedLineReplaced(String name, String replacement) {
    return '$name was replaced by $replacement';
  }

  @override
  String orderUpdatedLineReplacedPlain(String name) {
    return '$name was replaced';
  }

  @override
  String get orderUpdatedNewTotal => 'New total';

  @override
  String orderUpdatedBefore(String amount) {
    return 'Before: $amount';
  }

  @override
  String get orderUpdatedInvoice => 'Your invoice was updated too.';

  @override
  String orderUpdatedRevision(int number) {
    return 'Update $number';
  }

  @override
  String get orderUpdatedCancelled => 'Every item was unavailable, so the order was cancelled.';

  @override
  String get orderItemNotAvailable => 'Not available';

  @override
  String orderItemReplacedBy(String name) {
    return 'Replaced by $name';
  }

  @override
  String get orderItemReplacement => 'Replacement';

  @override
  String orderItemReplaces(String name) {
    return 'Replaces $name';
  }

  @override
  String orderItemReducedFrom(int count) {
    return 'Reduced from $count';
  }

  @override
  String get orderUpdatedChip => 'Updated';

  @override
  String get downloadUpdatedInvoice => 'Download updated invoice (PDF)';

  @override
  String homeBannerPosition(int position, int total) {
    return 'Banner $position of $total';
  }

  @override
  String get homeLinkOpenFailed => 'We couldn’t open this link.';

  @override
  String paymentReasonCodMax(String max, String total) {
    return 'Cash on delivery is available up to $max. Your basket is $total.';
  }

  @override
  String paymentReasonCodMin(String min, String total) {
    return 'Cash on delivery is available from $min. Your basket is $total.';
  }

  @override
  String get paymentReasonCodOutside => 'Cash on delivery is not available for an order of this size.';

  @override
  String get paymentReasonOnlineDown =>
      'Online payment is not available right now. Please try again in a little while.';

  @override
  String get paymentReasonDeliveryOnly => 'Cash on delivery is only for orders we bring to your door.';

  @override
  String get paymentReasonPickupOnly => 'Pay at pickup is only for orders you collect from the branch.';

  @override
  String get paymentReasonNotInArea => 'Cash on delivery is not offered for your delivery area.';

  @override
  String get paymentReasonNotAtBranch => 'This branch does not take payment at pickup.';

  @override
  String get payNoneTitle => 'Let’s find a way to pay for this order';

  @override
  String get payNoneText =>
      'None of the payment options fits this order right now. Your basket is safe, and here are easy ways to continue.';

  @override
  String payNoneCollect(String branch) {
    return 'Collect from $branch and pay there';
  }

  @override
  String get payNoneCall => 'Call the branch';

  @override
  String get payNoneShare => 'Share this basket';

  @override
  String get payNoneSaved => 'Your basket stays saved. Sharing it lets someone in the family help you choose or pay.';

  @override
  String get payNoneHint => 'There is no payment method for this order yet. See the options in the Payment step.';

  @override
  String get payNoneShareIntro =>
      'Hello! I am choosing from Al Bahar Home & Living and would love your help with this basket:';

  @override
  String payNoneShareTotal(String total) {
    return 'Total: $total';
  }

  @override
  String returnStatusTitle(String number) {
    return 'Return request $number';
  }

  @override
  String returnStatusRequested(String date) {
    return 'Your return request was received on $date. Our team will review it and contact you soon.';
  }

  @override
  String returnStatusApproved(String date) {
    return 'Your return was approved on $date. Our team will contact you about the next step.';
  }

  @override
  String returnStatusRejected(String date) {
    return 'We could not accept this return request (decided on $date).';
  }

  @override
  String get returnStatusReceived => 'We have received your returned items. We will contact you about your refund.';

  @override
  String get returnStatusRefunded => 'Your return is complete and a refund has been raised.';

  @override
  String get returnStatusClosed => 'This return is closed.';

  @override
  String get returnStatusOther => 'Our team is looking after your return request.';

  @override
  String returnStatusNote(String note) {
    return 'Message from our team: “$note”';
  }

  @override
  String get returnStatusRejectedHelp =>
      'If you have a question, or something has changed, please contact us and we will be glad to help.';

  @override
  String get returnFormIntro => 'Tell us what happened and which items it is about. We will review it and reply here.';

  @override
  String returnUpTo(int count) {
    return 'Up to $count can be returned';
  }

  @override
  String get returnNothing => 'Nothing in this order can be returned.';

  @override
  String get returnNoteLabel => 'Anything else we should know? (optional)';

  @override
  String get returnErrNotAllowed =>
      'These items can’t be returned right now. They may already be in a request, or the return period may have ended. Please contact us and we will help.';

  @override
  String get returnErrItems => 'Please choose at least one item to return.';

  @override
  String get returnErrReason => 'Please tell us why you are returning.';

  @override
  String get reviewWhichTitle => 'Which item would you like to review?';

  @override
  String get callDriver => 'Call your driver';

  @override
  String get claimTypeLabel => 'What happened?';

  @override
  String get claimTypeDamaged => 'Damaged on arrival';

  @override
  String get claimTypeDamagedHint => 'Add at least one photo of the damage.';

  @override
  String get claimTypeWrong => 'Wrong item';

  @override
  String get claimTypeWrongHint => 'Add a photo of what you received.';

  @override
  String get claimTypeMissing => 'Something is missing from the box';

  @override
  String get claimTypeMissingHint => 'Tell us what was not in the box.';

  @override
  String get claimTypeQuality => 'Quality problem';

  @override
  String get claimTypeQualityHint => 'Tell us what is wrong. Photos help.';

  @override
  String get claimTypeChangedMind => 'I changed my mind';

  @override
  String get claimTypeChangedMindHint => 'Send it back for a refund.';

  @override
  String get claimPhotosTitle => 'Photos';

  @override
  String get claimPhotosRequired => 'Needed for this kind of claim';

  @override
  String get claimPhotosOptional => 'Optional, but they help us decide faster';

  @override
  String get claimPhotoCamera => 'Take a photo';

  @override
  String get claimPhotoGallery => 'Choose photos';

  @override
  String claimPhotoCount(int n, int max) {
    return '$n of $max photos';
  }

  @override
  String get claimPhotoRemove => 'Remove photo';

  @override
  String claimPhotoAlt(int n) {
    return 'Photo $n of your claim';
  }

  @override
  String get claimPhotoFailed => 'This photo could not be shown.';

  @override
  String get claimPhotoClose => 'Close photo';

  @override
  String get claimErrPhotos => 'Please add at least one clear photo (JPEG, PNG or WebP, up to 5, each under 8 MB).';

  @override
  String get claimErrPhotoType => 'Photos must be JPEG, PNG or WebP.';

  @override
  String get claimErrPhotoSize => 'Each photo must be under 8 MB.';

  @override
  String get claimErrPhotoCount => 'You can add up to 5 photos.';

  @override
  String get claimErrNote => 'Please keep your message under 500 characters.';

  @override
  String get claimErrLocked =>
      'Our team has already looked at this claim, so it can no longer be changed. Please contact us if something needs adding.';

  @override
  String get claimStepReceived => 'Claim received';

  @override
  String get claimStepUnderReview => 'Under review';

  @override
  String get claimStepDecision => 'Decision';

  @override
  String get claimStepApproved => 'Approved';

  @override
  String get claimStepRejected => 'Not approved';

  @override
  String get claimStepHandover => 'How it comes back';

  @override
  String get claimStepPickup => 'Pickup arranged';

  @override
  String get claimStepBranch => 'Bring it to the branch';

  @override
  String claimStepBranchDetail(String branch) {
    return 'Please bring the item to $branch.';
  }

  @override
  String get claimStepItemReceived => 'Item received';

  @override
  String get claimStepRefunded => 'Refunded';

  @override
  String claimStepRefundDone(String amount, String how) {
    return '$amount refunded $how.';
  }

  @override
  String claimStepRefundWait(String amount, String how) {
    return '$amount refund is on its way $how.';
  }

  @override
  String get claimStepCancelled => 'You cancelled this claim';

  @override
  String get claimStepOther => 'Update';

  @override
  String get claimRefundOriginal => 'to your original payment method';

  @override
  String get claimRefundCash => 'in cash';

  @override
  String get claimRefundBank => 'by bank transfer';

  @override
  String get claimRefundOther => 'to you';

  @override
  String claimTitle(String number) {
    return 'Claim $number';
  }

  @override
  String claimSentOn(String date) {
    return 'Sent $date';
  }

  @override
  String get claimTimelineLabel => 'Where your claim stands';

  @override
  String get claimAdd => 'Add a photo or a note';

  @override
  String get claimAddHint => 'Our team has not decided yet. Anything you add reaches them straight away.';

  @override
  String get claimAddSubmit => 'Send to our team';

  @override
  String get claimAdded => 'Sent to our team.';

  @override
  String get claimCancel => 'Cancel this claim';

  @override
  String get claimCancelConfirm => 'You can send a new one while the period is still open.';

  @override
  String get claimCancelKeep => 'Keep it';

  @override
  String get claimCancelled => 'Claim cancelled.';

  @override
  String get claimYourNote => 'Your message';

  @override
  String claimWindowUntil(String date) {
    return 'You can report a problem until $date';
  }

  @override
  String get returnStatusUnderReview => 'A member of our team is looking at your claim now.';

  @override
  String get returnStatusCancelled => 'You cancelled this claim.';

  @override
  String get substTitle => 'Please choose a replacement';

  @override
  String substAsk(String item, String replacement) {
    return 'We do not have $item. Replace it with $replacement?';
  }

  @override
  String get substPriceSame => 'same price';

  @override
  String substPriceLess(String amount) {
    return '$amount less';
  }

  @override
  String substPriceLine(String note) {
    return 'Price: $note. You never pay more than you ordered.';
  }

  @override
  String get substYouOrdered => 'You ordered';

  @override
  String get substReplacement => 'Replacement';

  @override
  String substQty(int n) {
    return '× $n';
  }

  @override
  String substTimeLeft(int n) {
    return 'About $n min left to answer (while the shop is open)';
  }

  @override
  String get substTimeUp => 'Time is up. We are settling it now.';

  @override
  String get substFallbackRemove => 'If we do not hear from you, we will remove it from your order and refund you.';

  @override
  String get substFallbackKeep => 'If we do not hear from you, we will keep the replacement at no extra cost.';

  @override
  String get substAccept => 'Accept the replacement';

  @override
  String get substDecline => 'No, remove it and refund me';

  @override
  String get substAcceptedToast => 'Thank you. We will prepare the replacement.';

  @override
  String get substDeclinedToast => 'Done. We removed it and are arranging your refund.';

  @override
  String get substOutcomeAccepted => 'You accepted the replacement.';

  @override
  String get substOutcomeDeclined =>
      'You declined the replacement. The item was removed and any payment is being refunded.';

  @override
  String get substOutcomeExpiredRemoved =>
      'No answer in time, so the item was removed and any payment is being refunded.';

  @override
  String get substOutcomeExpiredKept => 'No answer in time, so we kept the replacement at no extra cost.';

  @override
  String get substOutcomeCancelled => 'This question is closed.';

  @override
  String get substErrGone => 'We could not find this question. Please reload the order.';

  @override
  String get substErrAnswered => 'You already answered this differently.';

  @override
  String get substErrExpired =>
      'The time to answer ran out, so the shop settings applied. The order shows what happened.';

  @override
  String get substErrClosed => 'This question is closed: the order has moved on.';

  @override
  String get promiseConfirmDelivery => 'We will confirm your delivery date';

  @override
  String get promiseConfirmPickup => 'We will confirm your pick-up time';

  @override
  String get promiseAddressHint => 'The exact date depends on your address.';

  @override
  String get assemblyAdd => 'Add assembly and installation';

  @override
  String assemblyFeeEach(String fee) {
    return '+$fee each';
  }

  @override
  String get assemblyNote => 'Done at your door. For delivery orders only.';

  @override
  String assemblyLineTotal(String amount) {
    return '$amount for this item';
  }

  @override
  String get assemblyRow => 'Assembly and installation';

  @override
  String orderAssemblyLine(String amount) {
    return 'Assembly and installation: $amount';
  }

  @override
  String get shareOnWhatsApp => 'Share on WhatsApp';

  @override
  String get shareOtherWays => 'More ways to share';

  @override
  String get shareProductIntro => 'Take a look at this at Al Bahar Home & Living:';

  @override
  String shareProductPrice(String price) {
    return 'Price: $price';
  }

  @override
  String get shareBasketIntro => 'Here is what I picked at Al Bahar Home & Living:';

  @override
  String shareBasketTotal(String total) {
    return 'Total: $total';
  }

  @override
  String get shareBasketAction => 'Send my cart on WhatsApp';

  @override
  String get shareWhatsAppMissing => 'WhatsApp could not be opened. Pick another way to share.';

  @override
  String get guestCheckoutNote => 'Your cart is kept on this phone. You sign in or create an account at checkout.';

  @override
  String get guestChangesTitle => 'Your cart changed';

  @override
  String guestChangePrice(String name, String from, String to) {
    return 'The price of $name changed from $from to $to.';
  }

  @override
  String guestChangeReduced(String name, int count) {
    return 'Only $count of $name are available now, so the quantity was lowered.';
  }

  @override
  String guestChangeUnavailable(String name) {
    return '$name is no longer available.';
  }

  @override
  String guestChangeAssembly(String name) {
    return 'Assembly is no longer offered for $name.';
  }

  @override
  String get slotOfferTitle => 'Choose a new delivery time';

  @override
  String get slotOfferIntro => 'We could not deliver your order. Pick a time that suits you and we will bring it then.';

  @override
  String slotOfferUntil(String when) {
    return 'Please choose before $when.';
  }

  @override
  String get slotOfferConfirm => 'Confirm this time';

  @override
  String get slotOfferTaken => 'Taken';

  @override
  String get slotOfferAllTaken => 'Those times were just taken. We will call you to arrange a new one.';

  @override
  String get slotOfferExpired => 'This offer has ended. We will call you to arrange a new time.';

  @override
  String get slotOfferChosen => 'Your new delivery time';

  @override
  String slotOfferChosenToast(String time) {
    return 'Thank you. We will deliver on $time.';
  }

  @override
  String get slotOfferErrGone => 'We could not find this offer. Please reload the order.';

  @override
  String get slotOfferErrChosen => 'A new time was already chosen for this order.';

  @override
  String get slotOfferErrClosed => 'The branch has already arranged your delivery.';

  @override
  String get slotOfferErrTaken => 'That time was just taken. Please choose another.';

  @override
  String proofDelivered(String when) {
    return 'Delivered on $when';
  }

  @override
  String proofDeliveredBy(String when, String name) {
    return 'Delivered on $when · received by $name';
  }

  @override
  String get proofPhotoLabel => 'Photo of your delivery';

  @override
  String get proofPhotoFailed => 'The photo could not be loaded.';

  @override
  String assemblyDoneOn(String when) {
    return 'Assembled on $when';
  }

  @override
  String assemblyNotDone(String reason) {
    return 'The assembly was not done: $reason. The branch will contact you.';
  }

  @override
  String otpSubtitleWhatsApp(String phone) {
    return 'Enter the 6-digit code we sent on WhatsApp to $phone';
  }

  @override
  String get otpSentByWhatsApp => 'Sent on WhatsApp';

  @override
  String get otpSentBySms => 'Sent by text message (SMS)';

  @override
  String get otpSendBySms => 'Didn’t get it? Send by SMS';

  @override
  String get otpSendBySmsInstead => 'Send the code by SMS instead';

  @override
  String get codeSentBySms => 'A new code is on its way by text message.';

  @override
  String get otpSendFailed => 'We couldn’t send your code right now. Please try again in a moment.';

  @override
  String get paymentDueTitle => 'Complete your payment';

  @override
  String get paymentFailedTitle => 'Your card payment didn’t go through';

  @override
  String paymentDueBy(String time) {
    return 'Please pay by $time to confirm your order.';
  }

  @override
  String get payOnDeliveryInstead => 'Pay on delivery instead';

  @override
  String get payAtShowroomInstead => 'Pay at the branch instead';

  @override
  String get payOnDeliveryConfirmTitle => 'Pay on delivery instead?';

  @override
  String get payAtShowroomConfirmTitle => 'Pay at the branch instead?';

  @override
  String payOnDeliveryConfirmBody(String amount) {
    return 'Your order will be confirmed now and you’ll pay $amount to the driver on delivery. Any unfinished card payment will be cancelled.';
  }

  @override
  String payAtShowroomConfirmBody(String amount) {
    return 'Your order will be confirmed now and you’ll pay $amount at the branch when you collect it. Any unfinished card payment will be cancelled.';
  }

  @override
  String get paymentSwitchOrderTotal => 'the order total';

  @override
  String get payOnDeliverySwitched => 'Your order is confirmed. Pay on delivery.';

  @override
  String get payAtShowroomSwitched => 'Your order is confirmed. Pay at the branch when you collect it.';

  @override
  String get paymentSwitchPaid => 'Your card payment went through. Nothing more to pay.';

  @override
  String get sharePaymentLink => 'Share payment link';

  @override
  String paymentLinkHelp(String time) {
    return 'Anyone with this link can pay this order until $time.';
  }

  @override
  String get paymentLinkHelpPlain => 'Anyone with this link can pay this order.';

  @override
  String get paymentLinkCopied => 'Payment link copied';

  @override
  String paymentLinkShareSubject(String number) {
    return 'Payment link for order $number';
  }

  @override
  String paymentLinkShareText(String number, String amount, String url) {
    return 'Here’s the secure SADAD link to pay for my Al Bahar Home & Living order $number ($amount): $url';
  }

  @override
  String paymentLinkShareTextPlain(String number, String url) {
    return 'Here’s the secure SADAD link to pay for my Al Bahar Home & Living order $number: $url';
  }

  @override
  String get claimCancelTitle => 'Cancel this claim?';

  @override
  String get signOutBody => 'Your orders and saved details stay with your account. You can sign in again at any time.';

  @override
  String get logoutAllDevicesTitle => 'Sign out of all devices?';

  @override
  String get logoutAllDevicesBody => 'You’ll be signed out on every phone and browser, including this one.';

  @override
  String get payFawran => 'Fawran bank transfer';

  @override
  String get payFawranHint => 'Transfer from your bank app. We confirm it arrived, then prepare your order.';

  @override
  String paymentReasonFawranMax(String max, String total) {
    return 'Fawran bank transfer is available up to $max. Your basket is $total.';
  }

  @override
  String paymentReasonFawranMin(String min, String total) {
    return 'Fawran bank transfer is available from $min. Your basket is $total.';
  }

  @override
  String get paymentReasonFawranOutside => 'Fawran bank transfer is not available for an order of this size.';

  @override
  String get paymentStatusFawranWaiting => 'Waiting for your transfer';

  @override
  String get paymentStatusFawranVerifying => 'Awaiting verification';

  @override
  String get paymentStatusFawranRejected => 'Transfer not confirmed';

  @override
  String get paymentStatusFawranExpired => 'Not paid in time';

  @override
  String get fawranScreenTitle => 'Pay by Fawran';

  @override
  String get fawranAmountLabel => 'Amount to transfer';

  @override
  String get fawranExactAmount => 'Send exactly this amount so we can match it quickly.';

  @override
  String get fawranTimeLeft => 'Time left to send it';

  @override
  String fawranDueBy(String time) {
    return 'Send it and tell us by $time. After that the order is cancelled and the items go back on the shelf.';
  }

  @override
  String fawranHoursMinutes(String hours, String minutes) {
    return '$hours h $minutes min';
  }

  @override
  String get fawranTimeUp => 'The time to report this transfer has passed';

  @override
  String get fawranTimeUpBody => 'If you already sent the money, please contact us and we’ll sort it out.';

  @override
  String get fawranStepsTitle => 'How to pay';

  @override
  String get fawranStep1 => 'Open your bank app and choose Fawran.';

  @override
  String get fawranStep2 => 'Send the exact amount to the account below.';

  @override
  String get fawranStep3 => 'Write your order number in the transfer note, then tap “I’ve sent it”.';

  @override
  String get fawranPayToTitle => 'Send it to';

  @override
  String get fawranMobileLabel => 'Fawran mobile number';

  @override
  String get fawranIbanLabel => 'IBAN';

  @override
  String get fawranAccountNameLabel => 'Account name';

  @override
  String get fawranBankLabel => 'Bank';

  @override
  String get fawranAnyOneOfThese => 'Use any one of these:';

  @override
  String get fawranInYourBankApp => 'In your bank app:';

  @override
  String fawranCopyValue(String label) {
    return 'Copy $label';
  }

  @override
  String fawranCopiedValue(String label) {
    return '$label copied';
  }

  @override
  String get fawranReferenceTitle => 'Order reference';

  @override
  String get fawranReferenceHint => 'Write this in the transfer note so we can find your transfer quickly.';

  @override
  String get fawranSentIt => 'I’ve sent it';

  @override
  String get fawranSendAgain => 'Send the details again';

  @override
  String get fawranNoPayTo => 'The account details aren’t available right now. Pull down to refresh, or contact us.';

  @override
  String fawranRejectedBody(String time) {
    return 'We couldn’t confirm your transfer. Check the details and send them again by $time, or choose another way to pay.';
  }

  @override
  String get fawranRejectedBodyNoTime =>
      'We couldn’t confirm your transfer. Check the details and send them again, or choose another way to pay.';

  @override
  String fawranReasonLabel(String reason) {
    return 'Reason: $reason';
  }

  @override
  String fawranReviewNote(String note) {
    return 'Note from the branch: $note';
  }

  @override
  String get fawranVerifyingTitle => 'We’re checking your transfer';

  @override
  String get fawranVerifyingBody =>
      'Our team is confirming the money arrived. This usually takes a few minutes during branch hours. We’ll notify you as soon as it’s confirmed, so you can leave this screen.';

  @override
  String fawranReportedAt(String time) {
    return 'Reported $time';
  }

  @override
  String get fawranStageSent => 'Transfer sent';

  @override
  String get fawranStageChecking => 'Being verified';

  @override
  String get fawranStageConfirmed => 'Order confirmed';

  @override
  String get fawranLiveUpdates => 'This page updates by itself.';

  @override
  String get fawranVerifiedTitle => 'Payment confirmed';

  @override
  String get fawranVerifiedBody => 'Thank you! Your transfer arrived and we’re preparing your order now.';

  @override
  String get fawranExpiredTitle => 'Time to pay has run out';

  @override
  String get fawranExpiredBody =>
      'We didn’t receive your transfer details in time, so the order was cancelled and the items went back on the shelf. If you already sent the money, contact us and we’ll sort it out.';

  @override
  String get fawranNotFawranTitle => 'This order isn’t paid by Fawran any more';

  @override
  String get fawranUnknownBody => 'Open the order to see where it stands.';

  @override
  String get fawranViewOrder => 'View order';

  @override
  String get fawranCardWaitingTitle => 'Send your Fawran transfer';

  @override
  String fawranCardWaitingBody(String amount, String time) {
    return 'Send $amount and tell us by $time.';
  }

  @override
  String fawranCardWaitingBodyNoTime(String amount) {
    return 'Send $amount from your bank app, then tell us.';
  }

  @override
  String get fawranCardOpen => 'Pay by Fawran';

  @override
  String get fawranCardDetails => 'View transfer details';

  @override
  String get fawranCardVerifyingBody => 'We’ll let you know as soon as the branch confirms it.';

  @override
  String get fawranOtherWays => 'Prefer another way to pay?';

  @override
  String get fawranReportTitle => 'Tell us about your transfer';

  @override
  String get fawranReportIntro => 'These details help the branch find your transfer in the bank account.';

  @override
  String get fawranSenderName => 'Name on the sending account';

  @override
  String get fawranAccountHint => 'Last 4 digits of your account';

  @override
  String get fawranAccountHintHelp => 'From the mobile number or IBAN you sent from.';

  @override
  String get fawranAmountSent => 'Amount sent';

  @override
  String fawranAmountDiffers(String amount) {
    return 'This differs from the order total of $amount. Check it before sending.';
  }

  @override
  String get fawranSenderBank => 'Your bank (optional)';

  @override
  String get fawranBankReference => 'Transfer reference (optional)';

  @override
  String get fawranBankReferenceHelp => 'The reference number shown in your bank app.';

  @override
  String get fawranSentAt => 'Time sent (optional)';

  @override
  String get fawranSentAtPick => 'Choose the time';

  @override
  String get fawranClear => 'Clear';

  @override
  String get fawranReceipt => 'Receipt screenshot';

  @override
  String get fawranReceiptRequired => 'Required: a screenshot of the confirmation in your bank app.';

  @override
  String get fawranReceiptOptional => 'Optional: a screenshot speeds up the check.';

  @override
  String get fawranReceiptCamera => 'Take photo';

  @override
  String get fawranReceiptGallery => 'Choose screenshot';

  @override
  String get fawranReceiptReplace => 'Replace';

  @override
  String get fawranReceiptRemove => 'Remove';

  @override
  String get fawranReceiptMissing => 'Add the receipt screenshot to continue.';

  @override
  String get fawranReceiptTooBig => 'This picture is larger than 8 MB. Please choose a smaller one.';

  @override
  String get fawranReceiptWrongType => 'Please choose a JPG, PNG or WebP picture.';

  @override
  String get fawranSubmit => 'Send for verification';

  @override
  String get fawranSubmitted => 'Thank you! We’re checking your transfer now.';

  @override
  String get fawranNameError => 'Enter the name on the account (at least 2 letters).';

  @override
  String get fawranHintError => 'Enter exactly 4 digits.';

  @override
  String get fawranAmountError => 'Enter the amount you sent.';

  @override
  String get fawranReferenceError => 'Use letters, numbers and dashes only.';

  @override
  String get fawranSentAtFuture => 'That time hasn’t come yet. Choose when you sent it.';

  @override
  String get fawranCheckFields => 'Please check the highlighted details.';

  @override
  String get fawranReportNotAllowed => 'We already have your transfer details, or this order can’t take them any more.';

  @override
  String get fawranReportWindowPassed =>
      'The time to report this transfer has passed. If you already sent the money, please contact us.';

  @override
  String get fawranTooManyTries => 'You’ve tried a few times. Please wait a little and try again.';

  @override
  String get fawranOfflineKept => 'You’re offline. Your details are still here: try again when you’re connected.';

  @override
  String get fawranYouSent => 'What you sent';

  @override
  String get fawranSentFrom => 'From';

  @override
  String get fawranSentReference => 'Bank reference';

  @override
  String get fawranSentTime => 'Time sent';

  @override
  String get fawranReceiptAttached => 'Receipt attached';

  @override
  String fawranTooManyTriesIn(int minutes) {
    return 'You’ve tried a few times. Please try again in $minutes min.';
  }

  @override
  String get walletTitle => 'Al Bahar wallet';

  @override
  String get walletLead =>
      'Refunds and rewards land here instantly. Use your balance at checkout: it pays first, and the rest goes on your usual way to pay.';

  @override
  String walletExpiry(int days) {
    String _temp0 = intl.Intl.pluralLogic(
      days,
      locale: localeName,
      other: 'Credit stays usable for $days days from the day it’s added.',
      one: 'Credit stays usable for one day from the day it’s added.',
    );
    return '$_temp0';
  }

  @override
  String walletExpiryNext(int days, String date) {
    String _temp0 = intl.Intl.pluralLogic(
      days,
      locale: localeName,
      other: 'Credit stays usable for $days days. The next amount ends on $date.',
      one: 'Credit stays usable for one day. The next amount ends on $date.',
    );
    return '$_temp0';
  }

  @override
  String walletUsableUntil(String date) {
    return 'usable until $date';
  }

  @override
  String get walletHowRefunds => 'Faster refunds';

  @override
  String get walletHowRefundsBody =>
      'Money back on a cancelled or returned item can come straight to your wallet, with no waiting for the bank.';

  @override
  String get walletHowPay => 'Pay part or all';

  @override
  String get walletHowPayBody =>
      'Turn on “Use my wallet balance” at checkout. If it covers the order, you’re done; if not, pay the rest as you like.';

  @override
  String get walletHowRewards => 'Rewards';

  @override
  String get walletHowRewardsBody => 'Thank-you credits and rewards for inviting friends are added here too.';

  @override
  String get walletHistory => 'Wallet activity';

  @override
  String get walletNoHistory => 'No activity yet. Refunds and rewards will appear here.';

  @override
  String walletBalanceAfter(String balance) {
    return 'Balance $balance';
  }

  @override
  String get walletOffTitle => 'The wallet isn’t available right now';

  @override
  String get walletOffBody => 'Your balance is safe with us. You’ll see it here again as soon as the wallet is back.';

  @override
  String get walletSourceRefund => 'Refund';

  @override
  String get walletSourceOrderPayment => 'Paid towards an order';

  @override
  String get walletSourceOrderReversal => 'Returned from an order';

  @override
  String get walletSourceReferral => 'Reward for inviting a friend';

  @override
  String get walletSourceGoodwill => 'A thank-you from Al Bahar';

  @override
  String get walletSourceCorrection => 'Balance correction';

  @override
  String get walletSourceExpiry => 'Credit expired';

  @override
  String get walletSourceFawranOverpayment => 'Extra amount from a Fawran transfer';

  @override
  String walletCheckoutUse(String balance) {
    return 'Use my wallet balance ($balance)';
  }

  @override
  String walletCheckoutHint(String balance) {
    return 'You have $balance in your Al Bahar wallet.';
  }

  @override
  String get walletCheckoutCoversAll => 'Your wallet covers this order in full. Nothing more to pay.';

  @override
  String walletCheckoutPartial(String applied, String due) {
    return '$applied from your wallet. $due left to pay with the option below.';
  }

  @override
  String get walletPaidFrom => 'From your wallet';

  @override
  String get walletLeftToPay => 'Left to pay';

  @override
  String get paymentReasonCodRestricted =>
      'Cash on delivery is paused on your account for now. You can pay by card or Fawran transfer, or collect from a branch.';

  @override
  String paymentReasonCodFirstOrderMax(String max) {
    return 'Cash on delivery is available up to $max on a first order. Card, Fawran transfer and branch pickup are all welcome.';
  }

  @override
  String get paymentReasonCodFirstOrderLimit =>
      'For a first order of this size, please pay by card or Fawran transfer, or collect from a branch.';

  @override
  String inviteStep3Window(int days) {
    String _temp0 = intl.Intl.pluralLogic(
      days,
      locale: localeName,
      other: 'Once the order is delivered and $days days have passed, your reward is on its way.',
      one: 'Once the order is delivered and a day has passed, your reward is on its way.',
    );
    return '$_temp0';
  }

  @override
  String get inviteRewardToWallet => 'Money rewards go straight to your Al Bahar wallet.';

  @override
  String get inviteRewardToPoints => 'Rewards are added to your reward points.';

  @override
  String get inviteRewardToCoupon => 'Rewards come as a personal coupon.';

  @override
  String get inviteFairPlay =>
      'Invitations are for new customers with their own phone number. Rewards for cancelled or refunded orders are not paid.';

  @override
  String get inviteWelcomeTitle => 'Your welcome gift';

  @override
  String get inviteWelcomeBody => 'Use this coupon on your first order.';

  @override
  String inviteRewardExpected(String date) {
    return 'Reward expected $date';
  }

  @override
  String get inviteStatusOrdered => 'Ordered';

  @override
  String get inviteOrdered => 'Ordered';

  @override
  String get inviteSms => 'Text message';

  @override
  String get kitsEyebrow => 'Ready-made kits';

  @override
  String get kitsHomeTitle => 'Ready-made kits, better together';

  @override
  String get kitsTitle => 'Ready-made kits';

  @override
  String get kitsSubtitle =>
      'Hand-picked sets of home essentials at one better price, delivered together from one branch.';

  @override
  String get kitsSeeAll => 'All kits';

  @override
  String get kitsProductTitle => 'Save more with a kit';

  @override
  String get kitsCategoryTitle => 'Kits for this aisle';

  @override
  String kitItemsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(count, locale: localeName, other: '$count items', one: '1 item');
    return '$_temp0';
  }

  @override
  String kitSavePercent(int percent) {
    return 'Save $percent%';
  }

  @override
  String kitSaveMoney(String amount) {
    return 'Save $amount';
  }

  @override
  String kitInsteadOf(String amount) {
    return 'Instead of $amount';
  }

  @override
  String get kitAdd => 'Add kit';

  @override
  String get kitAdded => 'Kit added to your cart';

  @override
  String get kitSoldOut => 'Not available at your branch right now';

  @override
  String get kitLimitReached => 'You have the most of this kit allowed';

  @override
  String kitLimitPerCustomer(int count) {
    return 'Up to $count per customer';
  }

  @override
  String get kitInside => 'In this kit';

  @override
  String kitEnds(String date) {
    return 'Offer ends $date';
  }

  @override
  String get kitSignIn => 'Sign in to add a kit to your cart.';

  @override
  String get kitCartLabel => 'Kit';

  @override
  String kitCartSaving(String amount) {
    return 'You save $amount';
  }

  @override
  String get kitIssueUnavailable => 'This kit is no longer available. Please remove it.';

  @override
  String get kitIssueLimit => 'More than you can buy of this kit. Please lower the number.';

  @override
  String get kitIssueStock => 'Not enough in stock for this many. Please lower the number.';

  @override
  String get kitPriceChanged => 'The price of this kit has changed since you added it.';

  @override
  String get kitRemove => 'Remove kit';

  @override
  String get kitNotFound => 'This kit is no longer available';

  @override
  String get kitsEmpty => 'No kits right now';

  @override
  String get kitsEmptyMessage => 'New kits arrive often. Have a look around the shop meanwhile.';

  @override
  String kitOrderLabel(String name) {
    return 'Kit: $name';
  }

  @override
  String kitOrderSaved(String amount) {
    return 'Saved $amount';
  }

  @override
  String get kitSavingsRow => 'Kits';

  @override
  String get kitQuantity => 'Number of kits';

  @override
  String get rateTitle => 'How was your order?';

  @override
  String get rateSubtitle => 'Your opinion helps us serve you better.';

  @override
  String get rateOrder => 'Your order';

  @override
  String rateDriver(String name) {
    return 'Your driver $name';
  }

  @override
  String rateStars(int count) {
    return '$count out of 5';
  }

  @override
  String get rateWord1 => 'Very poor';

  @override
  String get rateWord2 => 'Poor';

  @override
  String get rateWord3 => 'Okay';

  @override
  String get rateWord4 => 'Good';

  @override
  String get rateWord5 => 'Excellent';

  @override
  String get rateComment => 'Anything to add? (optional)';

  @override
  String get rateDriverComment => 'A word for the driver (optional)';

  @override
  String get rateSend => 'Send my rating';

  @override
  String get rateThanks => 'Thank you for your rating';

  @override
  String get rateThanksLow => 'We are sorry it was not perfect. Our team will look into it and may contact you.';

  @override
  String get rateThanksText => 'We read every rating. It helps us keep our service at its best.';

  @override
  String get rateProducts => 'Rate what you bought';

  @override
  String get rateProductsText => 'A few words help other customers choose.';

  @override
  String get rateReview => 'Write a review';

  @override
  String get rateReviewed => 'Reviewed';

  @override
  String rateUntil(String date) {
    return 'You can rate this order until $date';
  }

  @override
  String get ratePick => 'Choose the stars first';

  @override
  String get alertFromWishlist => 'From your wishlist';

  @override
  String get alertsStopAll => 'Stop all alerts';

  @override
  String get alertsStopAllConfirm => 'Stop every alert? We will also stop watching the prices of your wishlist.';

  @override
  String get alertsStopAllYes => 'Yes, stop all';

  @override
  String get alertsStoppedAll => 'All alerts stopped';

  @override
  String get alertsCalmNote => 'We send you at most one message a day about your alerts.';

  @override
  String get listSeparator => ', ';

  @override
  String get repeatTitle => 'Repeat orders';

  @override
  String get repeatBadge => 'Repeat';

  @override
  String get repeatIntro =>
      'Your household essentials, delivered on your rhythm at today\'s prices. Skip, pause or change anything whenever you like.';

  @override
  String repeatIntroSaving(String percent) {
    return 'Your household essentials, delivered on your rhythm at today\'s prices, with $percent% off every repeat order. Skip, pause or change anything whenever you like.';
  }

  @override
  String get repeatOff => 'Repeat orders aren\'t available right now. You can still order again from any past order.';

  @override
  String get repeatNone => 'No repeat orders yet';

  @override
  String get repeatNoneText =>
      'Open any past order or your bag and tap “Repeat this order” to have it delivered every few weeks.';

  @override
  String get repeatThis => 'Repeat this order';

  @override
  String get repeatFromCart => 'Make it a repeat order';

  @override
  String get repeatSetupTitle => 'Set up a repeat order';

  @override
  String get repeatEditTitle => 'Change repeat order';

  @override
  String get repeatSetupText =>
      'We place it for you on each date at that day\'s prices and remind you the evening before.';

  @override
  String repeatSetupTextSaving(String percent) {
    return 'We place it for you on each date at that day\'s prices, with $percent% off, and remind you the evening before.';
  }

  @override
  String repeatSkippedItems(String names) {
    return 'These are no longer available, so we left them out: $names';
  }

  @override
  String get repeatItems => 'Items';

  @override
  String get repeatItemUnavailable =>
      'Not available right now. If it\'s still out on the day, we\'ll send the rest and let you know.';

  @override
  String get repeatRemoveItem => 'Remove';

  @override
  String get repeatHowOften => 'How often';

  @override
  String get repeatEveryWeek => 'Every week';

  @override
  String repeatEveryNWeeks(int weeks) {
    return 'Every $weeks weeks';
  }

  @override
  String get repeatFirstDate => 'First delivery';

  @override
  String get repeatNextDate => 'Next delivery';

  @override
  String repeatThenOn(String dates) {
    return 'Then: $dates';
  }

  @override
  String repeatWhenNote(String reminder, String place) {
    return 'We\'ll remind you the day before at $reminder and place the order at $place on the day.';
  }

  @override
  String get repeatWhere => 'Delivery or pickup';

  @override
  String get repeatDelivery => 'Delivery';

  @override
  String get repeatPickup => 'Pickup';

  @override
  String get repeatAddress => 'Delivery address';

  @override
  String get repeatChooseAddress => 'Choose an address';

  @override
  String get repeatBranch => 'Pickup branch';

  @override
  String get repeatChooseBranch => 'Choose a branch';

  @override
  String get repeatWindow => 'Preferred time';

  @override
  String get repeatWindowAny => 'Any time';

  @override
  String get repeatWindowMorning => 'Morning';

  @override
  String get repeatWindowAfternoon => 'Afternoon';

  @override
  String get repeatWindowEvening => 'Evening';

  @override
  String get repeatPayment => 'Payment';

  @override
  String get repeatMethodSadad => 'Card (SADAD)';

  @override
  String get repeatMethodCod => 'Cash on delivery';

  @override
  String get repeatMethodPayAtPickup => 'Pay at pickup';

  @override
  String get repeatMethodFawran => 'Fawran bank transfer';

  @override
  String get repeatMethodNoteSadad => 'We\'ll send you a secure payment link each time an order is placed.';

  @override
  String get repeatMethodNoteCod => 'Pay the driver when it arrives.';

  @override
  String get repeatMethodNotePayAtPickup => 'Pay at the branch when you collect it.';

  @override
  String get repeatMethodNoteFawran =>
      'Send the transfer after each order is placed; we confirm it before it goes out.';

  @override
  String get repeatNoPayment => 'We\'ll show the payment options once the items and address are set.';

  @override
  String get repeatEstimate => 'Today\'s estimate';

  @override
  String repeatSavingLine(String percent) {
    return 'Repeat order saving ($percent%)';
  }

  @override
  String get repeatOtherSavings => 'Other savings';

  @override
  String get repeatDeliveryFee => 'Delivery';

  @override
  String get repeatFree => 'Free';

  @override
  String get repeatEachOrder => 'Each order';

  @override
  String get repeatPricesNote =>
      'Each order uses that day\'s prices. If the total changes by much, we\'ll tell you in the reminder.';

  @override
  String get repeatStart => 'Start repeat order';

  @override
  String get repeatSave => 'Save changes';

  @override
  String get repeatCreated => 'Your repeat order is set up. We\'ll remind you the day before.';

  @override
  String get repeatSaved => 'Changes saved.';

  @override
  String get repeatErrNoItems => 'Please keep at least one item.';

  @override
  String get repeatErrAddress => 'Please choose a delivery address.';

  @override
  String get repeatErrBranch => 'Please choose a pickup branch.';

  @override
  String get repeatErrPayment => 'Please choose how you\'d like to pay.';

  @override
  String get repeatErrDate => 'Please choose a date from tomorrow onwards.';

  @override
  String repeatNextOn(String date) {
    return 'Next: $date';
  }

  @override
  String get repeatPausedText => 'Paused. Nothing will be placed until you resume it.';

  @override
  String get repeatAboutEach => 'About, per order';

  @override
  String repeatYouSave(String amount, String percent) {
    return 'You save $amount ($percent%)';
  }

  @override
  String repeatPickupAt(String branch) {
    return 'Pickup at $branch';
  }

  @override
  String get repeatActionEdit => 'Change';

  @override
  String get repeatActionSkip => 'Skip next';

  @override
  String get repeatActionPause => 'Pause';

  @override
  String get repeatActionResume => 'Resume';

  @override
  String get repeatActionCancel => 'Cancel';

  @override
  String repeatDoneSkip(String date) {
    return 'Skipped. The next one is on $date.';
  }

  @override
  String get repeatDonePause => 'Paused. Resume it whenever you\'re ready.';

  @override
  String repeatDoneResume(String date) {
    return 'Welcome back. The next one is on $date.';
  }

  @override
  String get repeatDoneCancel => 'Repeat order cancelled.';

  @override
  String get repeatCancelTitle => 'Cancel this repeat order?';

  @override
  String get repeatCancelBody => 'No more orders will be placed from it. Orders already placed are not affected.';

  @override
  String get repeatCancelConfirm => 'Yes, cancel it';

  @override
  String get repeatKeep => 'Keep it';

  @override
  String get repeatHistory => 'Past dates';

  @override
  String get repeatHistoryNone => 'Nothing yet. The first order will appear here.';

  @override
  String repeatLeftOut(String names) {
    return 'Left out: $names';
  }

  @override
  String get lowTitle => 'Running low?';

  @override
  String get lowIntro =>
      'Based on how often you buy them, these may be running out soon. Tick what you need and we\'ll add it to your bag.';

  @override
  String get lowOff => 'These reminders aren\'t available right now.';

  @override
  String get lowNone => 'Nothing running low';

  @override
  String get lowNoneText => 'When something you buy regularly is about to run out, you\'ll find it here.';

  @override
  String get lowAllMuted => '“Running low?” reminders are off for you.';

  @override
  String get lowTurnOn => 'Turn them on';

  @override
  String get lowOverdue => 'Probably finished by now';

  @override
  String get lowDueToday => 'Probably running out today';

  @override
  String get lowDueTomorrow => 'Probably running out tomorrow';

  @override
  String lowDueIn(int days) {
    return 'Probably running out in $days days';
  }

  @override
  String lowBasisLearned(int days) {
    return 'You usually buy it every $days days';
  }

  @override
  String lowBasisTypical(int days) {
    return 'Usually reordered after about $days days';
  }

  @override
  String get lowMuteOne => 'Don\'t remind me';

  @override
  String lowMuted(String name) {
    return 'We won\'t remind you about $name again.';
  }

  @override
  String lowReorder(int count) {
    return 'Add $count to bag';
  }

  @override
  String get lowMakeRepeat => 'Make it a repeat order';

  @override
  String lowAddedAll(int count) {
    return 'Added $count to your bag.';
  }

  @override
  String lowAddedSome(int count, String names) {
    return 'Added $count to your bag. Not available right now: $names';
  }

  @override
  String get lowAddedNone => 'These aren\'t available right now. Please try again later.';

  @override
  String get lowSettingsTitle => '“Running low?” reminders';

  @override
  String get lowSettingsText => 'At most one gentle reminder a week, never at night.';

  @override
  String get lowMutedTitle => 'You asked us not to remind you about:';

  @override
  String get lowUnmute => 'Remind me again';

  @override
  String get accountCompany => 'Company account';

  @override
  String get companyOffTitle => 'Company accounts are not open yet';

  @override
  String get companyOffText => 'Buying for a business? This service will appear here as soon as it opens.';

  @override
  String get companyEyebrow => 'Company account';

  @override
  String get companyIntroTitle => 'Buy for your business, the smart way';

  @override
  String get companyIntroText =>
      'Open a company account for your office, hotel, clinic or team. Your colleagues order under one account, every invoice carries your company details, and your prices are set for you.';

  @override
  String get companyPerkPrices => 'Company prices';

  @override
  String get companyPerkPricesText => 'Your agreed prices appear across the store and at checkout.';

  @override
  String get companyPerkTeam => 'Your whole team';

  @override
  String get companyPerkTeamText => 'Invite colleagues by phone and choose who manages the account.';

  @override
  String get companyPerkInvoices => 'Proper invoices';

  @override
  String get companyPerkInvoicesText => 'Your company name, CR number and PO number on every invoice.';

  @override
  String get companyPerkAccount => 'Pay on account';

  @override
  String get companyPerkAccountText => 'Approved companies can order now and settle from a monthly statement.';

  @override
  String get companyOptional => 'optional';

  @override
  String get companyApplyTitle => 'Apply for a company account';

  @override
  String get companyApplyTitleChanges => 'Update your application';

  @override
  String get companyApplyText => 'It takes two minutes. Our team reviews every application personally.';

  @override
  String get companyApplyReviewNote => 'We will let you know the outcome by notification.';

  @override
  String get companyApplySend => 'Send application';

  @override
  String get companyApplyResend => 'Send the update';

  @override
  String get companyApplySent => 'Thank you. Your application is with our team.';

  @override
  String get companyApplyResent => 'Thank you. Your updated application is with our team.';

  @override
  String get companyApplyAgain => 'Apply again';

  @override
  String get companyFieldNameEn => 'Company name (English)';

  @override
  String get companyFieldNameAr => 'Company name (Arabic)';

  @override
  String get companyFieldCr => 'CR number';

  @override
  String get companyFieldCrHint => 'Commercial registration, as printed on your certificate.';

  @override
  String get companyFieldContact => 'Contact person';

  @override
  String get companyFieldPhone => 'Contact phone';

  @override
  String get companyFieldEmail => 'Contact email';

  @override
  String get companyFieldAddress => 'Delivery address';

  @override
  String get companyFieldSpend => 'Expected monthly spend';

  @override
  String get companyFieldDocument => 'CR document';

  @override
  String get companyFieldDocumentHint =>
      'A photo or PDF of your commercial registration helps us approve you faster (up to 5 MB).';

  @override
  String get companyDocChoose => 'Choose a file';

  @override
  String get companyDocChange => 'Change file';

  @override
  String get companyDocRemove => 'Remove the file';

  @override
  String get companyDocKept => 'The document you sent before is kept.';

  @override
  String get companyDocPrivate => 'Only our accounts team can see this document.';

  @override
  String get companySpendUnder5k => 'Under QAR 5,000 a month';

  @override
  String get companySpend5k20k => 'QAR 5,000 to 20,000 a month';

  @override
  String get companySpend20k50k => 'QAR 20,000 to 50,000 a month';

  @override
  String get companySpendOver50k => 'Over QAR 50,000 a month';

  @override
  String get companyErrName => 'Please enter the company name in English.';

  @override
  String get companyErrCr => 'Please enter the CR number (letters, digits, - or /).';

  @override
  String get companyErrContact => 'Please enter the contact person\'s name.';

  @override
  String get companyErrPhone => 'Please enter a Qatar mobile number of 8 digits.';

  @override
  String get companyErrEmail => 'Please enter a valid email address.';

  @override
  String get companyErrAddress => 'Please choose the delivery address.';

  @override
  String get companyErrSpend => 'Please choose the expected monthly spend.';

  @override
  String get companyErrDocType => 'Please choose a photo (JPG, PNG, WebP) or a PDF.';

  @override
  String get companyErrDocSize => 'This file is larger than 5 MB. Please choose a smaller one.';

  @override
  String get companyErrOff => 'Company accounts are not available right now.';

  @override
  String get companyErrBusy => 'That was a lot of requests in a short time. Please try again in a little while.';

  @override
  String get companyStatusTitle => 'Your application';

  @override
  String get companyStatusReviewText =>
      'Thank you. Our team is reviewing your application and will let you know by notification.';

  @override
  String get companyStatusChangesText =>
      'Our team needs a small change before approving. Please update the details below and send them again.';

  @override
  String get companyStatusDeclinedText =>
      'We could not approve this application. You are welcome to apply again with updated details.';

  @override
  String get companyStatusReason => 'Note from our team';

  @override
  String get companyStatusSent => 'Sent';

  @override
  String get companyInviteWaiting => 'Invitations';

  @override
  String companyInviteTitle(String name) {
    return '$name invited you to their company account';
  }

  @override
  String companyInviteAs(String role) {
    return 'You would join as $role.';
  }

  @override
  String get companyInviteAccept => 'Join';

  @override
  String get companyInviteDecline => 'Not now';

  @override
  String get companyInviteJoined => 'Welcome aboard. You can now order for your company.';

  @override
  String get companyInviteDeclined => 'Invitation declined.';

  @override
  String get companyRoleAdmin => 'Admin';

  @override
  String get companyRoleBuyer => 'Buyer';

  @override
  String get companyRoleAdminText =>
      'Admins order for the company, manage colleagues and see the account and statements.';

  @override
  String get companyRoleBuyerText => 'Buyers order for the company at its prices.';

  @override
  String get companyOwner => 'Owner';

  @override
  String get companySuspended => 'Paused';

  @override
  String get companySuspendedText =>
      'This company account is paused for now, so orders are placed at the usual prices. Please contact us and we will help right away.';

  @override
  String get companyContactUs => 'Contact us';

  @override
  String get companyTabMembers => 'Colleagues';

  @override
  String get companyTabAccount => 'Account';

  @override
  String get companyTabStatement => 'Statements';

  @override
  String get companyFactPrices => 'Your prices';

  @override
  String companyFactPricesValue(String n) {
    return '$n% off across the store';
  }

  @override
  String get companyFactPricesSpecial => 'Agreed prices on selected items';

  @override
  String get companyFactInvoices => 'Invoices';

  @override
  String get companyFactInvoicesValue => 'Company name, CR and PO number';

  @override
  String get companyFactOnAccount => 'Pay on account';

  @override
  String companyFactOnAccountValue(String days) {
    return 'Available, $days-day terms';
  }

  @override
  String get companyFactOnAccountOff => 'Not set up';

  @override
  String get companyHowToOrder =>
      'At checkout, choose your company to get these prices and put the order on the company\'s invoice.';

  @override
  String get companyMembersTitle => 'Colleagues';

  @override
  String companyMembersCount(String n, String max) {
    return '$n of $max';
  }

  @override
  String get companyMembersNoName => 'Colleague';

  @override
  String get companyMembersYou => 'you';

  @override
  String companyMembersSince(String d) {
    return 'since $d';
  }

  @override
  String get companyMembersRole => 'Role';

  @override
  String get companyMembersRemove => 'Remove';

  @override
  String companyMembersRemoveLabel(String name) {
    return 'Remove $name';
  }

  @override
  String companyMembersRemoveTitle(String name) {
    return 'Remove $name?';
  }

  @override
  String get companyMembersRemoveText =>
      'They will no longer order for the company. Their past orders stay on the account.';

  @override
  String get companyMembersRemoved => 'Colleague removed.';

  @override
  String get companyMembersRoleChanged => 'Role updated.';

  @override
  String get companyMembersInviteTitle => 'Invite a colleague';

  @override
  String get companyMembersInviteText =>
      'They receive the invitation in their account when they sign in with this number.';

  @override
  String get companyMembersInvite => 'Invite';

  @override
  String get companyMembersInvited => 'Invitation sent.';

  @override
  String get companyMembersFull =>
      'The company has reached its number of colleagues. Remove someone or cancel an invitation to add another.';

  @override
  String get companyMembersPending => 'Waiting to join';

  @override
  String companyMembersExpires(String d) {
    return 'until $d';
  }

  @override
  String get companyMembersRevoke => 'Cancel invitation';

  @override
  String get companyMembersRevoked => 'Invitation cancelled.';

  @override
  String get companyMembersLeave => 'Leave the company';

  @override
  String companyMembersLeaveTitle(String name) {
    return 'Leave $name?';
  }

  @override
  String get companyMembersLeaveText =>
      'You will order at your personal prices again. Your company orders stay with the company.';

  @override
  String get companyMembersLeft => 'You have left the company account.';

  @override
  String get companyAccountBalance => 'Balance due';

  @override
  String get companyAccountCredit => 'In your favour';

  @override
  String get companyAccountOverdue => 'Overdue';

  @override
  String companyAccountOverdueTitle(String amount) {
    return '$amount is past its due date';
  }

  @override
  String get companyAccountOverdueText =>
      'New orders on account are paused until it is settled. Paying is quick: the details are below.';

  @override
  String get companyAccountAvailable => 'Credit available';

  @override
  String companyAccountLimit(String amount) {
    return 'Limit $amount';
  }

  @override
  String get companyAccountTerms => 'Payment terms';

  @override
  String companyAccountTermsValue(String days) {
    return '$days days';
  }

  @override
  String companyAccountOldestDue(String d) {
    return 'Oldest due $d';
  }

  @override
  String get companyAccountOnAccountOff =>
      'Paying on account is not set up for your company. Orders are paid when placed, as usual.';

  @override
  String get companyAccountOpenOrders => 'Open orders';

  @override
  String companyAccountDue(String d) {
    return 'Due $d';
  }

  @override
  String companyAccountWasDue(String d) {
    return 'Was due $d';
  }

  @override
  String get companyAccountAllSettled => 'Everything is settled. Thank you.';

  @override
  String get companyAccountHowToPay => 'How to pay';

  @override
  String get companyAccountHowToPayText =>
      'Send a bank transfer or Fawran payment to the details below. Our team records it on your account.';

  @override
  String get companyAccountNoDetails => 'Our accounts team will share the payment details with you. Please contact us.';

  @override
  String get companyAccountReference => 'Payment reference';

  @override
  String get companyStatementTitle => 'Monthly statement';

  @override
  String get companyStatementText => 'Orders, payments and adjustments on your account, month by month.';

  @override
  String get companyStatementMonth => 'Month';

  @override
  String get companyStatementPdf => 'Download PDF';

  @override
  String get companyStatementPdfEn => 'English PDF';

  @override
  String get companyStatementPdfAr => 'Arabic PDF';

  @override
  String get companyStatementOpening => 'Opening balance';

  @override
  String get companyStatementDebits => 'Charges';

  @override
  String get companyStatementCredits => 'Payments and credits';

  @override
  String get companyStatementClosing => 'Closing balance';

  @override
  String get companyStatementDate => 'Date';

  @override
  String get companyStatementItem => 'Details';

  @override
  String get companyStatementDebit => 'Charge';

  @override
  String get companyStatementCredit => 'Credit';

  @override
  String get companyStatementBalance => 'Balance';

  @override
  String get companyStatementEmpty => 'Nothing on the account this month.';

  @override
  String get companyCheckoutTitle => 'Who is this order for?';

  @override
  String get companyCheckoutPersonal => 'Personal';

  @override
  String get companyCheckoutPersonalSub => 'Your own prices and invoice';

  @override
  String get companyCheckoutCompanySub => 'Company prices and invoice';

  @override
  String get companyCheckoutPo => 'PO number';

  @override
  String get companyCheckoutPoHint => 'Optional. Printed on the invoice.';

  @override
  String companyCheckoutSavings(String amount) {
    return 'Your company prices save $amount on this order.';
  }

  @override
  String get companyPriceYours => 'Your company price';

  @override
  String companyOrderFor(String name) {
    return 'For $name';
  }

  @override
  String companyOrderPo(String po) {
    return 'PO $po';
  }

  @override
  String get payOnAccount => 'Pay on company account';

  @override
  String payOnAccountHint(String days, String available) {
    return 'Added to your company account, payable within $days days. Credit available: $available.';
  }

  @override
  String get payOnAccountHintPlain => 'Added to your company account and settled from your monthly statement.';

  @override
  String get paymentReasonCreditLimit => 'This order is more than the credit left on your company account.';

  @override
  String get paymentReasonAccountOverdue =>
      'Your company account has an overdue amount. Once it is settled, you can order on account again.';

  @override
  String get paymentReasonNotForCompany => 'Paying on account is not set up for your company.';

  @override
  String get paymentStatusOnAccount => 'On company account';

  @override
  String get companyDocTakePhoto => 'Take a photo';

  @override
  String get companyDocPickPhoto => 'Choose a photo';

  @override
  String get companyDocHintApp => 'A photo of your commercial registration helps us approve you faster (up to 5 MB).';

  @override
  String get companyErrDocTypeApp => 'Please choose a photo (JPG, PNG or WebP).';

  @override
  String get companyStatementSaved => 'Statement saved.';

  @override
  String get companyStatementFailed => 'We could not prepare the statement. Please try again.';

  @override
  String companyPriceUsual(String price) {
    return 'Usual price $price';
  }

  @override
  String get companyMembersPhone => 'Colleague mobile number';

  @override
  String get companyAccountMenuHint => 'Prices, colleagues and statements';

  @override
  String get companyApplyMenuHint => 'Buying for a business? Apply here';

  @override
  String get bluePlateTitle => 'Blue plate';

  @override
  String bluePlateRange(String field, int max) {
    return '$field is a number from 1 to $max.';
  }

  @override
  String get bluePlateIncomplete => 'Enter all three numbers from the plate: zone, street and building.';

  @override
  String get bluePlateUnit => 'Unit';

  @override
  String get whatsAppUpdatesTitle => 'Order updates on WhatsApp';

  @override
  String get whatsAppUpdatesText =>
      'A message when your order is confirmed, out for delivery with live tracking, ready for pickup or delivered, and when a refund is made.';

  @override
  String get whatsAppUpdatesSwitch => 'Send me order updates on WhatsApp';

  @override
  String whatsAppUpdatesSentTo(String phone) {
    return 'Sent to $phone. You can turn this off any time.';
  }

  @override
  String get whatsAppUpdatesNeedsPhone => 'Add a mobile number to your profile to get updates on WhatsApp.';

  @override
  String get whatsAppUpdatesOnToast => 'You will get order updates on WhatsApp.';

  @override
  String get whatsAppUpdatesOffToast => 'WhatsApp order updates are off.';

  @override
  String get whatsAppUpdatesUnavailable => 'WhatsApp updates are not available right now. Please try again later.';

  @override
  String get whatsAppUpdatesSaveFailed => 'We could not save your choice. Please try again.';

  @override
  String get whatsAppOfferTitle => 'Get order updates on WhatsApp?';

  @override
  String get whatsAppOfferText =>
      'Confirmation, live tracking and delivery messages, for this order and the next ones.';

  @override
  String get whatsAppOfferYes => 'Yes, on WhatsApp';

  @override
  String get whatsAppOfferDone =>
      'Done. Updates will come on WhatsApp. You can change this in Notification preferences.';
}

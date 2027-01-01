// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Arabic (`ar`).
class AppLocalizationsAr extends AppLocalizations {
  AppLocalizationsAr([String locale = 'ar']) : super(locale);

  @override
  String get appName => 'البحار';

  @override
  String get appFullName => 'البحار للمنزل والمعيشة';

  @override
  String get appTagline => 'قطعٌ مختارة بعناية لمنزلٍ أجمل';

  @override
  String get retry => 'إعادة المحاولة';

  @override
  String get cancel => 'إلغاء';

  @override
  String get confirm => 'تأكيد';

  @override
  String get save => 'حفظ';

  @override
  String get delete => 'حذف';

  @override
  String get edit => 'تعديل';

  @override
  String get close => 'إغلاق';

  @override
  String get done => 'تم';

  @override
  String get next => 'التالي';

  @override
  String get skip => 'تخطٍّ';

  @override
  String get continueLabel => 'متابعة';

  @override
  String get apply => 'تطبيق';

  @override
  String get reset => 'إعادة ضبط';

  @override
  String get clear => 'مسح';

  @override
  String get seeAll => 'عرض الكل';

  @override
  String get loading => 'جارٍ التحميل…';

  @override
  String get ok => 'حسنًا';

  @override
  String get share => 'مشاركة';

  @override
  String get copy => 'نسخ';

  @override
  String get copied => 'تم النسخ';

  @override
  String get search => 'بحث';

  @override
  String get optional => 'اختياري';

  @override
  String get fieldRequired => 'هذا الحقل مطلوب';

  @override
  String get add => 'إضافة';

  @override
  String get remove => 'إزالة';

  @override
  String get change => 'تغيير';

  @override
  String get call => 'اتصال';

  @override
  String get directions => 'الاتجاهات';

  @override
  String get signIn => 'تسجيل الدخول';

  @override
  String get signOut => 'تسجيل الخروج';

  @override
  String get signInRequiredTitle => 'سجّل دخولك للمتابعة';

  @override
  String get signInRequiredMessage => 'تُحفظ سلّتك وطلباتك وقائمة أمنياتك في حسابك.';

  @override
  String get back => 'رجوع';

  @override
  String get menu => 'خيارات إضافية';

  @override
  String get errorTitle => 'حدث خطأ ما';

  @override
  String get errorGeneric => 'تعذّر إتمام العملية. يُرجى المحاولة مرة أخرى.';

  @override
  String get errorOffline => 'يبدو أنك غير متصل بالإنترنت. تحقّق من الاتصال وحاول مجددًا.';

  @override
  String get errorTimeout => 'استغرق الاتصال وقتًا أطول من المعتاد. حاول مجددًا.';

  @override
  String get errorServer => 'نواجه عطلًا مؤقتًا في الخدمة. يُرجى المحاولة بعد قليل.';

  @override
  String get errorNotFound => 'لم نعثر على ما تبحث عنه.';

  @override
  String get errorForbidden => 'لا تملك صلاحية الوصول إلى هذا المحتوى.';

  @override
  String errorRateLimited(int seconds) {
    return 'محاولات كثيرة. يُرجى الانتظار $seconds ثانية.';
  }

  @override
  String get errorSessionExpired => 'انتهت جلستك. يُرجى تسجيل الدخول مجددًا.';

  @override
  String get offlineBanner => 'غير متصل — نعرض المتاح حاليًا';

  @override
  String get notFoundTitle => 'غير موجود';

  @override
  String requestReference(String id) {
    return 'رقم المرجع: $id';
  }

  @override
  String get navHome => 'الرئيسية';

  @override
  String get navCategories => 'تسوّق';

  @override
  String get navAuctions => 'المزادات';

  @override
  String get navCart => 'السلة';

  @override
  String get navAccount => 'حسابي';

  @override
  String get navOrders => 'طلباتي';

  @override
  String get navWishlist => 'المفضلة';

  @override
  String get navSearch => 'بحث';

  @override
  String get navSupport => 'الدعم';

  @override
  String get navNotifications => 'الإشعارات';

  @override
  String get onboardingTitle1 => 'حيّاكم الله! لكل بيت في ديرتنا قطر';

  @override
  String get onboardingBody1 =>
      'مستلزمات المطبخ والتنظيف والغسيل وكل ما يحتاجه بيتكم، في مكان واحد. اختاروا اللي يناسبكم، على راحتكم.';

  @override
  String get onboardingTitle2 => 'من فروعنا إلى باب بيتكم';

  @override
  String get onboardingBody2 =>
      'ما يحتاج تتعبون: اختاروا وقت التوصيل، أو استلموا من أقرب فرع. المخزون والأسعار محدّثة أول بأول.';

  @override
  String get onboardingTitle3 => 'مزادات مباشرة وعروض مميزة';

  @override
  String get onboardingBody3 =>
      'تفضّلوا، زايدوا مباشرة على منتجات مميزة، والحقوا عروضاً محدودة على مستلزمات بيتكم اليومية.';

  @override
  String get getStarted => 'ابدأ الآن';

  @override
  String get languageArabic => 'العربية';

  @override
  String get languageEnglish => 'English';

  @override
  String get loginTitle => 'أهلًا بك';

  @override
  String get loginSubtitle => 'أدخل رقم جوالك القطري وسنرسل إليك رمز التحقق.';

  @override
  String get phoneLabel => 'رقم الجوال';

  @override
  String get phoneHint => '5512 3456';

  @override
  String get phoneInvalid => 'يُرجى إدخال رقم جوال قطري صحيح.';

  @override
  String get sendCode => 'إرسال الرمز';

  @override
  String get otpTitle => 'تأكيد رقم الجوال';

  @override
  String otpSubtitle(String phone) {
    return 'أدخل الرمز المكوّن من 6 أرقام المُرسل إلى $phone';
  }

  @override
  String get otpCodeLabel => 'رمز التحقق';

  @override
  String get otpPasteCode => 'لصق الرمز';

  @override
  String get otpPasteEmpty => 'لم يُنسخ رمز من 6 أرقام بعد. انسخه من الرسالة أو اكتبه.';

  @override
  String get verify => 'تحقّق';

  @override
  String get resendCode => 'إعادة إرسال الرمز';

  @override
  String resendIn(int seconds) {
    return 'إعادة الإرسال بعد $seconds ث';
  }

  @override
  String get changeNumber => 'تغيير الرقم';

  @override
  String get codeSent => 'تم إرسال رمز جديد.';

  @override
  String get registerTitle => 'أنشئ حسابك';

  @override
  String get registerSubtitle => 'بعض التفاصيل البسيطة لتجربة مصمّمة لك.';

  @override
  String get nameLabel => 'الاسم الكامل';

  @override
  String get emailLabel => 'البريد الإلكتروني';

  @override
  String get passwordLabel => 'كلمة المرور';

  @override
  String get passwordConfirmLabel => 'تأكيد كلمة المرور';

  @override
  String get passwordOptionalHint => 'اختياري — يتيح لك الدخول دون رمز تحقق';

  @override
  String get referralCodeLabel => 'رمز الإحالة';

  @override
  String get marketingConsent => 'أرسلوا لي العروض والتشكيلات الجديدة ودعوات المزادات';

  @override
  String get createAccount => 'إنشاء الحساب';

  @override
  String get loginWithPassword => 'الدخول بكلمة المرور';

  @override
  String get loginWithOtp => 'الدخول برمز التحقق';

  @override
  String get emailOrPhoneLabel => 'رقم الجوال أو البريد الإلكتروني';

  @override
  String get forgotPassword => 'نسيت كلمة المرور؟';

  @override
  String get resetPasswordTitle => 'إعادة تعيين كلمة المرور';

  @override
  String get resetPasswordSubtitle => 'سنرسل رمزًا إلى جوالك للتأكد من هويتك.';

  @override
  String get newPasswordLabel => 'كلمة المرور الجديدة';

  @override
  String get resetPassword => 'تعيين كلمة المرور';

  @override
  String get passwordResetSuccess => 'تم تحديث كلمة المرور. يُرجى تسجيل الدخول.';

  @override
  String get passwordsDoNotMatch => 'كلمتا المرور غير متطابقتين.';

  @override
  String get passwordTooShort => 'استخدم 8 أحرف على الأقل مع حروف وأرقام.';

  @override
  String get termsAgreementPrefix => 'بالمتابعة فإنك توافق على';

  @override
  String get termsAndPrivacy => 'الشروط وسياسة الخصوصية';

  @override
  String get continueAsGuest => 'تصفّح كضيف';

  @override
  String welcomeBack(String name) {
    return 'أهلًا بعودتك يا $name';
  }

  @override
  String get emailInvalid => 'يُرجى إدخال بريد إلكتروني صحيح.';

  @override
  String debugCodeHint(String code) {
    return 'إرسال الرموز بالرسائل متوقف حالياً. رمز الدخول الافتراضي هو $code.';
  }

  @override
  String get sendResetCode => 'إرسال رمز الاستعادة';

  @override
  String get homeGreeting => 'سعداء برؤيتك';

  @override
  String homeGreetingNamed(String name) {
    return 'مرحبًا $name';
  }

  @override
  String get searchHint => 'ابحث عن منظفات، مناديل، تنظيف…';

  @override
  String get homeEmpty => 'نُجهّز تشكيلتنا الجديدة. عُد إلينا قريبًا.';

  @override
  String endsIn(String time) {
    return 'ينتهي خلال $time';
  }

  @override
  String startsIn(String time) {
    return 'يبدأ خلال $time';
  }

  @override
  String get preferredBranch => 'الفرع المفضّل';

  @override
  String get chooseBranch => 'اختر فرعًا';

  @override
  String shoppingAt(String branch) {
    return 'تتسوّق من $branch';
  }

  @override
  String get shopNow => 'تسوّق الآن';

  @override
  String countdownDays(int days) {
    return '$days ي';
  }

  @override
  String get categoriesTitle => 'تسوّق حسب الفئة';

  @override
  String allInCategory(String category) {
    return 'كل $category';
  }

  @override
  String get productsTitle => 'المنتجات';

  @override
  String get filters => 'التصفية';

  @override
  String get sortBy => 'ترتيب حسب';

  @override
  String get sortRelevance => 'الأكثر صلة';

  @override
  String get sortPriceLowHigh => 'السعر: من الأقل إلى الأعلى';

  @override
  String get sortPriceHighLow => 'السعر: من الأعلى إلى الأقل';

  @override
  String get sortNewest => 'الأحدث';

  @override
  String get sortRating => 'الأعلى تقييمًا';

  @override
  String get sortPopularity => 'الأكثر رواجًا';

  @override
  String get priceRange => 'السعر (ر.ق)';

  @override
  String get minPrice => 'من';

  @override
  String get maxPrice => 'إلى';

  @override
  String get inStockOnly => 'المتوفر فقط';

  @override
  String get onSaleOnly => 'العروض فقط';

  @override
  String get brandFilter => 'العلامة التجارية';

  @override
  String get showResults => 'عرض النتائج';

  @override
  String get clearAll => 'مسح الكل';

  @override
  String get noProducts => 'لا توجد منتجات بعد';

  @override
  String get noProductsMessage => 'جرّب تعديل خيارات التصفية أو استكشاف فئة أخرى.';

  @override
  String resultsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count نتيجة',
      many: '$count نتيجة',
      few: '$count نتائج',
      two: 'نتيجتان',
      one: 'نتيجة واحدة',
      zero: 'لا توجد نتائج',
    );
    return '$_temp0';
  }

  @override
  String get searchTitle => 'البحث';

  @override
  String get recentSearches => 'عمليات البحث الأخيرة';

  @override
  String get clearRecent => 'مسح';

  @override
  String get searchPrompt => 'ابحث بالعربية أو الإنجليزية، بالاسم أو رمز المنتج أو الباركود.';

  @override
  String searchNoResults(String query) {
    return 'لا توجد نتائج لـ «$query»';
  }

  @override
  String get badgeNew => 'جديد';

  @override
  String get badgeSale => 'تخفيض';

  @override
  String get badgeBestseller => 'الأكثر مبيعًا';

  @override
  String get outOfStock => 'غير متوفر';

  @override
  String get inStock => 'متوفر';

  @override
  String onlyLeft(int count) {
    return 'تبقّى $count فقط';
  }

  @override
  String discountOff(int percent) {
    return '-$percent٪';
  }

  @override
  String get subcategories => 'تصفّح';

  @override
  String get addToCart => 'أضف إلى السلة';

  @override
  String get addedToCart => 'تمت الإضافة إلى سلتك';

  @override
  String get viewCart => 'عرض السلة';

  @override
  String selectOption(String attribute) {
    return 'اختر $attribute';
  }

  @override
  String get specifications => 'المواصفات';

  @override
  String get dimensions => 'الأبعاد';

  @override
  String get dimensionLength => 'الطول';

  @override
  String get dimensionWidth => 'العرض';

  @override
  String get dimensionHeight => 'الارتفاع';

  @override
  String get weight => 'الوزن';

  @override
  String get warranty => 'الضمان';

  @override
  String warrantyMonths(int months) {
    String _temp0 = intl.Intl.pluralLogic(
      months,
      locale: localeName,
      other: '$months شهر',
      many: '$months شهرًا',
      few: '$months أشهر',
      two: 'شهران',
      one: 'شهر واحد',
    );
    return '$_temp0';
  }

  @override
  String warrantyBy(String provider) {
    return 'مقدَّم من $provider';
  }

  @override
  String get assemblyRequired => 'يتطلب التركيب';

  @override
  String get assemblyAvailable => 'خدمة التركيب متاحة';

  @override
  String get oversizedItem => 'قطعة كبيرة — توصيل خاص';

  @override
  String get description => 'الوصف';

  @override
  String get details => 'التفاصيل';

  @override
  String get reviews => 'التقييمات';

  @override
  String reviewsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count تقييم',
      many: '$count تقييمًا',
      few: '$count تقييمات',
      two: 'تقييمان',
      one: 'تقييم واحد',
      zero: 'لا توجد تقييمات',
    );
    return '$_temp0';
  }

  @override
  String get writeReview => 'اكتب تقييمًا';

  @override
  String get noReviews => 'كن أول من يشارك رأيه.';

  @override
  String get relatedProducts => 'قد يعجبك أيضًا';

  @override
  String get completeYourSet => 'أكمل طقمك';

  @override
  String get youMayAlsoNeed => 'قد تحتاج أيضًا';

  @override
  String get availability => 'التوفّر';

  @override
  String availableAt(String branch) {
    return 'متوفر في $branch';
  }

  @override
  String notInBranch(String branch) {
    return 'غير متاح في $branch';
  }

  @override
  String outOfStockAt(String branch) {
    return 'نفد من $branch';
  }

  @override
  String get checkOtherBranches => 'تحقّق من الفروع الأخرى';

  @override
  String get branchAvailabilityTitle => 'المخزون حسب الفرع';

  @override
  String availableQty(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count+ قطعة متوفرة',
      many: '$count+ قطعة متوفرة',
      few: '$count قطع متوفرة',
      two: 'قطعتان متوفرتان',
      one: 'قطعة واحدة متوفرة',
      zero: 'غير متوفر',
    );
    return '$_temp0';
  }

  @override
  String get deliveryAvailable => 'توصيل للمنزل';

  @override
  String get pickupAvailable => 'استلام من الفرع';

  @override
  String get notifyBackInStock => 'نبّهني عند التوفّر';

  @override
  String get alertCreated => 'سنُعلمك فور توفّره.';

  @override
  String get alertsTitle => 'تنبيهاتي';

  @override
  String get alertBackInStock => 'عودة إلى المخزون';

  @override
  String get alertPriceDrop => 'انخفاض السعر';

  @override
  String get alertWaitingStock => 'سنخبرك عندما يعود';

  @override
  String get alertAvailableNow => 'متوفر الآن';

  @override
  String get alertWatching => 'نتابع السعر';

  @override
  String get alertSoldOut => 'غير متوفر حالياً';

  @override
  String alertSince(String date) {
    return 'منذ $date';
  }

  @override
  String alertWas(String price) {
    return 'كان $price';
  }

  @override
  String alertNow(String price) {
    return 'الآن $price';
  }

  @override
  String alertDropped(int percent) {
    return 'أقل بنسبة $percent%';
  }

  @override
  String get alertRemove => 'حذف التنبيه';

  @override
  String get alertRemoved => 'تم حذف التنبيه';

  @override
  String get alertsEmptyTitle => 'لا توجد تنبيهات بعد';

  @override
  String get alertsEmptyMessage =>
      'اضغط على الجرس في منتج غير متوفر، أو اختر «أخبرني إذا انخفض السعر» في منتج يعجبك، وسيبقى هنا بانتظارك.';

  @override
  String get alertsBrowse => 'تصفّح المنتجات';

  @override
  String get alertNotifyOn => 'سنخبرك عندما يعود. اضغط للإلغاء.';

  @override
  String get alertPriceToggle => 'أخبرني إذا انخفض السعر';

  @override
  String get alertPriceOn => 'سنخبرك إذا انخفض السعر. اضغط للإيقاف.';

  @override
  String get alertPriceCreated => 'تم. سنخبرك إذا انخفض السعر.';

  @override
  String get alertPriceNeedsConsent =>
      'تنبيهات السعر تصلك ضمن العروض والأخبار. فعّل ذلك من إعدادات الإشعارات لتستلمها.';

  @override
  String get roomsTitle => 'تسوّق حسب الغرفة';

  @override
  String roomProductsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count منتج',
      many: '$count منتجًا',
      few: '$count منتجات',
      two: 'منتجان',
      one: 'منتج واحد',
    );
    return '$_temp0';
  }

  @override
  String get addToWishlist => 'أضف إلى المفضلة';

  @override
  String get removeFromWishlist => 'إزالة من المفضلة';

  @override
  String saleEnds(String date) {
    return 'ينتهي العرض $date';
  }

  @override
  String skuLabel(String sku) {
    return 'رمز المنتج $sku';
  }

  @override
  String get quantity => 'الكمية';

  @override
  String get increaseQuantity => 'زيادة الكمية';

  @override
  String get decreaseQuantity => 'إنقاص الكمية';

  @override
  String ratingLabel(String rating) {
    return 'التقييم $rating من 5';
  }

  @override
  String get verifiedPurchase => 'مشترٍ موثّق';

  @override
  String get reportReview => 'إبلاغ';

  @override
  String get reviewReported => 'شكرًا لك، سيراجعه فريقنا.';

  @override
  String get productUnavailable => 'غير متاح حاليًا';

  @override
  String get selectBranchToBuy => 'اختر فرعًا لعرض السعر والمخزون';

  @override
  String extraDeliveryFeePerUnit(String fee) {
    return 'رسوم توصيل إضافية $fee لكل قطعة';
  }

  @override
  String extraDeliveryFeePerLine(String fee) {
    return 'رسوم توصيل إضافية $fee لهذا المنتج مهما كانت الكمية';
  }

  @override
  String get viewImageFullScreen => 'عرض الصورة بملء الشاشة';

  @override
  String imageOf(int index, int total) {
    return 'الصورة $index من $total';
  }

  @override
  String get questions => 'الأسئلة والأجوبة';

  @override
  String get askQuestion => 'اطرح سؤالًا';

  @override
  String get questionSubmitted => 'تم إرسال سؤالك.';

  @override
  String get noQuestions => 'لا توجد أسئلة بعد.';

  @override
  String get branchesTitle => 'صالات العرض';

  @override
  String get nearbyBranches => 'القريبة';

  @override
  String get allBranches => 'الكل';

  @override
  String get useMyLocation => 'استخدم موقعي';

  @override
  String get locationDenied => 'خدمة الموقع غير مفعّلة';

  @override
  String get locationDeniedMessage => 'اسمح بالوصول إلى موقعك لإيجاد أقرب صالات العرض، أو اختر من القائمة.';

  @override
  String get openSettings => 'فتح الإعدادات';

  @override
  String get mapView => 'الخريطة';

  @override
  String get listView => 'القائمة';

  @override
  String get openNow => 'مفتوح الآن';

  @override
  String get closedNow => 'مغلق';

  @override
  String closesAt(String time) {
    return 'يُغلق $time';
  }

  @override
  String opensAt(String time) {
    return 'يفتح $time';
  }

  @override
  String distanceKm(String km) {
    return '$km كم';
  }

  @override
  String get selectThisBranch => 'تسوّق من هذا الفرع';

  @override
  String get selectedBranch => 'فرعك';

  @override
  String get branchHours => 'ساعات العمل';

  @override
  String get holidays => 'العطلات والمواعيد الخاصة';

  @override
  String get closed => 'مغلق';

  @override
  String breakTime(String from, String to) {
    return 'استراحة $from–$to';
  }

  @override
  String get branchServices => 'الخدمات';

  @override
  String get serviceCod => 'الدفع عند الاستلام';

  @override
  String get servicePayAtPickup => 'الدفع عند الاستلام من الفرع';

  @override
  String branchSelectedToast(String name) {
    return 'تتسوّق الآن من $name';
  }

  @override
  String get branchSearchHint => 'ابحث عن صالة عرض أو منطقة';

  @override
  String get noBranches => 'لا توجد صالات عرض مطابقة.';

  @override
  String get branchChangeNote => 'ستتحدّث الأسعار والمخزون وفق هذا الفرع، دون أن تتأثر الطلبات الحالية.';

  @override
  String get mapAttribution => '© مساهمو OpenStreetMap';

  @override
  String get cartTitle => 'سلّتك';

  @override
  String get cartEmpty => 'سلّتك فارغة';

  @override
  String get cartEmptyMessage => 'ستجد هنا القطع التي تضيفها، جاهزة متى شئت.';

  @override
  String get startShopping => 'ابدأ التسوّق';

  @override
  String get subtotal => 'المجموع الفرعي';

  @override
  String itemsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count قطعة',
      many: '$count قطعة',
      few: '$count قطع',
      two: 'قطعتان',
      one: 'قطعة واحدة',
      zero: 'لا قطع',
    );
    return '$_temp0';
  }

  @override
  String get couponCode => 'رمز الخصم';

  @override
  String get applyCoupon => 'تطبيق';

  @override
  String get removeCoupon => 'إزالة الرمز';

  @override
  String couponApplied(String code) {
    return 'تم تطبيق الرمز $code';
  }

  @override
  String get proceedToCheckout => 'المتابعة لإتمام الطلب';

  @override
  String get itemUnavailable => 'غير متاح في هذا الفرع';

  @override
  String itemInsufficientStock(int count) {
    return 'المتوفر $count فقط — يُرجى تقليل الكمية';
  }

  @override
  String get itemInactive => 'لم يعد متاحًا';

  @override
  String priceChangedFrom(String price) {
    return 'تغيّر السعر من $price';
  }

  @override
  String get removeItemConfirm => 'هل تريد إزالة هذه القطعة من السلة؟';

  @override
  String get cartHasIssues => 'بعض القطع تحتاج إلى مراجعتك قبل إتمام الطلب.';

  @override
  String get totalsCalculatedAtCheckout => 'تُحتسب رسوم التوصيل والإجمالي النهائي عند إتمام الطلب.';

  @override
  String get checkoutTitle => 'إتمام الطلب';

  @override
  String get fulfillmentMethod => 'كيف تفضّل استلام طلبك؟';

  @override
  String get delivery => 'التوصيل';

  @override
  String get pickup => 'الاستلام';

  @override
  String get deliveryAddress => 'عنوان التوصيل';

  @override
  String get addAddress => 'إضافة عنوان';

  @override
  String get pickupBranch => 'صالة الاستلام';

  @override
  String get pickupSlot => 'موعد الاستلام';

  @override
  String get noSlots => 'لا توجد مواعيد استلام في هذا اليوم.';

  @override
  String get slotFull => 'مكتمل';

  @override
  String get slotPast => 'انتهى الوقت';

  @override
  String get slotClosed => 'مغلق';

  @override
  String slotRemaining(int count) {
    return 'متبقٍّ $count';
  }

  @override
  String get paymentMethod => 'الدفع';

  @override
  String get paySadad => 'الدفع الإلكتروني عبر سداد';

  @override
  String get payCod => 'الدفع نقدًا عند التوصيل';

  @override
  String get payAtPickup => 'الدفع عند الاستلام من الفرع';

  @override
  String get paymentUnavailable => 'غير متاح لهذا الطلب.';

  @override
  String get loyaltyPoints => 'نقاط الولاء';

  @override
  String get usePoints => 'استبدال النقاط';

  @override
  String pointsBalance(int points) {
    return 'الرصيد: $points نقطة';
  }

  @override
  String maxRedeemable(int points) {
    return 'حتى $points نقطة لهذا الطلب';
  }

  @override
  String pointsToEarn(int points) {
    return 'ستكسب $points نقطة';
  }

  @override
  String get orderSummary => 'ملخّص الطلب';

  @override
  String get discount => 'الخصم';

  @override
  String get deliveryFee => 'رسوم التوصيل';

  @override
  String deliveryFreeWithCode(String code) {
    return 'توصيل مجاني بالرمز $code';
  }

  @override
  String deliveryFeeWas(String fee) {
    return 'كان $fee';
  }

  @override
  String get serviceFee => 'رسوم الخدمة';

  @override
  String get codFee => 'رسوم الدفع عند التوصيل';

  @override
  String get bulkyDeliveryFee => 'رسوم توصيل إضافية للأغراض الكبيرة';

  @override
  String bulkyDeliveryEach(int quantity, String fee) {
    return '×$quantity · $fee للقطعة';
  }

  @override
  String bulkyDeliveryOnce(int quantity) {
    return '×$quantity · تُحتسب مرة واحدة';
  }

  @override
  String get bulkyDeliveryIncluded => 'محتسبة ضمن رسوم التوصيل أعلاه.';

  @override
  String get bulkyDeliveryShow => 'عرض التفاصيل';

  @override
  String get bulkyDeliveryHide => 'إخفاء التفاصيل';

  @override
  String get quoteRefreshFailed => 'تعذّر تحديث الإجماليات. يُرجى المحاولة مجددًا.';

  @override
  String get placingOrderWait => 'جارٍ إرسال طلبك. يُرجى الانتظار لحظة.';

  @override
  String get paymentWaitBack => 'جارٍ تأكيد الدفع. يُرجى الانتظار لحظة.';

  @override
  String get tax => 'الضريبة';

  @override
  String get loyaltyDiscount => 'خصم النقاط';

  @override
  String get grandTotal => 'الإجمالي';

  @override
  String splitFulfillmentTitle(int count) {
    return 'سيصلك طلبك على $count دفعات';
  }

  @override
  String get splitFulfillmentMessage => 'تُجهَّز القطع في أكثر من صالة عرض لتصلك بشكل أسرع.';

  @override
  String fulfilledFrom(String branch) {
    return 'من $branch';
  }

  @override
  String etaMinutes(String time) {
    return 'الوقت المتوقع $time';
  }

  @override
  String hoursShort(int hours) {
    return '$hours س';
  }

  @override
  String minutesShort(int minutes) {
    return '$minutes د';
  }

  @override
  String get allowSplit => 'السماح بتقسيم الشحنات';

  @override
  String get allowSplitHint => 'استلام القطع من أكثر من صالة عرض';

  @override
  String get customerNotes => 'ملاحظات لفريقنا';

  @override
  String get placeOrder => 'تأكيد الطلب';

  @override
  String get quoteChangedTitle => 'تم تحديث المبالغ';

  @override
  String get quoteChangedMessage =>
      'تغيّرت الأسعار أو المخزون أو الرسوم منذ بدء إتمام الطلب. يُرجى مراجعة المبالغ الجديدة.';

  @override
  String get reviewAndConfirm => 'مراجعة وتأكيد';

  @override
  String previousTotal(String amount) {
    return 'كان $amount';
  }

  @override
  String get cannotPlaceOrder => 'لا يمكن تأكيد الطلب حاليًا';

  @override
  String get orderPlaced => 'شكرًا لك!';

  @override
  String orderPlacedMessage(String number) {
    return 'تم تأكيد الطلب $number.';
  }

  @override
  String get viewOrder => 'عرض الطلب';

  @override
  String get continueShopping => 'متابعة التسوّق';

  @override
  String get selectAddressFirst => 'اختر عنوان التوصيل';

  @override
  String get selectBranchFirst => 'اختر صالة الاستلام';

  @override
  String get selectPaymentFirst => 'اختر طريقة الدفع';

  @override
  String get calculating => 'جارٍ الحساب…';

  @override
  String get free => 'مجانًا';

  @override
  String get deliveryDate => 'تاريخ التوصيل';

  @override
  String get paymentTitle => 'الدفع';

  @override
  String get paymentPending => 'بانتظار تأكيد الدفع…';

  @override
  String get paymentPendingHint => 'قد يستغرق ذلك لحظات. يُرجى عدم إغلاق التطبيق.';

  @override
  String get paymentPaid => 'تم استلام الدفعة';

  @override
  String get paymentFailed => 'لم تكتمل عملية الدفع';

  @override
  String get paymentExpired => 'انتهت صلاحية جلسة الدفع';

  @override
  String get paymentCancelled => 'تم إلغاء الدفع';

  @override
  String get paymentStillPending => 'لم يصلنا التأكيد بعد. يمكنك التحقق مجددًا أو عرض طلبك.';

  @override
  String get checkAgain => 'تحقّق مجددًا';

  @override
  String get retryPayment => 'إعادة محاولة الدفع';

  @override
  String get payNow => 'ادفع الآن';

  @override
  String get openingPayment => 'جارٍ فتح صفحة سداد الآمنة…';

  @override
  String get ordersTitle => 'طلباتي';

  @override
  String get noOrders => 'لا توجد طلبات بعد';

  @override
  String get noOrdersMessage => 'عندما تطلب، يمكنك متابعة طلبك من هنا.';

  @override
  String orderNumber(String number) {
    return 'الطلب $number';
  }

  @override
  String placedOn(String date) {
    return 'بتاريخ $date';
  }

  @override
  String get orderItems => 'القطع';

  @override
  String get orderTimeline => 'مراحل الطلب';

  @override
  String get cancelOrder => 'إلغاء الطلب';

  @override
  String get cancelOrderTitle => 'هل تريد إلغاء هذا الطلب؟';

  @override
  String get cancelReason => 'السبب';

  @override
  String get cancelReasonChangedMind => 'غيّرت رأيي';

  @override
  String get cancelReasonMistake => 'طلبته بالخطأ';

  @override
  String get cancelReasonDelay => 'التوصيل يستغرق وقتًا طويلًا';

  @override
  String get cancelReasonPrice => 'وجدت سعرًا أفضل';

  @override
  String get cancelReasonOther => 'سبب آخر';

  @override
  String get cancelDetails => 'أخبرنا بالمزيد (اختياري)';

  @override
  String get cancelRequested => 'تم طلب الإلغاء، وسنؤكده قريبًا.';

  @override
  String get cancelApproved => 'تم إلغاء طلبك.';

  @override
  String get keepOrder => 'الإبقاء على الطلب';

  @override
  String get reorder => 'اطلب مجددًا';

  @override
  String get reorderDone => 'تمت إضافة القطع المتاحة إلى سلتك.';

  @override
  String reorderSkipped(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count قطعة لم تعد متاحة.',
      many: '$count قطعة لم تعد متاحة.',
      few: '$count قطع لم تعد متاحة.',
      two: 'قطعتان لم تعودا متاحتين.',
      one: 'قطعة واحدة لم تعد متاحة.',
    );
    return '$_temp0';
  }

  @override
  String get downloadInvoice => 'تحميل الفاتورة (PDF)';

  @override
  String get pickupPass => 'تصريح الاستلام';

  @override
  String get pickupPassTitle => 'تصريح الاستلام الخاص بك';

  @override
  String get pickupPassInstructions => 'أظهر هذا الرمز لدى موظف الصالة لاستلام طلبك.';

  @override
  String get pickupCodeHint => 'إن تعذّر المسح، أعطِ الموظف هذا الرمز.';

  @override
  String pickupCodeLabel(String code) {
    return 'رمز الاستلام: $code';
  }

  @override
  String passExpires(String time) {
    return 'صالح حتى $time';
  }

  @override
  String get trackDelivery => 'تتبّع التوصيل';

  @override
  String get driver => 'السائق';

  @override
  String get trackingNumber => 'رقم التتبع';

  @override
  String get deliveryProvider => 'شركة التوصيل';

  @override
  String get carrierAlBahar => 'توصيل البحار';

  @override
  String get carrierCompany => 'شركة توصيل';

  @override
  String get eta => 'الوصول المتوقع';

  @override
  String shipment(String number) {
    return 'الشحنة $number';
  }

  @override
  String get shippingTo => 'التوصيل إلى';

  @override
  String get paymentLabel => 'الدفع';

  @override
  String get filterAll => 'الكل';

  @override
  String get filterActive => 'الجارية';

  @override
  String get filterCompleted => 'المكتملة';

  @override
  String get filterCancelled => 'الملغاة';

  @override
  String get contactSupport => 'المساعدة بخصوص هذا الطلب';

  @override
  String get requestReturn => 'الإبلاغ عن مشكلة أو إرجاع';

  @override
  String get returnRequested => 'تم الإرسال. سيطّلع فريقنا عليه قريباً.';

  @override
  String get selectItemsToReturn => 'اختر القطع المراد إرجاعها';

  @override
  String slotLabel(String date, String from, String to) {
    return '$date، $from–$to';
  }

  @override
  String get wishlistTitle => 'المفضلة';

  @override
  String get wishlistEmpty => 'لا توجد عناصر محفوظة';

  @override
  String get wishlistEmptyMessage => 'اضغط على رمز القلب في أي قطعة لحفظها هنا.';

  @override
  String get addedToWishlist => 'تم الحفظ في المفضلة';

  @override
  String get removedFromWishlist => 'تمت الإزالة من المفضلة';

  @override
  String get auctionsTitle => 'المزادات';

  @override
  String get auctionUpcoming => 'القادمة';

  @override
  String get auctionLive => 'مباشر';

  @override
  String get auctionCompleted => 'المنتهية';

  @override
  String get noAuctions => 'لا توجد مزادات حاليًا';

  @override
  String get noAuctionsMessage => 'فعّل إشعارات المزادات ليصلك موعد المزاد القادم.';

  @override
  String lotsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count قطعة',
      many: '$count قطعة',
      few: '$count قطع',
      two: 'قطعتان',
      one: 'قطعة واحدة',
    );
    return '$_temp0';
  }

  @override
  String lotNumber(int number) {
    return 'القطعة رقم $number';
  }

  @override
  String get currentBid => 'المزايدة الحالية';

  @override
  String get startingPrice => 'السعر الافتتاحي';

  @override
  String get minNextBid => 'الحد الأدنى للمزايدة التالية';

  @override
  String get minIncrement => 'قيمة الزيادة';

  @override
  String get buyNowPrice => 'اشترِ الآن';

  @override
  String get reserveMet => 'تم بلوغ السعر الأدنى';

  @override
  String get reserveNotMet => 'لم يُبلغ السعر الأدنى';

  @override
  String bidCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count مزايدة',
      many: '$count مزايدة',
      few: '$count مزايدات',
      two: 'مزايدتان',
      one: 'مزايدة واحدة',
      zero: 'لا مزايدات',
    );
    return '$_temp0';
  }

  @override
  String get placeBid => 'زايِد';

  @override
  String get bidAmount => 'مبلغ المزايدة (ر.ق)';

  @override
  String get bidPlaced => 'تم تقديم مزايدتك';

  @override
  String bidTooLow(String amount) {
    return 'يجب ألا تقل المزايدة عن $amount';
  }

  @override
  String get youAreLeading => 'أنت صاحب أعلى مزايدة';

  @override
  String get youWereOutbid => 'تجاوزك مزايد آخر';

  @override
  String get youWon => 'فزت بهذه القطعة';

  @override
  String get youLost => 'ذهبت هذه القطعة لمزايد آخر';

  @override
  String get autoBid => 'المزايدة التلقائية';

  @override
  String get autoBidHint => 'سنزايد نيابةً عنك بزيادة واحدة في كل مرة حتى الحد الأقصى الذي تحدده.';

  @override
  String get autoBidMax => 'الحد الأقصى (ر.ق)';

  @override
  String autoBidActive(String amount) {
    return 'مزايدة تلقائية حتى $amount';
  }

  @override
  String get setAutoBid => 'تفعيل المزايدة التلقائية';

  @override
  String get cancelAutoBid => 'إيقاف المزايدة التلقائية';

  @override
  String get watch => 'متابعة';

  @override
  String get watching => 'تتم المتابعة';

  @override
  String get registerToBid => 'سجّل للمزايدة';

  @override
  String get acceptTerms => 'قرأت شروط المزاد وأوافق عليها';

  @override
  String get auctionTerms => 'شروط المزاد';

  @override
  String registeredPaddle(String paddle) {
    return 'مسجّل · رقم المزايد $paddle';
  }

  @override
  String get registrationPending => 'التسجيل بانتظار الموافقة';

  @override
  String depositRequired(String amount) {
    return 'يلزم دفع تأمين مسترد بقيمة $amount';
  }

  @override
  String get payDeposit => 'دفع التأمين';

  @override
  String get bidHistory => 'سجل المزايدات';

  @override
  String get noBids => 'لا مزايدات بعد — كن الأول.';

  @override
  String get lotExtended => 'تم تمديد الوقت';

  @override
  String get lotEnded => 'انتهت المزايدة';

  @override
  String get lotNotStarted => 'لم تبدأ المزايدة بعد';

  @override
  String get lotStatusScheduled => 'مجدول';

  @override
  String get lotStatusOpen => 'مفتوح';

  @override
  String get lotStatusClosing => 'يُغلق قريبًا';

  @override
  String get lotStatusClosed => 'مغلق';

  @override
  String get lotStatusSold => 'مُباع';

  @override
  String get lotStatusUnsold => 'لم يُبع';

  @override
  String get lotStatusCancelled => 'ملغى';

  @override
  String get myAuctions => 'مزاداتي';

  @override
  String get myBids => 'مزايداتي';

  @override
  String get myWatchlist => 'المتابَعة';

  @override
  String get myWins => 'الفائزة';

  @override
  String get checkoutWin => 'إتمام الشراء';

  @override
  String get winCheckoutTitle => 'أكمِل شراء القطعة';

  @override
  String get realtimeLive => 'مباشر';

  @override
  String get realtimeReconnecting => 'جارٍ إعادة الاتصال…';

  @override
  String get confirmBidTitle => 'هل تريد تقديم هذه المزايدة؟';

  @override
  String confirmBidMessage(String amount) {
    return 'ستزايد بمبلغ $amount. المزايدات مُلزِمة.';
  }

  @override
  String get lots => 'القطع المعروضة';

  @override
  String get viewLot => 'عرض القطعة';

  @override
  String auctionStartsAt(String date) {
    return 'يبدأ $date';
  }

  @override
  String auctionEndedAt(String date) {
    return 'انتهى $date';
  }

  @override
  String get winningBid => 'المزايدة الفائزة';

  @override
  String payBy(String date) {
    return 'يُستحق الدفع قبل $date';
  }

  @override
  String get watchAdded => 'أُضيفت إلى قائمة المتابعة';

  @override
  String get watchRemoved => 'أُزيلت من قائمة المتابعة';

  @override
  String get notificationsTitle => 'الإشعارات';

  @override
  String get noNotifications => 'لا جديد حاليًا';

  @override
  String get noNotificationsMessage => 'ستظهر هنا تحديثات الطلبات وتنبيهات المزادات.';

  @override
  String get markAllRead => 'تحديد الكل كمقروء';

  @override
  String get accountTitle => 'حسابي';

  @override
  String get guestAccountTitle => 'اجعلها تجربتك الخاصة';

  @override
  String get guestAccountMessage => 'سجّل دخولك لتتابع طلباتك وتحفظ مفضّلاتك وتشارك في المزادات.';

  @override
  String get myOrders => 'الطلبات';

  @override
  String get myAddresses => 'العناوين';

  @override
  String get myWishlist => 'المفضلة';

  @override
  String get loyaltyAndReferral => 'المكافآت والإحالات';

  @override
  String get notificationPreferences => 'تفضيلات الإشعارات';

  @override
  String get support => 'المساعدة والدعم';

  @override
  String get settings => 'الإعدادات';

  @override
  String get editProfile => 'تعديل الملف الشخصي';

  @override
  String get profileSaved => 'تم تحديث الملف الشخصي';

  @override
  String get dateOfBirth => 'تاريخ الميلاد';

  @override
  String get gender => 'الجنس';

  @override
  String get male => 'ذكر';

  @override
  String get female => 'أنثى';

  @override
  String get notSpecified => 'غير محدد';

  @override
  String get changePassword => 'تغيير كلمة المرور';

  @override
  String get setPassword => 'تعيين كلمة مرور';

  @override
  String get currentPassword => 'كلمة المرور الحالية';

  @override
  String get passwordChanged => 'تم تحديث كلمة المرور';

  @override
  String get staffSignInIdentifier => 'البريد الإلكتروني أو رقم الجوال';

  @override
  String get staffSignInRequired => 'أدخل بريدك الإلكتروني أو رقم جوالك مع كلمة المرور.';

  @override
  String get staffNoAccessTitle => 'لا توجد صلاحية للطلبات';

  @override
  String get staffNoAccessMessage =>
      'ليس لحسابك صلاحية على الطلبات في هذا التطبيق. استخدم لوحة التحكم من جهاز لوحي أو حاسوب.';

  @override
  String get staffNoAccessCheckAgain => 'تحقق مرة أخرى';

  @override
  String get staffPwTitle => 'اختر كلمة مرورك الخاصة';

  @override
  String get staffPwIntro => 'أعطاك مديرك كلمة مرور مؤقتة. اختر كلمة مرورك الخاصة للمتابعة.';

  @override
  String get staffPwCurrent => 'كلمة المرور المؤقتة';

  @override
  String get staffPwNew => 'كلمة المرور الجديدة';

  @override
  String get staffPwRepeat => 'أعد كتابة كلمة المرور الجديدة';

  @override
  String get staffPwCurrentName => 'كلمة المرور المؤقتة';

  @override
  String get staffPwNewName => 'كلمة المرور الجديدة';

  @override
  String get staffPwRepeatName => 'تأكيد كلمة المرور';

  @override
  String staffPwShowField(String field) {
    return 'إظهار $field';
  }

  @override
  String staffPwHideField(String field) {
    return 'إخفاء $field';
  }

  @override
  String get staffPwRulesTitle => 'شروط كلمة المرور الجديدة';

  @override
  String get staffPwRuleLength => '12 حرفًا على الأقل';

  @override
  String get staffPwRuleCase => 'حرف كبير وحرف صغير بالإنجليزية';

  @override
  String get staffPwRuleNumber => 'رقم واحد على الأقل';

  @override
  String get staffPwRuleDifferent => 'مختلفة عن كلمة المرور المؤقتة';

  @override
  String get staffPwSubmit => 'حفظ ومتابعة';

  @override
  String get staffPwWrongCurrent => 'هذه ليست كلمة المرور المؤقتة. تأكد من الكلمة التي أعطاك إياها مديرك.';

  @override
  String memberSince(String date) {
    return 'عضو منذ $date';
  }

  @override
  String get addressesTitle => 'العناوين المحفوظة';

  @override
  String get noAddresses => 'لا توجد عناوين محفوظة';

  @override
  String get noAddressesMessage => 'أضف عنوانًا لإتمام طلباتك بسرعة.';

  @override
  String get newAddress => 'عنوان جديد';

  @override
  String get editAddress => 'تعديل العنوان';

  @override
  String get addressLabel => 'اسم العنوان';

  @override
  String get addressLabelHint => 'المنزل، المكتب…';

  @override
  String get recipientName => 'اسم المستلم';

  @override
  String get recipientPhone => 'جوال المستلم';

  @override
  String get deliveryZone => 'منطقة التوصيل';

  @override
  String get zoneNumber => 'المنطقة';

  @override
  String get streetNumber => 'الشارع';

  @override
  String get buildingNumber => 'المبنى';

  @override
  String get unitNumber => 'الوحدة / الشقة';

  @override
  String get area => 'الحي';

  @override
  String get city => 'المدينة';

  @override
  String get landmark => 'معلم قريب';

  @override
  String get instructions => 'تعليمات التوصيل';

  @override
  String get pinOnMap => 'تحديد الموقع على الخريطة';

  @override
  String get pinSet => 'تم تحديد الموقع';

  @override
  String get moveMapToPin => 'حرّك الخريطة لوضع الدبوس عند مدخل منزلك';

  @override
  String get confirmLocation => 'تأكيد الموقع';

  @override
  String get setAsDefault => 'تعيين كافتراضي';

  @override
  String get defaultAddress => 'افتراضي';

  @override
  String get deleteAddressConfirm => 'هل تريد حذف هذا العنوان؟';

  @override
  String get addressSaved => 'تم حفظ العنوان';

  @override
  String get addressRequirement => 'أدخل أرقام المنطقة والشارع والمبنى، أو حدّد موقعك على الخريطة.';

  @override
  String get useCurrentLocation => 'استخدام موقعي الحالي';

  @override
  String get saveAddress => 'حفظ العنوان';

  @override
  String get qatarAddressHint => 'تجد هذه الأرقام على اللوحة الزرقاء بجوار مدخلك.';

  @override
  String get channelPush => 'إشعارات التطبيق';

  @override
  String get channelSms => 'رسائل نصية';

  @override
  String get channelWhatsapp => 'واتساب';

  @override
  String get channelEmail => 'البريد الإلكتروني';

  @override
  String get categoryTransactional => 'الطلبات والحساب';

  @override
  String get categoryTransactionalDesc => 'تحديثات الطلبات والدفع والتوصيل والأمان';

  @override
  String get categoryMarketing => 'العروض والإلهام';

  @override
  String get categoryMarketingDesc => 'التشكيلات الجديدة والعروض والفعاليات';

  @override
  String get categoryAuction => 'المزادات';

  @override
  String get categoryAuctionDesc => 'تنبيهات تجاوز المزايدة والفوز والمزادات القادمة';

  @override
  String get prefsSaved => 'تم حفظ التفضيلات';

  @override
  String get transactionalNote => 'بعض رسائل الطلبات الأساسية تُرسل دائمًا.';

  @override
  String get loyaltyTitle => 'المكافآت';

  @override
  String pointsUnit(int points) {
    return '$points نقطة';
  }

  @override
  String tierLabel(String tier) {
    return 'عضوية $tier';
  }

  @override
  String pointsWorth(String value) {
    return 'بقيمة $value';
  }

  @override
  String lifetimeEarned(int points) {
    return 'إجمالي المكتسب: $points نقطة';
  }

  @override
  String get loyaltyHistory => 'سجل النقاط';

  @override
  String get noLoyaltyHistory => 'اكسب النقاط مع كل عملية شراء.';

  @override
  String pointsExpire(String date) {
    return 'تنتهي $date';
  }

  @override
  String get referralTitle => 'ادعُ أصدقاءك';

  @override
  String get referralBody => 'شارك رمزك، وعندما يتسوّق أصدقاؤك تكسبون المكافآت معًا.';

  @override
  String get yourCode => 'رمزك';

  @override
  String get shareReferral => 'مشاركة الدعوة';

  @override
  String referralShareText(String code, String url) {
    return 'اكتشف البحار للمنزل والمعيشة. استخدم رمزي $code: $url';
  }

  @override
  String get inviteHowTitle => 'كيف يعمل';

  @override
  String get inviteStep1 => 'شارك رمزك أو رابطك مع صديق.';

  @override
  String get inviteStep2 => 'يسجّل صديقك ويُكمل أول طلب.';

  @override
  String get inviteStep3 => 'تحصل على مكافأتك عند اكتمال ذلك الطلب.';

  @override
  String get inviteYourReward => 'مكافأتك';

  @override
  String get inviteFriendReward => 'صديقك يحصل على';

  @override
  String get inviteFriendsTitle => 'أصدقاؤك';

  @override
  String get inviteNoFriends => 'لا أصدقاء بعد. شارك رمزك للبدء.';

  @override
  String get inviteStatusPending => 'بانتظار أول طلب';

  @override
  String get inviteStatusRewarded => 'تم كسب المكافأة';

  @override
  String get inviteStatusClosed => 'غير مؤهل';

  @override
  String get inviteEarned => 'المكتسب';

  @override
  String get inviteWaiting => 'قيد الانتظار';

  @override
  String get inviteCardBody => 'شارك التطبيق واكسب مكافأة عن كل صديق يطلب.';

  @override
  String get inviteOpen => 'ادعُ أصدقاءك';

  @override
  String inviteMinOrder(String amount) {
    return 'أول طلب بقيمة $amount أو أكثر.';
  }

  @override
  String inviteCodeSemantics(String code) {
    return 'رمز دعوتك $code';
  }

  @override
  String get referredCount => 'أصدقاء انضموا';

  @override
  String get rewardedCount => 'مكافآت مكتسبة';

  @override
  String get writeReviewTitle => 'تقييمك';

  @override
  String get yourRating => 'كيف تقيّم المنتج؟';

  @override
  String get reviewTitleLabel => 'العنوان';

  @override
  String get reviewBodyLabel => 'شارك تجربتك مع الآخرين';

  @override
  String get addPhotos => 'إضافة صور';

  @override
  String maxPhotos(int count) {
    return 'حتى $count صور';
  }

  @override
  String get submitReview => 'إرسال التقييم';

  @override
  String get reviewSubmitted => 'شكرًا لك! سيظهر تقييمك بعد مراجعته.';

  @override
  String get ratingRequired => 'يُرجى اختيار التقييم.';

  @override
  String get removePhoto => 'إزالة الصورة';

  @override
  String get fromCamera => 'الكاميرا';

  @override
  String get fromGallery => 'مكتبة الصور';

  @override
  String starLabel(int count) {
    return '$count نجوم';
  }

  @override
  String get supportTitle => 'المساعدة والدعم';

  @override
  String get newTicket => 'طلب جديد';

  @override
  String get noTickets => 'لا توجد طلبات دعم';

  @override
  String get noTicketsMessage => 'تحتاج مساعدة؟ يردّ فريقنا بالعربية والإنجليزية.';

  @override
  String get ticketCategory => 'الموضوع';

  @override
  String get ticketCategoryOrder => 'طلب';

  @override
  String get ticketCategoryPayment => 'الدفع أو الاسترداد';

  @override
  String get ticketCategoryDelivery => 'التوصيل أو الاستلام';

  @override
  String get ticketCategoryProduct => 'منتج';

  @override
  String get ticketCategoryAuction => 'المزادات';

  @override
  String get ticketCategoryAccount => 'حسابي';

  @override
  String get ticketCategoryOther => 'أمر آخر';

  @override
  String get ticketSubject => 'العنوان';

  @override
  String get ticketMessage => 'كيف يمكننا مساعدتك؟';

  @override
  String get relatedOrder => 'الطلب المرتبط';

  @override
  String get noRelatedOrder => 'لا يوجد';

  @override
  String get ticketCreated => 'تم إرسال طلبك، وسنرد عليك هنا.';

  @override
  String get typeMessage => 'اكتب رسالة…';

  @override
  String get send => 'إرسال';

  @override
  String get ticketStatusOpen => 'مفتوح';

  @override
  String get ticketStatusPending => 'بانتظار الرد';

  @override
  String get ticketStatusResolved => 'تم الحل';

  @override
  String get ticketStatusClosed => 'مغلق';

  @override
  String get supportTeam => 'فريق دعم البحار';

  @override
  String get you => 'أنت';

  @override
  String get settingsTitle => 'الإعدادات';

  @override
  String get language => 'اللغة';

  @override
  String get appearance => 'المظهر';

  @override
  String get themeSystem => 'حسب الجهاز';

  @override
  String get themeLight => 'فاتح';

  @override
  String get themeDark => 'داكن';

  @override
  String get legal => 'عن التطبيق والشؤون القانونية';

  @override
  String get termsOfService => 'شروط الخدمة';

  @override
  String get privacyPolicy => 'سياسة الخصوصية';

  @override
  String get aboutUs => 'عن البحار';

  @override
  String get faq => 'الأسئلة الشائعة';

  @override
  String get returnsPolicy => 'سياسة الإرجاع';

  @override
  String get contactUs => 'تواصل معنا';

  @override
  String appVersion(String version) {
    return 'الإصدار $version';
  }

  @override
  String get privacy => 'الخصوصية';

  @override
  String get deleteAccount => 'حذف الحساب';

  @override
  String get deleteAccountTitle => 'هل تريد حذف حسابك؟';

  @override
  String get deleteAccountWarning =>
      'ستتم جدولة حذف حسابك بعد مهلة 14 يومًا، تُجهَّل بعدها بياناتك الشخصية مع الاحتفاظ بسجلات الطلبات والفواتير المطلوبة قانونًا. يمكنك إلغاء الطلب في أي وقت قبل ذلك.';

  @override
  String get deleteAccountReason => 'لماذا تغادرنا؟ (اختياري)';

  @override
  String deleteAccountTypeToConfirm(String word) {
    return 'اكتب $word للتأكيد';
  }

  @override
  String get deleteWord => 'حذف';

  @override
  String deleteAccountRequested(String date) {
    return 'تمت جدولة الحذف في $date';
  }

  @override
  String get cancelDeletion => 'إلغاء طلب الحذف';

  @override
  String get deletionCancelled => 'لن يتم حذف حسابك.';

  @override
  String get logoutConfirm => 'هل تريد تسجيل الخروج من هذا الجهاز؟';

  @override
  String get logoutAllDevices => 'تسجيل الخروج من جميع الأجهزة';

  @override
  String get marketingConsentToggle => 'الرسائل التسويقية';

  @override
  String get paymentStatusPending => 'قيد الانتظار';

  @override
  String get paymentStatusPaid => 'مدفوع';

  @override
  String get paymentStatusFailed => 'فشل';

  @override
  String get paymentStatusRefunded => 'مسترد';

  @override
  String paymentMethodLabel(String method) {
    return '$method';
  }

  @override
  String get deliverySlotTitle => 'وقت التوصيل';

  @override
  String get deliverySlotMoreDates => 'تواريخ أخرى';

  @override
  String get deliverySlotNoDates => 'لا توجد مواعيد توصيل خلال الأيام السبعة القادمة. جرّب «تواريخ أخرى».';

  @override
  String get deliverySlotNoSlotsDay => 'لا توجد مواعيد توصيل في هذا اليوم.';

  @override
  String get deliverySlotRequiredHint => 'اختر موعد التوصيل لإتمام الطلب';

  @override
  String get deliverySlotRequiredError => 'يرجى اختيار موعد التوصيل لهذا الطلب.';

  @override
  String get deliverySlotUnavailableError => 'لم يعد موعد التوصيل هذا متاحًا. يرجى اختيار موعد آخر.';

  @override
  String deliverySlotSummary(String date, String from, String to) {
    return 'التوصيل: $date، $from – $to';
  }

  @override
  String get pickupSlotUnavailableError => 'لم يعد موعد الاستلام هذا متاحاً. يرجى اختيار موعد آخر.';

  @override
  String get slotEarliestBadge => 'أقرب موعد متاح';

  @override
  String get slotAutoHint => 'اخترنا لك أقرب موعد متاح. اضغط على موعد آخر لتغييره.';

  @override
  String get slotReplacedNotice => 'لم يعد ذلك الموعد متاحاً، فاخترنا لك أقرب موعد تالٍ. اضغط على موعد آخر لتغييره.';

  @override
  String get slotsEmptyTitleDelivery => 'لا توجد مواعيد توصيل متاحة حالياً';

  @override
  String get slotsEmptyBodyDelivery =>
      'تُتاح مواعيد التوصيل حتى أسبوعين مقدماً ولا يوجد موعد شاغر بعد. أعد المحاولة قريباً، أو اختر الاستلام من الفرع، أو تواصل معنا.';

  @override
  String get slotsEmptyTitlePickup => 'لا توجد مواعيد استلام متاحة حالياً';

  @override
  String get slotsEmptyBodyPickup =>
      'لا يوجد موعد استلام شاغر في هذا الفرع خلال الأسبوعين القادمين. جرّب فرعاً آخر، أو اختر التوصيل، أو تواصل معنا.';

  @override
  String get slotsCheckAgain => 'إعادة المحاولة';

  @override
  String get slotsSwitchToPickup => 'اختر الاستلام بدلاً من ذلك';

  @override
  String get slotsSwitchToDelivery => 'اختر التوصيل بدلاً من ذلك';

  @override
  String pickupSlotSummary(String date, String from, String to) {
    return 'الاستلام: $date، $from – $to';
  }

  @override
  String get alternatePhoneLabel => 'رقم هاتف بديل';

  @override
  String get alternatePhoneHelper => 'ليتمكن السائق من الوصول إليك إذا لم يُجَب على رقمك الأساسي.';

  @override
  String get alternatePhoneNone => 'ليس لدي رقم آخر';

  @override
  String get alternatePhoneRequiredHint => 'أضف رقماً بديلاً أو اختر «ليس لدي رقم آخر»';

  @override
  String get alternatePhoneInvalid => 'أدخل رقم جوال قطري صحيحاً: 8 أرقام تبدأ بـ 3 أو 5 أو 6 أو 7.';

  @override
  String get alternatePhoneSame => 'هذا هو رقمك الأساسي. أدخل رقماً مختلفاً.';

  @override
  String get alternatePhoneProfileHelper =>
      'قد يتصل السائق بهذا الرقم إذا لم يُجَب على رقمك الأساسي. اتركه فارغاً إن لم يكن لديك رقم آخر.';

  @override
  String get alternatePhoneSavedNote => 'محفوظ في ملفك لطلبك القادم.';

  @override
  String get coloursTitle => 'الألوان';

  @override
  String get coloursHint => 'اختر الكمية لكل لون';

  @override
  String addItemsToBag(int count) {
    return 'أضف $count إلى الحقيبة';
  }

  @override
  String get colourOutOfStock => 'غير متوفر';

  @override
  String get pickAtLeastOne => 'اختر كمية للون واحد على الأقل';

  @override
  String didYouMean(String term) {
    return 'هل تقصد «$term»؟';
  }

  @override
  String searchSeeAll(String term) {
    return 'عرض كل النتائج لـ «$term»';
  }

  @override
  String get buyAgainTitle => 'اشترِ مرة أخرى';

  @override
  String get buyAgainAdd => 'أضف';

  @override
  String buyAgainBought(int count) {
    return 'اشتريته $count مرات';
  }

  @override
  String get chooseOptions => 'اختر الخيارات';

  @override
  String get orderStepPlaced => 'تم الطلب';

  @override
  String get orderStepPreparing => 'قيد التحضير';

  @override
  String get orderStepReady => 'جاهز';

  @override
  String get orderStepOnTheWay => 'في الطريق';

  @override
  String get orderStepDone => 'تم';

  @override
  String get orderLivePendingPayment => 'بانتظار الدفع';

  @override
  String get orderLiveConfirmed => 'تم تأكيد طلبك';

  @override
  String get orderLivePreparing => 'نجهّز طلبك الآن';

  @override
  String get orderLiveOnTheWay => 'طلبك في الطريق إليك';

  @override
  String get orderLiveReady => 'جاهز للاستلام';

  @override
  String orderNumberLabel(String number) {
    return 'الطلب $number';
  }

  @override
  String orderMoreCount(int count) {
    return '+$count أخرى';
  }

  @override
  String get trackOrder => 'تتبّع الطلب';

  @override
  String get trackTitle => 'التتبّع المباشر';

  @override
  String get trackDriverOnWay => 'السائق في الطريق إليك';

  @override
  String get trackWaiting => 'سيظهر السائق هنا بعد استلام الطلب';

  @override
  String get trackYou => 'عنوان التوصيل';

  @override
  String get trackBranch => 'الفرع';

  @override
  String get trackUpdated => 'تحديث مباشر';

  @override
  String get freshTaglineHome => 'ماذا نجهّز لمنزلك اليوم؟';

  @override
  String get freshTaglineCart => 'راجع منتجاتك قبل إتمام الطلب.';

  @override
  String get freshTaglineWishlist => 'منتجاتك المفضلة محفوظة لوقت لاحق.';

  @override
  String get freshTaglineOrders => 'تابع جميع طلباتك في مكان واحد.';

  @override
  String get freshTaglineOrder => 'كل التفاصيل عن هذا الطلب.';

  @override
  String get freshTaglineTrack => 'تابع توصيلك خطوة بخطوة.';

  @override
  String get freshTaglineAccount => 'بياناتك وعناوينك وتفضيلاتك.';

  @override
  String get freshTaglineCategories => 'كل ما يحتاجه منزلك، قسماً بقسم.';

  @override
  String get freshTaglineSearch => 'ابحث في المتجر كله.';

  @override
  String get freshBestSellers => 'الأكثر مبيعاً';

  @override
  String get freshNewArrivals => 'وصل حديثاً';

  @override
  String get discardChangesTitle => 'تجاهل التغييرات؟';

  @override
  String get discardChangesMessage => 'لديك تغييرات غير محفوظة. إذا غادرت الآن فسوف تُفقد.';

  @override
  String get discard => 'تجاهل';

  @override
  String get keepEditing => 'متابعة التعديل';

  @override
  String get showPassword => 'إظهار كلمة المرور';

  @override
  String get hidePassword => 'إخفاء كلمة المرور';

  @override
  String get otpIncomplete => 'أدخل الرمز كاملاً كما وصلك في الرسالة.';

  @override
  String minLengthError(String count) {
    return 'يُرجى كتابة $count أحرف على الأقل.';
  }

  @override
  String get ticketCategoryReturn => 'إرجاع';

  @override
  String get enterValidAmount => 'أدخل مبلغاً صحيحاً.';

  @override
  String get mapSemantics => 'خريطة';

  @override
  String get mapRecenter => 'عرض الكل';

  @override
  String get mapFollow => 'تتبع الموقع المباشر';

  @override
  String get mapCompass => 'إعادة الخريطة إلى الشمال';

  @override
  String get mapZoomIn => 'تكبير';

  @override
  String get mapZoomOut => 'تصغير';

  @override
  String get mapMyLocation => 'موقعي';

  @override
  String get mapYouAreHere => 'أنت هنا';

  @override
  String get mapTilesUnavailable => 'تعذّر تحميل الخريطة';

  @override
  String get mapAttributionTitle => 'بيانات الخريطة';

  @override
  String mapOpenLink(String label) {
    return 'فتح $label';
  }

  @override
  String mapDistanceM(int count) {
    return '$count م';
  }

  @override
  String mapDistanceKm(String value) {
    return '$value كم';
  }

  @override
  String get mapJustNow => 'الآن';

  @override
  String mapMinutesAgo(int count) {
    return 'قبل $count د';
  }

  @override
  String mapHoursAgo(int count) {
    return 'قبل $count س';
  }

  @override
  String mapLastSeen(String ago) {
    return 'آخر ظهور $ago';
  }

  @override
  String mapCluster(int count) {
    return '$count سائقين متقاربين. اضغط للتقريب.';
  }

  @override
  String get mapStatusMoving => 'في حركة';

  @override
  String get mapStatusIdle => 'متوقف';

  @override
  String get mapStatusOffline => 'غير متصل';

  @override
  String mapDriverSemantics(String name, String status) {
    return '$name، $status';
  }

  @override
  String get mapNavigateWith => 'الملاحة عبر';

  @override
  String get trackMapSemantics => 'خريطة مباشرة لتوصيل طلبك';

  @override
  String trackDriverNamed(String name) {
    return '$name في الطريق إليك';
  }

  @override
  String trackEta(int minutes) {
    return 'الوصول خلال ~$minutes د';
  }

  @override
  String get trackEtaSoon => 'يصل في أي لحظة';

  @override
  String trackAway(String distance) {
    return 'يبعد $distance';
  }

  @override
  String get trackCall => 'اتصال بالسائق';

  @override
  String get trackNumberCopied => 'تم نسخ رقم الهاتف';

  @override
  String get trackPickupTitle => 'السائق يستلم طلبك';

  @override
  String trackPickupBody(String branch) {
    return 'يستلمه من $branch.';
  }

  @override
  String get trackPickupBodyPlain => 'يستلمه من الفرع.';

  @override
  String get trackNotAssignedTitle => 'نجهّز طلبك';

  @override
  String get trackDeliveredTitle => 'تم التسليم';

  @override
  String trackDeliveredAt(String time) {
    return 'تم التسليم الساعة $time';
  }

  @override
  String get trackDeliveredBody => 'شكراً لتسوقك من البحار. تم إيقاف الخريطة.';

  @override
  String get trackClosedTitle => 'لا يوجد ما يمكن تتبعه';

  @override
  String get trackClosedBody => 'لم يعد هذا الطلب قيد التوصيل.';

  @override
  String get trackLocating => 'بانتظار موقع السائق…';

  @override
  String get trackOffline => 'لا يوجد اتصال بالإنترنت. يُعرض آخر موقع معروف.';

  @override
  String get trackLive => 'مباشر';

  @override
  String get trackReconnecting => 'جارٍ إعادة الاتصال…';

  @override
  String get trackOfflineShort => 'غير متصل';

  @override
  String get trackStepsShow => 'حالة الطلب';

  @override
  String get trackStepsHide => 'إخفاء حالة الطلب';

  @override
  String get trackStepConfirmed => 'تم تأكيد الطلب';

  @override
  String get trackStepPreparing => 'قيد التجهيز';

  @override
  String get trackStepOnTheWay => 'في الطريق';

  @override
  String get trackStepDelivered => 'تم التسليم';

  @override
  String get trackStepDone => 'تم';

  @override
  String get trackStepCurrent => 'الخطوة الحالية';

  @override
  String get trackStepPending => 'لاحقاً';

  @override
  String get trackUnavailableTitle => 'التتبع المباشر غير متاح';

  @override
  String get trackUnavailableBody => 'لا يمكننا عرض السائق الآن. سنُشعرك عند وصول طلبك.';

  @override
  String get pinOutsideQatar => 'هذا الموقع خارج قطر. حرّك الخريطة إلى عنوانك.';

  @override
  String get pinLocateForever => 'تم إيقاف الوصول إلى الموقع لهذا التطبيق. افتح الإعدادات للسماح به.';

  @override
  String get pinLocateServiceOff => 'فعّل خدمة الموقع في هاتفك لاستخدامها هنا.';

  @override
  String get pinLocateFailed => 'تعذّر تحديد موقعك. حرّك الخريطة إلى عنوانك.';

  @override
  String get pinTapToChange => 'اضغط لتحريك الدبوس';

  @override
  String get pinInvalid => 'اختر موقعاً صحيحاً على الخريطة.';

  @override
  String get pinCenterSemantics => 'موضع الدبوس. حرّك الخريطة لتغييره.';

  @override
  String get liveOrderStatusPlaced => 'تم تقديم طلبك';

  @override
  String get liveOrderStatusPreparing => 'نقوم بتحضير طلبك';

  @override
  String get liveOrderStatusOnTheWay => 'طلبك في الطريق إليك';

  @override
  String get liveOrderStatusReady => 'طلبك جاهز للاستلام';

  @override
  String get liveOrderStatusDelivered => 'تم توصيل طلبك';

  @override
  String get liveOrderStatusCollected => 'شكرًا لاستلام طلبك';

  @override
  String get liveOrderStatusCancelled => 'تم إلغاء طلبك';

  @override
  String get liveOrderStatusFailed => 'تعذّر توصيل طلبك';

  @override
  String liveOrderHeadlineNumber(String number) {
    return 'الطلب رقم $number';
  }

  @override
  String liveOrderHeadlineDelivered(String time) {
    return 'تم التوصيل الساعة $time';
  }

  @override
  String liveOrderHeadlineCollected(String time) {
    return 'تم الاستلام الساعة $time';
  }

  @override
  String get liveOrderHeadlineCancelled => 'تم إلغاء الطلب';

  @override
  String get liveOrderHeadlineFailed => 'تعذّر التوصيل';

  @override
  String liveOrderArrivesAt(String time) {
    return 'الوصول الساعة $time';
  }

  @override
  String liveOrderArrivesBetween(String start, String end) {
    return 'الوصول بين $start و$end';
  }

  @override
  String get liveOrderStagePlaced => 'تم الطلب';

  @override
  String get liveOrderStagePreparing => 'قيد التحضير';

  @override
  String get liveOrderStageOnTheWay => 'في الطريق';

  @override
  String get liveOrderStageReady => 'جاهز';

  @override
  String get liveOrderStageDelivered => 'تم التوصيل';

  @override
  String get liveOrderStageCollected => 'تم الاستلام';

  @override
  String get liveOrderPermissionTitle => 'تابع طلبك لحظة بلحظة';

  @override
  String get liveOrderPermissionBody => 'فعّل الإشعارات لترى حالة طلبك ووقت وصوله مباشرة على شاشة القفل.';

  @override
  String get liveOrderPermissionAllow => 'السماح بالإشعارات';

  @override
  String get liveOrderPermissionLater => 'ليس الآن';

  @override
  String get liveOrderPermissionBlockedTitle => 'الإشعارات متوقفة';

  @override
  String get liveOrderPermissionBlockedBody => 'فعّلها من الإعدادات لتتابع طلبك مباشرة.';

  @override
  String get notificationAskTitle => 'ابقَ على اطلاع بطلباتك وعروضك';

  @override
  String get notificationAskBody => 'فعّل الإشعارات لتصلك تحديثات الطلب وأخبار التوصيل والعروض مباشرة على هذا الهاتف.';

  @override
  String get notificationAskBlockedBody => 'فعّلها من الإعدادات لتصلك تحديثات الطلب وأخبار التوصيل والعروض.';

  @override
  String get notificationStatusTitle => 'الإشعارات متوقفة على هذا الهاتف';

  @override
  String get notificationStatusNotAsked =>
      'لم تسمح بالإشعارات بعد، لذلك لن تظهر تحديثات الطلب والعروض كتنبيهات هنا. إشعاراتك داخل التطبيق تعمل كالمعتاد.';

  @override
  String get notificationStatusBlocked =>
      'التنبيهات متوقفة من إعدادات هذا الهاتف، لذلك لن تظهر تحديثات الطلب والعروض هنا. إشعاراتك داخل التطبيق تعمل كالمعتاد.';

  @override
  String get notificationStatusAllow => 'تفعيل الإشعارات';

  @override
  String get quickView => 'نظرة سريعة';

  @override
  String quickViewOf(String name) {
    return 'نظرة سريعة: $name';
  }

  @override
  String get viewFullDetails => 'عرض التفاصيل الكاملة';

  @override
  String get openFullPage => 'فتح الصفحة كاملة';

  @override
  String showResultsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'عرض $count نتيجة',
      many: 'عرض $count نتيجة',
      few: 'عرض $count نتائج',
      two: 'عرض نتيجتين',
      one: 'عرض نتيجة واحدة',
    );
    return '$_temp0';
  }

  @override
  String get savedToast => 'تم الحفظ';

  @override
  String get keepShopping => 'واصل التسوّق';

  @override
  String get scanTitle => 'امسح للإضافة';

  @override
  String get scanHint => 'وجّه الكاميرا نحو باركود المنتج أو رمز QR.';

  @override
  String get scanLooking => 'جارٍ البحث عن المنتج…';

  @override
  String get scanClose => 'إغلاق الماسح';

  @override
  String get scanTorchOn => 'تشغيل الضوء';

  @override
  String get scanTorchOff => 'إطفاء الضوء';

  @override
  String get scanEnterCode => 'أدخل الرمز يدويًا';

  @override
  String get scanManualTitle => 'أدخل الرمز';

  @override
  String get scanManualHint => 'اكتب الرقم الموجود أسفل الباركود أو رمز المنتج.';

  @override
  String get scanManualLabel => 'الباركود أو رمز المنتج';

  @override
  String get scanManualAdd => 'بحث وإضافة';

  @override
  String get scanManualEmpty => 'اكتب الرمز أولًا.';

  @override
  String get scanUndo => 'تراجع';

  @override
  String get scanRemoved => 'تمت إزالته من سلتك';

  @override
  String get scanKeepScanning => 'تابع المسح';

  @override
  String get scanNotFoundTitle => 'لم نعثر على هذا المنتج';

  @override
  String get scanNotFoundMessage => 'حاول مرة أخرى أو ابحث بالاسم.';

  @override
  String get scanSearchByName => 'ابحث بالاسم';

  @override
  String get scanOutOfStockTitle => 'غير متوفر';

  @override
  String scanOutOfStockMessage(String name) {
    return '$name غير متوفر حاليًا.';
  }

  @override
  String get scanUnavailableTitle => 'غير متاح هنا';

  @override
  String scanUnavailableMessage(String name) {
    return '$name غير متاح في فرعك.';
  }

  @override
  String get scanLimitTitle => 'هذه هي الكمية المتاحة';

  @override
  String scanLimitMessage(int max) {
    String _temp0 = intl.Intl.pluralLogic(
      max,
      locale: localeName,
      other: 'المتاح $max قطعة فقط وهي في سلتك بالفعل.',
      few: 'المتاح $max قطع فقط وهي في سلتك بالفعل.',
      two: 'المتاح قطعتان فقط وهما في سلتك بالفعل.',
      one: 'المتاح قطعة واحدة فقط وهي في سلتك بالفعل.',
    );
    return '$_temp0';
  }

  @override
  String get scanChoiceTitle => 'اختر الخيار';

  @override
  String scanChoiceMessage(String name) {
    return '$name متوفر بأكثر من خيار.';
  }

  @override
  String get scanChoiceAction => 'اختيار الخيار';

  @override
  String get scanOfflineTitle => 'لا يوجد اتصال';

  @override
  String get scanOfflineMessage => 'يحتاج المسح إلى اتصال بالإنترنت. لم تتم إضافة أي شيء.';

  @override
  String get scanSignInTitle => 'سجّل الدخول للإضافة';

  @override
  String scanSignInMessage(String name) {
    return 'تم العثور على $name. سجّل الدخول لإضافته إلى سلتك.';
  }

  @override
  String get scanFailedTitle => 'تعذّرت الإضافة';

  @override
  String get scanPermissionTitle => 'الوصول إلى الكاميرا متوقف';

  @override
  String get scanPermissionMessage => 'اسمح بالكاميرا من الإعدادات لمسح الباركود، أو اكتب الرمز بدلًا من ذلك.';

  @override
  String get scanCameraUnavailableTitle => 'الكاميرا غير متاحة';

  @override
  String get scanCameraUnavailableMessage => 'ما زال بإمكانك إضافة منتج بكتابة رمزه أو البحث بالاسم.';

  @override
  String get scanCameraStarting => 'جارٍ تشغيل الكاميرا…';

  @override
  String scanAddedAnnouncement(String name) {
    return 'تمت إضافة $name إلى سلتك';
  }

  @override
  String get scanWindowLabel => 'عرض الماسح. ضع الباركود داخل الإطار.';

  @override
  String get scanToAddSubtitle => 'أضف المنتجات بمسح الباركود.';

  @override
  String get navScan => 'مسح';

  @override
  String get navDeals => 'العروض';

  @override
  String get dealsTitle => 'العروض';

  @override
  String get dealsLiveSection => 'متاحة الآن';

  @override
  String get dealsUpcomingSection => 'القادمة';

  @override
  String get dealsEmptyTitle => 'لا توجد عروض الآن';

  @override
  String get dealsEmptyMessage => 'عروض جديدة تصل باستمرار. تفقّد التطبيق قريبًا.';

  @override
  String get dealsBrowseShop => 'تصفّح المتجر';

  @override
  String dealsSeeProducts(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'عرض كل $count منتج',
      many: 'عرض كل $count منتجًا',
      few: 'عرض كل $count منتجات',
      two: 'عرض المنتجين',
      one: 'عرض المنتج',
    );
    return '$_temp0';
  }

  @override
  String get dealEndedTitle => 'انتهى هذا العرض';

  @override
  String get dealEndedMessage => 'تعرّف على العروض المتاحة الآن.';

  @override
  String get dealsSeeCurrent => 'شاهد العروض الحالية';

  @override
  String get dealNoProducts => 'ستظهر هنا منتجات هذا العرض.';

  @override
  String dealLimitPerOrder(int count) {
    return 'الحد الأقصى $count لكل طلب';
  }

  @override
  String dealLimitPerCustomer(int count) {
    return 'الحد الأقصى $count لكل عميل';
  }

  @override
  String get dealEndsIn => 'ينتهي خلال';

  @override
  String get dealStartsIn => 'يبدأ خلال';

  @override
  String get dealShopCta => 'تسوّق العرض';

  @override
  String get dealSoldOutNotice => 'نفدت كمية هذا العرض';

  @override
  String get dealEnded => 'انتهى العرض';

  @override
  String get dealUnitDays => 'يوم';

  @override
  String get dealUnitHours => 'ساعة';

  @override
  String get dealUnitMinutes => 'دقيقة';

  @override
  String get dealUnitSeconds => 'ثانية';

  @override
  String get dealShortDays => 'ي';

  @override
  String get dealShortHours => 'س';

  @override
  String get dealShortMinutes => 'د';

  @override
  String get dealShortSeconds => 'ث';

  @override
  String dealSpokenDays(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count يوم',
      many: '$count يومًا',
      few: '$count أيام',
      two: 'يومان',
      one: 'يوم واحد',
    );
    return '$_temp0';
  }

  @override
  String dealSpokenHours(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count ساعة',
      many: '$count ساعة',
      few: '$count ساعات',
      two: 'ساعتان',
      one: 'ساعة واحدة',
    );
    return '$_temp0';
  }

  @override
  String dealSpokenMinutes(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count دقيقة',
      many: '$count دقيقة',
      few: '$count دقائق',
      two: 'دقيقتان',
      one: 'دقيقة واحدة',
    );
    return '$_temp0';
  }

  @override
  String get dealSpokenLessThanMinute => 'أقل من دقيقة';

  @override
  String get dealSpokenSeparator => '، ';

  @override
  String dealOffSpoken(int percent) {
    return 'خصم $percent٪';
  }

  @override
  String get dealYourLimit => 'وصلت إلى الحد الأقصى لهذا العرض';

  @override
  String get dealYourLimitHint => 'يُطبَّق السعر العادي على هذا المنتج.';

  @override
  String dealCustomerRemaining(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'يمكنك شراء $count قطعة أخرى بسعر العرض',
      many: 'يمكنك شراء $count قطعة أخرى بسعر العرض',
      few: 'يمكنك شراء $count قطع أخرى بسعر العرض',
      two: 'يمكنك شراء قطعتين أخريين بسعر العرض',
      one: 'يمكنك شراء قطعة واحدة أخرى بسعر العرض',
    );
    return '$_temp0';
  }

  @override
  String get dealSavingsRow => 'وفّرت من العروض';

  @override
  String dealPriceOn(int deal, int total) {
    return 'سعر العرض على $deal من $total';
  }

  @override
  String dealPriceOnAll(int total) {
    return 'سعر العرض على كل الـ $total';
  }

  @override
  String dealNoteLimitOrder(int count) {
    return 'الحد $count لكل طلب';
  }

  @override
  String get dealNoteLimitOrderReached => 'تم بلوغ حد الطلب الواحد';

  @override
  String get dealNoteLimitCustomer => 'بلغت حد حسابك';

  @override
  String get dealNoteSoldOut => 'نفدت كمية العرض';

  @override
  String get dealNoteEnded => 'انتهى العرض';

  @override
  String get dealChangedBanner => 'تغيّر أحد العروض وتم تحديث إجمالي طلبك';

  @override
  String dealSavedEach(String amount) {
    return 'وفّرت $amount على كل قطعة';
  }

  @override
  String switchLanguageTo(String language) {
    return 'تغيير اللغة إلى $language';
  }

  @override
  String get onboardingArtLabel1 => 'رسم لأفق الدوحة عند الغروب مع سفينة شراعية تقليدية على الماء';

  @override
  String get onboardingArtLabel2 => 'رسم لخريطة قطر مع علامات الفروع ومسار توصيل إلى منزل';

  @override
  String get onboardingArtLabel3 => 'رسم لمجلس مع دلّة قهوة ووسائد سدو ومطرقة مزاد';

  @override
  String get invoiceNotReady => 'تصبح الفاتورة جاهزة بعد دفع الطلب.';

  @override
  String get invoiceFailed => 'تعذّر تجهيز فاتورتك. يُرجى المحاولة مرة أخرى.';

  @override
  String get invoiceSaved => 'تم تحميل الفاتورة.';

  @override
  String get returnsUnavailable => 'الإرجاع غير متاح لهذا الطلب حاليًا.';

  @override
  String get orderUpdatedTitle => 'تم تحديث طلبك من قِبل الفرع';

  @override
  String get orderUpdatedReasonOutOfStock => 'نفدت بعض المنتجات من مخزون الفرع.';

  @override
  String get orderUpdatedReasonNotFound => 'لم يتمكن الفرع من العثور على بعض منتجاتك.';

  @override
  String get orderUpdatedReasonDamaged => 'وُجدت بعض المنتجات تالفة.';

  @override
  String get orderUpdatedReasonQuality => 'لم تجتز بعض المنتجات فحص الجودة لدى الفرع.';

  @override
  String get orderUpdatedReasonOther => 'اضطر الفرع إلى تعديل بعض منتجاتك.';

  @override
  String orderUpdatedNote(String note) {
    return 'ملاحظة من الفرع: «$note»';
  }

  @override
  String get orderUpdatedWhatChanged => 'ما الذي تغيّر';

  @override
  String orderUpdatedLineReduced(String name, int from, int to) {
    return '$name: خُفّضت الكمية من $from إلى $to';
  }

  @override
  String orderUpdatedLineRemoved(String name) {
    return 'تم حذف $name';
  }

  @override
  String orderUpdatedLineReplaced(String name, String replacement) {
    return 'تم استبدال $name بـ $replacement';
  }

  @override
  String orderUpdatedLineReplacedPlain(String name) {
    return 'تم استبدال $name';
  }

  @override
  String get orderUpdatedNewTotal => 'الإجمالي الجديد';

  @override
  String orderUpdatedBefore(String amount) {
    return 'قبل التحديث: $amount';
  }

  @override
  String get orderUpdatedInvoice => 'تم تحديث فاتورتك أيضًا.';

  @override
  String orderUpdatedRevision(int number) {
    return 'التحديث $number';
  }

  @override
  String get orderUpdatedCancelled => 'كل المنتجات غير متوفرة، لذلك أُلغي الطلب.';

  @override
  String get orderItemNotAvailable => 'غير متوفر';

  @override
  String orderItemReplacedBy(String name) {
    return 'تم استبداله بـ $name';
  }

  @override
  String get orderItemReplacement => 'بديل';

  @override
  String orderItemReplaces(String name) {
    return 'بديل لـ $name';
  }

  @override
  String orderItemReducedFrom(int count) {
    return 'خُفّضت من $count';
  }

  @override
  String get orderUpdatedChip => 'تم التحديث';

  @override
  String get downloadUpdatedInvoice => 'تنزيل الفاتورة المحدّثة (PDF)';

  @override
  String homeBannerPosition(int position, int total) {
    return 'إعلان $position من $total';
  }

  @override
  String get homeLinkOpenFailed => 'تعذّر فتح هذا الرابط.';

  @override
  String paymentReasonCodMax(String max, String total) {
    return 'الدفع عند الاستلام متاح حتى $max. مجموع سلتك $total.';
  }

  @override
  String paymentReasonCodMin(String min, String total) {
    return 'الدفع عند الاستلام متاح ابتداءً من $min. مجموع سلتك $total.';
  }

  @override
  String get paymentReasonCodOutside => 'الدفع عند الاستلام غير متاح لطلب بهذا المبلغ.';

  @override
  String get paymentReasonOnlineDown => 'الدفع عبر الإنترنت غير متاح حالياً. يرجى المحاولة بعد قليل.';

  @override
  String get paymentReasonDeliveryOnly => 'الدفع عند الاستلام متاح فقط للطلبات التي نوصلها إلى باب بيتك.';

  @override
  String get paymentReasonPickupOnly => 'الدفع عند الاستلام من الفرع متاح فقط للطلبات التي تستلمها بنفسك من الفرع.';

  @override
  String get paymentReasonNotInArea => 'الدفع عند الاستلام غير متاح في منطقة التوصيل الخاصة بك.';

  @override
  String get paymentReasonNotAtBranch => 'هذا الفرع لا يقبل الدفع عند الاستلام منه.';

  @override
  String get payNoneTitle => 'دعنا نجد لك طريقة للدفع';

  @override
  String get payNoneText => 'لا توجد طريقة دفع مناسبة لهذا الطلب حالياً. سلتك محفوظة، وهذه طرق سهلة للمتابعة.';

  @override
  String payNoneCollect(String branch) {
    return 'استلم من $branch وادفع هناك';
  }

  @override
  String get payNoneCall => 'اتصل بالفرع';

  @override
  String get payNoneShare => 'شارك السلة';

  @override
  String get payNoneSaved => 'سلتك تبقى محفوظة. شاركها مع أحد أفراد العائلة ليساعدك في الاختيار أو الدفع.';

  @override
  String get payNoneHint => 'لا توجد طريقة دفع لهذا الطلب بعد. راجع الخيارات في خطوة الدفع.';

  @override
  String get payNoneShareIntro => 'مرحباً! أتسوق من البحار للمنزل والمعيشة وأحتاج مساعدتك في هذه السلة:';

  @override
  String payNoneShareTotal(String total) {
    return 'المجموع: $total';
  }

  @override
  String returnStatusTitle(String number) {
    return 'طلب الإرجاع $number';
  }

  @override
  String returnStatusRequested(String date) {
    return 'تم استلام طلب الإرجاع بتاريخ $date. سيراجعه فريقنا ويتواصل معك قريباً.';
  }

  @override
  String returnStatusApproved(String date) {
    return 'تمت الموافقة على طلب الإرجاع بتاريخ $date. سيتواصل معك فريقنا بخصوص الخطوة التالية.';
  }

  @override
  String returnStatusRejected(String date) {
    return 'نعتذر، لم نتمكن من قبول طلب الإرجاع هذا (القرار بتاريخ $date).';
  }

  @override
  String get returnStatusReceived => 'استلمنا المنتجات التي أرجعتها. سنتواصل معك بخصوص استرداد المبلغ.';

  @override
  String get returnStatusRefunded => 'اكتمل الإرجاع وتم تقديم طلب استرداد المبلغ.';

  @override
  String get returnStatusClosed => 'تم إغلاق طلب الإرجاع هذا.';

  @override
  String get returnStatusOther => 'فريقنا يتابع طلب الإرجاع الخاص بك.';

  @override
  String returnStatusNote(String note) {
    return 'رسالة من فريقنا: «$note»';
  }

  @override
  String get returnStatusRejectedHelp => 'إن كان لديك سؤال أو تغيّر شيء، تواصل معنا وسنسعد بمساعدتك.';

  @override
  String get returnFormIntro => 'أخبرنا بما حدث وبالقطع المعنية. سنراجع الطلب ونرد عليك هنا.';

  @override
  String returnUpTo(int count) {
    return 'يمكن إرجاع حتى $count';
  }

  @override
  String get returnNothing => 'لا توجد قطع في هذا الطلب يمكن إرجاعها.';

  @override
  String get returnNoteLabel => 'هل هناك شيء آخر نعرفه؟ (اختياري)';

  @override
  String get returnErrNotAllowed =>
      'لا يمكن إرجاع هذه المنتجات الآن. قد يكون عليها طلب إرجاع قائم، أو انتهت مدة الإرجاع. تواصل معنا وسنساعدك.';

  @override
  String get returnErrItems => 'اختر قطعة واحدة على الأقل لإرجاعها.';

  @override
  String get returnErrReason => 'أخبرنا من فضلك لماذا تريد الإرجاع.';

  @override
  String get reviewWhichTitle => 'أي قطعة تريد تقييمها؟';

  @override
  String get callDriver => 'اتصل بالسائق';

  @override
  String get claimTypeLabel => 'ماذا حدث؟';

  @override
  String get claimTypeDamaged => 'وصلت تالفة';

  @override
  String get claimTypeDamagedHint => 'أضف صورة واحدة على الأقل للتلف.';

  @override
  String get claimTypeWrong => 'قطعة خاطئة';

  @override
  String get claimTypeWrongHint => 'أضف صورة لما وصلك.';

  @override
  String get claimTypeMissing => 'شيء ناقص من الصندوق';

  @override
  String get claimTypeMissingHint => 'أخبرنا ما الذي لم يكن في الصندوق.';

  @override
  String get claimTypeQuality => 'مشكلة في الجودة';

  @override
  String get claimTypeQualityHint => 'أخبرنا ما المشكلة. الصور تساعدنا.';

  @override
  String get claimTypeChangedMind => 'غيّرت رأيي';

  @override
  String get claimTypeChangedMindHint => 'أعدها إلينا لنردّ لك المبلغ.';

  @override
  String get claimPhotosTitle => 'الصور';

  @override
  String get claimPhotosRequired => 'مطلوبة لهذا النوع من المطالبات';

  @override
  String get claimPhotosOptional => 'اختيارية، لكنها تساعدنا على اتخاذ القرار أسرع';

  @override
  String get claimPhotoCamera => 'التقاط صورة';

  @override
  String get claimPhotoGallery => 'اختيار صور';

  @override
  String claimPhotoCount(int n, int max) {
    return '$n من $max صور';
  }

  @override
  String get claimPhotoRemove => 'إزالة الصورة';

  @override
  String claimPhotoAlt(int n) {
    return 'الصورة $n من مطالبتك';
  }

  @override
  String get claimPhotoFailed => 'تعذّر عرض هذه الصورة.';

  @override
  String get claimPhotoClose => 'إغلاق الصورة';

  @override
  String get claimErrPhotos =>
      'يرجى إضافة صورة واضحة واحدة على الأقل (JPEG أو PNG أو WebP، حتى 5 صور، كل صورة أقل من 8 ميغابايت).';

  @override
  String get claimErrPhotoType => 'يجب أن تكون الصور بصيغة JPEG أو PNG أو WebP.';

  @override
  String get claimErrPhotoSize => 'يجب أن يكون حجم كل صورة أقل من 8 ميغابايت.';

  @override
  String get claimErrPhotoCount => 'يمكنك إضافة حتى 5 صور.';

  @override
  String get claimErrNote => 'يرجى ألا تتجاوز رسالتك 500 حرف.';

  @override
  String get claimErrLocked =>
      'راجع فريقنا هذه المطالبة بالفعل، فلم يعد بالإمكان تعديلها. تواصل معنا إن كان هناك ما يجب إضافته.';

  @override
  String get claimStepReceived => 'وصلتنا المطالبة';

  @override
  String get claimStepUnderReview => 'قيد المراجعة';

  @override
  String get claimStepDecision => 'القرار';

  @override
  String get claimStepApproved => 'تمت الموافقة';

  @override
  String get claimStepRejected => 'لم تتم الموافقة';

  @override
  String get claimStepHandover => 'كيف تعود القطعة';

  @override
  String get claimStepPickup => 'تم ترتيب الاستلام';

  @override
  String get claimStepBranch => 'أحضرها إلى الفرع';

  @override
  String claimStepBranchDetail(String branch) {
    return 'يرجى إحضار القطعة إلى $branch.';
  }

  @override
  String get claimStepItemReceived => 'استلمنا القطعة';

  @override
  String get claimStepRefunded => 'تم الاسترداد';

  @override
  String claimStepRefundDone(String amount, String how) {
    return 'تم رد $amount $how.';
  }

  @override
  String claimStepRefundWait(String amount, String how) {
    return 'مبلغ $amount في طريقه إليك $how.';
  }

  @override
  String get claimStepCancelled => 'ألغيتَ هذه المطالبة';

  @override
  String get claimStepOther => 'تحديث';

  @override
  String get claimRefundOriginal => 'إلى وسيلة الدفع الأصلية';

  @override
  String get claimRefundCash => 'نقداً';

  @override
  String get claimRefundBank => 'بتحويل بنكي';

  @override
  String get claimRefundOther => 'إليك';

  @override
  String claimTitle(String number) {
    return 'المطالبة $number';
  }

  @override
  String claimSentOn(String date) {
    return 'أُرسلت في $date';
  }

  @override
  String get claimTimelineLabel => 'أين وصلت مطالبتك';

  @override
  String get claimAdd => 'أضف صورة أو ملاحظة';

  @override
  String get claimAddHint => 'لم يقرر فريقنا بعد. كل ما تضيفه يصل إليهم فوراً.';

  @override
  String get claimAddSubmit => 'إرسال إلى فريقنا';

  @override
  String get claimAdded => 'تم الإرسال إلى فريقنا.';

  @override
  String get claimCancel => 'إلغاء هذه المطالبة';

  @override
  String get claimCancelConfirm => 'يمكنك إرسال مطالبة جديدة طالما المهلة ما زالت مفتوحة.';

  @override
  String get claimCancelKeep => 'إبقاؤها';

  @override
  String get claimCancelled => 'تم إلغاء المطالبة.';

  @override
  String get claimYourNote => 'رسالتك';

  @override
  String claimWindowUntil(String date) {
    return 'يمكنك الإبلاغ عن مشكلة حتى $date';
  }

  @override
  String get returnStatusUnderReview => 'أحد أعضاء فريقنا يراجع مطالبتك الآن.';

  @override
  String get returnStatusCancelled => 'ألغيتَ هذه المطالبة.';

  @override
  String get substTitle => 'يرجى اختيار البديل';

  @override
  String substAsk(String item, String replacement) {
    return 'لا يتوفر لدينا $item. هل تريد استبداله بـ $replacement؟';
  }

  @override
  String get substPriceSame => 'بالسعر نفسه';

  @override
  String substPriceLess(String amount) {
    return 'أقل بـ $amount';
  }

  @override
  String substPriceLine(String note) {
    return 'السعر: $note. لن تدفع أبداً أكثر مما طلبت.';
  }

  @override
  String get substYouOrdered => 'طلبتَ';

  @override
  String get substReplacement => 'البديل';

  @override
  String substQty(int n) {
    return 'الكمية $n';
  }

  @override
  String substTimeLeft(int n) {
    return 'متبقٍّ نحو $n دقيقة للرد (أثناء ساعات عمل الفرع)';
  }

  @override
  String get substTimeUp => 'انتهى الوقت. نتعامل مع الأمر الآن.';

  @override
  String get substFallbackRemove => 'إن لم يصلنا ردك فسنزيله من طلبك ونرد لك المبلغ.';

  @override
  String get substFallbackKeep => 'إن لم يصلنا ردك فسنُبقي البديل دون أي تكلفة إضافية.';

  @override
  String get substAccept => 'قبول البديل';

  @override
  String get substDecline => 'لا، أزيلوه وأعيدوا لي المبلغ';

  @override
  String get substAcceptedToast => 'شكراً لك. سنجهّز البديل.';

  @override
  String get substDeclinedToast => 'تم. أزلناه ونرتّب استرداد المبلغ.';

  @override
  String get substOutcomeAccepted => 'قبلتَ البديل.';

  @override
  String get substOutcomeDeclined => 'رفضتَ البديل. أُزيل الصنف ويُسترد أي مبلغ مدفوع.';

  @override
  String get substOutcomeExpiredRemoved => 'لم يصل رد في الوقت المحدد، فأُزيل الصنف ويُسترد أي مبلغ مدفوع.';

  @override
  String get substOutcomeExpiredKept => 'لم يصل رد في الوقت المحدد، فأبقينا على البديل دون أي تكلفة إضافية.';

  @override
  String get substOutcomeCancelled => 'هذا السؤال مغلق.';

  @override
  String get substErrGone => 'تعذّر العثور على هذا السؤال. يرجى إعادة تحميل الطلب.';

  @override
  String get substErrAnswered => 'سبق أن أجبت بإجابة مختلفة.';

  @override
  String get substErrExpired => 'انتهى وقت الرد فطُبّقت إعدادات المتجر. يعرض الطلب ما حدث.';

  @override
  String get substErrClosed => 'هذا السؤال مغلق: تقدّم الطلب.';

  @override
  String get promiseConfirmDelivery => 'سنؤكد لك موعد التوصيل';

  @override
  String get promiseConfirmPickup => 'سنؤكد لك موعد الاستلام';

  @override
  String get promiseAddressHint => 'الموعد الدقيق يعتمد على عنوانك.';

  @override
  String get assemblyAdd => 'إضافة التركيب والتجهيز';

  @override
  String assemblyFeeEach(String fee) {
    return '+$fee للقطعة';
  }

  @override
  String get assemblyNote => 'يتم عند الباب. لطلبات التوصيل فقط.';

  @override
  String assemblyLineTotal(String amount) {
    return '$amount لهذا المنتج';
  }

  @override
  String get assemblyRow => 'التركيب والتجهيز';

  @override
  String orderAssemblyLine(String amount) {
    return 'التركيب والتجهيز: $amount';
  }

  @override
  String get shareOnWhatsApp => 'مشاركة عبر واتساب';

  @override
  String get shareOtherWays => 'طرق مشاركة أخرى';

  @override
  String get shareProductIntro => 'شاهد هذا المنتج في البحار للمنزل والمعيشة:';

  @override
  String shareProductPrice(String price) {
    return 'السعر: $price';
  }

  @override
  String get shareBasketIntro => 'هذا ما اخترته من البحار للمنزل والمعيشة:';

  @override
  String shareBasketTotal(String total) {
    return 'الإجمالي: $total';
  }

  @override
  String get shareBasketAction => 'إرسال سلتي عبر واتساب';

  @override
  String get shareWhatsAppMissing => 'تعذّر فتح واتساب. اختر طريقة مشاركة أخرى.';

  @override
  String get guestCheckoutNote => 'سلتك محفوظة على هذا الهاتف. تسجّل الدخول أو تنشئ حساباً عند إتمام الطلب.';

  @override
  String get guestChangesTitle => 'تغيّرت سلتك';

  @override
  String guestChangePrice(String name, String from, String to) {
    return 'تغيّر سعر $name من $from إلى $to.';
  }

  @override
  String guestChangeReduced(String name, int count) {
    return 'المتوفر الآن $count فقط من $name، لذلك خُفضت الكمية.';
  }

  @override
  String guestChangeUnavailable(String name) {
    return '$name لم يعد متوفراً.';
  }

  @override
  String guestChangeAssembly(String name) {
    return 'لم تعد خدمة التركيب متاحة لـ $name.';
  }

  @override
  String get slotOfferTitle => 'اختر موعد توصيل جديداً';

  @override
  String get slotOfferIntro => 'تعذّر توصيل طلبك. اختر الموعد المناسب لك وسنوصله فيه.';

  @override
  String slotOfferUntil(String when) {
    return 'يرجى الاختيار قبل $when.';
  }

  @override
  String get slotOfferConfirm => 'تأكيد هذا الموعد';

  @override
  String get slotOfferTaken => 'محجوز';

  @override
  String get slotOfferAllTaken => 'تم حجز هذه المواعيد للتو. سنتصل بك لترتيب موعد جديد.';

  @override
  String get slotOfferExpired => 'انتهت مدة هذا العرض. سنتصل بك لترتيب موعد جديد.';

  @override
  String get slotOfferChosen => 'موعد توصيلك الجديد';

  @override
  String slotOfferChosenToast(String time) {
    return 'شكراً لك. سنوصل طلبك في $time.';
  }

  @override
  String get slotOfferErrGone => 'تعذّر العثور على هذا العرض. يرجى إعادة تحميل الطلب.';

  @override
  String get slotOfferErrChosen => 'تم اختيار موعد جديد لهذا الطلب بالفعل.';

  @override
  String get slotOfferErrClosed => 'رتّب الفرع توصيل طلبك بالفعل.';

  @override
  String get slotOfferErrTaken => 'تم حجز هذا الموعد للتو. يرجى اختيار موعد آخر.';

  @override
  String proofDelivered(String when) {
    return 'تم التسليم في $when';
  }

  @override
  String proofDeliveredBy(String when, String name) {
    return 'تم التسليم في $when · استلمه $name';
  }

  @override
  String get proofPhotoLabel => 'صورة تسليم طلبك';

  @override
  String get proofPhotoFailed => 'تعذّر تحميل الصورة.';

  @override
  String assemblyDoneOn(String when) {
    return 'تم التركيب في $when';
  }

  @override
  String assemblyNotDone(String reason) {
    return 'لم يتم التركيب: $reason. سيتواصل معك الفرع.';
  }

  @override
  String otpSubtitleWhatsApp(String phone) {
    return 'أدخل الرمز المكوّن من 6 أرقام الذي أرسلناه عبر واتساب إلى $phone';
  }

  @override
  String get otpSentByWhatsApp => 'أُرسل عبر واتساب';

  @override
  String get otpSentBySms => 'أُرسل برسالة نصية (SMS)';

  @override
  String get otpSendBySms => 'لم يصلك؟ أرسله برسالة نصية';

  @override
  String get otpSendBySmsInstead => 'أرسل الرمز برسالة نصية بدلاً من ذلك';

  @override
  String get codeSentBySms => 'رمز جديد في الطريق إليك برسالة نصية.';

  @override
  String get otpSendFailed => 'تعذّر إرسال الرمز الآن. يرجى المحاولة بعد قليل.';

  @override
  String get paymentDueTitle => 'أكمل الدفع';

  @override
  String get paymentFailedTitle => 'لم تكتمل عملية الدفع بالبطاقة';

  @override
  String paymentDueBy(String time) {
    return 'يُرجى إتمام الدفع قبل $time لتأكيد طلبك.';
  }

  @override
  String get payOnDeliveryInstead => 'الدفع عند الاستلام بدلًا من ذلك';

  @override
  String get payAtShowroomInstead => 'الدفع في الفرع بدلًا من ذلك';

  @override
  String get payOnDeliveryConfirmTitle => 'الدفع عند الاستلام بدلًا من ذلك؟';

  @override
  String get payAtShowroomConfirmTitle => 'الدفع في الفرع بدلًا من ذلك؟';

  @override
  String payOnDeliveryConfirmBody(String amount) {
    return 'سيتم تأكيد طلبك الآن، وستدفع $amount للسائق عند التوصيل. وسيتم إلغاء أي عملية دفع بالبطاقة لم تكتمل.';
  }

  @override
  String payAtShowroomConfirmBody(String amount) {
    return 'سيتم تأكيد طلبك الآن، وستدفع $amount في الفرع عند استلامه. وسيتم إلغاء أي عملية دفع بالبطاقة لم تكتمل.';
  }

  @override
  String get paymentSwitchOrderTotal => 'إجمالي الطلب';

  @override
  String get payOnDeliverySwitched => 'تم تأكيد طلبك. الدفع عند الاستلام.';

  @override
  String get payAtShowroomSwitched => 'تم تأكيد طلبك. ادفع في الفرع عند استلام طلبك.';

  @override
  String get paymentSwitchPaid => 'تمت عملية الدفع بالبطاقة بنجاح. لا يوجد أي مبلغ آخر مستحق.';

  @override
  String get sharePaymentLink => 'مشاركة رابط الدفع';

  @override
  String paymentLinkHelp(String time) {
    return 'يمكن لأي شخص لديه هذا الرابط دفع قيمة هذا الطلب حتى $time.';
  }

  @override
  String get paymentLinkHelpPlain => 'يمكن لأي شخص لديه هذا الرابط دفع قيمة هذا الطلب.';

  @override
  String get paymentLinkCopied => 'تم نسخ رابط الدفع';

  @override
  String paymentLinkShareSubject(String number) {
    return 'رابط الدفع للطلب $number';
  }

  @override
  String paymentLinkShareText(String number, String amount, String url) {
    return 'إليك رابط الدفع الآمن عبر سداد لطلبي من البحار للمنزل والمعيشة رقم $number ($amount): $url';
  }

  @override
  String paymentLinkShareTextPlain(String number, String url) {
    return 'إليك رابط الدفع الآمن عبر سداد لطلبي من البحار للمنزل والمعيشة رقم $number: $url';
  }

  @override
  String get claimCancelTitle => 'هل تريد إلغاء هذه المطالبة؟';

  @override
  String get signOutBody => 'تبقى طلباتك وبياناتك المحفوظة في حسابك، ويمكنك تسجيل الدخول مجددًا في أي وقت.';

  @override
  String get logoutAllDevicesTitle => 'هل تريد تسجيل الخروج من جميع الأجهزة؟';

  @override
  String get logoutAllDevicesBody => 'سيتم تسجيل خروجك من جميع الهواتف والمتصفحات، بما فيها هذا الجهاز.';

  @override
  String get payFawran => 'تحويل فوران';

  @override
  String get payFawranHint => 'حوّل من تطبيق بنكك، نتأكد من وصول المبلغ ثم نجهّز طلبك.';

  @override
  String paymentReasonFawranMax(String max, String total) {
    return 'التحويل عبر فوران متاح حتى $max. مجموع سلتك $total.';
  }

  @override
  String paymentReasonFawranMin(String min, String total) {
    return 'التحويل عبر فوران متاح ابتداءً من $min. مجموع سلتك $total.';
  }

  @override
  String get paymentReasonFawranOutside => 'التحويل عبر فوران غير متاح لطلب بهذا المبلغ.';

  @override
  String get paymentStatusFawranWaiting => 'بانتظار تحويلك';

  @override
  String get paymentStatusFawranVerifying => 'بانتظار التحقق';

  @override
  String get paymentStatusFawranRejected => 'لم يتم تأكيد التحويل';

  @override
  String get paymentStatusFawranExpired => 'لم يُدفع في الوقت المحدد';

  @override
  String get fawranScreenTitle => 'الدفع عبر فوران';

  @override
  String get fawranAmountLabel => 'المبلغ المطلوب تحويله';

  @override
  String get fawranExactAmount => 'حوّل هذا المبلغ بالضبط لنتمكن من مطابقته بسرعة.';

  @override
  String get fawranTimeLeft => 'الوقت المتبقي للتحويل';

  @override
  String fawranDueBy(String time) {
    return 'حوّل المبلغ وأبلغنا قبل $time، وبعدها يُلغى الطلب وتعود المنتجات إلى الرفوف.';
  }

  @override
  String fawranHoursMinutes(String hours, String minutes) {
    return '$hours س $minutes د';
  }

  @override
  String get fawranTimeUp => 'انتهى وقت الإبلاغ عن هذا التحويل';

  @override
  String get fawranTimeUpBody => 'إذا كنت قد حوّلت المبلغ، يُرجى التواصل معنا وسنتابع الأمر.';

  @override
  String get fawranStepsTitle => 'طريقة الدفع';

  @override
  String get fawranStep1 => 'افتح تطبيق بنكك واختر «فوران».';

  @override
  String get fawranStep2 => 'حوّل المبلغ نفسه إلى الحساب أدناه.';

  @override
  String get fawranStep3 => 'اكتب رقم طلبك في ملاحظة التحويل، ثم اضغط «تم التحويل».';

  @override
  String get fawranPayToTitle => 'حوّل إلى';

  @override
  String get fawranMobileLabel => 'رقم الجوال المسجّل في فوران';

  @override
  String get fawranIbanLabel => 'رقم الآيبان (IBAN)';

  @override
  String get fawranAccountNameLabel => 'اسم الحساب';

  @override
  String get fawranBankLabel => 'البنك';

  @override
  String get fawranAnyOneOfThese => 'استخدم أيًّا مما يلي:';

  @override
  String get fawranInYourBankApp => 'في تطبيق البنك:';

  @override
  String fawranCopyValue(String label) {
    return 'نسخ $label';
  }

  @override
  String fawranCopiedValue(String label) {
    return 'تم نسخ $label';
  }

  @override
  String get fawranReferenceTitle => 'مرجع الطلب';

  @override
  String get fawranReferenceHint => 'اكتبه في ملاحظة التحويل لنجد تحويلك بسرعة.';

  @override
  String get fawranSentIt => 'تم التحويل';

  @override
  String get fawranSendAgain => 'أرسل التفاصيل مرة أخرى';

  @override
  String get fawranNoPayTo => 'تفاصيل الحساب غير متاحة الآن. اسحب للأسفل للتحديث أو تواصل معنا.';

  @override
  String fawranRejectedBody(String time) {
    return 'لم نتمكن من تأكيد تحويلك. راجع التفاصيل وأرسلها مرة أخرى قبل $time، أو اختر طريقة دفع أخرى.';
  }

  @override
  String get fawranRejectedBodyNoTime =>
      'لم نتمكن من تأكيد تحويلك. راجع التفاصيل وأرسلها مرة أخرى، أو اختر طريقة دفع أخرى.';

  @override
  String fawranReasonLabel(String reason) {
    return 'السبب: $reason';
  }

  @override
  String fawranReviewNote(String note) {
    return 'ملاحظة من الفرع: $note';
  }

  @override
  String get fawranVerifyingTitle => 'نتحقق من تحويلك الآن';

  @override
  String get fawranVerifyingBody =>
      'يتأكد فريقنا من وصول المبلغ، ويستغرق ذلك عادةً دقائق قليلة خلال ساعات عمل الفرع. سنُعلمك فور التأكيد، ويمكنك مغادرة هذه الشاشة.';

  @override
  String fawranReportedAt(String time) {
    return 'تم الإبلاغ $time';
  }

  @override
  String get fawranStageSent => 'تم التحويل';

  @override
  String get fawranStageChecking => 'قيد التحقق';

  @override
  String get fawranStageConfirmed => 'تأكيد الطلب';

  @override
  String get fawranLiveUpdates => 'تتحدّث هذه الصفحة تلقائيًا.';

  @override
  String get fawranVerifiedTitle => 'تم تأكيد الدفع';

  @override
  String get fawranVerifiedBody => 'شكرًا لك! وصل تحويلك ونجهّز طلبك الآن.';

  @override
  String get fawranExpiredTitle => 'انتهى وقت الدفع';

  @override
  String get fawranExpiredBody =>
      'لم تصلنا تفاصيل التحويل في الوقت المحدد، لذا أُلغي الطلب وعادت المنتجات إلى الرفوف. إذا كنت قد حوّلت المبلغ، تواصل معنا وسنتابع الأمر.';

  @override
  String get fawranNotFawranTitle => 'لم يعد هذا الطلب مدفوعًا عبر فوران';

  @override
  String get fawranUnknownBody => 'افتح الطلب لمعرفة حالته.';

  @override
  String get fawranViewOrder => 'عرض الطلب';

  @override
  String get fawranCardWaitingTitle => 'أرسل تحويل فوران';

  @override
  String fawranCardWaitingBody(String amount, String time) {
    return 'حوّل $amount وأبلغنا قبل $time.';
  }

  @override
  String fawranCardWaitingBodyNoTime(String amount) {
    return 'حوّل $amount من تطبيق بنكك، ثم أبلغنا.';
  }

  @override
  String get fawranCardOpen => 'ادفع عبر فوران';

  @override
  String get fawranCardDetails => 'عرض تفاصيل التحويل';

  @override
  String get fawranCardVerifyingBody => 'سنُعلمك فور تأكيد الفرع.';

  @override
  String get fawranOtherWays => 'تفضّل طريقة دفع أخرى؟';

  @override
  String get fawranReportTitle => 'أخبرنا عن تحويلك';

  @override
  String get fawranReportIntro => 'تساعد هذه التفاصيل الفرع على إيجاد تحويلك في الحساب البنكي.';

  @override
  String get fawranSenderName => 'اسم صاحب الحساب المحوِّل';

  @override
  String get fawranAccountHint => 'آخر ٤ أرقام من حسابك';

  @override
  String get fawranAccountHintHelp => 'من رقم الجوال أو الآيبان الذي حوّلت منه.';

  @override
  String get fawranAmountSent => 'المبلغ المحوَّل';

  @override
  String fawranAmountDiffers(String amount) {
    return 'يختلف هذا عن إجمالي الطلب $amount. تأكد منه قبل الإرسال.';
  }

  @override
  String get fawranSenderBank => 'بنكك (اختياري)';

  @override
  String get fawranBankReference => 'مرجع التحويل (اختياري)';

  @override
  String get fawranBankReferenceHelp => 'رقم المرجع الظاهر في تطبيق بنكك.';

  @override
  String get fawranSentAt => 'وقت التحويل (اختياري)';

  @override
  String get fawranSentAtPick => 'اختر الوقت';

  @override
  String get fawranClear => 'مسح';

  @override
  String get fawranReceipt => 'صورة إيصال التحويل';

  @override
  String get fawranReceiptRequired => 'مطلوبة: لقطة شاشة لتأكيد التحويل في تطبيق بنكك.';

  @override
  String get fawranReceiptOptional => 'اختيارية: لقطة الشاشة تُسرّع عملية التحقق.';

  @override
  String get fawranReceiptCamera => 'التقاط صورة';

  @override
  String get fawranReceiptGallery => 'اختيار لقطة شاشة';

  @override
  String get fawranReceiptReplace => 'استبدال';

  @override
  String get fawranReceiptRemove => 'إزالة';

  @override
  String get fawranReceiptMissing => 'أضف صورة الإيصال للمتابعة.';

  @override
  String get fawranReceiptTooBig => 'حجم هذه الصورة أكبر من ٨ ميغابايت. يُرجى اختيار صورة أصغر.';

  @override
  String get fawranReceiptWrongType => 'يُرجى اختيار صورة بصيغة JPG أو PNG أو WebP.';

  @override
  String get fawranSubmit => 'إرسال للتحقق';

  @override
  String get fawranSubmitted => 'شكرًا لك! نتحقق من تحويلك الآن.';

  @override
  String get fawranNameError => 'أدخل اسم صاحب الحساب (حرفان على الأقل).';

  @override
  String get fawranHintError => 'أدخل ٤ أرقام بالضبط.';

  @override
  String get fawranAmountError => 'أدخل المبلغ الذي حوّلته.';

  @override
  String get fawranReferenceError => 'استخدم الحروف والأرقام والشرطات فقط.';

  @override
  String get fawranSentAtFuture => 'هذا الوقت لم يأتِ بعد. اختر وقت التحويل.';

  @override
  String get fawranCheckFields => 'يُرجى مراجعة التفاصيل المحددة.';

  @override
  String get fawranReportNotAllowed => 'لدينا تفاصيل تحويلك بالفعل، أو لم يعد هذا الطلب يقبلها.';

  @override
  String get fawranReportWindowPassed =>
      'انتهى وقت الإبلاغ عن هذا التحويل. إذا كنت قد حوّلت المبلغ، يُرجى التواصل معنا.';

  @override
  String get fawranTooManyTries => 'حاولت عدة مرات. يُرجى الانتظار قليلًا ثم المحاولة مجددًا.';

  @override
  String get fawranOfflineKept => 'أنت غير متصل. تفاصيلك محفوظة هنا، حاول مجددًا عند عودة الاتصال.';

  @override
  String get fawranYouSent => 'ما أرسلته';

  @override
  String get fawranSentFrom => 'من';

  @override
  String get fawranSentReference => 'مرجع البنك';

  @override
  String get fawranSentTime => 'وقت الإرسال';

  @override
  String get fawranReceiptAttached => 'الإيصال مرفق';

  @override
  String fawranTooManyTriesIn(int minutes) {
    return 'لقد حاولت عدة مرات. يُرجى المحاولة مرة أخرى بعد $minutes د.';
  }

  @override
  String get walletTitle => 'محفظة البحار';

  @override
  String get walletLead =>
      'تصلك المبالغ المستردة والمكافآت هنا فوراً. استخدم رصيدك عند إتمام الطلب: يُخصم منه أولاً، والباقي بطريقة الدفع التي تفضّلها.';

  @override
  String walletExpiry(int days) {
    String _temp0 = intl.Intl.pluralLogic(
      days,
      locale: localeName,
      other: 'يبقى الرصيد صالحاً $days يوم من تاريخ إضافته.',
      many: 'يبقى الرصيد صالحاً $days يوماً من تاريخ إضافته.',
      few: 'يبقى الرصيد صالحاً $days أيام من تاريخ إضافته.',
      two: 'يبقى الرصيد صالحاً يومين من تاريخ إضافته.',
      one: 'يبقى الرصيد صالحاً يوماً واحداً من تاريخ إضافته.',
    );
    return '$_temp0';
  }

  @override
  String walletExpiryNext(int days, String date) {
    String _temp0 = intl.Intl.pluralLogic(
      days,
      locale: localeName,
      other: 'يبقى الرصيد صالحاً $days يوم، وأقرب مبلغ ينتهي في $date.',
      many: 'يبقى الرصيد صالحاً $days يوماً، وأقرب مبلغ ينتهي في $date.',
      few: 'يبقى الرصيد صالحاً $days أيام، وأقرب مبلغ ينتهي في $date.',
      two: 'يبقى الرصيد صالحاً يومين، وأقرب مبلغ ينتهي في $date.',
      one: 'يبقى الرصيد صالحاً يوماً واحداً، وأقرب مبلغ ينتهي في $date.',
    );
    return '$_temp0';
  }

  @override
  String walletUsableUntil(String date) {
    return 'صالح حتى $date';
  }

  @override
  String get walletHowRefunds => 'استرداد أسرع';

  @override
  String get walletHowRefundsBody =>
      'المبالغ المستردة عن طلب ملغى أو منتج مُرجع قد تصل إلى محفظتك مباشرة، دون انتظار البنك.';

  @override
  String get walletHowPay => 'ادفع جزءاً أو كل المبلغ';

  @override
  String get walletHowPayBody =>
      'فعّل «استخدام رصيد المحفظة» عند إتمام الطلب. إن غطّى الرصيد الطلب فقد انتهيت، وإلا ادفع الباقي كما تحب.';

  @override
  String get walletHowRewards => 'مكافآت';

  @override
  String get walletHowRewardsBody => 'تُضاف هنا أيضاً أرصدة الشكر ومكافآت دعوة الأصدقاء.';

  @override
  String get walletHistory => 'حركة المحفظة';

  @override
  String get walletNoHistory => 'لا توجد حركة بعد. ستظهر هنا المبالغ المستردة والمكافآت.';

  @override
  String walletBalanceAfter(String balance) {
    return 'الرصيد $balance';
  }

  @override
  String get walletOffTitle => 'المحفظة غير متاحة حالياً';

  @override
  String get walletOffBody => 'رصيدك في أمان معنا، وسيظهر هنا من جديد فور عودة المحفظة.';

  @override
  String get walletSourceRefund => 'مبلغ مسترد';

  @override
  String get walletSourceOrderPayment => 'دفعة لطلب';

  @override
  String get walletSourceOrderReversal => 'مبلغ أُعيد من طلب';

  @override
  String get walletSourceReferral => 'مكافأة دعوة صديق';

  @override
  String get walletSourceGoodwill => 'هدية شكر من البحار';

  @override
  String get walletSourceCorrection => 'تصحيح الرصيد';

  @override
  String get walletSourceExpiry => 'انتهاء صلاحية الرصيد';

  @override
  String get walletSourceFawranOverpayment => 'مبلغ زائد من تحويل فوران';

  @override
  String walletCheckoutUse(String balance) {
    return 'استخدام رصيد المحفظة ($balance)';
  }

  @override
  String walletCheckoutHint(String balance) {
    return 'لديك $balance في محفظة البحار.';
  }

  @override
  String get walletCheckoutCoversAll => 'رصيد محفظتك يغطي الطلب بالكامل، ولا يتبقى عليك شيء.';

  @override
  String walletCheckoutPartial(String applied, String due) {
    return '$applied من محفظتك، ويتبقى $due تدفعه بالطريقة أدناه.';
  }

  @override
  String get walletPaidFrom => 'من محفظتك';

  @override
  String get walletLeftToPay => 'المتبقي للدفع';

  @override
  String get paymentReasonCodRestricted =>
      'الدفع عند الاستلام متوقف على حسابك حالياً. يسعدنا أن تدفع بالبطاقة أو بتحويل فوران، أو تستلم طلبك من الفرع.';

  @override
  String paymentReasonCodFirstOrderMax(String max) {
    return 'الدفع عند الاستلام متاح حتى $max للطلب الأول. ويسعدنا الدفع بالبطاقة أو بتحويل فوران أو الاستلام من الفرع.';
  }

  @override
  String get paymentReasonCodFirstOrderLimit =>
      'لطلبك الأول بهذا المبلغ، نرجو الدفع بالبطاقة أو بتحويل فوران، أو الاستلام من الفرع.';

  @override
  String inviteStep3Window(int days) {
    String _temp0 = intl.Intl.pluralLogic(
      days,
      locale: localeName,
      other: 'بعد توصيل الطلب ومرور $days يوم، تصلك مكافأتك.',
      many: 'بعد توصيل الطلب ومرور $days يوماً، تصلك مكافأتك.',
      few: 'بعد توصيل الطلب ومرور $days أيام، تصلك مكافأتك.',
      two: 'بعد توصيل الطلب ومرور يومين، تصلك مكافأتك.',
      one: 'بعد توصيل الطلب ومرور يوم واحد، تصلك مكافأتك.',
    );
    return '$_temp0';
  }

  @override
  String get inviteRewardToWallet => 'المكافآت المالية تُضاف مباشرة إلى محفظة البحار.';

  @override
  String get inviteRewardToPoints => 'تُضاف المكافآت إلى نقاط مكافآتك.';

  @override
  String get inviteRewardToCoupon => 'تصلك المكافآت ككوبون خاص بك.';

  @override
  String get inviteFairPlay =>
      'الدعوات للعملاء الجدد برقم هاتف خاص بهم. ولا تُصرف مكافأة عن طلب أُلغي أو استُرد مبلغه.';

  @override
  String get inviteWelcomeTitle => 'هدية الترحيب';

  @override
  String get inviteWelcomeBody => 'استخدم هذا الكوبون في طلبك الأول.';

  @override
  String inviteRewardExpected(String date) {
    return 'المكافأة متوقعة في $date';
  }

  @override
  String get inviteStatusOrdered => 'طلب';

  @override
  String get inviteOrdered => 'طلبوا';

  @override
  String get inviteSms => 'رسالة نصية';

  @override
  String get kitsEyebrow => 'باقات جاهزة';

  @override
  String get kitsHomeTitle => 'باقات جاهزة، أوفر معًا';

  @override
  String get kitsTitle => 'الباقات الجاهزة';

  @override
  String get kitsSubtitle => 'مجموعات مختارة بعناية من مستلزمات المنزل بسعر واحد أوفر، تصلكم كاملة من فرع واحد.';

  @override
  String get kitsSeeAll => 'كل الباقات';

  @override
  String get kitsProductTitle => 'وفّر أكثر مع باقة';

  @override
  String get kitsCategoryTitle => 'باقات لهذا القسم';

  @override
  String kitItemsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count قطعة',
      many: '$count قطعة',
      few: '$count قطع',
      two: 'قطعتان',
      one: 'قطعة واحدة',
    );
    return '$_temp0';
  }

  @override
  String kitSavePercent(int percent) {
    return 'وفّر $percent%';
  }

  @override
  String kitSaveMoney(String amount) {
    return 'وفّر $amount';
  }

  @override
  String kitInsteadOf(String amount) {
    return 'بدلًا من $amount';
  }

  @override
  String get kitAdd => 'أضف الباقة';

  @override
  String get kitAdded => 'أُضيفت الباقة إلى سلتك';

  @override
  String get kitSoldOut => 'غير متوفرة في فرعكم حاليًا';

  @override
  String get kitLimitReached => 'وصلتم إلى الحد المسموح من هذه الباقة';

  @override
  String kitLimitPerCustomer(int count) {
    return 'حتى $count لكل عميل';
  }

  @override
  String get kitInside => 'محتويات الباقة';

  @override
  String kitEnds(String date) {
    return 'ينتهي العرض $date';
  }

  @override
  String get kitSignIn => 'سجّلوا الدخول لإضافة الباقة إلى سلتكم.';

  @override
  String get kitCartLabel => 'باقة';

  @override
  String kitCartSaving(String amount) {
    return 'توفّرون $amount';
  }

  @override
  String get kitIssueUnavailable => 'هذه الباقة لم تعد متوفرة. يرجى إزالتها.';

  @override
  String get kitIssueLimit => 'العدد أكبر من المسموح لهذه الباقة. يرجى تقليله.';

  @override
  String get kitIssueStock => 'الكمية المتوفرة لا تكفي لهذا العدد. يرجى تقليله.';

  @override
  String get kitPriceChanged => 'تغيّر سعر هذه الباقة منذ أضفتموها.';

  @override
  String get kitRemove => 'إزالة الباقة';

  @override
  String get kitNotFound => 'هذه الباقة لم تعد متوفرة';

  @override
  String get kitsEmpty => 'لا توجد باقات حاليًا';

  @override
  String get kitsEmptyMessage => 'نضيف باقات جديدة باستمرار. تصفحوا المتجر في الأثناء.';

  @override
  String kitOrderLabel(String name) {
    return 'باقة: $name';
  }

  @override
  String kitOrderSaved(String amount) {
    return 'وفّرتم $amount';
  }

  @override
  String get kitSavingsRow => 'الباقات';

  @override
  String get kitQuantity => 'عدد الباقات';

  @override
  String get rateTitle => 'كيف كانت تجربتكم مع الطلب؟';

  @override
  String get rateSubtitle => 'رأيكم يساعدنا على خدمتكم بشكل أفضل.';

  @override
  String get rateOrder => 'طلبكم';

  @override
  String rateDriver(String name) {
    return 'السائق $name';
  }

  @override
  String rateStars(int count) {
    return '$count من 5';
  }

  @override
  String get rateWord1 => 'سيئ جدًا';

  @override
  String get rateWord2 => 'سيئ';

  @override
  String get rateWord3 => 'مقبول';

  @override
  String get rateWord4 => 'جيد';

  @override
  String get rateWord5 => 'ممتاز';

  @override
  String get rateComment => 'هل تودّون إضافة شيء؟ (اختياري)';

  @override
  String get rateDriverComment => 'كلمة للسائق (اختياري)';

  @override
  String get rateSend => 'أرسل تقييمي';

  @override
  String get rateThanks => 'شكرًا لتقييمكم';

  @override
  String get rateThanksLow => 'نعتذر لأن التجربة لم تكن كما تستحقون. سيراجع فريقنا الأمر وقد يتواصل معكم.';

  @override
  String get rateThanksText => 'نقرأ كل تقييم، فهو يساعدنا على تقديم أفضل خدمة.';

  @override
  String get rateProducts => 'قيّموا ما اشتريتم';

  @override
  String get rateProductsText => 'كلمات قليلة منكم تساعد غيركم على الاختيار.';

  @override
  String get rateReview => 'اكتبوا مراجعة';

  @override
  String get rateReviewed => 'تمت المراجعة';

  @override
  String rateUntil(String date) {
    return 'يمكنكم تقييم هذا الطلب حتى $date';
  }

  @override
  String get ratePick => 'اختاروا عدد النجوم أولًا';

  @override
  String get alertFromWishlist => 'من قائمة المفضلة';

  @override
  String get alertsStopAll => 'إيقاف كل التنبيهات';

  @override
  String get alertsStopAllConfirm => 'هل تودّون إيقاف كل التنبيهات؟ سنتوقف أيضًا عن متابعة أسعار منتجات مفضلتكم.';

  @override
  String get alertsStopAllYes => 'نعم، أوقفها كلها';

  @override
  String get alertsStoppedAll => 'أُوقفت كل التنبيهات';

  @override
  String get alertsCalmNote => 'نرسل لكم رسالة واحدة في اليوم كحد أقصى عن تنبيهاتكم.';

  @override
  String get listSeparator => '، ';

  @override
  String get repeatTitle => 'الطلبات المتكررة';

  @override
  String get repeatBadge => 'متكرر';

  @override
  String get repeatIntro =>
      'مستلزمات بيتك تصلك في الموعد الذي يناسبك وبأسعار اليوم، ويمكنك التخطي أو الإيقاف أو التعديل متى شئت.';

  @override
  String repeatIntroSaving(String percent) {
    return 'مستلزمات بيتك تصلك في الموعد الذي يناسبك وبأسعار اليوم، مع خصم $percent% على كل طلب متكرر. ويمكنك التخطي أو الإيقاف أو التعديل متى شئت.';
  }

  @override
  String get repeatOff => 'الطلبات المتكررة غير متاحة حالياً، ويمكنك إعادة الطلب من أي طلب سابق.';

  @override
  String get repeatNone => 'لا توجد طلبات متكررة بعد';

  @override
  String get repeatNoneText => 'افتح أي طلب سابق أو سلتك واضغط «كرّر هذا الطلب» ليصلك كل بضعة أسابيع.';

  @override
  String get repeatThis => 'كرّر هذا الطلب';

  @override
  String get repeatFromCart => 'اجعله طلباً متكرراً';

  @override
  String get repeatSetupTitle => 'إعداد طلب متكرر';

  @override
  String get repeatEditTitle => 'تعديل الطلب المتكرر';

  @override
  String get repeatSetupText => 'نرسل الطلب نيابةً عنك في كل موعد بأسعار ذلك اليوم، ونذكّرك مساء اليوم السابق.';

  @override
  String repeatSetupTextSaving(String percent) {
    return 'نرسل الطلب نيابةً عنك في كل موعد بأسعار ذلك اليوم مع خصم $percent%، ونذكّرك مساء اليوم السابق.';
  }

  @override
  String repeatSkippedItems(String names) {
    return 'لم تعد هذه المنتجات متوفرة، لذا استبعدناها: $names';
  }

  @override
  String get repeatItems => 'المنتجات';

  @override
  String get repeatItemUnavailable => 'غير متوفر حالياً. إن بقي كذلك يوم الطلب، نرسل الباقي ونُعلمك.';

  @override
  String get repeatRemoveItem => 'إزالة';

  @override
  String get repeatHowOften => 'كل كم';

  @override
  String get repeatEveryWeek => 'كل أسبوع';

  @override
  String repeatEveryNWeeks(int weeks) {
    return 'كل $weeks أسابيع';
  }

  @override
  String get repeatFirstDate => 'أول توصيل';

  @override
  String get repeatNextDate => 'التوصيل القادم';

  @override
  String repeatThenOn(String dates) {
    return 'ثم: $dates';
  }

  @override
  String repeatWhenNote(String reminder, String place) {
    return 'نذكّرك في اليوم السابق الساعة $reminder، ونرسل الطلب الساعة $place يوم الموعد.';
  }

  @override
  String get repeatWhere => 'توصيل أو استلام';

  @override
  String get repeatDelivery => 'توصيل';

  @override
  String get repeatPickup => 'استلام';

  @override
  String get repeatAddress => 'عنوان التوصيل';

  @override
  String get repeatChooseAddress => 'اختر العنوان';

  @override
  String get repeatBranch => 'فرع الاستلام';

  @override
  String get repeatChooseBranch => 'اختر الفرع';

  @override
  String get repeatWindow => 'الوقت المفضّل';

  @override
  String get repeatWindowAny => 'أي وقت';

  @override
  String get repeatWindowMorning => 'صباحاً';

  @override
  String get repeatWindowAfternoon => 'ظهراً';

  @override
  String get repeatWindowEvening => 'مساءً';

  @override
  String get repeatPayment => 'طريقة الدفع';

  @override
  String get repeatMethodSadad => 'بطاقة (سداد)';

  @override
  String get repeatMethodCod => 'الدفع عند الاستلام';

  @override
  String get repeatMethodPayAtPickup => 'الدفع في الفرع';

  @override
  String get repeatMethodFawran => 'تحويل فوران';

  @override
  String get repeatMethodNoteSadad => 'نرسل لك رابط دفع آمناً عند إرسال كل طلب.';

  @override
  String get repeatMethodNoteCod => 'تدفع للسائق عند وصول الطلب.';

  @override
  String get repeatMethodNotePayAtPickup => 'تدفع في الفرع عند الاستلام.';

  @override
  String get repeatMethodNoteFawran => 'تحوّل المبلغ بعد إرسال كل طلب، ونتحقق منه قبل خروج الطلب.';

  @override
  String get repeatNoPayment => 'تظهر طرق الدفع بعد تحديد المنتجات والعنوان.';

  @override
  String get repeatEstimate => 'التقدير بأسعار اليوم';

  @override
  String repeatSavingLine(String percent) {
    return 'خصم الطلب المتكرر ($percent%)';
  }

  @override
  String get repeatOtherSavings => 'خصومات أخرى';

  @override
  String get repeatDeliveryFee => 'التوصيل';

  @override
  String get repeatFree => 'مجاني';

  @override
  String get repeatEachOrder => 'كل طلب';

  @override
  String get repeatPricesNote => 'كل طلب بأسعار يومه، وإذا تغيّر المجموع بشكل ملحوظ نُعلمك في التذكير.';

  @override
  String get repeatStart => 'ابدأ الطلب المتكرر';

  @override
  String get repeatSave => 'حفظ التعديلات';

  @override
  String get repeatCreated => 'تم إعداد طلبك المتكرر، وسنذكّرك قبل موعده بيوم.';

  @override
  String get repeatSaved => 'تم حفظ التعديلات.';

  @override
  String get repeatErrNoItems => 'يُرجى إبقاء منتج واحد على الأقل.';

  @override
  String get repeatErrAddress => 'يُرجى اختيار عنوان التوصيل.';

  @override
  String get repeatErrBranch => 'يُرجى اختيار فرع الاستلام.';

  @override
  String get repeatErrPayment => 'يُرجى اختيار طريقة الدفع.';

  @override
  String get repeatErrDate => 'يُرجى اختيار تاريخ ابتداءً من الغد.';

  @override
  String repeatNextOn(String date) {
    return 'الموعد القادم: $date';
  }

  @override
  String get repeatPausedText => 'موقوف مؤقتاً، ولن نرسل أي طلب حتى تستأنفه.';

  @override
  String get repeatAboutEach => 'تقريباً لكل طلب';

  @override
  String repeatYouSave(String amount, String percent) {
    return 'توفّر $amount ($percent%)';
  }

  @override
  String repeatPickupAt(String branch) {
    return 'استلام من $branch';
  }

  @override
  String get repeatActionEdit => 'تعديل';

  @override
  String get repeatActionSkip => 'تخطَّ الموعد القادم';

  @override
  String get repeatActionPause => 'إيقاف مؤقت';

  @override
  String get repeatActionResume => 'استئناف';

  @override
  String get repeatActionCancel => 'إلغاء';

  @override
  String repeatDoneSkip(String date) {
    return 'تم التخطي، والطلب القادم يوم $date.';
  }

  @override
  String get repeatDonePause => 'تم الإيقاف المؤقت، ويمكنك الاستئناف متى شئت.';

  @override
  String repeatDoneResume(String date) {
    return 'أهلاً بعودتك، والطلب القادم يوم $date.';
  }

  @override
  String get repeatDoneCancel => 'تم إلغاء الطلب المتكرر.';

  @override
  String get repeatCancelTitle => 'هل تريد إلغاء هذا الطلب المتكرر؟';

  @override
  String get repeatCancelBody => 'لن نرسل منه أي طلب بعد الآن، ولن تتأثر الطلبات التي أُرسلت سابقاً.';

  @override
  String get repeatCancelConfirm => 'نعم، ألغِه';

  @override
  String get repeatKeep => 'إبقاؤه';

  @override
  String get repeatHistory => 'المواعيد السابقة';

  @override
  String get repeatHistoryNone => 'لا شيء بعد، وسيظهر هنا أول طلب.';

  @override
  String repeatLeftOut(String names) {
    return 'لم يُضَف: $names';
  }

  @override
  String get lowTitle => 'قرب يخلص؟';

  @override
  String get lowIntro => 'بحسب عادتك في الشراء، قد تكون هذه المنتجات على وشك النفاد. اختر ما تحتاجه ونضيفه إلى سلتك.';

  @override
  String get lowOff => 'هذه التذكيرات غير متاحة حالياً.';

  @override
  String get lowNone => 'لا شيء على وشك النفاد';

  @override
  String get lowNoneText => 'عندما يقترب نفاد منتج تشتريه بانتظام، ستجده هنا.';

  @override
  String get lowAllMuted => 'تذكيرات «قرب يخلص؟» متوقفة لديك.';

  @override
  String get lowTurnOn => 'تفعيلها';

  @override
  String get lowOverdue => 'على الأرجح نفد';

  @override
  String get lowDueToday => 'على الأرجح ينفد اليوم';

  @override
  String get lowDueTomorrow => 'على الأرجح ينفد غداً';

  @override
  String lowDueIn(int days) {
    return 'على الأرجح ينفد خلال $days أيام';
  }

  @override
  String lowBasisLearned(int days) {
    return 'تشتريه عادةً كل $days يوماً';
  }

  @override
  String lowBasisTypical(int days) {
    return 'يُعاد طلبه عادةً بعد نحو $days يوماً';
  }

  @override
  String get lowMuteOne => 'لا تذكّرني به';

  @override
  String lowMuted(String name) {
    return 'لن نذكّرك بـ$name مرة أخرى.';
  }

  @override
  String lowReorder(int count) {
    return 'أضف $count إلى السلة';
  }

  @override
  String get lowMakeRepeat => 'اجعله طلباً متكرراً';

  @override
  String lowAddedAll(int count) {
    return 'أضفنا $count إلى سلتك.';
  }

  @override
  String lowAddedSome(int count, String names) {
    return 'أضفنا $count إلى سلتك. غير متوفر حالياً: $names';
  }

  @override
  String get lowAddedNone => 'هذه المنتجات غير متوفرة حالياً، يُرجى المحاولة لاحقاً.';

  @override
  String get lowSettingsTitle => 'تذكيرات «قرب يخلص؟»';

  @override
  String get lowSettingsText => 'تذكير لطيف واحد في الأسبوع كحد أقصى، ولا نرسله ليلاً أبداً.';

  @override
  String get lowMutedTitle => 'طلبت ألّا نذكّرك بـ:';

  @override
  String get lowUnmute => 'ذكّرني مجدداً';

  @override
  String get accountCompany => 'حساب الشركة';

  @override
  String get companyOffTitle => 'حسابات الشركات غير متاحة بعد';

  @override
  String get companyOffText => 'تشترون لنشاط تجاري؟ ستظهر هذه الخدمة هنا فور إطلاقها.';

  @override
  String get companyEyebrow => 'حساب الشركة';

  @override
  String get companyIntroTitle => 'اشتروا لشركتكم بطريقة أذكى';

  @override
  String get companyIntroText =>
      'افتحوا حساب شركة لمكتبكم أو فندقكم أو عيادتكم أو فريقكم. يطلب زملاؤكم تحت حساب واحد، وتحمل كل فاتورة بيانات شركتكم، وتُحدَّد أسعاركم لكم.';

  @override
  String get companyPerkPrices => 'أسعار الشركة';

  @override
  String get companyPerkPricesText => 'تظهر أسعاركم المتفق عليها في المتجر وعند الدفع.';

  @override
  String get companyPerkTeam => 'فريقكم بالكامل';

  @override
  String get companyPerkTeamText => 'ادعوا زملاءكم برقم الهاتف واختاروا من يدير الحساب.';

  @override
  String get companyPerkInvoices => 'فواتير رسمية';

  @override
  String get companyPerkInvoicesText => 'اسم شركتكم ورقم السجل التجاري ورقم أمر الشراء على كل فاتورة.';

  @override
  String get companyPerkAccount => 'الدفع على الحساب';

  @override
  String get companyPerkAccountText => 'يمكن للشركات المعتمدة الطلب الآن والسداد من كشف حساب شهري.';

  @override
  String get companyOptional => 'اختياري';

  @override
  String get companyApplyTitle => 'قدّموا طلب حساب شركة';

  @override
  String get companyApplyTitleChanges => 'حدّثوا طلبكم';

  @override
  String get companyApplyText => 'يستغرق دقيقتين. يراجع فريقنا كل طلب بعناية.';

  @override
  String get companyApplyReviewNote => 'سنبلغكم بالنتيجة عبر إشعار.';

  @override
  String get companyApplySend => 'إرسال الطلب';

  @override
  String get companyApplyResend => 'إرسال التحديث';

  @override
  String get companyApplySent => 'شكرًا لكم. طلبكم الآن لدى فريقنا.';

  @override
  String get companyApplyResent => 'شكرًا لكم. طلبكم المحدَّث الآن لدى فريقنا.';

  @override
  String get companyApplyAgain => 'التقديم مرة أخرى';

  @override
  String get companyFieldNameEn => 'اسم الشركة (بالإنجليزية)';

  @override
  String get companyFieldNameAr => 'اسم الشركة (بالعربية)';

  @override
  String get companyFieldCr => 'رقم السجل التجاري';

  @override
  String get companyFieldCrHint => 'السجل التجاري كما هو مطبوع على شهادتكم.';

  @override
  String get companyFieldContact => 'الشخص المسؤول';

  @override
  String get companyFieldPhone => 'هاتف التواصل';

  @override
  String get companyFieldEmail => 'البريد الإلكتروني للتواصل';

  @override
  String get companyFieldAddress => 'عنوان التوصيل';

  @override
  String get companyFieldSpend => 'الإنفاق الشهري المتوقع';

  @override
  String get companyFieldDocument => 'مستند السجل التجاري';

  @override
  String get companyFieldDocumentHint => 'صورة أو ملف PDF للسجل التجاري يساعدنا على اعتمادكم أسرع (حتى 5 ميجابايت).';

  @override
  String get companyDocChoose => 'اختيار ملف';

  @override
  String get companyDocChange => 'تغيير الملف';

  @override
  String get companyDocRemove => 'إزالة الملف';

  @override
  String get companyDocKept => 'المستند الذي أرسلتموه سابقًا محفوظ.';

  @override
  String get companyDocPrivate => 'لا يطّلع على هذا المستند إلا فريق الحسابات لدينا.';

  @override
  String get companySpendUnder5k => 'أقل من 5,000 ر.ق شهريًا';

  @override
  String get companySpend5k20k => 'من 5,000 إلى 20,000 ر.ق شهريًا';

  @override
  String get companySpend20k50k => 'من 20,000 إلى 50,000 ر.ق شهريًا';

  @override
  String get companySpendOver50k => 'أكثر من 50,000 ر.ق شهريًا';

  @override
  String get companyErrName => 'يرجى إدخال اسم الشركة بالإنجليزية.';

  @override
  String get companyErrCr => 'يرجى إدخال رقم السجل التجاري (حروف وأرقام و- أو /).';

  @override
  String get companyErrContact => 'يرجى إدخال اسم الشخص المسؤول.';

  @override
  String get companyErrPhone => 'يرجى إدخال رقم جوال قطري من 8 أرقام.';

  @override
  String get companyErrEmail => 'يرجى إدخال بريد إلكتروني صحيح.';

  @override
  String get companyErrAddress => 'يرجى اختيار عنوان التوصيل.';

  @override
  String get companyErrSpend => 'يرجى اختيار الإنفاق الشهري المتوقع.';

  @override
  String get companyErrDocType => 'يرجى اختيار صورة (JPG أو PNG أو WebP) أو ملف PDF.';

  @override
  String get companyErrDocSize => 'حجم الملف أكبر من 5 ميجابايت. يرجى اختيار ملف أصغر.';

  @override
  String get companyErrOff => 'حسابات الشركات غير متاحة حاليًا.';

  @override
  String get companyErrBusy => 'طلبات كثيرة في وقت قصير. يرجى المحاولة بعد قليل.';

  @override
  String get companyStatusTitle => 'طلبكم';

  @override
  String get companyStatusReviewText => 'شكرًا لكم. يراجع فريقنا طلبكم وسيبلغكم عبر إشعار.';

  @override
  String get companyStatusChangesText =>
      'يحتاج فريقنا إلى تعديل بسيط قبل الاعتماد. يرجى تحديث البيانات أدناه وإرسالها مجددًا.';

  @override
  String get companyStatusDeclinedText => 'تعذّر اعتماد هذا الطلب. يسعدنا أن تقدّموا مرة أخرى ببيانات محدَّثة.';

  @override
  String get companyStatusReason => 'ملاحظة من فريقنا';

  @override
  String get companyStatusSent => 'أُرسل في';

  @override
  String get companyInviteWaiting => 'الدعوات';

  @override
  String companyInviteTitle(String name) {
    return 'دعتكم $name للانضمام إلى حساب شركتها';
  }

  @override
  String companyInviteAs(String role) {
    return 'ستنضمون بصفة $role.';
  }

  @override
  String get companyInviteAccept => 'انضمام';

  @override
  String get companyInviteDecline => 'ليس الآن';

  @override
  String get companyInviteJoined => 'أهلًا بكم. يمكنكم الآن الطلب لشركتكم.';

  @override
  String get companyInviteDeclined => 'تم رفض الدعوة.';

  @override
  String get companyRoleAdmin => 'مسؤول';

  @override
  String get companyRoleBuyer => 'مشترٍ';

  @override
  String get companyRoleAdminText => 'يطلب المسؤولون للشركة ويديرون الزملاء ويطّلعون على الحساب والكشوف.';

  @override
  String get companyRoleBuyerText => 'يطلب المشترون للشركة بأسعارها.';

  @override
  String get companyOwner => 'المالك';

  @override
  String get companySuspended => 'موقوف مؤقتًا';

  @override
  String get companySuspendedText =>
      'حساب الشركة موقوف مؤقتًا، لذا تُحتسب الطلبات بالأسعار المعتادة. تواصلوا معنا وسنساعدكم فورًا.';

  @override
  String get companyContactUs => 'تواصلوا معنا';

  @override
  String get companyTabMembers => 'الزملاء';

  @override
  String get companyTabAccount => 'الحساب';

  @override
  String get companyTabStatement => 'الكشوف';

  @override
  String get companyFactPrices => 'أسعاركم';

  @override
  String companyFactPricesValue(String n) {
    return 'خصم $n% على المتجر';
  }

  @override
  String get companyFactPricesSpecial => 'أسعار متفق عليها لمنتجات مختارة';

  @override
  String get companyFactInvoices => 'الفواتير';

  @override
  String get companyFactInvoicesValue => 'اسم الشركة والسجل التجاري ورقم أمر الشراء';

  @override
  String get companyFactOnAccount => 'الدفع على الحساب';

  @override
  String companyFactOnAccountValue(String days) {
    return 'متاح، بمهلة $days يومًا';
  }

  @override
  String get companyFactOnAccountOff => 'غير مفعّل';

  @override
  String get companyHowToOrder => 'عند الدفع، اختاروا شركتكم لتحصلوا على هذه الأسعار ويُصدَر الطلب على فاتورة الشركة.';

  @override
  String get companyMembersTitle => 'الزملاء';

  @override
  String companyMembersCount(String n, String max) {
    return '$n من $max';
  }

  @override
  String get companyMembersNoName => 'زميل';

  @override
  String get companyMembersYou => 'أنتم';

  @override
  String companyMembersSince(String d) {
    return 'منذ $d';
  }

  @override
  String get companyMembersRole => 'الدور';

  @override
  String get companyMembersRemove => 'إزالة';

  @override
  String companyMembersRemoveLabel(String name) {
    return 'إزالة $name';
  }

  @override
  String companyMembersRemoveTitle(String name) {
    return 'إزالة $name؟';
  }

  @override
  String get companyMembersRemoveText => 'لن يتمكن من الطلب للشركة بعد الآن. تبقى طلباته السابقة على الحساب.';

  @override
  String get companyMembersRemoved => 'تمت إزالة الزميل.';

  @override
  String get companyMembersRoleChanged => 'تم تحديث الدور.';

  @override
  String get companyMembersInviteTitle => 'دعوة زميل';

  @override
  String get companyMembersInviteText => 'تصله الدعوة في حسابه عند تسجيل الدخول بهذا الرقم.';

  @override
  String get companyMembersInvite => 'دعوة';

  @override
  String get companyMembersInvited => 'تم إرسال الدعوة.';

  @override
  String get companyMembersFull => 'بلغت الشركة الحد الأقصى للزملاء. أزيلوا أحدهم أو ألغوا دعوة لإضافة آخر.';

  @override
  String get companyMembersPending => 'بانتظار الانضمام';

  @override
  String companyMembersExpires(String d) {
    return 'حتى $d';
  }

  @override
  String get companyMembersRevoke => 'إلغاء الدعوة';

  @override
  String get companyMembersRevoked => 'تم إلغاء الدعوة.';

  @override
  String get companyMembersLeave => 'مغادرة الشركة';

  @override
  String companyMembersLeaveTitle(String name) {
    return 'مغادرة $name؟';
  }

  @override
  String get companyMembersLeaveText => 'ستطلبون بأسعاركم الشخصية مجددًا. تبقى طلبات الشركة لدى الشركة.';

  @override
  String get companyMembersLeft => 'غادرتم حساب الشركة.';

  @override
  String get companyAccountBalance => 'الرصيد المستحق';

  @override
  String get companyAccountCredit => 'رصيد لصالحكم';

  @override
  String get companyAccountOverdue => 'متأخر السداد';

  @override
  String companyAccountOverdueTitle(String amount) {
    return 'تجاوز مبلغ $amount تاريخ استحقاقه';
  }

  @override
  String get companyAccountOverdueText => 'تتوقف الطلبات الجديدة على الحساب حتى يُسدَّد. السداد سريع: التفاصيل أدناه.';

  @override
  String get companyAccountAvailable => 'الرصيد المتاح';

  @override
  String companyAccountLimit(String amount) {
    return 'الحد $amount';
  }

  @override
  String get companyAccountTerms => 'مهلة السداد';

  @override
  String companyAccountTermsValue(String days) {
    return '$days يومًا';
  }

  @override
  String companyAccountOldestDue(String d) {
    return 'أقدم استحقاق $d';
  }

  @override
  String get companyAccountOnAccountOff => 'الدفع على الحساب غير مفعّل لشركتكم. تُدفع الطلبات عند تقديمها كالمعتاد.';

  @override
  String get companyAccountOpenOrders => 'الطلبات المفتوحة';

  @override
  String companyAccountDue(String d) {
    return 'يستحق في $d';
  }

  @override
  String companyAccountWasDue(String d) {
    return 'كان مستحقًا في $d';
  }

  @override
  String get companyAccountAllSettled => 'كل شيء مسدَّد. شكرًا لكم.';

  @override
  String get companyAccountHowToPay => 'طريقة السداد';

  @override
  String get companyAccountHowToPayText =>
      'أرسلوا تحويلًا بنكيًا أو دفعة فوران إلى البيانات أدناه، ويسجّلها فريقنا على حسابكم.';

  @override
  String get companyAccountNoDetails => 'سيشارككم فريق الحسابات بيانات السداد. يرجى التواصل معنا.';

  @override
  String get companyAccountReference => 'مرجع الدفع';

  @override
  String get companyStatementTitle => 'كشف الحساب الشهري';

  @override
  String get companyStatementText => 'الطلبات والدفعات والتسويات على حسابكم، شهرًا بشهر.';

  @override
  String get companyStatementMonth => 'الشهر';

  @override
  String get companyStatementPdf => 'تنزيل PDF';

  @override
  String get companyStatementPdfEn => 'PDF بالإنجليزية';

  @override
  String get companyStatementPdfAr => 'PDF بالعربية';

  @override
  String get companyStatementOpening => 'الرصيد الافتتاحي';

  @override
  String get companyStatementDebits => 'المبالغ المستحقة';

  @override
  String get companyStatementCredits => 'الدفعات والأرصدة';

  @override
  String get companyStatementClosing => 'الرصيد الختامي';

  @override
  String get companyStatementDate => 'التاريخ';

  @override
  String get companyStatementItem => 'التفاصيل';

  @override
  String get companyStatementDebit => 'مدين';

  @override
  String get companyStatementCredit => 'دائن';

  @override
  String get companyStatementBalance => 'الرصيد';

  @override
  String get companyStatementEmpty => 'لا توجد حركات على الحساب هذا الشهر.';

  @override
  String get companyCheckoutTitle => 'لمن هذا الطلب؟';

  @override
  String get companyCheckoutPersonal => 'شخصي';

  @override
  String get companyCheckoutPersonalSub => 'أسعاركم وفاتورتكم الشخصية';

  @override
  String get companyCheckoutCompanySub => 'أسعار الشركة وفاتورتها';

  @override
  String get companyCheckoutPo => 'رقم أمر الشراء';

  @override
  String get companyCheckoutPoHint => 'اختياري. يُطبع على الفاتورة.';

  @override
  String companyCheckoutSavings(String amount) {
    return 'توفّر لكم أسعار الشركة $amount في هذا الطلب.';
  }

  @override
  String get companyPriceYours => 'سعر شركتكم';

  @override
  String companyOrderFor(String name) {
    return 'لصالح $name';
  }

  @override
  String companyOrderPo(String po) {
    return 'أمر الشراء $po';
  }

  @override
  String get payOnAccount => 'الدفع على حساب الشركة';

  @override
  String payOnAccountHint(String days, String available) {
    return 'يُضاف إلى حساب شركتكم ويُسدَّد خلال $days يومًا. الرصيد المتاح: $available.';
  }

  @override
  String get payOnAccountHintPlain => 'يُضاف إلى حساب شركتكم ويُسدَّد من كشف الحساب الشهري.';

  @override
  String get paymentReasonCreditLimit => 'قيمة هذا الطلب أكبر من الرصيد المتبقي في حساب شركتكم.';

  @override
  String get paymentReasonAccountOverdue =>
      'على حساب شركتكم مبلغ متأخر السداد. بعد سداده يمكنكم الطلب على الحساب مجددًا.';

  @override
  String get paymentReasonNotForCompany => 'الدفع على الحساب غير مفعّل لشركتكم.';

  @override
  String get paymentStatusOnAccount => 'على حساب الشركة';

  @override
  String get companyDocTakePhoto => 'التقاط صورة';

  @override
  String get companyDocPickPhoto => 'اختيار صورة';

  @override
  String get companyDocHintApp => 'صورة السجل التجاري تساعدنا على اعتمادكم أسرع (حتى 5 ميجابايت).';

  @override
  String get companyErrDocTypeApp => 'يرجى اختيار صورة (JPG أو PNG أو WebP).';

  @override
  String get companyStatementSaved => 'تم حفظ كشف الحساب.';

  @override
  String get companyStatementFailed => 'تعذّر تجهيز كشف الحساب. يرجى المحاولة مرة أخرى.';

  @override
  String companyPriceUsual(String price) {
    return 'السعر المعتاد $price';
  }

  @override
  String get companyMembersPhone => 'رقم جوال الزميل';

  @override
  String get companyAccountMenuHint => 'الأسعار والزملاء والكشوف';

  @override
  String get companyApplyMenuHint => 'تشترون لنشاط تجاري؟ قدّموا هنا';

  @override
  String get bluePlateTitle => 'اللوحة الزرقاء';

  @override
  String bluePlateRange(String field, int max) {
    return '$field رقم من 1 إلى $max.';
  }

  @override
  String get bluePlateIncomplete => 'أدخل أرقام اللوحة الثلاثة: المنطقة والشارع والمبنى.';

  @override
  String get bluePlateUnit => 'وحدة';

  @override
  String get whatsAppUpdatesTitle => 'تحديثات الطلب على واتساب';

  @override
  String get whatsAppUpdatesText =>
      'رسالة عند تأكيد طلبك، وعند خروجه للتوصيل مع رابط التتبع المباشر، وعند جاهزيته للاستلام أو تسليمه، وعند ردّ المبلغ.';

  @override
  String get whatsAppUpdatesSwitch => 'أرسلوا لي تحديثات الطلب على واتساب';

  @override
  String whatsAppUpdatesSentTo(String phone) {
    return 'تُرسل إلى $phone. يمكنك إيقافها في أي وقت.';
  }

  @override
  String get whatsAppUpdatesNeedsPhone => 'أضف رقم جوال إلى ملفك لتصلك التحديثات على واتساب.';

  @override
  String get whatsAppUpdatesOnToast => 'ستصلك تحديثات الطلب على واتساب.';

  @override
  String get whatsAppUpdatesOffToast => 'أُوقفت تحديثات الطلب على واتساب.';

  @override
  String get whatsAppUpdatesUnavailable => 'تحديثات واتساب غير متاحة الآن. حاول مرة أخرى لاحقاً.';

  @override
  String get whatsAppUpdatesSaveFailed => 'تعذّر حفظ اختيارك. حاول مرة أخرى.';

  @override
  String get whatsAppOfferTitle => 'هل تريد تحديثات الطلب على واتساب؟';

  @override
  String get whatsAppOfferText => 'رسائل التأكيد والتتبع المباشر والتسليم، لهذا الطلب والطلبات القادمة.';

  @override
  String get whatsAppOfferYes => 'نعم، على واتساب';

  @override
  String get whatsAppOfferDone => 'تم. ستصلك التحديثات على واتساب، ويمكنك تغيير ذلك من تفضيلات الإشعارات.';
}

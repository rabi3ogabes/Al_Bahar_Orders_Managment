import 'package:albahar_customer/core/realtime/live_link_badge.dart';
import 'package:albahar_customer/ops/ops_models.dart';
import 'package:flutter/widgets.dart';

/// English / Arabic text for the two staff apps (kept small and local; the customer app uses ARB files).
class OpsStrings {
  const OpsStrings(this.code);
  final String code;

  static OpsStrings of(BuildContext context) => OpsStrings(Localizations.localeOf(context).languageCode);

  bool get ar => code == 'ar';
  String _t(String en, String arText) => ar ? arText : en;

  String get driverApp => _t('Al Bahar Driver', 'سائق البحار');
  String get staffApp => _t('Al Bahar Branch', 'موظف فرع البحار');
  String get signIn => _t('Sign in', 'تسجيل الدخول');
  String get password => _t('Password', 'كلمة المرور');
  String get signOut => _t('Sign out', 'تسجيل الخروج');
  String get signInHintDriver =>
      _t('Use the account your branch manager created for you.', 'استخدم الحساب الذي أنشأه لك مدير الفرع.');
  String get signInHintStaff => _t('Sign in with your branch staff account.', 'سجّل الدخول بحساب موظف الفرع.');
  String get notDriver => _t('This account is not set up as a delivery driver.', 'هذا الحساب غير مفعّل كسائق توصيل.');
  String get retry => _t('Try again', 'حاول مرة أخرى');
  String get refresh => _t('Refresh', 'تحديث');

  // Driver
  String get onDuty => _t('On duty', 'متواجد');
  String get offDuty => _t('Off duty', 'غير متواجد');
  String get dutyOnHint => _t('You will receive deliveries from your branches.', 'ستصلك طلبات التوصيل من فروعك.');
  String get dutyOffHint => _t('Go on duty to receive deliveries.', 'فعّل التواجد لاستلام الطلبات.');
  String get trackingTitle => _t('Sharing your live location', 'مشاركة موقعك المباشر');
  String get trackingBody => _t('Customers and dispatch can follow your delivery.', 'يتابع العملاء والمرسل توصيلك.');
  String get myJobs => _t('My deliveries', 'توصيلاتي');
  String get history => _t('History', 'السجل');
  String get noJobs => _t('No deliveries yet', 'لا توجد توصيلات الآن');
  String get noJobsHint => _t(
    'New deliveries appear here as soon as they are assigned to you.',
    'تظهر التوصيلات الجديدة هنا فور إسنادها إليك.',
  );
  String get cod => _t('Collect cash', 'تحصيل نقدي');
  String get call => _t('Call', 'اتصال');
  String get callAlternative => _t('Call alternative number', 'اتصال بالرقم البديل');
  String get alternativeNumber => _t('Alternative number', 'رقم بديل');
  String get alternativeShort => _t('Alternative', 'رقم بديل');
  String get navigate => _t('Navigate', 'الاتجاه');
  String get accept => _t('Accept', 'قبول');
  String get pickedUp => _t('Picked up from branch', 'تم الاستلام من الفرع');
  String get onTheWay => _t('On my way', 'في الطريق');
  String get delivered => _t('Delivered', 'تم التسليم');
  String get failed => _t('Could not deliver', 'تعذّر التسليم');
  String get receivedBy => _t('Received by', 'استلم الطلب');
  String get takePhoto => _t('Take proof photo', 'التقط صورة الإثبات');
  String get photoTaken => _t('Photo added', 'تمت إضافة الصورة');
  String get photoRequired => _t('A proof photo is required.', 'صورة الإثبات مطلوبة.');
  String get cashCollected => _t('Cash collected', 'المبلغ المحصّل');
  String get cancel => _t('Cancel', 'إلغاء');
  String reasonLabel(String code) => switch (code) {
    'customer_unreachable' => _t('Customer unreachable', 'لا يمكن الوصول للعميل'),
    'customer_absent' => _t('Customer not there', 'العميل غير موجود'),
    'wrong_address' => _t('Wrong address', 'عنوان خاطئ'),
    'refused' => _t('Refused the order', 'رفض الطلب'),
    'damaged' => _t('Damaged', 'تالف'),
    'access_denied' => _t('No access', 'لا يمكن الدخول'),
    _ => _t('Other', 'أخرى'),
  };
  String statusLabel(String s) => switch (s) {
    'assigned' => _t('New', 'جديد'),
    'accepted' => _t('Accepted', 'تم القبول'),
    'picked_up' => _t('Picked up', 'تم الاستلام'),
    'out_for_delivery' => _t('On the way', 'في الطريق'),
    'delivered' => _t('Delivered', 'تم التسليم'),
    'failed' => _t('Failed', 'تعذّر'),
    'rescheduled' => _t('Rescheduled', 'أعيدت جدولته'),
    'returned' => _t('Returned', 'أُعيد'),
    'cancelled' => _t('Cancelled', 'ملغي'),
    'pending' => _t('Waiting for a driver', 'بانتظار سائق'),
    _ => s,
  };

  String newJobAlert(String number) => _t('New delivery #$number assigned to you', 'تم إسناد توصيل جديد #$number إليك');
  String newOrderAlert(String number) => _t('New order #$number', 'طلب جديد #$number');
  String get liveUpdate => _t('Live', 'مباشر');

  // Staff
  String get orders => _t('Orders', 'الطلبات');
  String get drivers => _t('Drivers', 'السائقون');
  String get stageNew => _t('New', 'جديدة');
  String get stagePreparing => _t('Preparing', 'قيد التحضير');
  String get stageReady => _t('Ready', 'جاهزة');
  String get stageOut => _t('On the way', 'في الطريق');
  String get stageFailed => _t('Failed', 'تعذّر');
  String get deliveryFailedTag => _t('Delivery failed', 'تعذّر التوصيل');
  String get waitingForDriver => _t('Waiting for a driver', 'بانتظار سائق');
  String get driversOnDuty => _t('Drivers on duty', 'سائقون متواجدون');
  String get autoDispatch => _t(
    'Auto dispatch: ready orders go to the least busy driver.',
    'التوزيع التلقائي: تُسند الطلبات الجاهزة للسائق الأقل انشغالاً.',
  );
  String get manualDispatch => _t('You assign drivers to ready orders.', 'أنت تُسند السائقين للطلبات الجاهزة.');
  String get noOrders => _t('Nothing here right now', 'لا يوجد شيء هنا الآن');

  // Staff home: the three tabs, their lists and the Drivers switch
  String get followUp => _t('Follow-up', 'متابعة');
  String tabFollowLabel(int total, int failed) =>
      [followUp, orderCount(total), if (failed > 0) _t('$failed failed', 'منها $failed تعذّر توصيلها')].join(_listJoin);
  String get driverRunsOrder =>
      _t('The driver runs this order. Follow it here.', 'السائق يدير هذا الطلب، تابعه من هنا.');
  String get driversRunOrders => _t('Drivers run delivery orders.', 'السائقون يديرون طلبات التوصيل.');
  String confirmedAgo(String age) => _t('Confirmed $age ago', 'تأكد قبل $age');
  String get confirmedNow => _t('Confirmed just now', 'تأكد الآن');
  String get tabToDo => _t('To do', 'المطلوب');
  String get needsAttention => _t('Needs attention', 'تحتاج متابعة');
  String get listTab => _t('List', 'القائمة');
  String get allCaughtUp => _t('All caught up', 'لا توجد طلبات الآن');
  String get allCaughtUpHint =>
      _t('New orders appear here as soon as they arrive.', 'تظهر الطلبات الجديدة هنا فور وصولها.');
  String get nothingInStep => _t('Nothing in this step right now', 'لا توجد طلبات في هذه المرحلة الآن');

  /// "1 order" / "5 orders", with the Arabic singular, dual and plural forms.
  String orderCount(int n) {
    if (!ar) return n == 1 ? '1 order' : '$n orders';
    return switch (n) {
      0 => 'لا طلبات',
      1 => 'طلب واحد',
      2 => 'طلبان',
      <= 10 => '$n طلبات',
      _ => '$n طلباً',
    };
  }

  String get _listJoin => ar ? '، ' : ', ';

  /// What a screen reader says for a stage header or filter: "Preparing, 3 orders".
  String stageCountLabel(String stage, int n) => '$stage$_listJoin${orderCount(n)}';

  /// The To do tab for a screen reader: "To do, 5 orders, 2 new".
  String tabToDoLabel(int total, int fresh) =>
      [tabToDo, orderCount(total), if (fresh > 0) _t('$fresh new', 'منها $fresh جديدة')].join(_listJoin);

  /// The On the way tab for a screen reader: "On the way, 3 orders, 1 failed".
  String tabWayLabel(int total, int failed) =>
      [stageOut, orderCount(total), if (failed > 0) _t('$failed failed', 'منها $failed تعذّر توصيلها')].join(_listJoin);

  /// The Drivers tab for a screen reader: "Drivers, 3 on duty".
  String tabDriversLabel(int onDuty) => [drivers, _t('$onDuty on duty', 'المتواجدون $onDuty')].join(_listJoin);
  String get acceptOrder => _t('Accept order', 'قبول الطلب');
  String get startPreparing => _t('Start preparing', 'بدء التحضير');
  String get markReady => _t('Mark ready', 'جاهز للتسليم');
  String get assignDriver => _t('Assign driver', 'إسناد سائق');
  String get changeDriver => _t('Change driver', 'تغيير السائق');
  String get chooseDriver => _t('Choose a driver', 'اختر سائقاً');
  String get noDrivers => _t(
    'No drivers in this branch yet. Add them in the admin panel.',
    'لا يوجد سائقون في هذا الفرع بعد. أضفهم من لوحة الإدارة.',
  );
  String openJobs(int n) => _t('$n open', '$n مفتوحة');
  String items(int n) => n == 1 ? _t('1 item', 'قطعة واحدة') : _t('$n items', '$n قطعة');
  String assignedTo(String name) => _t('Driver: $name', 'السائق: $name');
  String get offDutyTag => _t('Off duty', 'غير متواجد');
  String get done => _t('Done', 'تم');
  // Add product
  String get addProduct => _t('Add product', 'إضافة منتج');
  String get newProduct => _t('New product', 'منتج جديد');
  String get photos => _t('Photos', 'الصور');
  String get addPhoto => _t('Add photo', 'إضافة صورة');
  String get takeProductPhoto => _t('Take a photo', 'التقاط صورة');
  String get fromGallery => _t('Choose from gallery', 'اختيار من المعرض');
  String get removePhoto => _t('Remove photo', 'حذف الصورة');
  String get photosHint => _t('Up to 8 photos. The first one is the cover.', 'حتى 8 صور. الأولى هي الغلاف.');
  String get titleEn => _t('Title (English)', 'العنوان (بالإنجليزية)');
  String get titleAr => _t('Title (Arabic)', 'العنوان (بالعربية)');
  String get price => _t('Price (QAR)', 'السعر (ر.ق)');
  String get category => _t('Category', 'الفئة');
  String get chooseCategory => _t('Choose a category', 'اختر فئة');
  String get searchCategory => _t('Search categories', 'ابحث في الفئات');
  String get noCategory => _t('No category', 'بدون فئة');
  String get description => _t('Description', 'الوصف');
  String get shortDescription => _t('Short description', 'وصف مختصر');
  String get writeWithAi => _t('Translate and write the description with AI', 'ترجم واكتب الوصف بالذكاء الاصطناعي');
  String get writing => _t('Writing…', 'جارٍ الكتابة…');
  String get aiHint => _t(
    'Claude writes it from the title, in English and Arabic. Read it and change what you like.',
    'يكتبه Claude من العنوان بالعربية والإنجليزية. اقرأه وعدّل ما تشاء.',
  );
  String get aiNotReady => _t(
    'AI writing is not set up yet. Ask the admin to add the Claude key.',
    'الكتابة الذكية غير مفعّلة بعد. اطلب من المدير إضافة مفتاح Claude.',
  );
  String get needTitleFirst => _t('Write a title first.', 'اكتب العنوان أولاً.');
  String get saveDraft => _t('Save as draft', 'حفظ كمسودة');
  String get publishNow => _t('Publish now', 'نشر الآن');
  String get saveProduct => _t('Save product', 'حفظ المنتج');
  String get saving => _t('Saving…', 'جارٍ الحفظ…');
  String get studioOption => _t('Ask the photo studio to clean the background', 'اطلب من استوديو الصور تنظيف الخلفية');
  String get studioOptionHint => _t(
    'An edited copy appears in the dashboard for approval. Nothing goes live by itself.',
    'تظهر نسخة معدّلة في لوحة التحكم للموافقة. لا ينشر شيء تلقائياً.',
  );
  String get productSaved => _t('Product saved.', 'تم حفظ المنتج.');
  String get fieldRequired => _t('Required', 'مطلوب');
  String get priceInvalid => _t('Enter a price like 120 or 120.50', 'أدخل سعراً مثل 120 أو 120.50');
  String get close => _t('Close', 'إغلاق');
  // Live map
  String get mapTab => _t('Live map', 'الخريطة');
  String get liveNow => _t('Live', 'مباشر');

  /// The three words of the small connection badge in the app bar (see LiveLinkBadge).
  LiveLinkLabels get liveLabels =>
      LiveLinkLabels(live: liveNow, reconnecting: fleetLinkReconnecting, offline: fleetLinkOffline);
  String get noLocationYet => _t('No location yet', 'لا يوجد موقع بعد');
  String get driversFree => _t('Free', 'متاح');
  String get recenter => _t('Show all drivers', 'عرض كل السائقين');
  String get mapEmptyTitle => _t('No drivers to show', 'لا يوجد سائقون لعرضهم');
  String get mapEmptyHint => _t(
    'Drivers appear here once they go on duty in the driver app and share their location.',
    'يظهر السائقون هنا عندما يبدؤون الدوام في تطبيق السائق ويشاركون موقعهم.',
  );
  String orderNo(String n) => _t('Order $n', 'الطلب $n');
  String seenAgo(Duration d) {
    if (d.inSeconds < 45) return _t('just now', 'الآن');
    if (d.inMinutes < 60) return _t('${d.inMinutes} min ago', 'قبل ${d.inMinutes} د');
    return _t('${d.inHours} h ago', 'قبل ${d.inHours} س');
  }

  // Account, session and menu
  String get sessionExpired => _t('Your session ended. Please sign in again.', 'انتهت جلستك. سجّل الدخول من جديد.');
  String get showPassword => _t('Show password', 'إظهار كلمة المرور');
  String get hidePassword => _t('Hide password', 'إخفاء كلمة المرور');
  String get twoFactorCode => _t('Verification code', 'رمز التحقق');
  String get twoFactorHint => _t('Enter the code from your authenticator app.', 'أدخل الرمز من تطبيق المصادقة.');
  String get menu => _t('Menu', 'القائمة');
  String get signOutDriverQ => _t('Sign out and go off duty?', 'تسجيل الخروج وإنهاء التواجد؟');
  String get signOutDriverBody => _t(
    'You will stop receiving deliveries and stop sharing your location.',
    'ستتوقف عن استلام التوصيلات ومشاركة موقعك.',
  );
  String get signOutQ => _t('Sign out?', 'تسجيل الخروج؟');
  String get errorFallback => _t('Something went wrong. Please try again.', 'حدث خطأ ما. حاول مرة أخرى.');

  // Driver extras
  String get locationOffTitle => _t('Location is off', 'الموقع متوقف');
  String get locationOffBody => _t(
    'Dispatch cannot see where you are. Turn on location for this app.',
    'لا يستطيع المرسل رؤية موقعك. فعّل الموقع لهذا التطبيق.',
  );
  String get openSettings => _t('Open settings', 'فتح الإعدادات');
  String get retryDelivery => _t('Try delivery again', 'إعادة محاولة التوصيل');
  String get returnToBranch => _t('Return to branch', 'إعادة إلى الفرع');
  String get confirmFailQ => _t('Report as not delivered?', 'الإبلاغ بتعذّر التسليم؟');
  String confirmFailBody(String reason) =>
      _t('Reason: $reason. The branch will be told.', 'السبب: $reason. سيتم إبلاغ الفرع.');
  String get confirmReturnQ => _t('Handed back at the branch?', 'تم تسليمه للفرع؟');
  String get confirmReturnBody =>
      _t('Only confirm once the order is back at the branch.', 'أكّد فقط بعد عودة الطلب إلى الفرع.');
  String scheduledFor(String when) => _t('Scheduled: $when', 'الموعد: $when');
  String get couldNotRefresh => _t('Could not refresh. Showing the last list.', 'تعذّر التحديث. تُعرض آخر قائمة.');
  String get cashRequired => _t('Enter the cash amount.', 'أدخل المبلغ المحصّل.');
  String get cashInvalid => _t('Enter a valid amount.', 'أدخل مبلغاً صحيحاً.');
  String cashTooMuch(String due) =>
      _t('More than the amount due (${money(due)}).', 'أكثر من المبلغ المستحق (${money(due)}).');
  String get currency => _t('QAR', 'ر.ق');
  String money(String amount) => _t('QAR $amount', '$amount ر.ق');
  String get photoFailed =>
      _t('Could not open the camera. Check the camera permission.', 'تعذّر فتح الكاميرا. تحقق من إذن الكاميرا.');
  String get zoneWord => _t('Zone', 'المنطقة');
  String get streetWord => _t('Street', 'الشارع');
  String get buildingWord => _t('Bldg', 'المبنى');
  String get unitWord => _t('Unit', 'الوحدة');
  String get couldNotOpen => _t('Could not open this on your phone.', 'تعذّر فتح هذا على هاتفك.');

  String get bluePlate => _t('Blue plate', 'اللوحة الزرقاء');
  String get buildingFull => _t('Building', 'المبنى');

  /// The blue plate as the driver reads it at the door: "Zone 45 · Street 820 · Building 12 · Unit 3"; null without a plate.
  String? plateLine(OpsAddress a) {
    if (!a.hasPlate) return null;
    return [
      if (a.zone != null) '$zoneWord ${a.zone}',
      if (a.street != null) '$streetWord ${a.street}',
      if (a.building != null) '$buildingFull ${a.building}',
      if (a.unit != null) '$unitWord ${a.unit}',
    ].join(' · ');
  }

  /// What is left to say once the plate is shown on its own line: the area (or the full address when there is no plate).
  String addressBesidesPlate(OpsAddress a) => a.hasPlate ? (a.area ?? '') : address(a);

  /// "Zone 24 · Street 817 · Bldg 12" in the app language.
  String address(OpsAddress a) {
    final parts = <String>[
      if (a.zone != null) '$zoneWord ${a.zone}',
      if (a.street != null) '$streetWord ${a.street}',
      if (a.building != null) '$buildingWord ${a.building}',
      if (a.unit != null) '$unitWord ${a.unit}',
      if (a.area != null) a.area!,
    ];
    return parts.isEmpty ? a.line : parts.join(' · ');
  }

  // Add product extras
  String get studioFailed => _t(
    'Product saved, but the photo studio request was not sent. Ask again from the dashboard.',
    'تم حفظ المنتج، لكن لم يُرسل طلب استوديو الصور. اطلبه من لوحة التحكم.',
  );
  String get replaceTextQ => _t('Replace your text?', 'استبدال نصك؟');
  String get replaceTextBody =>
      _t('The AI will overwrite the descriptions you already typed.', 'سيستبدل الذكاء الاصطناعي الأوصاف التي كتبتها.');
  String get replace => _t('Replace', 'استبدال');
  String get priceZero => _t('The price must be more than zero.', 'يجب أن يكون السعر أكبر من صفر.');
  String uploadingPhoto(int n, int total) => _t('Uploading photo $n of $total…', 'جارٍ رفع الصورة $n من $total…');
  String get partialSaved => _t(
    'The product was created but some photos did not upload. Tap Save to finish uploading.',
    'تم إنشاء المنتج لكن لم ترفع بعض الصور. اضغط حفظ لإكمال الرفع.',
  );
  String get categoriesFailed => _t('Could not load categories. Tap to retry.', 'تعذّر تحميل الفئات. اضغط للمحاولة.');
  String get saveBlocked => _t('Please wait, saving…', 'يرجى الانتظار، جارٍ الحفظ…');
  String get photoBroken => _t('Photo unreadable', 'تعذّر عرض الصورة');

  // Maps: fleet filters, delivery map, navigation
  String get fleetFilterAll => _t('All', 'الكل');
  String get fleetFilterMoving => _t('Moving', 'في حركة');
  String get fleetFilterIdle => _t('Waiting', 'متوقف');
  String get fleetFilterStale => _t('Not live', 'غير مباشر');
  String get fleetNoMatch => _t('No drivers match this filter.', 'لا يوجد سائقون بهذا التصنيف.');
  String fleetListTitle(int n) => _t('Drivers · $n', 'السائقون · $n');
  String get fleetLinkConnecting => _t('Connecting…', 'جارٍ الاتصال…');
  String get fleetLinkReconnecting => _t('Reconnecting…', 'جارٍ إعادة الاتصال…');
  String get fleetLinkOffline => _t('Offline', 'غير متصل');
  String fleetSpeed(int kmh) => _t('$kmh km/h', '$kmh كم/س');
  String showOnMap(String name) => _t('Show $name on the map', 'عرض $name على الخريطة');
  String get jobMapTitle => _t('Delivery map', 'خريطة التوصيل');
  String get jobMap => _t('Map', 'الخريطة');
  String jobEta(int minutes) => _t('About $minutes min', 'حوالي $minutes د');
  String jobToGo(String distance) => _t('$distance to go', 'تبقى $distance');
  String get jobEstimateNote => _t('Estimated from the straight-line distance.', 'تقدير بناءً على المسافة المباشرة.');
  String get jobNoPin => _t(
    'This delivery has no map pin. Use the address text to find it.',
    'لا يوجد دبوس خريطة لهذا التوصيل. استخدم نص العنوان للوصول.',
  );
  String get jobFindingYou => _t('Finding your position…', 'جارٍ تحديد موقعك…');
  String get trackingChannel => _t('Live location', 'الموقع المباشر');

  // Side windows: delivery and order details, proof of delivery, reasons, driver details
  String jobTitle(String number) => _t('Delivery #$number', 'توصيل #$number');
  String orderTitle(String number) => _t('Order #$number', 'الطلب #$number');
  String forOrder(String number) => _t('For order #$number', 'للطلب #$number');
  String get customer => _t('Customer', 'العميل');
  String get orderSection => _t('Order', 'الطلب');
  String get itemsLabel => _t('Items', 'القطع');
  String itemsTitle(int units) => _t('Items · $units', 'القطع · $units');
  String get total => _t('Total', 'الإجمالي');
  String get deliveryTitle => _t('Delivery', 'التوصيل');
  String get deliveryAddress => _t('Delivery address', 'عنوان التوصيل');
  String get copyAddress => _t('Copy address', 'نسخ العنوان');
  String get copied => _t('Copied', 'تم النسخ');
  String collectFrom(String branch) => _t('Collect from branch $branch', 'استلم من فرع $branch');
  String pickupFrom(String branch) => _t('Pick up from $branch', 'الاستلام من $branch');
  String get payment => _t('Payment', 'الدفع');
  String get paymentCash => _t('Cash on delivery', 'الدفع عند الاستلام');
  String get paymentOnline => _t('Online payment', 'دفع إلكتروني');
  String get collectCashHint => _t('Collect this amount in cash at the door.', 'حصّل هذا المبلغ نقداً عند الباب.');
  String get nothingToCollect => _t('Nothing to collect at the door.', 'لا يوجد مبلغ للتحصيل عند الباب.');
  String get proofNeeded => _t('A photo of the delivery is required.', 'صورة التسليم مطلوبة.');
  String get openJobMap => _t('Open delivery map', 'فتح خريطة التوصيل');
  String get jobGone => _t('This delivery is no longer in your list.', 'لم يعد هذا التوصيل في قائمتك.');
  String get orderGone => _t('This order is no longer in the branch queue.', 'لم يعد هذا الطلب في قائمة الفرع.');
  String get driverGone => _t('This driver is no longer in the branch list.', 'لم يعد هذا السائق في قائمة الفرع.');
  String get deliveryRecorded => _t('Delivery recorded.', 'تم تسجيل التسليم.');
  String get markDelivered => _t('Mark delivered', 'تسجيل التسليم');
  String get confirmDelivery => _t('Confirm delivery', 'تأكيد التسليم');
  String get proofTitle => _t('Proof of delivery', 'إثبات التسليم');
  String get chooseReason => _t('Choose the reason', 'اختر السبب');
  String get confirmReturn => _t('Confirm return', 'تأكيد الإعادة');
  String get reportVerb => _t('Report', 'إبلاغ');
  String get noDriverYet => _t('No driver assigned yet', 'لم يُسند سائق بعد');
  String get currentDelivery => _t('Current delivery', 'التوصيل الحالي');
  String get lastSeen => _t('Last seen', 'آخر ظهور');
  String get vehicle => _t('Vehicle', 'المركبة');
  String batteryLevel(int percent) => _t('Battery $percent%', 'البطارية $percent%');

  /// The stage tab an order status belongs to (new, preparing, ready, on the way, failed).
  String orderStage(String status) => switch (status) {
    'pending' => stageNew,
    'accepted' || 'preparing' => stagePreparing,
    'ready' => stageReady,
    'dispatched' || 'out_for_delivery' => stageOut,
    'failed' => stageFailed,
    _ => status,
  };

  // Slide to confirm (the dashboard can ask for it instead of buttons)
  String get slideAcceptOrder => _t('Slide to accept order', 'اسحب لقبول الطلب');
  String get slideStartPreparing => _t('Slide to start preparing', 'اسحب لبدء التحضير');
  String get slideMarkReady => _t('Slide to mark ready', 'اسحب عند جاهزية الطلب');
  String get slideAccept => _t('Slide to accept', 'اسحب للقبول');
  String get slidePickedUp => _t('Slide: picked up', 'اسحب: تم الاستلام');
  String get slideOnTheWay => _t('Slide: on my way', 'اسحب: في الطريق');
  String get slideRetryDelivery => _t('Slide to try again', 'اسحب للمحاولة مرة أخرى');
  String get slideConfirmDelivery => _t('Slide to confirm delivery', 'اسحب لتأكيد التسليم');
  String get updating => _t('Updating…', 'جارٍ التحديث…');

  /// The slide's words for a staff step (the order status it moves to).
  String slideStaffStep(String step) => switch (step) {
    'accepted' => slideAcceptOrder,
    'preparing' => slideStartPreparing,
    _ => slideMarkReady,
  };

  /// The slide's words for a driver step (the delivery action it takes).
  String slideDriverStep(String action, {required bool retry}) => switch (action) {
    'accept' => slideAccept,
    'pickup' => slidePickedUp,
    _ => retry ? slideRetryDelivery : slideOnTheWay,
  };

  // Missing items: the branch finds a product short while preparing and tells the customer
  String get missingItem => _t('Missing an item?', 'نقص في منتج؟');
  String get missingIntro => _t(
    'Tap the item that is short and choose what to do. The customer is told, and gets an updated invoice.',
    'اضغط على المنتج الناقص واختر الإجراء. سيتم إبلاغ العميل وإرسال فاتورة محدّثة.',
  );
  String get reduceQty => _t('Reduce quantity', 'تقليل الكمية');
  String get replaceItem => _t('Replace with another item', 'استبداله بمنتج آخر');
  String get removeItem => _t('Remove item', 'حذف المنتج');
  String get newQuantity => _t('New quantity', 'الكمية الجديدة');
  String get undo => _t('Undo', 'تراجع');
  String chipReduced(int from, int to) => _t('Reduced $from → $to', 'تقليل من $from إلى $to');
  String get chipReplaced => _t('Replaced', 'تم الاستبدال');
  String get chipRemoved => _t('Removed', 'تم الحذف');
  String alreadyReduced(int from) => _t('Already reduced from $from', 'سبق تقليله من $from');
  String changesCount(int n) => ar
      ? switch (n) {
          1 => 'تغيير واحد',
          2 => 'تغييران',
          >= 3 && <= 10 => '$n تغييرات',
          _ => '$n تغييرًا',
        }
      : (n == 1 ? '1 change' : '$n changes');
  String continueWithChanges(int n) => _t('Continue · ${changesCount(n)}', 'متابعة · ${changesCount(n)}');
  String get nothingChosenYet =>
      _t('Choose at least one change to continue.', 'اختر تغييرًا واحدًا على الأقل للمتابعة.');

  // Replace with another item
  String get replaceTitle => _t('Replace item', 'استبدال المنتج');
  String replacing(String name) => _t('Replacing: $name', 'استبدال: $name');
  String get searchSubstitutes => _t('Search items in your branch', 'ابحث في منتجات فرعك');
  String get noSubstitutes => _t('No items found. Try another word.', 'لا توجد منتجات. جرّب كلمة أخرى.');
  String get substitutesFailed => _t('Could not load items. Try again.', 'تعذّر تحميل المنتجات. حاول مرة أخرى.');
  String availableCount(int n) => _t('$n available', 'متوفر $n');
  String get quantityLabel => _t('Quantity', 'الكمية');
  String priceCapped(String price) => _t(
    'More than the original item, so the customer pays the original price: ${money(price)} each.',
    'سعره أعلى من المنتج الأصلي، لذلك يدفع العميل السعر الأصلي: ${money(price)} للقطعة.',
  );
  String priceLower(String price) => _t(
    'Cheaper than the original: the customer pays ${money(price)} each.',
    'أرخص من الأصلي: يدفع العميل ${money(price)} للقطعة.',
  );
  String priceSame(String price) =>
      _t('Same price as the original: ${money(price)} each.', 'نفس سعر الأصلي: ${money(price)} للقطعة.');
  String get useThisItem => _t('Use this item', 'استخدام هذا المنتج');
  String replacedBy(String name, int qty) => _t('Replaced by $name × $qty', 'استبدال بـ $name × $qty');

  // Reason, review and done
  String get whyMissing => _t('Why is it missing?', 'لماذا هو ناقص؟');
  String adjustReason(String code) => switch (code) {
    'out_of_stock' => _t('Out of stock', 'نفد من المخزون'),
    'not_found' => _t("Couldn't find it", 'لم نجده'),
    'damaged' => _t('Damaged', 'تالف'),
    'quality' => _t('Quality', 'جودة غير مناسبة'),
    _ => _t('Other', 'أخرى'),
  };
  String get adjustNoteLabel => _t('Note for the customer (optional)', 'ملاحظة للعميل (اختيارية)');
  String get adjustNoteHint => _t('The customer sees this note in their order.', 'يرى العميل هذه الملاحظة في طلبه.');
  String get chooseReasonFirst => _t('Choose a reason.', 'اختر السبب.');
  String get reviewChanges => _t('Review changes', 'مراجعة التغييرات');
  String get reviewTitle => _t('Check before sending', 'راجع قبل الإرسال');
  String get orderTotal => _t('Order total', 'إجمالي الطلب');
  String customerPaysLess(String amount) =>
      _t('Customer pays ${money(amount)} less', 'سيدفع العميل ${money(amount)} أقل');
  String get totalUnchanged => _t('The total stays the same.', 'يبقى الإجمالي كما هو.');
  String refundNeedsApproval(String amount) => _t(
    'A refund of ${money(amount)} will be sent to finance for approval.',
    'سيُرسل طلب استرداد بمبلغ ${money(amount)} إلى المالية للموافقة.',
  );
  String refundIssued(String amount) =>
      _t('A refund of ${money(amount)} will be made.', 'سيتم استرداد مبلغ ${money(amount)}.');
  String codDrops(String amount) => _t(
    'Cash on delivery: the driver collects ${money(amount)} less.',
    'الدفع عند الاستلام: سيحصّل السائق ${money(amount)} أقل.',
  );
  String get cancelsParcel => _t(
    'Every item of this branch is removed, so this part of the order will be cancelled.',
    'تمت إزالة كل منتجات هذا الفرع، لذلك سيُلغى هذا الجزء من الطلب.',
  );
  String get cancelsOrder => _t(
    'Every item is removed, so the whole order will be cancelled.',
    'تمت إزالة كل المنتجات، لذلك سيُلغى الطلب بالكامل.',
  );
  String get customerWillBeTold =>
      _t('The customer gets a notification and an updated invoice.', 'سيصل العميل إشعار وفاتورة محدّثة.');
  String get updateAndNotify => _t('Update order & notify customer', 'تحديث الطلب وإبلاغ العميل');
  String get cancelAndNotify => _t('Cancel order & notify customer', 'إلغاء الطلب وإبلاغ العميل');
  String get confirmCancelOrderQ => _t('Cancel this order?', 'إلغاء هذا الطلب؟');
  String get confirmCancelOrderBody => _t(
    'Removing every item cancels the order. The customer is told. This cannot be undone.',
    'حذف كل المنتجات يلغي الطلب. سيتم إبلاغ العميل. لا يمكن التراجع عن ذلك.',
  );
  String get customerNotified => _t('Customer notified', 'تم إبلاغ العميل');
  String adjustDone(String number) => _t('Order #$number was updated.', 'تم تحديث الطلب #$number بنجاح.');
  String newTotalIs(String amount) => _t('New total: ${money(amount)}', 'الإجمالي الجديد: ${money(amount)}');
  String get orderWasCancelled => _t('The order was cancelled.', 'تم إلغاء الطلب.');
  String get notNotified => _t(
    'The order was updated. The customer could not be notified, so call them.',
    'تم تحديث الطلب، لكن تعذّر إبلاغ العميل. اتصل به.',
  );

  // Missing items: what the server refused
  String get adjustNotAllowed => _t(
    'This order can no longer be changed: it is not being prepared any more.',
    'لم يعد بالإمكان تعديل هذا الطلب: لم يعد قيد التحضير.',
  );
  String get adjustBackToOrder => _t('Back to the order', 'العودة إلى الطلب');
  String get adjustSubstituteGone =>
      _t('A replacement just ran out. Choose another item.', 'نفد أحد البدائل للتو. اختر منتجًا آخر.');
  String get adjustNoChange =>
      _t('Nothing was changed. Change at least one item.', 'لم يتغيّر شيء. غيّر منتجًا واحدًا على الأقل.');
  String get adjustQuantityExceeds => _t(
    'That is more than the order has. The list was refreshed, please check the numbers.',
    'هذه الكمية أكبر مما في الطلب. تم تحديث القائمة، راجع الأرقام.',
  );
  String get adjustChanged => _t(
    'The order changed meanwhile. The list was refreshed, please check it.',
    'تغيّر الطلب في الأثناء. تم تحديث القائمة، راجعها.',
  );

  String get language => _t('العربية', 'English');
}

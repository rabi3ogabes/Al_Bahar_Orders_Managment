import 'package:albahar_customer/ops/ops_strings.dart';
import 'package:albahar_customer/ops/staff/staff_strings.dart';

/// The words of the branch staff's Fawran transfer checks (the list, a report, "Confirm payment" and "Reject transfer"), English and Arabic.
extension FawranStaffStrings on OpsStrings {
  String _f(String en, String arText) => ar ? arText : en;

  String get fawranTransfers => _f('Fawran transfers', 'تحويلات فوران');
  String fawranCopy(String what) => _f('Copy $what', 'نسخ $what');
  String get fawranPill => _f('Fawran to check', 'فوران للتحقق');
  String fawranWaitingTooltip(int n) =>
      n == 0 ? fawranTransfers : _f('Fawran transfers: $n to check', 'تحويلات فوران: $n بانتظار التحقق');

  // The three lists.
  String get fawranTabWaiting => _f('To check', 'للتحقق');
  String get fawranTabVerified => _f('Confirmed', 'مؤكدة');
  String get fawranTabRejected => _f('Not confirmed', 'غير مؤكدة');
  String get fawranEmptyWaiting => _f('No transfers to check', 'لا توجد تحويلات للتحقق');
  String get fawranEmptyWaitingBody => _f(
    'When a customer reports a Fawran transfer, it appears here to be checked against the bank account.',
    'عندما يُبلغ العميل عن تحويل فوران يظهر هنا لمطابقته مع الحساب البنكي.',
  );
  String get fawranEmptyVerified => _f('No confirmed transfers yet', 'لا توجد تحويلات مؤكدة بعد');
  String get fawranEmptyRejected => _f('No rejected transfers', 'لا توجد تحويلات مرفوضة');

  // A report.
  String get fawranExpected => _f('Order total', 'قيمة الطلب');
  String get fawranReported => _f('Customer sent', 'أرسل العميل');
  String get fawranReceived => _f('Received', 'المستلم');
  String get fawranMatches => _f('Amount matches', 'المبلغ مطابق');
  String get fawranDiffers => _f('Amount differs', 'المبلغ مختلف');
  String get fawranShort => _f('Less than the total', 'أقل من قيمة الطلب');
  String fawranWaited(int minutes) => _f('Waiting ${ageText(minutes)}', 'ينتظر منذ ${ageText(minutes)}');
  String fawranWaitedWords(int minutes) => _f('Waiting for ${ageWords(minutes)}', 'ينتظر منذ ${ageWords(minutes)}');
  String fawranDuplicate(String number) => _f(
    'This bank reference was already used on order $number. Check it is not the same transfer.',
    'مرجع البنك هذا استُخدم في الطلب $number. تأكد أنه ليس التحويل نفسه.',
  );
  String fawranAttempt(int n) => _f('Report $n', 'البلاغ $n');
  String get fawranOrder => _f('Order', 'الطلب');
  String get fawranCustomer => _f('Customer', 'العميل');
  String get fawranPhone => _f('Phone', 'الهاتف');
  String get fawranBranch => _f('Branch', 'الفرع');
  String get fawranTransferTitle => _f('The transfer', 'التحويل');
  String get fawranSender => _f('Sender name', 'اسم المرسل');
  String get fawranAccountHint => _f('Account ends in', 'الحساب ينتهي بـ');
  String get fawranSenderBank => _f('Sender bank', 'بنك المرسل');
  String get fawranBankReference => _f('Bank reference', 'مرجع البنك');
  String get fawranSentAt => _f('Sent at', 'وقت التحويل');
  String get fawranReportedAt => _f('Reported at', 'وقت الإبلاغ');
  String get fawranReceipt => _f('Receipt', 'إيصال التحويل');
  String get fawranNoReceipt => _f('No receipt was attached.', 'لم يُرفق إيصال.');
  String get fawranReceiptFailed =>
      _f('The receipt could not be loaded. Pull down to refresh it.', 'تعذّر تحميل الإيصال. اسحب للأسفل لتحديثه.');
  String get fawranTapToZoom => _f('Tap to zoom', 'اضغط للتكبير');
  String get fawranEarlier => _f('Earlier reports for this order', 'بلاغات سابقة لهذا الطلب');
  String get fawranDecision => _f('Decision', 'القرار');
  String fawranDecidedBy(String name, String time) => _f('By $name, $time', 'بواسطة $name، $time');
  String fawranDecidedAt(String time) => _f('On $time', 'في $time');
  String get fawranNote => _f('Note', 'ملاحظة');

  String fawranStatus(String status) => switch (status) {
    'verified' => _f('Confirmed', 'مؤكد'),
    'rejected' => _f('Not confirmed', 'غير مؤكد'),
    _ => _f('To check', 'بانتظار التحقق'),
  };

  String fawranReason(String? code) => switch (code) {
    'not_received' => _f('The money did not arrive', 'لم يصل المبلغ'),
    'wrong_amount' => _f('Wrong amount', 'مبلغ غير صحيح'),
    'wrong_reference' => _f('Wrong or missing order reference', 'مرجع الطلب خاطئ أو غير موجود'),
    'unreadable_receipt' => _f('The receipt cannot be read', 'الإيصال غير واضح'),
    _ => _f('Other reason', 'سبب آخر'),
  };

  // Confirming.
  String get fawranVerify => _f('Confirm payment', 'تأكيد الدفع');
  String get fawranVerifySlide => _f('Slide to confirm payment', 'اسحب لتأكيد الدفع');
  String get fawranVerifyTitle => _f('Confirm the payment', 'تأكيد الدفع');
  String get fawranVerifyIntro => _f(
    'Open the bank account and find this transfer first. Confirming marks the order paid and tells the customer.',
    'افتح الحساب البنكي وابحث عن هذا التحويل أولاً. التأكيد يجعل الطلب مدفوعاً ويُبلغ العميل.',
  );
  String get fawranCheckedBank =>
      _f('I checked the bank account and the money arrived', 'تحققت من الحساب البنكي ووصل المبلغ');
  String get fawranCheckedBankNeeded =>
      _f('Tick this after you find the money in the bank account.', 'ضع علامة بعد أن تجد المبلغ في الحساب البنكي.');
  String get fawranReceivedLabel => _f('Amount received in the account', 'المبلغ المستلم في الحساب');
  String fawranReceivedShort(String total) => _f(
    'Less than the order total ($total): it cannot be confirmed. Reject it with "Wrong amount" so the customer can send the rest.',
    'أقل من قيمة الطلب ($total): لا يمكن تأكيده. ارفضه بسبب «مبلغ غير صحيح» ليرسل العميل الباقي.',
  );
  String get fawranReceivedOver => _f(
    'More than the order total: the order is marked paid and a refund of the difference is flagged for the office.',
    'أكثر من قيمة الطلب: يُعتبر الطلب مدفوعاً ويُسجَّل استرداد الفرق للإدارة.',
  );
  String get fawranAmountInvalid => _f('Type the amount that arrived.', 'اكتب المبلغ الذي وصل.');
  String get fawranNoteOptional => _f('Note (optional)', 'ملاحظة (اختيارية)');
  String get fawranVerified => _f('Payment confirmed. The customer was told.', 'تم تأكيد الدفع وإبلاغ العميل.');

  // Rejecting.
  String get fawranReject => _f('Reject transfer', 'رفض التحويل');
  String get fawranRejectSlide => _f('Slide to reject the transfer', 'اسحب لرفض التحويل');
  String get fawranRejectTitle => _f('Reject the transfer', 'رفض التحويل');
  String get fawranRejectIntro => _f(
    'The customer is told the reason and can send the details again or pay another way. The order is not cancelled.',
    'يُبلَغ العميل بالسبب ويمكنه إرسال البيانات مجدداً أو الدفع بطريقة أخرى. لا يُلغى الطلب.',
  );
  String get fawranRejectReason => _f('Reason', 'السبب');
  String get fawranNoteRequired => _f('Note (required for "Other reason")', 'ملاحظة (مطلوبة للسبب «آخر»)');
  String get fawranNoteNeeded => _f('Write a short note for the customer.', 'اكتب ملاحظة قصيرة للعميل.');
  String get fawranRejected => _f('Transfer rejected. The customer was told.', 'تم رفض التحويل وإبلاغ العميل.');
  String fawranAlreadyDecidedBy(String name) => _f(
    '$name already decided this transfer. The list was refreshed.',
    'قرّر $name بشأن هذا التحويل بالفعل. تم تحديث القائمة.',
  );

  // ── Orders awaiting a Fawran payment, and the payment actions on an order ─────────────────────────────────────────────────

  String get fawranTabAwaiting => _f('Awaiting payment', 'بانتظار الدفع');

  // The note on the orders screen: Fawran orders that are not in the lists yet because their payment is not confirmed.
  String fawranAwaitingBanner(int n) => n == 1
      ? _f('1 order is waiting for its Fawran payment', 'طلب واحد بانتظار تأكيد دفع فوران')
      : _f('$n orders are waiting for their Fawran payment', '$n طلبات بانتظار تأكيد دفع فوران');
  String fawranAwaitingBannerHint(bool canConfirm) => canConfirm
      ? _f(
          'Check the bank account, then confirm the payment or switch the order to cash.',
          'تحقّق من الحساب البنكي، ثم أكّد الدفع أو حوّل الطلب إلى الدفع نقدًا.',
        )
      : _f('They join New as soon as the payment is confirmed.', 'تظهر في «جديد» فور تأكيد الدفع.');

  // After a transfer is marked not received: one question to switch the order to cash.
  String fawranNotReceivedQ(String number, String method) => method == 'pay_at_pickup'
      ? _f('Switch order #$number to pay at pickup?', 'تحويل الطلب #$number إلى الدفع في الفرع؟')
      : _f('Switch order #$number to cash on delivery?', 'تحويل الطلب #$number إلى الدفع عند الاستلام؟');
  String fawranNotReceivedBody(String method) => method == 'pay_at_pickup'
      ? _f(
          'The money did not arrive. Switch now and the order goes to New, to be paid at the counter. Or keep Fawran: the customer was '
              'told and can still send the transfer.',
          'لم يصل المبلغ. عند التحويل الآن ينتقل الطلب إلى «جديد» ويُدفع في الفرع. أو أبقِ فوران: تم إبلاغ العميل ويمكنه إرسال التحويل مجددًا.',
        )
      : _f(
          'The money did not arrive. Switch now and the order goes to New, to be paid to the driver. Or keep Fawran: the customer was '
              'told and can still send the transfer.',
          'لم يصل المبلغ. عند التحويل الآن ينتقل الطلب إلى «جديد» ويُدفع للسائق عند الاستلام. أو أبقِ فوران: تم إبلاغ العميل ويمكنه إرسال التحويل مجددًا.',
        );
  String get fawranKeepFawran => _f('Keep Fawran', 'إبقاء فوران');
  String get fawranNotReceivedNote => _f('Fawran transfer not received', 'لم يصل تحويل فوران');
  String get fawranEmptyAwaiting => _f('No orders awaiting payment', 'لا توجد طلبات بانتظار الدفع');
  String get fawranEmptyAwaitingBody => _f(
    'Orders paid by Fawran wait here until the money is confirmed or the customer reports the transfer.',
    'تنتظر هنا الطلبات المدفوعة بفوران حتى يُؤكَّد وصول المبلغ أو يُبلغ العميل عن التحويل.',
  );
  String get fawranAmountDue => _f('Amount due', 'المبلغ المستحق');
  String get fawranPaidSoFar => _f('Paid so far', 'المدفوع حتى الآن');
  String fawranPayBy(String time) => _f('Pay by $time', 'الدفع قبل $time');
  String get fawranPayTimePassed => _f('Time to pay has passed', 'انتهى وقت الدفع');
  String fawranLastRejected(String reason) =>
      _f('Last transfer not confirmed: $reason', 'آخر تحويل لم يُؤكَّد: $reason');
  String get fawranInPreparation =>
      _f('Being prepared · hand over only after payment', 'قيد التجهيز · لا يُسلَّم قبل الدفع');
  String fawranCallCustomer(String name) => _f('Call $name', 'اتصال بـ $name');

  /// A payment method's name.
  String get fawranMethod => _f('Fawran bank transfer', 'تحويل فوران');
  String paymentMethodName(String method) => switch (method) {
    'fawran' => fawranMethod,
    'cod' => paymentCash,
    'pay_at_pickup' => paymentAtPickup,
    'card' => _f('Card', 'بطاقة'),
    'wallet' => _f('Wallet', 'المحفظة'),
    _ => paymentOnline,
  };

  /// The cash button of a card: "Cash on delivery" for a delivery, "Pay at pickup" for a pickup.
  String fawranCashAction(String method) => method == 'pay_at_pickup' ? paymentAtPickup : paymentCash;

  /// The verb of a switch ("Switch to cash on delivery").
  String fawranSwitchTo(String method) => switch (method) {
    'fawran' => _f('Switch to Fawran transfer', 'تغيير إلى تحويل فوران'),
    'pay_at_pickup' => _f('Switch to pay at pickup', 'تغيير إلى الدفع في الفرع'),
    _ => _f('Switch to cash on delivery', 'تغيير إلى الدفع عند الاستلام'),
  };

  // Confirming a Fawran payment from the order.
  String fawranPayTitle(String number) =>
      _f('Confirm Fawran payment for order #$number?', 'تأكيد دفع فوران للطلب #$number؟');
  String get fawranPayIntro => _f(
    'Confirm only after you find the money in the bank account. The order is marked paid, the branch can prepare it, and the '
        'customer is told.',
    'أكّد فقط بعد أن تجد المبلغ في الحساب البنكي. يُعتبر الطلب مدفوعاً ويمكن للفرع تجهيزه ويُبلَغ العميل.',
  );
  String fawranPayShort(String due) => _f(
    'Less than the amount due ($due): it cannot be confirmed. Ask the customer to send the rest first.',
    'أقل من المبلغ المستحق ($due): لا يمكن تأكيده. اطلب من العميل إرسال الباقي أولاً.',
  );
  String get fawranPayOver => _f(
    'More than the amount due: the order is marked paid and the difference goes to the customer\'s wallet or to the office for a '
        'refund.',
    'أكثر من المبلغ المستحق: يُعتبر الطلب مدفوعاً ويذهب الفرق إلى محفظة العميل أو إلى الإدارة لاسترداده.',
  );
  String get fawranBankReferenceOptional => _f('Bank reference (optional)', 'مرجع البنك (اختياري)');
  String get fawranPaid => _f(
    'Payment confirmed. The order is paid and the customer was told.',
    'تم تأكيد الدفع. الطلب مدفوع وتم إبلاغ العميل.',
  );
  String get fawranOrderClosed => _f(
    'This order no longer waits for payment (it was cancelled or paid meanwhile), so nothing was recorded. If the money arrived, it is '
        'sent back by bank transfer.',
    'هذا الطلب لم يعد بانتظار الدفع (أُلغي أو دُفع في الأثناء)، فلم يُسجَّل شيء. إذا وصل المبلغ فيُعاد بتحويل بنكي.',
  );
  String get fawranReportWaitingTitle => _f('Open the customer\'s transfer report?', 'فتح بلاغ التحويل من العميل؟');
  String fawranReportWaitingBody(String number) => _f(
    'The customer already reported a Fawran transfer for order #$number. Check that report against the bank account, then confirm or '
        'reject it there.',
    'أبلغ العميل بالفعل عن تحويل فوران للطلب #$number. طابق البلاغ مع الحساب البنكي ثم أكّده أو ارفضه من هناك.',
  );
  String get fawranOpenReport => _f('Open the report', 'فتح البلاغ');
  String get fawranReportWaitingHint =>
      _f('The customer reported a transfer: check that report first.', 'أبلغ العميل عن تحويل: راجع البلاغ أولاً.');

  // The order's payment and changing the method.
  String get fawranPaymentOptions => _f('Payment options', 'خيارات الدفع');
  String fawranPaymentOf(String number) => _f('Payment of order #$number', 'دفع الطلب #$number');
  String get fawranChangeMethod => _f('Change payment method', 'تغيير طريقة الدفع');
  String get fawranPaysBy => _f('Pays by', 'طريقة الدفع');
  String get fawranStatusPaid => _f('Paid', 'مدفوع');
  String get fawranStatusUnpaid => _f('Not paid yet', 'غير مدفوع بعد');
  String get fawranChooseMethod => _f('How will the customer pay?', 'كيف سيدفع العميل؟');
  String get fawranNothingToChange =>
      _f('This payment cannot be changed or confirmed here.', 'لا يمكن تغيير هذا الدفع أو تأكيده من هنا.');
  String get fawranPayToTitle => _f('The customer sends the money to', 'يرسل العميل المبلغ إلى');
  String get fawranPayToMobile => _f('Fawran mobile', 'جوال فوران');
  String get fawranPayToIban => _f('IBAN', 'رقم الآيبان');
  String get fawranPayToAccount => _f('Account name', 'اسم الحساب');
  String get fawranPayToBank => _f('Bank', 'البنك');
  String fawranSwitchQ(String number, String method) => switch (method) {
    'fawran' => _f('Switch order #$number to Fawran transfer?', 'تغيير الطلب #$number إلى تحويل فوران؟'),
    'pay_at_pickup' => _f('Switch order #$number to pay at pickup?', 'تغيير الطلب #$number إلى الدفع في الفرع؟'),
    _ => _f('Switch order #$number to cash on delivery?', 'تغيير الطلب #$number إلى الدفع عند الاستلام؟'),
  };
  String fawranSwitchBody(String method) => switch (method) {
    'fawran' => _f(
      'The customer is told how much to send and by when. An order not started yet waits for the payment; an order already being '
          'prepared is not handed over until the payment is confirmed.',
      'يُبلَّغ العميل بالمبلغ وموعد الدفع. الطلب الذي لم يبدأ تجهيزه ينتظر الدفع، والطلب قيد التجهيز لا يُسلَّم حتى يُؤكَّد الدفع.',
    ),
    'pay_at_pickup' => _f(
      'The customer pays at the branch when collecting. The order no longer waits for a transfer and can be prepared. The customer is '
          'told.',
      'يدفع العميل في الفرع عند الاستلام. لم يعد الطلب بانتظار تحويل ويمكن تجهيزه. يُبلَّغ العميل.',
    ),
    _ => _f(
      'The customer pays the driver in cash on delivery. The order no longer waits for a transfer and can be prepared. The customer is '
          'told.',
      'يدفع العميل للسائق نقداً عند الاستلام. لم يعد الطلب بانتظار تحويل ويمكن تجهيزه. يُبلَّغ العميل.',
    ),
  };

  String fawranSwitched(String number, String methodName) => _f(
    'Payment for order #$number changed to $methodName. The customer was told.',
    'تم تغيير دفع الطلب #$number إلى $methodName. تم إبلاغ العميل.',
  );
  String fawranAlreadyMethod(String number, String methodName) =>
      _f('Order #$number is already set to $methodName.', 'الطلب #$number مضبوط بالفعل على $methodName.');
  String fawranChangeRefused(String reason) => _f('Cannot switch: $reason', 'لا يمكن التغيير: $reason');

  /// Why a switch, or confirming a Fawran payment, is not possible: the app's own words for when the server sends no `reason_label`.
  String fawranPaymentReason(String? code) => switch (code) {
    'already_paid' => _f('The order is already paid', 'الطلب مدفوع بالفعل'),
    'order_closed' => _f(
      'The order is closed (cancelled, completed, returned or partly handed over)',
      'الطلب مغلق (ملغى أو مكتمل أو مُرتجع أو سُلّم جزء منه)',
    ),
    'method_not_changeable' => _f(
      'Paid by card, wallet or company account: it cannot be changed',
      'مدفوع بالبطاقة أو المحفظة أو حساب الشركة: لا يمكن تغييره',
    ),
    'current_method' => _f('The order already pays this way', 'الطلب يُدفع بهذه الطريقة بالفعل'),
    'transfer_awaiting_verification' => _f(
      'The customer reported a transfer: confirm or reject it first',
      'أبلغ العميل عن تحويل: أكّده أو ارفضه أولاً',
    ),
    'cash_collected' => _f('Cash was already collected on this order', 'تم تحصيل نقد على هذا الطلب بالفعل'),
    'auction_order' => _f('Auction orders keep their own payment rules', 'طلبات المزاد لها قواعد دفع خاصة'),
    'fawran_unavailable' => _f('Fawran is switched off or not set up', 'فوران غير مفعّل أو غير مُعد'),
    'outside_limits' => _f('The order is outside the Fawran limits', 'الطلب خارج حدود فوران'),
    'delivery_only' => _f('Only offered for delivery orders', 'متاح لطلبات التوصيل فقط'),
    'not_offered_in_area' => _f('Not offered in the customer\'s area', 'غير متاح في منطقة العميل'),
    'outside_cod_limits' => _f('The order is outside the cash limits', 'الطلب خارج حدود الدفع النقدي'),
    'not_offered_at_branch' => _f('Not offered at this branch', 'غير متاح في هذا الفرع'),
    'pickup_order' => _f('This is a pickup order', 'هذا طلب استلام من الفرع'),
    'delivery_order' => _f('This is a delivery order', 'هذا طلب توصيل'),
    'not_fawran' => _f('The order is not paid by Fawran', 'الطلب لا يُدفع بفوران'),
    'fawran_report_waiting' => fawranReportWaitingHint,
    _ => _f('Not possible right now', 'غير ممكن الآن'),
  };
}

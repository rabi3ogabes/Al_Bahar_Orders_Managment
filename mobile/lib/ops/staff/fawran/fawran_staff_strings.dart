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
}

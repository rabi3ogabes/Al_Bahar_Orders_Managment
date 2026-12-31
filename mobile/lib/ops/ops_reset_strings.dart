import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/ops/ops_strings.dart';

/// English / Arabic text for "Forgot password?" in the driver and branch staff apps.
extension OpsResetStrings on OpsStrings {
  String _r(String en, String arText) => ar ? arText : en;

  String get forgotPassword => _r('Forgot password?', 'نسيت كلمة المرور؟');
  String get resetTitle => _r('Reset your password', 'إعادة تعيين كلمة المرور');
  String resetStep(int n) => _r('Step $n of 3', 'الخطوة $n من 3');

  // 1. Who
  String get resetIdentifyIntro => _r(
    'Enter the mobile number or e-mail address of your staff account. We will send a code or a link to it.',
    'أدخل رقم الجوال أو البريد الإلكتروني لحساب الموظف، وسنرسل إليه رمزًا أو رابطًا.',
  );
  String get resetIdentifierLabel => _r('Mobile number or e-mail', 'رقم الجوال أو البريد الإلكتروني');
  String get resetContinue => _r('Continue', 'متابعة');
  String get resetIdentifierInvalid =>
      _r('Enter a valid e-mail address or mobile number.', 'أدخل بريدًا إلكترونيًا أو رقم جوال صحيحًا.');

  // 2a. The code (a number was typed)
  String get resetCodeTitle => _r('Enter the code', 'أدخل الرمز');
  String resetCodeSent(String phone) => _r(
    'If a staff account uses \u2066$phone\u2069, a 6-digit code is on its way by WhatsApp or SMS.',
    'إذا كان الرقم \u2066$phone\u2069 لحساب موظف، فسيصلك رمز من 6 أرقام عبر واتساب أو رسالة نصية.',
  );
  String get resetCodeLabel => _r('6-digit code', 'الرمز من 6 أرقام');
  String get resetPasteCode => _r('Paste code', 'لصق الرمز');
  String get resetPasteEmpty => _r(
    'No 6-digit code is copied yet. Copy it from the message, or type it.',
    'لم يُنسخ رمز من 6 أرقام بعد. انسخه من الرسالة أو اكتبه.',
  );
  String get resetCheckCode => _r('Check code', 'تحقّق من الرمز');
  String get resetCodeIncomplete => _r('Enter the 6 digits of the code.', 'أدخل أرقام الرمز الستة.');
  String get resetCodeInvalid => _r(
    'This code is wrong or has expired. Check it, or ask for a new code.',
    'هذا الرمز غير صحيح أو انتهت صلاحيته. تحقّق منه أو اطلب رمزًا جديدًا.',
  );
  String get resetResend => _r('Send a new code', 'أرسل رمزًا جديدًا');
  String resetResendIn(int seconds) {
    final m = seconds ~/ 60;
    final s = (seconds % 60).toString().padLeft(2, '0');
    return _r('New code in $m:$s', 'رمز جديد بعد $m:$s');
  }

  String get resetResent => _r('A new code is on its way.', 'رمز جديد في الطريق إليك.');
  String get resetUseAnother => _r('Use another number or e-mail', 'استخدم رقمًا أو بريدًا آخر');

  // 2b. The link (an e-mail address was typed)
  String get resetEmailTitle => _r('Check your e-mail', 'تحقّق من بريدك الإلكتروني');
  String resetEmailSent(String email, int minutes) => _r(
    'If a staff account uses \u2066$email\u2069, we have sent it a link to choose a new password. The link works for $minutes minutes.',
    'إذا كان البريد \u2066$email\u2069 لحساب موظف، فقد أرسلنا إليه رابطًا لاختيار كلمة مرور جديدة. يعمل الرابط لمدة $minutes دقيقة.',
  );
  String get resetEmailHint => _r(
    'Open the link on this phone or on a computer, then come back here and sign in.',
    'افتح الرابط على هذا الهاتف أو على كمبيوتر، ثم عُد إلى هنا وسجّل الدخول.',
  );

  // 3. The new password
  String get resetNewTitle => _r('Choose a new password', 'اختر كلمة مرور جديدة');
  String get resetNewIntro => _r(
    'Saving it signs your account out everywhere. Then sign in again with the new password.',
    'حفظها يُخرج حسابك من كل الأجهزة، ثم سجّل الدخول من جديد بكلمة المرور الجديدة.',
  );
  String get resetNewLabel => _r('New password', 'كلمة المرور الجديدة');
  String get resetNewName => _r('new password', 'كلمة المرور الجديدة');
  String get resetRepeatLabel => _r('Repeat new password', 'أعد كتابة كلمة المرور الجديدة');
  String get resetRepeatName => _r('repeated password', 'كلمة المرور المكررة');
  String get resetPasswordsDiffer => _r('The two passwords are not the same.', 'كلمتا المرور غير متطابقتين.');
  String get resetSave => _r('Save new password', 'حفظ كلمة المرور الجديدة');
  String get resetTicketExpired => _r(
    'This step took too long. Start again to get a new code.',
    'استغرقت هذه الخطوة وقتًا طويلًا. ابدأ من جديد لتحصل على رمز جديد.',
  );
  String get resetStartAgain => _r('Start again', 'ابدأ من جديد');

  // 4. Done
  String get resetDoneTitle => _r('Password changed', 'تم تغيير كلمة المرور');
  String get resetDoneText => _r(
    'Your password has been changed. Sign in with your new password.',
    'تم تغيير كلمة المرور. سجّل الدخول بكلمة المرور الجديدة.',
  );
  String get resetBackToSignIn => _r('Back to sign in', 'العودة إلى تسجيل الدخول');

  // Problems
  String resetTooMany(int minutes) {
    if (!ar) return 'Too many tries. Try again in $minutes ${minutes == 1 ? 'minute' : 'minutes'}.';
    final words = switch (minutes) {
      1 => 'دقيقة واحدة',
      2 => 'دقيقتين',
      >= 3 && <= 10 => '$minutes دقائق',
      _ => '$minutes دقيقة',
    };
    return 'محاولات كثيرة. حاول مرة أخرى بعد $words.';
  }

  String get resetOffline =>
      _r('No connection. Check the internet and try again.', 'لا يوجد اتصال. تحقّق من الإنترنت وحاول مرة أخرى.');
  String get resetServerDown =>
      _r('Something went wrong on our side. Try again in a moment.', 'حدث خطأ لدينا. حاول مرة أخرى بعد قليل.');

  /// Every answer the three reset calls can give, in kind words. Never says whether an account exists: the server does not either.
  String resetError(AppLocalizations l10n, Object error) {
    if (error is! ApiException) return resetServerDown;
    switch (error.code) {
      case 'reset_code_invalid':
        return resetCodeInvalid;
      case 'reset_ticket_invalid':
        return resetTicketExpired;
      case 'too_many_requests':
        return resetTooMany(_minutes(error));
    }
    switch (error.kind) {
      case ApiErrorKind.rateLimited:
        return resetTooMany(_minutes(error));
      case ApiErrorKind.offline:
      case ApiErrorKind.timeout:
        return resetOffline;
      case ApiErrorKind.server:
        return resetServerDown;
      case ApiErrorKind.validation:
        if (error.fieldError('identifier') != null || error.fieldError('phone') != null) return resetIdentifierInvalid;
        if (error.fieldError('code') != null) return resetCodeInvalid;
        if (error.fieldError('password_confirmation') != null) return resetPasswordsDiffer;
        if (error.fieldError('reset_token') != null) return resetTicketExpired;
        // The server's own words for a password it refuses (already in the person's language).
        return error.fieldError('password') ?? error.message ?? resetServerDown;
      case ApiErrorKind.unauthorized:
      case ApiErrorKind.forbidden:
      case ApiErrorKind.notFound:
      case ApiErrorKind.conflict:
      case ApiErrorKind.cancelled:
      case ApiErrorKind.unknown:
        return describeError(l10n, error);
    }
  }

  static int _minutes(ApiException e) {
    final seconds = e.retryAfter?.inSeconds ?? 60;
    return seconds <= 0 ? 1 : (seconds / 60).ceil();
  }
}

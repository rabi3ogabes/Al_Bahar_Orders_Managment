@php
    // E-mail clients ignore most CSS: every style is inline and the layout is tables (as in the owner pack e-mail).
    $start = $dir === 'rtl' ? 'right' : 'left';
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $dir }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><title>{{ __('password_reset.mail_subject', ['brand' => $brand]) }}</title></head>
<body style="margin:0;padding:0;background:#f4efe6;font-family:-apple-system,'Segoe UI',Roboto,'Noto Sans','Noto Sans Arabic',Arial,sans-serif;color:#1a1d26;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4efe6;"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;">
    <tr><td style="background:#1a1d26;padding:24px 28px;text-align:{{ $start }};">
        <div style="font-size:20px;line-height:1.3;font-weight:700;color:#f8f4ec;">{{ $brand }}</div>
        <div style="margin-top:4px;font-size:13px;color:#d8b97a;">{{ __('password_reset.title') }}</div>
    </td></tr>
    <tr><td style="padding:28px 28px 8px;text-align:{{ $start }};font-size:15px;line-height:1.7;">
        <p style="margin:0 0 12px;">{{ __('password_reset.mail_greeting', ['name' => $name]) }}</p>
        <p style="margin:0 0 20px;">{{ __('password_reset.mail_intro', ['brand' => $brand]) }}</p>
        <table role="presentation" cellpadding="0" cellspacing="0" align="{{ $start }}" style="margin:0 0 20px;"><tr><td style="background:#1a1d26;border-radius:10px;">
            <a href="{{ $url }}" style="display:inline-block;padding:13px 24px;font-size:15px;font-weight:700;color:#f8f4ec;text-decoration:none;">{{ __('password_reset.mail_button') }}</a>
        </td></tr></table>
        <div style="clear:both;"></div>
        <p style="margin:0 0 12px;color:#5f6575;font-size:14px;">{{ __('password_reset.mail_expiry', ['minutes' => $minutes]) }}</p>
        <p style="margin:0 0 20px;color:#5f6575;font-size:14px;">{{ __('password_reset.mail_ignore') }}</p>
    </td></tr>
    <tr><td style="padding:0 28px 28px;text-align:{{ $start }};">
        <p style="margin:0 0 6px;color:#5f6575;font-size:12px;">{{ __('password_reset.mail_link_fallback') }}</p>
        <p dir="ltr" style="margin:0;font-size:12px;word-break:break-all;text-align:left;"><a href="{{ $url }}" style="color:#8a6a2f;">{{ $url }}</a></p>
    </td></tr>
</table>
</td></tr></table>
</body>
</html>

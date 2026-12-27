@php($ar = $locale === 'ar')
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $ar ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $ar ? 'دفع الطلب' : 'Pay for your order' }} · {{ $order->number }}</title>
<style>
*{box-sizing:border-box}
body{margin:0;display:grid;place-items:center;min-height:100vh;background:#faf7f2;color:#14161c;font-family:-apple-system,system-ui,"Segoe UI",Tahoma,sans-serif;padding:24px}
.card{max-width:420px;width:100%;background:#fff;border:1px solid #ece5d8;border-radius:20px;padding:28px 24px;text-align:center;box-shadow:0 10px 30px rgba(20,22,28,.06)}
.brand{font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#b08d57;margin:0 0 18px}
h1{font-size:20px;margin:0 0 6px}
.num{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;color:#4b4f58;margin:0}
.amount{font-size:34px;font-weight:700;margin:22px 0 4px;letter-spacing:-.01em}
.muted{color:#4b4f58;line-height:1.6;margin:0}
.note{font-size:13px;color:#6b6f78;margin-top:14px}
.warn{background:#fbeceb;color:#a4372c;border-radius:12px;padding:10px 12px;font-size:14px;margin:16px 0 0}
.ok{color:#1f7a4d}
button{width:100%;margin-top:22px;padding:15px 22px;min-height:50px;border:0;border-radius:14px;background:#14161c;color:#faf7f2;font-size:16px;font-weight:600;cursor:pointer;transition:opacity .15s}
button:hover{opacity:.92}button:focus-visible{outline:3px solid #b08d57;outline-offset:2px}button[disabled]{opacity:.6;cursor:progress}
.lock{display:flex;align-items:center;justify-content:center;gap:6px;font-size:12px;color:#6b6f78;margin-top:12px}
.lang{display:inline-block;margin-top:20px;font-size:13px;color:#4b4f58;text-decoration:none;border-bottom:1px solid #d9d0bf;padding:4px 0}
@media (prefers-reduced-motion:reduce){button{transition:none}}
</style></head>
<body><main class="card">
<p class="brand">{{ app(\App\Domain\Settings\Services\Settings::class)->get($ar ? 'brand.name_ar' : 'brand.name_en') }}</p>
@if ($state === 'paid')
    <h1 class="ok">{{ $ar ? 'تم دفع هذا الطلب' : 'This order is paid' }}</h1>
    <p class="num" dir="ltr">{{ $order->number }}</p>
    <p class="muted" style="margin-top:14px">{{ $ar ? 'شكرًا لك. لا حاجة لأي دفعة أخرى.' : 'Thank you. No further payment is needed.' }}</p>
@elseif ($state === 'payable')
    <h1>{{ $ar ? 'دفع الطلب' : 'Pay for this order' }}</h1>
    <p class="num" dir="ltr">{{ $order->number }}</p>
    <p class="amount" dir="ltr">{{ $amount }}</p>
    <p class="muted">{{ $ar ? 'ادفع بأمان ببطاقتك عبر سداد.' : 'Pay securely by card with SADAD.' }}</p>
    @if ($lastFailed)<p class="warn" role="status">{{ $ar ? 'لم يكتمل الدفع السابق. يمكنك المحاولة مرة أخرى.' : 'The last payment did not go through. You can try again.' }}</p>@endif
    <form method="POST" action="{{ request()->fullUrl() }}" onsubmit="this.querySelector('button').disabled=true">
        @csrf
        <input type="hidden" name="k" value="{{ $nonce }}">
        <button type="submit">{{ $ar ? 'ادفع عبر سداد' : 'Pay with SADAD' }}</button>
    </form>
    <p class="lock"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>{{ $ar ? 'لا نرى بيانات بطاقتك ولا نحفظها.' : 'We never see or keep your card details.' }}</p>
    <p class="note">{{ $ar ? 'ينتهي هذا الرابط مع انتهاء مهلة الدفع.' : 'This link stops working when the payment time ends.' }}</p>
@else
    <h1>{{ $ar ? 'هذا الرابط لم يعد متاحًا' : 'This payment link is no longer active' }}</h1>
    <p class="num" dir="ltr">{{ $order->number }}</p>
    <p class="muted" style="margin-top:14px">{{ $ar ? 'انتهت مهلة الدفع أو تغيّرت طريقة الدفع. افتح الطلب في التطبيق أو المتجر لمعرفة حالته.' : 'The payment time ended or the payment method changed. Open the order in the app or store to see where it stands.' }}</p>
@endif
<a class="lang" href="{{ request()->fullUrlWithQuery(['lang' => $otherLang]) }}" lang="{{ $otherLang }}">{{ $ar ? 'English' : 'العربية' }}</a>
</main></body></html>
